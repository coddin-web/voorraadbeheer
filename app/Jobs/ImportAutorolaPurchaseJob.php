<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Lot;
use App\Services\Autorola\AutorolaClient;
use App\Services\Autorola\Exceptions\AutorolaException;
use App\Services\Loggers\AutorolaLogger;
use App\Services\Lots\SavePurchasedLot;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Reads one Autorola purchase and stores it as a lot. Autorola's data can be wrong for a while
 * and corrected later, so every run overwrites the lot with what Autorola shows now and logs
 * exactly which fields changed.
 */
final class ImportAutorolaPurchaseJob implements ShouldQueue
{
    use Queueable;

    /**
     * Fields every import sets, so they say nothing about a change on Autorola's side.
     */
    private const array UNREPORTED_FIELDS = [
        'synced_at',
        'updated_at',
        'created_at',
    ];

    public int $tries = 3;

    /**
     * @param array<string, mixed> $trade a row from AutorolaClient::purchaseList(), without tokens
     */
    public function __construct(
        public readonly array $trade,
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

    public function handle(AutorolaClient $client, SavePurchasedLot $savePurchasedLot): void
    {
        try {
            $purchase = $client->purchase($client->session(), $this->trade);
        } catch (AutorolaException $exception) {
            if ($exception->isLoginRejected()) {
                $this->fail($exception);

                return;
            }

            throw $exception;
        }

        AutorolaLogger::info(\sprintf('Autorola %s: %s', $purchase->externalId, $this->describeResult($savePurchasedLot->handle($purchase))));
    }

    public function failed(\Throwable $exception): void
    {
        report($exception);

        AutorolaLogger::error(\sprintf('Importing Autorola purchase %s failed: %s', $this->enrollId(), $exception->getMessage()), $exception);
    }

    private function describeResult(Lot $lot): string
    {
        if ($lot->wasRecentlyCreated) {
            return \sprintf('created lot %d.', $lot->id);
        }

        $previous = $lot->getPrevious();
        $changes = [];

        foreach ($lot->getChanges() as $field => $value) {
            if (\in_array($field, self::UNREPORTED_FIELDS, true)) {
                continue;
            }

            $changes[] = \sprintf(
                '%s %s → %s',
                $field,
                $this->describeValue(\array_key_exists($field, $previous) ? $previous[$field] : null),
                $this->describeValue($value),
            );
        }

        if ($changes === []) {
            return \sprintf('lot %d unchanged.', $lot->id);
        }

        return \sprintf('updated lot %d: %s.', $lot->id, \implode(', ', $changes));
    }

    private function describeValue(mixed $value): string
    {
        if ($value === null) {
            return 'empty';
        }

        return \is_scalar($value) ? (string) $value : \get_debug_type($value);
    }

    private function enrollId(): string
    {
        $enrollId = \array_key_exists('enrollId', $this->trade) ? $this->trade['enrollId'] : null;

        return \is_int($enrollId) ? (string) $enrollId : 'unknown';
    }
}
