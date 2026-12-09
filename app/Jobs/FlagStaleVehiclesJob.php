<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Vehicle;
use App\Services\Loggers\VehicleLogger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * A vehicle that stays in stock too long ties up money, so it is flagged once it has been
 * listed for longer than the threshold. Flagging is idempotent: a flagged vehicle keeps its date.
 */
final class FlagStaleVehiclesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [
            60,
            300,
        ];
    }

    public function handle(): void
    {
        $now = now();

        $flaggedCount = Vehicle::query()
            ->staleCandidates($now)
            ->update(['stale_since' => $now]);

        VehicleLogger::info(\sprintf('Flagged %d vehicle(s) as stale.', $flaggedCount));
    }

    public function failed(\Throwable $exception): void
    {
        report($exception);

        VehicleLogger::error(\sprintf('Flagging stale vehicles failed: %s', $exception->getMessage()));
    }
}
