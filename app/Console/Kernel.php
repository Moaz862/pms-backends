<?php

namespace App\Console;

use App\Jobs\RecalculateChequeSummaries;
use App\Jobs\RecalculateContractSummaries;
use App\Jobs\RecalculateFinanceSummaries;
use App\Jobs\RecalculateLegalSummaries;
use App\Jobs\RecalculateMaintenanceSummaries;
use App\Jobs\RecalculatePropertySummaries;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->job(new RecalculateFinanceSummaries())
            ->everyFifteenMinutes()
            ->name('finance-summary:recalculate-all');

        $schedule->job(new RecalculateContractSummaries())
            ->everyTenMinutes()
            ->name('contract-summary:recalculate-all');

        $schedule->job(new RecalculatePropertySummaries())
            ->everyTenMinutes()
            ->name('property-summary:recalculate-all');

        $schedule->job(new RecalculateChequeSummaries())
            ->everyTenMinutes()
            ->name('cheque-summary:recalculate-all');

        $schedule->job(new RecalculateMaintenanceSummaries())
            ->everyTenMinutes()
            ->name('maintenance-summary:recalculate-all');

        $schedule->job(new RecalculateLegalSummaries())
            ->everyTenMinutes()
            ->name('legal-summary:recalculate-all');
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
