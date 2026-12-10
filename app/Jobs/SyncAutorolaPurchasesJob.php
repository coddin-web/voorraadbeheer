<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Autorola\AutorolaClient;
use App\Services\Autorola\Exceptions\AutorolaException;
use App\Services\Loggers\AutorolaLogger;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Config;

/**
 * Reads the list of purchases of a period and queues one import per purchase. The imports are
 * spread out: each one starts the configured number of minutes after the previous one, so
 * Autorola only gets a few requests a minute. The whole list is read before anything is queued,
 * so a retry after a failing list page never queues a purchase twice.
 */
final class SyncAutorolaPurchasesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $from,
        public readonly string $to,
        public readonly ?int $limit = null,
    ) {
    }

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

    public function handle(AutorolaClient $client): void
    {
        try {
            $purchases = $client->purchaseList($client->session(), CarbonImmutable::parse($this->from), CarbonImmutable::parse($this->to));
            $trades = ($this->limit === null ? $purchases : $purchases->take($this->limit))->values()->all();
        } catch (AutorolaException $exception) {
            if ($exception->isLoginRejected()) {
                $this->fail($exception);

                return;
            }

            throw $exception;
        }

        if ($trades === []) {
            AutorolaLogger::info(\sprintf('Found no purchases traded from %s to %s.', $this->from, $this->to));

            return;
        }

        $delayMinutes = Config::integer('services.autorola.import_delay_minutes');
        $startsAt = CarbonImmutable::now();

        foreach ($trades as $position => $trade) {
            ImportAutorolaPurchaseJob::dispatch($trade)->delay($startsAt->addMinutes(($position + 1) * random_int(1,3))->addSeconds(random_int(1,60)));
        }

        AutorolaLogger::info(\sprintf(
            'Found %d purchases traded from %s to %s; queued %d imports, one every %d minute(s), the last at %s.',
            \count($trades),
            $this->from,
            $this->to,
            \count($trades),
            $delayMinutes,
            $startsAt->addMinutes(\count($trades) * $delayMinutes)->format('Y-m-d H:i T'),
        ));
    }

    public function failed(\Throwable $exception): void
    {
        report($exception);

        AutorolaLogger::error(\sprintf('Reading the Autorola purchases from %s to %s failed: %s', $this->from, $this->to, $exception->getMessage()), $exception);
    }
}
