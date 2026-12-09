<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\FlagStaleVehiclesJob;
use Illuminate\Console\Command;

final class FlagStaleVehiclesCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'vehicles:flag-stale';

    /**
     * @var string
     */
    protected $description = 'Flag vehicles that have been in stock for too long';

    public function handle(): int
    {
        FlagStaleVehiclesJob::dispatch();

        $this->info('The job that flags stale vehicles has been queued.');

        return self::SUCCESS;
    }
}
