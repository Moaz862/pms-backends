<?php

namespace App\Services;

use App\Models\LegalCase;
use App\Models\LegalStat;
use App\Models\Property;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class LegalSummaryService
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
        
        // Get legal cases by status
        $legalCasesQuery = LegalCase::query();

        // Filter by property if specified
        if ($propertyId > 0) {
            $legalCasesQuery->where('property_id', $propertyId);
        }

        $legalCases = $legalCasesQuery->get();
        
        // Calculate counts and costs by status
        $activeCases = $legalCases->where('status', 'active');
        $pendingCases = $legalCases->where('status', 'pending');
        $resolvedCases = $legalCases->where('status', 'resolved');

        $activeCount = $activeCases->count();
        $pendingCount = $pendingCases->count();
        $resolvedCount = $resolvedCases->count();

        $activeCost = $activeCases->sum('estimated_cost');
        $pendingCost = $pendingCases->sum('estimated_cost');
        $resolvedCost = $resolvedCases->sum('actual_cost');

        // Get next legal hearing (earliest active or pending case with hearing date)
        $upcomingCases = $legalCases
            ->whereIn('status', ['active', 'pending'])
            ->whereNotNull('next_hearing_date')
            ->where('next_hearing_date', '>=', $referenceDate->toDateString())
            ->sortBy('next_hearing_date');
        
        $nextLegalCase = $upcomingCases->first();
        
        $nextLegalHearingDate = $nextLegalCase?->next_hearing_date;
        $nextLegalCaseCost = $nextLegalCase?->estimated_cost;

        LegalStat::updateOrCreate(
            ['property_id' => $propertyId > 0 ? $propertyId : null],
            [
                'active_legal_cases_count' => $activeCount,
                'pending_legal_cases_count' => $pendingCount,
                'resolved_legal_cases_count' => $resolvedCount,
                'active_legal_cases_cost' => $activeCost,
                'pending_legal_cases_cost' => $pendingCost,
                'resolved_legal_cases_cost' => $resolvedCost,
                'next_legal_hearing_date' => $nextLegalHearingDate,
                'next_legal_case_cost' => $nextLegalCaseCost,
                'updated_at' => now(),
            ]
        );
    }

    public function recalculateGlobal(?Carbon $referenceDate = null): void
    {
        $this->recalculateForProperty(0, $referenceDate);
    }
}
