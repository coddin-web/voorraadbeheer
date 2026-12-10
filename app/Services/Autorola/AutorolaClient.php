<?php

declare(strict_types=1);

namespace App\Services\Autorola;

use App\Data\AutorolaSessionData;
use App\Services\Autorola\Exceptions\AutorolaException;
use App\Services\Loggers\AutorolaLogger;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

/**
 * Logs in to Autorola the way the Autorola web app does: it fetches an anonymous token first and
 * then posts the credentials with it. Every request goes through the write guard and the
 * throttle, so the integration only reads and never sends more than one request per interval.
 */
final class AutorolaClient
{
    private const string ANONYMOUS_TOKEN_PATH = 'rest/users/jwt';

    private const string LOGIN_PATH = 'rest/users/login';

    private const string APP_HOST_HEADER = 'X-Autorola-App-Host';

    public function __construct(
        private readonly AutorolaWriteGuard $writeGuard,
        private readonly AutorolaRequestThrottle $throttle,
        private readonly AutorolaDeviceFingerprint $deviceFingerprint,
    ) {
    }

    /**
     * A rejected login is not retried, because repeated failed logins can lock the account.
     *
     * @throws AutorolaException
     */
    public function login(): AutorolaSessionData
    {
        $username = Config::string('services.autorola.username');
        $password = Config::string('services.autorola.password');

        if ($username === '' || $password === '') {
            throw AutorolaException::missingCredentials();
        }

        $anonymousToken = $this->anonymousToken();
        $response = $this->send(
            'POST',
            self::LOGIN_PATH,
            $anonymousToken,
            [
                'json' => [
                    'username' => $username,
                    'password' => $password,
                    'fingerprint' => $this->deviceFingerprint->fingerprint(),
                ],
            ],
        );

        if (\in_array($response->status(), [401, 403], true)) {
            throw AutorolaException::invalidCredentials($response->status());
        }

        if ($response->status() !== 200) {
            throw AutorolaException::fromStatus($response->status(), $this->errorCode($response));
        }

        $body = $response->json();

        if (!\is_array($body)) {
            throw AutorolaException::malformedResponse();
        }

        $session = AutorolaSessionData::fromResponse($body);
        AutorolaLogger::info(\sprintf('Logged in as user %d.', $session->userId));

        return $session;
    }

    /**
     * @throws AutorolaException
     */
    private function anonymousToken(): string
    {
        $response = $this->send('GET', self::ANONYMOUS_TOKEN_PATH);

        if ($response->status() !== 200) {
            throw AutorolaException::fromStatus($response->status(), $this->errorCode($response));
        }

        $token = $response->json('jwt');

        if (!\is_string($token) || $token === '') {
            throw AutorolaException::malformedResponse();
        }

        return $token;
    }

    /**
     * Only the method, path and status are logged; bodies hold credentials and tokens.
     *
     * @param array<string, mixed> $options
     *
     * @throws AutorolaException
     */
    private function send(string $method, string $path, ?string $bearerToken = null, array $options = []): Response
    {
        $this->writeGuard->assertAllowed($method, $path);
        $this->throttle->wait();

        $request = Http::baseUrl(Config::string('services.autorola.api_url'))
            ->timeout(Config::integer('services.autorola.timeout'))
            ->acceptJson()
            ->withUserAgent(Config::string('services.autorola.user_agent'))
            ->withHeaders([self::APP_HOST_HEADER => Config::string('services.autorola.app_host')]);

        if ($bearerToken !== null) {
            $request->withToken($bearerToken);
        }

        try {
            $response = $request->send($method, $path, $options);
        } catch (ConnectionException $exception) {
            AutorolaLogger::error(\sprintf('%s %s could not connect.', $method, $path));

            throw AutorolaException::couldNotConnect($exception);
        }

        AutorolaLogger::info(\sprintf('%s %s answered HTTP %d.', $method, $path, $response->status()));

        return $response;
    }

    /**
     * Autorola explains a failure with an error code in the body. Only a plain code is passed on,
     * so nothing else from the body reaches a log or the console.
     */
    private function errorCode(Response $response): ?string
    {
        $errorCode = $response->json('errorCode');

        if (\is_string($errorCode) && \preg_match('/^[A-Za-z0-9_.\-]{1,64}$/', $errorCode) === 1) {
            return $errorCode;
        }

        return null;
    }
}
