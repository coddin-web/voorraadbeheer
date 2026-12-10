<?php

declare(strict_types=1);

namespace App\Services\Autorola;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Sleep;

/**
 * Autorola allows at most one request per two seconds. The client calls wait() before every
 * request, so requests never come closer together than the configured interval. PHP sends them
 * one at a time, so they never overlap either.
 */
final class AutorolaRequestThrottle
{
    private ?CarbonImmutable $lastRequestAt = null;

    public function wait(): void
    {
        if ($this->lastRequestAt !== null) {
            $elapsedMilliseconds = (int) \abs($this->lastRequestAt->diffInMilliseconds(CarbonImmutable::now()));
            $remainingMilliseconds = (Config::integer('services.autorola.min_request_interval_ms') - $elapsedMilliseconds);

            if ($remainingMilliseconds > 0) {
                Sleep::for($remainingMilliseconds)->milliseconds();
            }
        }

        $this->lastRequestAt = CarbonImmutable::now();
    }
}
