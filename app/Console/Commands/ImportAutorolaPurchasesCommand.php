<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Autorola\AutorolaClient;
use App\Services\Autorola\Exceptions\AutorolaException;
use App\Services\Lots\SavePurchasedLot;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

final class ImportAutorolaPurchasesCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'autorola:import-purchases
        {--from= : First trade date to import, as YYYY-MM-DD}
        {--to= : Last trade date to import, as YYYY-MM-DD}
        {--limit= : Import at most this many purchases}';

    /**
     * @var string
     */
    protected $description = 'Import the vehicles Cars24 bought on Autorola as lots';

    /**
     * The period is always explicit, so a run never reads the whole history by accident. Lots
     * stored before a failure stay stored; running the same period again continues safely.
     */
    public function handle(AutorolaClient $client, SavePurchasedLot $savePurchasedLot): int
    {
        $from = $this->dateOption('from');
        $to = $this->dateOption('to');
        $limit = $this->limitOption();

        if ($from === null || $to === null) {
            $this->error(__('The --from and --to options are required and must be dates in the format YYYY-MM-DD.'));

            return self::FAILURE;
        }

        if ($from->isAfter($to)) {
            $this->error(__('The --from date must be on or before the --to date.'));

            return self::FAILURE;
        }

        if ($limit === false) {
            $this->error(__('The --limit option must be a positive whole number.'));

            return self::FAILURE;
        }

        $savedCount = 0;

        try {
            $purchases = $client->purchases($client->login(), $from, $to);

            foreach ($limit === null ? $purchases : $purchases->take($limit) as $purchase) {
                $lot = $savePurchasedLot->handle($purchase);
                $savedCount++;

                $this->line(__('Saved lot :id: :title', ['id' => (string) $lot->id, 'title' => $lot->title]));

                if ($lot->original_currency !== null && $lot->purchase_price_cents === null) {
                    $this->warn(__('No exchange rate found for :currency, so the price in euros is empty for now.', ['currency' => $lot->original_currency]));
                }
            }
        } catch (AutorolaException $exception) {
            $this->error(__(
                'Importing purchases from Autorola failed after :count lots: :reason',
                [
                    'count' => (string) $savedCount,
                    'reason' => $exception->getMessage(),
                ],
            ));

            return self::FAILURE;
        }

        $this->info(__(':count lots saved.', ['count' => (string) $savedCount]));

        return self::SUCCESS;
    }

    private function dateOption(string $name): ?CarbonImmutable
    {
        $value = $this->option($name);

        if (!\is_string($value) || \preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }

        return $date instanceof CarbonImmutable && $date->format('Y-m-d') === $value ? $date : null;
    }

    /**
     * @return int|false|null null without a limit, false for an invalid one
     */
    private function limitOption(): int|false|null
    {
        $value = $this->option('limit');

        if ($value === null) {
            return null;
        }

        if (!\ctype_digit($value) || (int) $value < 1) {
            return false;
        }

        return (int) $value;
    }
}
