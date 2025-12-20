<?php

namespace App\Jobs;

use App\Services\ContractSummaryService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RecalculateContractSummaries implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public ?int $propertyId;
    public ?Carbon $referenceDate;

    public function __construct(?int $propertyId = null, ?Carbon $referenceDate = null)
    {
        $this->propertyId = $propertyId;
        $this->referenceDate = $referenceDate;
    }

    public function handle(ContractSummaryService $contractSummaryService): void
    {
        if ($this->propertyId !== null) {
            $contractSummaryService->recalculateForProperty($this->propertyId, $this->referenceDate);
        } else {
            $contractSummaryService->recalculateAll($this->referenceDate);
        }
    }
}
