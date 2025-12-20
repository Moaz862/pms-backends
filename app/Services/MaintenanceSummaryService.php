<?php

namespace App\Services;

use App\Models\MaintenanceRequest;
use App\Models\MaintenanceStat;
use App\Models\Property;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class MaintenanceSummaryService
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
        
        // Get maintenance requests by status
        $maintenanceRequestsQuery = MaintenanceRequest::query();

        // Filter by property if specified
        if ($propertyId > 0) {
            $maintenanceRequestsQuery->where('property_id', $propertyId);
        }

        $maintenanceRequests = $maintenanceRequestsQuery->get();
        
        // Calculate counts and costs by status
        $pendingRequests = $maintenanceRequests->where('status', 'pending');
        $inProgressRequests = $maintenanceRequests->where('status', 'in_progress');
        $completedRequests = $maintenanceRequests->where('status', 'completed');

        $pendingCount = $pendingRequests->count();
        $inProgressCount = $inProgressRequests->count();
        $completedCount = $completedRequests->count();

        $pendingCost = $pendingRequests->sum('estimated_cost');
        $inProgressCost = $inProgressRequests->sum('estimated_cost');
        $completedCost = $completedRequests->sum('actual_cost');

        // Get next maintenance (earliest pending or in_progress)
        $upcomingRequests = $maintenanceRequests
            ->whereIn('status', ['pending', 'in_progress'])
            ->whereNotNull('scheduled_date')
            ->where('scheduled_date', '>=', $referenceDate->toDateString())
            ->sortBy('scheduled_date');
        
        $nextMaintenance = $upcomingRequests->first();
        
        $nextMaintenanceDate = $nextMaintenance?->scheduled_date;
        $nextMaintenanceCost = $nextMaintenance?->estimated_cost;

        MaintenanceStat::updateOrCreate(
            ['property_id' => $propertyId > 0 ? $propertyId : null],
            [
                'pending_maintenance_count' => $pendingCount,
                'in_progress_maintenance_count' => $inProgressCount,
                'completed_maintenance_count' => $completedCount,
                'pending_maintenance_cost' => $pendingCost,
                'in_progress_maintenance_cost' => $inProgressCost,
                'completed_maintenance_cost' => $completedCost,
                'next_maintenance_date' => $nextMaintenanceDate,
                'next_maintenance_cost' => $nextMaintenanceCost,
                'updated_at' => now(),
            ]
        );
    }

    public function recalculateGlobal(?Carbon $referenceDate = null): void
    {
        $this->recalculateForProperty(0, $referenceDate);
    }
}
