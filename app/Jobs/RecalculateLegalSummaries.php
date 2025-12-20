<?php

namespace App\Jobs;

use App\Services\LegalSummaryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

class RecalculateLegalSummaries implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public ?Carbon $referenceDate;
    public ?int $propertyId;

    public function __construct(?int $propertyId = null, ?Carbon $referenceDate = null)
    {
        $this->propertyId = $propertyId;
        $this->referenceDate = $referenceDate;
    }

    public function handle(LegalSummaryService $legalSummaryService): void
    {
        if ($this->propertyId !== null) {
            $legalSummaryService->recalculateForProperty($this->propertyId, $this->referenceDate);
        } else {
            $legalSummaryService->recalculateAll($this->referenceDate);
        }
    }
}
