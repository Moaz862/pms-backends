<?php

namespace App\Jobs;

use App\Services\FinanceSummaryService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RecalculateFinanceSummaries implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public ?Carbon $referenceDate;
    public ?int $propertyId;

    public function __construct(?int $propertyId = null, ?Carbon $referenceDate = null)
    {
        $this->propertyId = $propertyId;
        $this->referenceDate = $referenceDate;
    }

    public function handle(FinanceSummaryService $financeSummaryService): void
    {
        if ($this->propertyId !== null) {
            $financeSummaryService->recalculateForProperty($this->propertyId, $this->referenceDate);
        } else {
            $financeSummaryService->recalculateAll($this->referenceDate);
        }
    }
}
