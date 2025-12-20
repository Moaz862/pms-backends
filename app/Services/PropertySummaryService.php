<?php

namespace App\Services;

use App\Models\Property;
use App\Models\PropertyStat;
use App\Models\Unit;
use Illuminate\Support\Carbon;

class PropertySummaryService
{
    public function recalculateAll(?Carbon $referenceDate = null): void
    {
        $properties = Property::all();
        
        foreach ($properties as $property) {
            $this->recalculateForProperty($property->id, $referenceDate);
        }

        $this->recalculateGlobal($referenceDate);
    }

    public function recalculateForProperty(?int $propertyId, ?Carbon $referenceDate = null): void
    {
        if (empty($propertyId)) {
            $this->recalculateGlobal($referenceDate);
            return;
        }

        $property = Property::findOrFail($propertyId);
        
        $totalUnits = Unit::where('property_id', $propertyId)->count();
        $occupiedUnits = Unit::where('property_id', $propertyId)
            ->where(function($q) {
                $q->where('status', 'occupied')
                  ->orWhere('status', 'Occupied')
                  ->orWhere('status', 'OCCUPIED');
            })
            ->count();
        $vacantUnits = $totalUnits - $occupiedUnits;
        
        $occupancyRate = $totalUnits > 0 
            ? round(($occupiedUnits / $totalUnits) * 100, 2)
            : 0;

        PropertyStat::updateOrCreate(
            ['property_id' => $propertyId],
            [
                'total_properties' => 1,
                'total_units' => $totalUnits,
                'occupied_units' => $occupiedUnits,
                'vacant_units' => $vacantUnits,
                'occupancy_rate' => $occupancyRate,
                'updated_at' => now(),
            ]
        );
    }

    public function recalculateGlobal(?Carbon $referenceDate = null): void
    {
        $totalProperties = Property::count();
        $totalUnits = Unit::count();
        $occupiedUnits = Unit::where(function($q) {
                $q->where('status', 'occupied')
                  ->orWhere('status', 'Occupied')
                  ->orWhere('status', 'OCCUPIED');
            })->count();
        $vacantUnits = $totalUnits - $occupiedUnits;
        
        $occupancyRate = $totalUnits > 0 
            ? round(($occupiedUnits / $totalUnits) * 100, 2)
            : 0;

        PropertyStat::updateOrCreate(
            ['property_id' => null],
            [
                'total_properties' => $totalProperties,
                'total_units' => $totalUnits,
                'occupied_units' => $occupiedUnits,
                'vacant_units' => $vacantUnits,
                'occupancy_rate' => $occupancyRate,
                'updated_at' => now(),
            ]
        );
    }
}
