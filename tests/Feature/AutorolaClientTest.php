<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Data\AutorolaSessionData;
use App\Services\Autorola\AutorolaClient;
use App\Services\Autorola\AutorolaDeviceFingerprint;
use App\Services\Autorola\AutorolaRequestThrottle;
use App\Services\Autorola\AutorolaWriteGuard;
use App\Services\Autorola\Exceptions\AutorolaException;
use App\Services\Loggers\AutorolaLogger;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(AutorolaClient::class)]
#[CoversClass(AutorolaSessionData::class)]
#[CoversClass(AutorolaException::class)]
#[CoversClass(AutorolaDeviceFingerprint::class)]
#[CoversClass(AutorolaRequestThrottle::class)]
#[CoversClass(AutorolaWriteGuard::class)]
#[CoversClass(AutorolaLogger::class)]
final class AutorolaClientTest extends TestCase
{
    private const string TOKEN_URL = 'https://autorola-api.test/rest/users/jwt';

    private const string LOGIN_URL = 'https://autorola-api.test/rest/users/login';

    private const string EXPIRED_TOKEN = 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJVc2VySWQiOjQyNDIsImV4cCI6OTQ2Njg0ODAwfQ.dGVzdC1zaWduYXR1cmU';

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        Storage::fake('local');
        Config::set('logging.channels.autorola', Config::array('logging.channels.null'));
    }

    public function test_it_logs_in_with_the_configured_credentials(): void
    {
        $this->fakeSuccessfulLogin();
        $anonymousToken = $this->fixture('anonymous-jwt.json')['jwt'];
        $userAgent = Config::string('services.autorola.user_agent');

        $session = $this->app->make(AutorolaClient::class)->login();

        self::assertSame(4242, $session->userId);
        self::assertSame('2100-01-01T00:00:00+00:00', $session->expiresAt->toIso8601String());
        self::assertArrayNotHasKey('token', $session->toArray());
        Http::assertSentCount(2);
        Http::assertSentInOrder([
            fn (Request $request): bool => $request->method() === 'GET'
                && $request->url() === self::TOKEN_URL
                && $request->hasHeader('User-Agent', $userAgent)
                && $request->hasHeader('X-Autorola-App-Host', 'www.autorola.nl'),
            fn (Request $request): bool => $request->method() === 'POST'
                && $request->url() === self::LOGIN_URL
                && $request->hasHeader('Authorization', 'Bearer ' . $anonymousToken)
                && $request->hasHeader('User-Agent', $userAgent)
                && $request->hasHeader('X-Autorola-App-Host', 'www.autorola.nl')
                && $request['username'] === 'test-user'
                && $request['password'] === 'test-password'
                && \is_string($request['fingerprint'])
                && \preg_match('/^[0-9a-f]{64}$/', $request['fingerprint']) === 1,
        ]);
    }

    public function test_requests_are_at_least_two_seconds_apart(): void
    {
        $this->fakeSuccessfulLogin();

        $this->app->make(AutorolaClient::class)->login();

        Sleep::assertSequence([Sleep::for(2000)->milliseconds()]);
    }

    public function test_rejected_credentials_are_not_retried(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($this->fixture('anonymous-jwt.json')),
            self::LOGIN_URL => Http::response(['errorCode' => 'INVALID_LOGIN'], 401),
        ]);

        try {
            $this->app->make(AutorolaClient::class)->login();
            self::fail('The login should have been rejected.');
        } catch (AutorolaException $exception) {
            self::assertSame('Autorola rejected the username or password (HTTP status 401).', $exception->getMessage());
        }

        Http::assertSentCount(2);
    }

    public function test_an_error_status_reports_the_autorola_error_code(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($this->fixture('anonymous-jwt.json')),
            self::LOGIN_URL => Http::response(['errorCode' => 'SERVICE_UNAVAILABLE', 'message' => 'Try again later'], 503),
        ]);

        $this->expectException(AutorolaException::class);
        $this->expectExceptionMessage('Autorola responded with HTTP status 503. Error code: SERVICE_UNAVAILABLE.');

        $this->app->make(AutorolaClient::class)->login();
    }

    public function test_a_connection_failure_throws_an_exception(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::failedConnection(),
        ]);

        $this->expectException(AutorolaException::class);
        $this->expectExceptionMessage('Could not connect to Autorola.');

        $this->app->make(AutorolaClient::class)->login();
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>}>
     */
    public static function malformedLoginResponseProvider(): iterable
    {
        yield 'no token' => [['userId' => 4242]];
        yield 'no user' => [['authenticationToken' => self::EXPIRED_TOKEN]];
        yield 'a token that is not a JWT' => [['userId' => 4242, 'authenticationToken' => 'not-a-token']];
        yield 'an expired token' => [['userId' => 4242, 'authenticationToken' => self::EXPIRED_TOKEN]];
    }

    /**
     * @param array<string, mixed> $loginResponse
     */
    #[DataProvider('malformedLoginResponseProvider')]
    public function test_a_malformed_login_response_throws_an_exception(array $loginResponse): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($this->fixture('anonymous-jwt.json')),
            self::LOGIN_URL => Http::response($loginResponse),
        ]);

        $this->expectException(AutorolaException::class);
        $this->expectExceptionMessage('Autorola returned a response that could not be read.');

        $this->app->make(AutorolaClient::class)->login();
    }

    public function test_missing_credentials_send_no_request(): void
    {
        Http::fake();
        Config::set('services.autorola.password', '');

        try {
            $this->app->make(AutorolaClient::class)->login();
            self::fail('The login should not have started.');
        } catch (AutorolaException $exception) {
            self::assertSame('The Autorola username or password is not configured.', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_every_login_sends_the_same_device_fingerprint(): void
    {
        $this->fakeSuccessfulLogin();
        $client = $this->app->make(AutorolaClient::class);

        $client->login();
        $client->login();

        $deviceToken = Storage::disk('local')->get('autorola/device-token');
        self::assertIsString($deviceToken);
        $fingerprints = Http::recorded(fn (Request $request): bool => $request->url() === self::LOGIN_URL)
            ->map(fn (array $exchange): mixed => $exchange[0]['fingerprint'])
            ->unique()
            ->values()
            ->all();
        self::assertSame([\hash('sha256', $deviceToken)], $fingerprints);
    }

    public function test_only_the_method_path_and_status_are_logged(): void
    {
        $this->fakeSuccessfulLogin();
        $logger = Mockery::mock(LoggerInterface::class);
        $logger->expects('info')->with('GET rest/users/jwt answered HTTP 200.');
        $logger->expects('info')->with('POST rest/users/login answered HTTP 200.');
        $logger->expects('info')->with('Logged in as user 4242.');
        Log::shouldReceive('channel')->times(3)->with('autorola')->andReturn($logger);

        $this->app->make(AutorolaClient::class)->login();
    }

    private function fakeSuccessfulLogin(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($this->fixture('anonymous-jwt.json')),
            self::LOGIN_URL => Http::response($this->fixture('login-success.json')),
        ]);
    }

    /**
     * @return array<mixed>
     */
    private function fixture(string $name): array
    {
        $contents = \file_get_contents(\dirname(__DIR__) . '/Fixtures/Autorola/' . $name);
        self::assertIsString($contents);

        $decoded = \json_decode($contents, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }
}
