<?php

declare(strict_types=1);

namespace App\Services\Autorola\Exceptions;

use Illuminate\Http\Client\ConnectionException;

/**
 * Messages never contain credentials, tokens or response bodies, because they end up in logs and
 * on the console.
 */
final class AutorolaException extends \RuntimeException
{
    private bool $loginRejected = false;

    public static function missingCredentials(): self
    {
        return new self('The Autorola username or password is not configured.');
    }

    public static function couldNotConnect(ConnectionException $exception): self
    {
        return new self('Could not connect to Autorola.', previous: $exception);
    }

    public static function invalidCredentials(int $status): self
    {
        $exception = new self(\sprintf('Autorola rejected the username or password (HTTP status %d).', $status), $status);
        $exception->loginRejected = true;

        return $exception;
    }

    /**
     * After a rejected login every later attempt is refused without a request, because
     * repeated failed logins can lock the account.
     */
    public static function loginPaused(string $cacheKey): self
    {
        $exception = new self(\sprintf(
            'Logging in to Autorola is paused because the credentials were rejected. Fix them and run "php artisan cache:forget %s".',
            $cacheKey,
        ));
        $exception->loginRejected = true;

        return $exception;
    }

    public static function busy(): self
    {
        return new self('Another Autorola request is still running.');
    }

    public static function fromStatus(int $status, ?string $errorCode = null): self
    {
        $message = \sprintf('Autorola responded with HTTP status %d.', $status);

        if ($errorCode !== null) {
            $message .= \sprintf(' Error code: %s.', $errorCode);
        }

        return new self($message, $status);
    }

    public static function malformedResponse(?\Throwable $previous = null): self
    {
        return new self('Autorola returned a response that could not be read.', previous: $previous);
    }

    public static function writeNotAllowed(string $method, string $path): self
    {
        return new self(\sprintf('Refused to send %s %s to Autorola, because the integration may only read.', $method, $path));
    }

    public static function couldNotStoreDeviceToken(): self
    {
        return new self('Could not store the Autorola device token.');
    }

    /**
     * A rejected login is never retried, so a job that hits one fails at once.
     */
    public function isLoginRejected(): bool
    {
        return $this->loginRejected;
    }
}
