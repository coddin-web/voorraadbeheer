<?php

declare(strict_types=1);

namespace App\Services\FreeCurrency\Exceptions;

use Illuminate\Http\Client\ConnectionException;

/**
 * Messages never contain the API key or response bodies, because they end up in logs.
 */
final class FreeCurrencyException extends \RuntimeException
{
    public static function missingApiKey(): self
    {
        return new self('The freecurrencyapi.com API key is not configured.');
    }

    public static function unsupportedCurrency(string $currency): self
    {
        return new self(\sprintf('"%s" is not a currency code.', $currency));
    }

    public static function rateNotYetAvailable(string $currency, string $date): self
    {
        return new self(\sprintf('The %s rate for %s is not published yet; daily rates are available from the next day.', $currency, $date));
    }

    public static function couldNotConnect(ConnectionException $exception): self
    {
        return new self('Could not connect to freecurrencyapi.com.', previous: $exception);
    }

    public static function fromStatus(int $status): self
    {
        return new self(\sprintf('freecurrencyapi.com responded with HTTP status %d.', $status), $status);
    }

    public static function malformedResponse(): self
    {
        return new self('freecurrencyapi.com returned a response that could not be read.');
    }
}
