<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\ContractStat;
use Carbon\Carbon;

class ContractSummaryService
{
    public function recalculateAll(?Carbon $referenceDate = null): void
    {
        $referenceDate = $referenceDate ?? now();
        $this->recalculateForProperty(null, $referenceDate);

        $propertyIds = Contract::query()
            ->whereNotNull('property_id')
            ->distinct()
            ->pluck('property_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        foreach ($propertyIds as $propertyId) {
            $this->recalculateForProperty($propertyId, $referenceDate);
        }
    }

    public function recalculateForProperty(?int $propertyId, ?Carbon $referenceDate = null): void
    {
        $referenceDate = $referenceDate ?? now();
        $startOfMonth = $referenceDate->copy()->startOfMonth();
        $endOfMonth = $referenceDate->copy()->endOfMonth();
        $expiringSoonThreshold = $referenceDate->copy()->addDays(30);

        $baseQuery = Contract::query();

        if ($propertyId !== null) {
            $baseQuery->where('property_id', $propertyId);
        }

        $activeContracts = (clone $baseQuery)->whereNull('terminated_at')
            ->where('start_date', '<=', $referenceDate)
            ->where('end_date', '>=', $referenceDate)
            ->count();

        $expiredContracts = (clone $baseQuery)->whereNull('terminated_at')
            ->where('end_date', '<', $referenceDate)
            ->count();

        $expiringSoonContracts = (clone $baseQuery)->whereNull('terminated_at')
            ->whereBetween('end_date', [$referenceDate, $expiringSoonThreshold])
            ->count();

        $createdThisMonthContracts = (clone $baseQuery)
            ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
            ->count();

        ContractStat::updateOrCreate(
            ['property_id' => $propertyId],
            [
                'active_contracts' => $activeContracts,
                'expired_contracts' => $expiredContracts,
                'expiring_soon_contracts' => $expiringSoonContracts,
                'created_this_month_contracts' => $createdThisMonthContracts,
                'generated_at' => now(),
            ]
        );
    }
}
