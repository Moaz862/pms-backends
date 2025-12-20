<?php

namespace App\Jobs;

use App\Services\PropertySummaryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

class RecalculatePropertySummaries implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public ?Carbon $referenceDate;
    public ?int $propertyId;

    public function __construct(?int $propertyId = null, ?Carbon $referenceDate = null)
    {
        $this->propertyId = $propertyId;
        $this->referenceDate = $referenceDate;
    }

    public function handle(PropertySummaryService $propertySummaryService): void
    {
        if ($this->propertyId !== null) {
            $propertySummaryService->recalculateForProperty($this->propertyId, $this->referenceDate);
        } else {
            $propertySummaryService->recalculateAll($this->referenceDate);
        }
    }
}
