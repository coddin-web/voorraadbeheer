<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\SyncAutorolaPurchasesJob;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;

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
    protected $description = 'Queue the import of the vehicles Cars24 bought on Autorola as lots';

    /**
     * The period is always explicit, so a run never reads the whole history by accident. The
     * import itself runs in the queue; importing the same period again only updates the lots.
     */
    public function handle(): int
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

        SyncAutorolaPurchasesJob::dispatch($from->format('Y-m-d'), $to->format('Y-m-d'), $limit);

        $this->info(__(
            'The import of the Autorola purchases traded from :from to :to has been queued. Each purchase is imported :min to :max minutes after the previous one.',
            [
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
                'min' => (string) Config::integer('services.autorola.import_delay_minutes'),
                'max' => (string) Config::integer('services.autorola.import_delay_max_minutes'),
            ],
        ));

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
