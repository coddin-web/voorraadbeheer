<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Data\AutorolaSessionData;
use App\Services\Autorola\AutorolaClient;
use App\Services\Autorola\AutorolaSessionStore;
use App\Services\Autorola\Exceptions\AutorolaException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(AutorolaSessionStore::class)]
#[CoversClass(AutorolaClient::class)]
#[CoversClass(AutorolaException::class)]
final class AutorolaSessionStoreTest extends TestCase
{
    private const string TOKEN_URL = 'https://autorola-api.test/rest/users/jwt';

    private const string LOGIN_URL = 'https://autorola-api.test/rest/users/login';

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        Storage::fake('local');
        Config::set('logging.channels.autorola', Config::array('logging.channels.null'));
    }

    public function test_jobs_in_one_run_share_one_login(): void
    {
        $this->fakeLogin();
        $client = $this->app->make(AutorolaClient::class);

        $first = $client->session();
        $second = $this->app->make(AutorolaClient::class)->session();

        self::assertSame($first->token, $second->token);
        Http::assertSentCount(2);
    }

    public function test_a_session_that_is_about_to_expire_is_replaced(): void
    {
        $this->fakeLogin();
        $this->app->make(AutorolaSessionStore::class)->put(new AutorolaSessionData(
            userId: 4242,
            token: 'almost-expired-token',
            expiresAt: CarbonImmutable::now()->addMinutes(3),
        ));

        $session = $this->app->make(AutorolaClient::class)->session();

        self::assertNotSame('almost-expired-token', $session->token);
        Http::assertSentCount(2);
    }

    public function test_the_stored_token_is_encrypted(): void
    {
        $this->app->make(AutorolaSessionStore::class)->put(new AutorolaSessionData(
            userId: 4242,
            token: 'secret-session-token',
            expiresAt: CarbonImmutable::now()->addHour(),
        ));

        $stored = Cache::get('autorola:session');

        self::assertIsString($stored);
        self::assertStringNotContainsString('secret-session-token', $stored);
        self::assertSame('secret-session-token', $this->app->make(AutorolaSessionStore::class)->get()?->token);
    }

    public function test_an_unreadable_stored_session_is_forgotten(): void
    {
        Cache::put('autorola:session', 'not-encrypted');

        self::assertNull($this->app->make(AutorolaSessionStore::class)->get());
        self::assertNull(Cache::get('autorola:session'));
    }

    public function test_after_a_rejected_login_no_job_tries_to_log_in_again(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($this->fixture('anonymous-jwt.json')),
            self::LOGIN_URL => Http::response(status: 401),
        ]);

        try {
            $this->app->make(AutorolaClient::class)->session();
            self::fail('The login should have been rejected.');
        } catch (AutorolaException $exception) {
            self::assertTrue($exception->isLoginRejected());
        }

        try {
            $this->app->make(AutorolaClient::class)->session();
            self::fail('The second login should have been refused.');
        } catch (AutorolaException $exception) {
            self::assertTrue($exception->isLoginRejected());
            self::assertSame(
                'Logging in to Autorola is paused because the credentials were rejected. Fix them and run "php artisan cache:forget autorola:login-rejected".',
                $exception->getMessage(),
            );
        }

        Http::assertSentCount(2);
    }

    private function fakeLogin(): void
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
