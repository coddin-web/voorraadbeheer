<?php

declare(strict_types=1);

namespace App\Services\FuelPrices\Exceptions;

use Illuminate\Http\Client\ConnectionException;

final class FuelWatchException extends \RuntimeException
{
    public static function couldNotConnect(ConnectionException $exception): self
    {
        return new self('Could not connect to FuelWatch.', previous: $exception);
    }

    public static function fromStatus(int $status): self
    {
        return new self(\sprintf('FuelWatch responded with HTTP status %d.', $status), $status);
    }

    public static function malformedResponse(?\Throwable $previous = null): self
    {
        return new self('FuelWatch returned a response that could not be read.', previous: $previous);
    }
}
