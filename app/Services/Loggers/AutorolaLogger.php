<?php

declare(strict_types=1);

namespace App\Services\Loggers;

use App\Data\FailureData;
use App\Services\Notifications\FailureNotifier;
use Illuminate\Support\Facades\Log;

final class AutorolaLogger implements LogInterface
{
    private const string CHANNEL = 'autorola';

    private const string SOURCE = 'Autorola';

    public static function info(string $message): void
    {
        Log::channel(self::CHANNEL)->info($message);
    }

    public static function warning(string $message): void
    {
        Log::channel(self::CHANNEL)->warning($message);
    }

    /**
     * An error means the import needs attention, so it also sends a failure notification. The
     * logger is static, so the notifier comes from the container.
     */
    public static function error(string $message, ?\Throwable $exception = null): void
    {
        Log::channel(self::CHANNEL)->error($message, $exception === null ? [] : ['exception' => $exception]);

        app(FailureNotifier::class)->notify(FailureData::fromThrowable(self::SOURCE, $message, $exception));
    }
}
