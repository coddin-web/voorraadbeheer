<?php

declare(strict_types=1);

namespace App\Services\Loggers;

use Illuminate\Support\Facades\Log;

final class AutorolaLogger implements LogInterface
{
    private const string CHANNEL = 'autorola';

    public static function info(string $message): void
    {
        Log::channel(self::CHANNEL)->info($message);
    }

    public static function warning(string $message): void
    {
        Log::channel(self::CHANNEL)->warning($message);
    }

    public static function error(string $message): void
    {
        Log::channel(self::CHANNEL)->error($message);
    }
}
