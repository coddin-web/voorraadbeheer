<?php

declare(strict_types=1);

namespace App\Services\Autorola;

use App\Services\Autorola\Exceptions\AutorolaException;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Sleep;

/**
 * Autorola allows at most one request per two seconds and no requests at the same time. Imports
 * run in queue workers next to commands, so both rules are kept across processes: a cache lock
 * lets one request through at a time, and the moment the previous request finished is kept in
 * the cache, so the next one waits for the rest of the interval.
 */
final class AutorolaRequestThrottle
{
    private const string LOCK_KEY = 'autorola:request';

    private const string LAST_REQUEST_KEY = 'autorola:last-request-finished-at';

    private const int LOCK_SECONDS = 60;

    private const int WAIT_FOR_LOCK_SECONDS = 30;

    public function __construct(
        private readonly Repository $cache,
    ) {
    }

    /**
     * @template TResult
     *
     * @param \Closure(): TResult $request
     * @return TResult
     *
     * @throws AutorolaException
     */
    public function throttle(\Closure $request): mixed
    {
        $store = $this->cache->getStore();

        if (!$store instanceof LockProvider) {
            throw new \LogicException('The Autorola throttle needs a cache store that supports locks.');
        }

        try {
            return $store->lock(self::LOCK_KEY, self::LOCK_SECONDS)->block(
                self::WAIT_FOR_LOCK_SECONDS,
                function () use ($request): mixed {
                    $this->waitForTheInterval();

                    try {
                        return $request();
                    } finally {
                        $this->cache->put(self::LAST_REQUEST_KEY, CarbonImmutable::now()->getTimestampMs(), CarbonImmutable::now()->addHour());
                    }
                },
            );
        } catch (LockTimeoutException) {
            throw AutorolaException::busy();
        }
    }

    private function waitForTheInterval(): void
    {
        $lastRequestFinishedAt = $this->cache->get(self::LAST_REQUEST_KEY);

        if (!\is_int($lastRequestFinishedAt)) {
            return;
        }

        $elapsedMilliseconds = (CarbonImmutable::now()->getTimestampMs() - $lastRequestFinishedAt);
        $remainingMilliseconds = (Config::integer('services.autorola.min_request_interval_ms') - $elapsedMilliseconds);

        if ($remainingMilliseconds > 0) {
            Sleep::for($remainingMilliseconds)->milliseconds();
        }
    }
}
