<?php

namespace App\Jobs;

use App\Services\ChequeSummaryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

class RecalculateChequeSummaries implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public ?Carbon $referenceDate;
    public ?int $propertyId;

    public function __construct(?int $propertyId = null, ?Carbon $referenceDate = null)
    {
        $this->propertyId = $propertyId;
        $this->referenceDate = $referenceDate;
    }

    public function handle(ChequeSummaryService $chequeSummaryService): void
    {
        if ($this->propertyId !== null) {
            $chequeSummaryService->recalculateForProperty($this->propertyId, $this->referenceDate);
        } else {
            $chequeSummaryService->recalculateAll($this->referenceDate);
        }
    }
}
