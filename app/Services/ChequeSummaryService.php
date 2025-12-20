<?php

namespace App\Services;

use App\Models\Cheque;
use App\Models\ChequeStat;
use App\Models\Property;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ChequeSummaryService
{
    public function recalculateAll(?Carbon $referenceDate = null): void
    {
        $properties = Property::all();
        
        foreach ($properties as $property) {
            $this->recalculateForProperty($property->id, $referenceDate);
        }

        $this->recalculateGlobal($referenceDate);
    }

    public function recalculateForProperty(int $propertyId, ?Carbon $referenceDate = null): void
    {
        $referenceDate = $referenceDate ?? Carbon::now();
        
        // Get upcoming cheques (future dates from today)
        $upcomingChequesQuery = Cheque::where('due_date', '>=', $referenceDate->toDateString())
            ->where('status', '!=', 'cleared')
            ->where('status', '!=', 'bounced')
            ->where('status', '!=', 'cancelled');

        // Filter by property if specified
        if ($propertyId > 0) {
            $upcomingChequesQuery->whereHas('voucher', function ($query) use ($propertyId) {
                $query->where('property_id', $propertyId);
            });
        }

        $upcomingCheques = $upcomingChequesQuery->get();
        
        $upcomingCount = $upcomingCheques->count();
        $upcomingAmount = $upcomingCheques->sum('amount');

        // Get next cheque (earliest future date)
        $nextCheque = $upcomingCheques->sortBy('due_date')->first();
        
        $nextChequeDate = $nextCheque?->due_date;
        $nextChequeAmount = $nextCheque?->amount;

        ChequeStat::updateOrCreate(
            ['property_id' => $propertyId > 0 ? $propertyId : null],
            [
                'upcoming_cheques_count' => $upcomingCount,
                'upcoming_cheques_amount' => $upcomingAmount,
                'next_cheque_date' => $nextChequeDate,
                'next_cheque_amount' => $nextChequeAmount,
                'updated_at' => now(),
            ]
        );
    }

    public function recalculateGlobal(?Carbon $referenceDate = null): void
    {
        $this->recalculateForProperty(0, $referenceDate);
    }
}
