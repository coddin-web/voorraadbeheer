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
        return new self(\sprintf('Autorola rejected the username or password (HTTP status %d).', $status), $status);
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
}
