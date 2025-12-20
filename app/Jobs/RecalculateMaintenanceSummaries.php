<?php

namespace App\Jobs;

use App\Services\MaintenanceSummaryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

class RecalculateMaintenanceSummaries implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public ?Carbon $referenceDate;
    public ?int $propertyId;

    public function __construct(?int $propertyId = null, ?Carbon $referenceDate = null)
    {
        $this->propertyId = $propertyId;
        $this->referenceDate = $referenceDate;
    }

    public function handle(MaintenanceSummaryService $maintenanceSummaryService): void
    {
        if ($this->propertyId !== null) {
            $maintenanceSummaryService->recalculateForProperty($this->propertyId, $this->referenceDate);
        } else {
            $maintenanceSummaryService->recalculateAll($this->referenceDate);
        }
    }
}
