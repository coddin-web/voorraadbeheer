<?php

declare(strict_types=1);

namespace App\Services\Loggers;

/**
 * Each domain logs to its own channel, so its messages can be read without the noise of the
 * rest of the application.
 */
interface LogInterface
{
    public static function warning(string $message): void;

    public static function error(string $message): void;
}
