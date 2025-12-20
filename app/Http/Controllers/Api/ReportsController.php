<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\Unit;
use App\Models\Contract;
use App\Models\MaintenanceRequest;
use App\Models\MaintenanceVendor;
use App\Models\LegalCase;
use App\Models\Contact;
use App\Models\User;
use App\Models\ContractAuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Dompdf\Dompdf;
use Dompdf\Options;

class ReportsController extends Controller
{
    /**
     * Helper method to apply city-based access control for non-super-admin users
     * 
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param string $modelType - 'property', 'unit', 'contract', 'maintenance', 'legal', 'contact'
     * @param \App\Models\User|null $user
     * @return \Illuminate\Database\Eloquent\Builder
     */
    private function applyCityFilter($query, string $modelType = 'property', $user = null)
    {
        if (!$user) {
            $user = auth()->user();
        }
        
        if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin() && !$user->hasRole('owner')) {
            $accessibleCityIds = $user->getAccessibleCityIds();
            
            if (empty($accessibleCityIds)) {
                // User has no cities assigned, return empty result by forcing impossible condition
                $query->whereRaw('1 = 0');
                return $query;
            }
            
            switch ($modelType) {
                case 'property':
                    $query->whereIn('city_id', $accessibleCityIds);
                    break;
                case 'unit':
                    $query->whereHas('property', function($q) use ($accessibleCityIds) {
                        $q->whereIn('city_id', $accessibleCityIds);
                    });
                    break;
                case 'contract':
                    $query->whereHas('property', function($q) use ($accessibleCityIds) {
                        $q->whereIn('city_id', $accessibleCityIds);
                    });
                    break;
                case 'maintenance':
                    $query->whereHas('property', function($q) use ($accessibleCityIds) {
                        $q->whereIn('city_id', $accessibleCityIds);
                    });
                    break;
                case 'legal':
                    $query->whereIn('city_id', $accessibleCityIds);
                    break;
                case 'contact':
                    $query->whereIn('city_id', $accessibleCityIds);
                    break;
            }
        }
        
        return $query;
    }
    
    /**
     * Helper method to apply owner filtering for Owner users
     * 
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param string $modelType - 'property', 'unit', 'contract', 'maintenance', 'legal', 'contact'
     * @param \App\Models\User|null $user
     * @return \Illuminate\Database\Eloquent\Builder
     */
    private function applyOwnerFilter($query, string $modelType = 'property', $user = null)
    {
        if (!$user) {
            $user = auth()->user();
        }
        
        if ($user && $user instanceof \App\Models\User) {
            // Load userRole if not already loaded
            if (!$user->relationLoaded('userRole')) {
                $user->load('userRole');
            }
            
            // If user is Owner and has contact_id, filter by owner_id
            if ($user->hasRole('owner') && $user->contact_id) {
                switch ($modelType) {
                    case 'property':
                        // Direct property query
                        $query->where('owner_id', $user->contact_id);
                        break;
                    case 'unit':
                        // Units belong to properties
                        $query->whereHas('property', function($q) use ($user) {
                            $q->where('owner_id', $user->contact_id);
                        });
                        break;
                    case 'contract':
                        // Contracts belong to properties
                        $query->whereHas('property', function($q) use ($user) {
                            $q->where('owner_id', $user->contact_id);
                        });
                        break;
                    case 'maintenance':
                        // Maintenance requests belong to properties
                        $query->whereHas('property', function($q) use ($user) {
                            $q->where('owner_id', $user->contact_id);
                        });
                        break;
                    case 'legal':
                        // Legal cases belong to properties
                        $query->whereHas('property', function($q) use ($user) {
                            $q->where('owner_id', $user->contact_id);
                        });
                        break;
                    case 'contact':
                        // Contacts (tenants) are linked via contracts -> properties
                        $query->whereHas('tenantContracts', function($q) use ($user) {
                            $q->whereHas('property', function($p) use ($user) {
                                $p->where('owner_id', $user->contact_id);
                            });
                        });
                        break;
                }
            }
        }
        
        return $query;
    }

    /**
     * ============================================
     * PROPERTY & UNIT REPORTS
     * ============================================
     */

    /**
     * Property Performance Report
     */
    public function propertyPerformance(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $propertyId = $request->get('property_id');
            $cityId = $request->get('city_id');
            $status = $request->get('status');
            $search = $request->get('search');

            $query = Property::with(['owner', 'units', 'contracts']);
            
            // Apply city-based access control
            $this->applyCityFilter($query, 'property');
            
            // Apply owner filtering for Owner users
            $this->applyOwnerFilter($query, 'property');

            // Apply filters
            if ($dateFrom) {
                $query->whereDate('created_at', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('created_at', '<=', $dateTo);
            }
            if ($propertyId) {
                $query->where('id', $propertyId);
            }
            if ($cityId) {
                $query->where('city_id', $cityId);
            }
            if ($status) {
                $query->where('status', $status);
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('reference', 'like', "%{$search}%")
                      ->orWhere('address', 'like', "%{$search}%");
                });
            }

            $properties = $query->get();

            $data = $properties->map(function($property) {
                try {
                    $activeContracts = $property->contracts()->active()->get();
                    $totalRevenue = $activeContracts->sum('rent_amount');
                    $occupiedUnits = $property->units()->whereHas('contracts', function($q) {
                        $q->whereNull('terminated_at')
                          ->where('start_date', '<=', now())
                          ->where('end_date', '>=', now());
                    })->count();
                    $totalUnits = $property->units()->count();
                    $occupancyRate = $totalUnits > 0 ? ($occupiedUnits / $totalUnits) * 100 : 0;
                } catch (\Exception $e) {
                    \Log::error('Error processing property: ' . $property->id, ['error' => $e->getMessage()]);
                    $totalRevenue = 0;
                    $occupiedUnits = 0;
                    $totalUnits = 0;
                    $occupancyRate = 0;
                }

                return [
                    'id' => $property->id,
                    'reference' => $property->reference,
                    'name' => $property->name,
                    'type' => $property->type,
                    'status' => $property->status,
                    'city' => $property->city,
                    'address' => $property->address,
                    'total_units' => $totalUnits,
                    'occupied_units' => $occupiedUnits,
                    'vacant_units' => $totalUnits - $occupiedUnits,
                    'occupancy_rate' => round($occupancyRate, 2),
                    'total_revenue' => $totalRevenue,
                    'market_value' => $property->market_value,
                    'owner_name' => $property->owner?->name ?? 'N/A',
                    'created_at' => $property->created_at->format('Y-m-d'),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_properties' => $properties->count(),
                    'total_units' => $properties->sum(function($p) {
                        try {
                            return $p->units()->count();
                        } catch (\Exception $e) {
                            return 0;
                        }
                    }),
                    'total_occupied' => $properties->sum(function($p) {
                        try {
                            return $p->units()->whereHas('contracts', function($q) {
                                $q->whereNull('terminated_at')
                                  ->where('start_date', '<=', now())
                                  ->where('end_date', '>=', now());
                            })->count();
                        } catch (\Exception $e) {
                            return 0;
                        }
                    }),
                    'total_revenue' => $properties->sum(function($p) {
                        try {
                            return $p->contracts()->active()->sum('rent_amount') ?? 0;
                        } catch (\Exception $e) {
                            return 0;
                        }
                    }),
                ]
            ]);
        } catch (\Exception $e) {
            \Log::error('Property Performance Report Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ], 500);
        }
    }

    /**
     * Unit Availability Report
     */
    public function unitAvailability(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            $propertyId = $request->get('property_id');
            $type = $request->get('type');
            $status = $request->get('status', 'vacant');
            $search = $request->get('search');

            $query = Unit::with(['property'])
                ->where('status', $status)
                ->where('is_active', true);
            
            // Apply owner filtering for Owner users
            $this->applyOwnerFilter($query, 'unit');

            if ($propertyId) {
                $query->where('property_id', $propertyId);
            }
            if ($type) {
                $query->where('type', $type);
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('unit_number', 'like', "%{$search}%")
                      ->orWhereHas('property', function($p) use ($search) {
                          $p->where('name', 'like', "%{$search}%");
                      });
                });
            }

            $units = $query->get();

            $data = $units->map(function($unit) {
                return [
                    'id' => $unit->id,
                    'unit_number' => $unit->unit_number,
                    'property_name' => $unit->property?->name ?? 'N/A',
                    'property_reference' => $unit->property?->reference ?? 'N/A',
                    'type' => $unit->type,
                    'status' => $unit->status,
                    'area' => $unit->area,
                    'bedrooms' => $unit->bedrooms,
                    'bathrooms' => $unit->bathrooms,
                    'floor' => $unit->floor,
                    'is_furnished' => $unit->is_furnished ? 'Yes' : 'No',
                    'rent_amount' => $unit->rent_amount,
                    'service_charge' => $unit->service_charge,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_available' => $units->count(),
                    'by_type' => $units->groupBy('type')->map->count(),
                    'by_property' => $units->groupBy('property_id')->map->count(),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Property ROI Report
     */
    public function propertyROI(Request $request): JsonResponse
    {
        try {
            $propertyId = $request->get('property_id');
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $search = $request->get('search');

            $query = Property::with(['owner', 'contracts', 'units']);
            
            // Apply owner filtering for Owner users
            $this->applyOwnerFilter($query, 'property');

            if ($propertyId) {
                $query->where('id', $propertyId);
            }
            if ($dateFrom) {
                $query->whereDate('created_at', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('created_at', '<=', $dateTo);
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('reference', 'like', "%{$search}%");
                });
            }

            $properties = $query->get();

            $data = $properties->map(function($property) {
                $purchasePrice = $property->purchase_price ?? 0;
                $marketValue = $property->market_value ?? 0;
                $activeContracts = $property->contracts()->active()->get();
                $monthlyRevenue = $activeContracts->sum('rent_amount');
                $annualRevenue = $monthlyRevenue * 12;
                
                // Calculate ROI
                $roi = $purchasePrice > 0 ? (($annualRevenue / $purchasePrice) * 100) : 0;
                $appreciation = $purchasePrice > 0 ? ((($marketValue - $purchasePrice) / $purchasePrice) * 100) : 0;
                $totalReturn = $annualRevenue + ($marketValue - $purchasePrice);

                return [
                    'id' => $property->id,
                    'reference' => $property->reference,
                    'name' => $property->name,
                    'type' => $property->type,
                    'city' => $property->city,
                    'purchase_price' => $purchasePrice,
                    'market_value' => $marketValue,
                    'appreciation' => round($appreciation, 2),
                    'monthly_revenue' => $monthlyRevenue,
                    'annual_revenue' => $annualRevenue,
                    'roi_percentage' => round($roi, 2),
                    'total_return' => $totalReturn,
                    'total_units' => $property->units()->count(),
                    'occupied_units' => $property->units()->whereHas('contracts', function($q) {
                        $q->whereNull('terminated_at')
                          ->where('start_date', '<=', now())
                          ->where('end_date', '>=', now());
                    })->count(),
                    'owner_name' => $property->owner?->name ?? 'N/A',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_properties' => $properties->count(),
                    'total_investment' => $properties->sum('purchase_price'),
                    'total_market_value' => $properties->sum('market_value'),
                    'total_annual_revenue' => $properties->sum(fn($p) => $p->contracts()->active()->sum('rent_amount') * 12),
                    'average_roi' => $data->count() > 0 ? round($data->avg('roi_percentage'), 2) : 0,
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Property Portfolio Summary
     */
    public function propertyPortfolioSummary(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $cityId = $request->get('city_id');
            $type = $request->get('type');
            $search = $request->get('search');

            $query = Property::with(['owner', 'units', 'contracts']);
            
            // Apply owner filtering for Owner users
            $this->applyOwnerFilter($query, 'property');

            if ($dateFrom) {
                $query->whereDate('created_at', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('created_at', '<=', $dateTo);
            }
            if ($cityId) {
                $query->where('city_id', $cityId);
            }
            if ($type) {
                $query->where('type', $type);
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('reference', 'like', "%{$search}%")
                      ->orWhere('address', 'like', "%{$search}%");
                });
            }

            $properties = $query->get();

            $data = $properties->map(function($property) {
                $activeContracts = $property->contracts()->active()->get();
                $totalUnits = $property->units()->count();
                $occupiedUnits = $property->units()->whereHas('contracts', function($q) {
                    $q->whereNull('terminated_at')
                      ->where('start_date', '<=', now())
                      ->where('end_date', '>=', now());
                })->count();
                $occupancyRate = $totalUnits > 0 ? ($occupiedUnits / $totalUnits) * 100 : 0;
                $monthlyRevenue = $activeContracts->sum('rent_amount');
                $annualRevenue = $monthlyRevenue * 12;

                return [
                    'id' => $property->id,
                    'reference' => $property->reference,
                    'name' => $property->name,
                    'type' => $property->type,
                    'status' => $property->status,
                    'city' => $property->city,
                    'address' => $property->address,
                    'total_units' => $totalUnits,
                    'occupied_units' => $occupiedUnits,
                    'vacant_units' => $totalUnits - $occupiedUnits,
                    'occupancy_rate' => round($occupancyRate, 2),
                    'monthly_revenue' => $monthlyRevenue,
                    'annual_revenue' => $annualRevenue,
                    'purchase_price' => $property->purchase_price ?? 0,
                    'market_value' => $property->market_value ?? 0,
                    'owner_name' => $property->owner?->name ?? 'N/A',
                    'created_at' => $property->created_at->format('Y-m-d'),
                ];
            });

            $totalProperties = $properties->count();
            $totalUnits = $properties->sum(fn($p) => $p->units()->count());
            $totalOccupied = $properties->sum(fn($p) => $p->units()->whereHas('contracts', function($q) {
                $q->where('status', 'active');
            })->count());
            $overallOccupancy = $totalUnits > 0 ? ($totalOccupied / $totalUnits) * 100 : 0;

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_properties' => $totalProperties,
                    'total_units' => $totalUnits,
                    'total_occupied' => $totalOccupied,
                    'total_vacant' => $totalUnits - $totalOccupied,
                    'overall_occupancy_rate' => round($overallOccupancy, 2),
                    'total_monthly_revenue' => $properties->sum(fn($p) => $p->contracts()->active()->sum('rent_amount')),
                    'total_annual_revenue' => $properties->sum(fn($p) => $p->contracts()->active()->sum('rent_amount') * 12),
                    'total_investment' => $properties->sum('purchase_price'),
                    'total_market_value' => $properties->sum('market_value'),
                    'by_type' => $properties->groupBy('type')->map->count(),
                    'by_status' => $properties->groupBy('status')->map->count(),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Unit Occupancy Report
     */
    public function unitOccupancy(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $propertyId = $request->get('property_id');
            $status = $request->get('status');
            $search = $request->get('search');

            $query = Unit::with(['property', 'contracts']);
            
            // Apply city-based access control
            $this->applyCityFilter($query, 'unit');
            
            // Apply owner filtering for Owner users
            $this->applyOwnerFilter($query, 'unit');

            if ($dateFrom) {
                $query->whereDate('created_at', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('created_at', '<=', $dateTo);
            }
            if ($propertyId) {
                $query->where('property_id', $propertyId);
            }
            if ($status) {
                $query->where('status', $status);
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('unit_number', 'like', "%{$search}%")
                      ->orWhere('reference', 'like', "%{$search}%")
                      ->orWhereHas('property', function($p) use ($search) {
                          $p->where('name', 'like', "%{$search}%");
                      });
                });
            }

            $units = $query->get();

            $data = $units->map(function($unit) {
                $activeContract = $unit->contracts()->active()->first();
                $daysVacant = 0;
                if ($unit->status === 'vacant' && $unit->updated_at) {
                    $daysVacant = now()->diffInDays($unit->updated_at);
                }
                
                // Get contract dates safely
                $contractStart = null;
                $contractEnd = null;
                if ($activeContract) {
                    $contractStart = $activeContract->start_date ? $activeContract->start_date->format('Y-m-d') : null;
                    $contractEnd = $activeContract->end_date ? $activeContract->end_date->format('Y-m-d') : null;
                }

                return [
                    'id' => $unit->id,
                    'unit_number' => $unit->unit_number,
                    'reference' => $unit->unit_number ?? 'N/A',
                    'property_name' => $unit->property?->name ?? 'N/A',
                    'property_reference' => $unit->property?->reference ?? 'N/A',
                    'type' => $unit->type,
                    'status' => $unit->status,
                    'area' => $unit->area,
                    'rent_amount' => $activeContract?->rent_amount ?? 0,
                    'tenant_name' => $activeContract?->tenant_name ?? 'Vacant',
                    'contract_start' => $contractStart ?? 'N/A',
                    'contract_end' => $contractEnd ?? 'N/A',
                    'days_vacant' => $daysVacant,
                    'created_at' => $unit->created_at->format('Y-m-d'),
                ];
            });

            $statusCounts = $units->groupBy('status')->map->count();

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_units' => $units->count(),
                    'occupied' => $statusCounts->get('occupied', 0),
                    'vacant' => $statusCounts->get('vacant', 0),
                    'under_maintenance' => $statusCounts->get('under_maintenance', 0),
                    'occupancy_rate' => $units->count() > 0 ? round(($statusCounts->get('occupied', 0) / $units->count()) * 100, 2) : 0,
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * ============================================
     * CONTRACT & LEASE REPORTS
     * ============================================
     */

    /**
     * Active Contracts Report
     */
    public function activeContracts(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $propertyId = $request->get('property_id');
            $status = $request->get('status', 'active');
            $search = $request->get('search');

            $query = Contract::with(['property', 'unit']);
            
            // Apply owner filtering for Owner users
            $this->applyOwnerFilter($query, 'contract');

            if ($dateFrom) {
                $query->whereDate('start_date', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('end_date', '<=', $dateTo);
            }
            if ($propertyId) {
                $query->where('property_id', $propertyId);
            }
            if ($status && $status !== 'all') {
                $query->byStatus($status);
            } elseif (!$status || $status === 'active') {
                // Default to active if no status specified
                $query->active();
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('contract_id', 'like', "%{$search}%")
                      ->orWhere('tenant_name', 'like', "%{$search}%")
                      ->orWhere('reference', 'like', "%{$search}%");
                });
            }

            $contracts = $query->get();

            $data = $contracts->map(function($contract) {
                $daysRemaining = $contract->end_date ? now()->diffInDays($contract->end_date, false) : 0;

                return [
                    'id' => $contract->id,
                    'contract_id' => $contract->contract_id,
                    'reference' => $contract->reference,
                    'property_name' => $contract->property?->name ?? $contract->property_name,
                    'unit_number' => $contract->unit?->unit_number ?? $contract->unit_number,
                    'tenant_name' => $contract->tenant_name,
                    'tenant_email' => $contract->tenant_email,
                    'tenant_contact' => $contract->tenant_contact,
                    'start_date' => $contract->start_date?->format('Y-m-d'),
                    'end_date' => $contract->end_date?->format('Y-m-d'),
                    'rent_amount' => $contract->rent_amount,
                    'security_deposit' => $contract->security_deposit,
                    'payment_frequency' => $contract->payment_frequency,
                    'status' => $contract->status,
                    'days_remaining' => $daysRemaining,
                    'created_at' => $contract->created_at->format('Y-m-d'),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_contracts' => $contracts->count(),
                    'total_revenue' => $contracts->sum('rent_amount'),
                    'expiring_soon' => $contracts->filter(fn($c) => $c->end_date && $c->end_date->diffInDays(now()) <= 30)->count(),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Expiring Contracts Report
     */
    public function expiringContracts(Request $request): JsonResponse
    {
        try {
            $days = $request->get('days', 90);
            $propertyId = $request->get('property_id');
            $search = $request->get('search');

            $query = Contract::with(['property', 'unit'])
                ->active()
                ->whereDate('end_date', '<=', now()->addDays($days))
                ->whereDate('end_date', '>=', now());
            
            // Apply owner filtering for Owner users
            $this->applyOwnerFilter($query, 'contract');

            if ($propertyId) {
                $query->where('property_id', $propertyId);
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('contract_id', 'like', "%{$search}%")
                      ->orWhere('tenant_name', 'like', "%{$search}%");
                });
            }

            $contracts = $query->orderBy('end_date')->get();

            $data = $contracts->map(function($contract) {
                $daysRemaining = $contract->end_date ? now()->diffInDays($contract->end_date, false) : 0;

                return [
                    'id' => $contract->id,
                    'contract_id' => $contract->contract_id,
                    'property_name' => $contract->property?->name ?? $contract->property_name,
                    'unit_number' => $contract->unit?->unit_number ?? $contract->unit_number,
                    'tenant_name' => $contract->tenant_name,
                    'tenant_contact' => $contract->tenant_contact,
                    'end_date' => $contract->end_date?->format('Y-m-d'),
                    'days_remaining' => $daysRemaining,
                    'rent_amount' => $contract->rent_amount,
                    'renewal_type' => $contract->renewal_type ?? 'N/A',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_expiring' => $contracts->count(),
                    'expiring_30_days' => $contracts->filter(fn($c) => $c->end_date && $c->end_date->diffInDays(now()) <= 30)->count(),
                    'expiring_60_days' => $contracts->filter(fn($c) => $c->end_date && $c->end_date->diffInDays(now()) > 30 && $c->end_date->diffInDays(now()) <= 60)->count(),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Contract Renewal Report
     */
    public function contractRenewal(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $propertyId = $request->get('property_id');
            $renewalType = $request->get('renewal_type');
            $search = $request->get('search');

            $query = Contract::with(['property', 'unit'])
                ->whereNotNull('renewal_type')
                ->active();
            
            // Apply owner filtering for Owner users
            $this->applyOwnerFilter($query, 'contract');

            if ($dateFrom) {
                $query->whereDate('end_date', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('end_date', '<=', $dateTo);
            }
            if ($propertyId) {
                $query->where('property_id', $propertyId);
            }
            if ($renewalType) {
                $query->where('renewal_type', $renewalType);
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('contract_id', 'like', "%{$search}%")
                      ->orWhere('tenant_name', 'like', "%{$search}%");
                });
            }

            $contracts = $query->orderBy('end_date')->get();

            $data = $contracts->map(function($contract) {
                $daysRemaining = $contract->end_date ? now()->diffInDays($contract->end_date, false) : 0;
                $originalContract = $contract->original_contract_id ? Contract::find($contract->original_contract_id) : null;

                return [
                    'id' => $contract->id,
                    'contract_id' => $contract->contract_id,
                    'property_name' => $contract->property?->name ?? $contract->property_name,
                    'unit_number' => $contract->unit?->unit_number ?? $contract->unit_number,
                    'tenant_name' => $contract->tenant_name,
                    'tenant_contact' => $contract->tenant_contact,
                    'start_date' => $contract->start_date?->format('Y-m-d'),
                    'end_date' => $contract->end_date?->format('Y-m-d'),
                    'days_remaining' => $daysRemaining,
                    'renewal_type' => $contract->renewal_type ?? 'N/A',
                    'original_contract_id' => $originalContract?->contract_id ?? 'N/A',
                    'rent_amount' => $contract->rent_amount,
                    'previous_rent' => $originalContract?->rent_amount ?? $contract->rent_amount,
                    'rent_change' => $originalContract ? ($contract->rent_amount - $originalContract->rent_amount) : 0,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_renewals' => $contracts->count(),
                    'by_renewal_type' => $contracts->groupBy('renewal_type')->map->count(),
                    'expiring_soon' => $contracts->filter(fn($c) => $c->end_date && $c->end_date->diffInDays(now()) <= 30)->count(),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Rent Roll Report
     */
    public function rentRoll(Request $request): JsonResponse
    {
        try {
            $propertyId = $request->get('property_id');
            $status = $request->get('status', 'active');
            $search = $request->get('search');

            $query = Contract::with(['property', 'unit']);
            
            // Apply owner filtering for Owner users
            $this->applyOwnerFilter($query, 'contract');
            
            if ($status === 'active') {
                $query->active();
            } elseif ($status === 'expired') {
                $query->expired();
            } elseif ($status === 'terminated') {
                $query->whereNotNull('terminated_at');
            }

            if ($propertyId) {
                $query->where('property_id', $propertyId);
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('contract_id', 'like', "%{$search}%")
                      ->orWhere('tenant_name', 'like', "%{$search}%")
                      ->orWhere('unit_number', 'like', "%{$search}%");
                });
            }

            $contracts = $query->get();

            $data = $contracts->map(function($contract) {
                return [
                    'contract_id' => $contract->contract_id,
                    'property_name' => $contract->property?->name ?? $contract->property_name,
                    'unit_number' => $contract->unit?->unit_number ?? $contract->unit_number,
                    'tenant_name' => $contract->tenant_name,
                    'tenant_contact' => $contract->tenant_contact,
                    'tenant_email' => $contract->tenant_email,
                    'start_date' => $contract->start_date?->format('Y-m-d'),
                    'end_date' => $contract->end_date?->format('Y-m-d'),
                    'rent_amount' => $contract->rent_amount,
                    'payment_frequency' => $contract->payment_frequency,
                    'security_deposit' => $contract->security_deposit,
                    'status' => $contract->status,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_contracts' => $contracts->count(),
                    'total_monthly_rent' => $contracts->sum('rent_amount'),
                    'total_security_deposits' => $contracts->sum('security_deposit'),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * ============================================
     * MAINTENANCE REPORTS
     * ============================================
     */

    /**
     * Maintenance Cost Report
     */
    public function maintenanceCost(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $propertyId = $request->get('property_id');
            $vendorId = $request->get('vendor_id');
            $status = $request->get('status');
            $search = $request->get('search');

            $query = MaintenanceRequest::with(['property', 'unit', 'vendor']);

            if ($dateFrom) {
                $query->whereDate('created_at', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('created_at', '<=', $dateTo);
            }
            if ($propertyId) {
                $query->where('property_id', $propertyId);
            }
            if ($vendorId) {
                $query->where('vendor_id', $vendorId);
            }
            if ($status) {
                $query->where('status', $status);
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%");
                });
            }

            $requests = $query->get();

            $data = $requests->map(function($request) {
                return [
                    'id' => $request->id,
                    'title' => $request->title,
                    'property_name' => $request->property?->name ?? 'N/A',
                    'unit_number' => $request->unit?->unit_number ?? 'N/A',
                    'vendor_name' => $request->vendor?->name ?? 'N/A',
                    'category' => $request->category,
                    'priority' => $request->priority,
                    'status' => $request->status,
                    'cost' => $request->cost ?? 0,
                    'requested_date' => $request->requested_date?->format('Y-m-d'),
                    'completed_date' => $request->completed_date?->format('Y-m-d'),
                    'created_at' => $request->created_at->format('Y-m-d'),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_requests' => $requests->count(),
                    'total_cost' => $requests->sum('cost'),
                    'by_status' => $requests->groupBy('status')->map->count(),
                    'by_category' => $requests->groupBy('category')->map->sum('cost'),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Maintenance History Report
     */
    public function maintenanceHistory(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $propertyId = $request->get('property_id');
            $unitId = $request->get('unit_id');
            $category = $request->get('category');
            $search = $request->get('search');

            $query = MaintenanceRequest::with(['property', 'unit', 'vendor'])
                ->where('status', 'completed');
            
            // Apply owner filtering for Owner users
            $this->applyOwnerFilter($query, 'maintenance');

            if ($dateFrom) {
                $query->whereDate('completed_date', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('completed_date', '<=', $dateTo);
            }
            if ($propertyId) {
                $query->where('property_id', $propertyId);
            }
            if ($unitId) {
                $query->where('unit_id', $unitId);
            }
            if ($category) {
                $query->where('category', $category);
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%");
                });
            }

            $requests = $query->orderBy('completed_date', 'desc')->get();

            $data = $requests->map(function($request) {
                $daysToComplete = $request->completed_date && $request->requested_date 
                    ? $request->requested_date->diffInDays($request->completed_date) 
                    : null;

                return [
                    'id' => $request->id,
                    'title' => $request->title,
                    'property_name' => $request->property?->name ?? 'N/A',
                    'unit_number' => $request->unit?->unit_number ?? 'N/A',
                    'vendor_name' => $request->vendor?->name ?? 'N/A',
                    'category' => $request->category,
                    'priority' => $request->priority,
                    'cost' => $request->cost ?? 0,
                    'requested_date' => $request->requested_date?->format('Y-m-d'),
                    'completed_date' => $request->completed_date?->format('Y-m-d'),
                    'days_to_complete' => $daysToComplete,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_completed' => $requests->count(),
                    'total_cost' => $requests->sum('cost'),
                    'average_days_to_complete' => $data->filter(fn($r) => $r['days_to_complete'] !== null)->count() > 0 
                        ? round($data->filter(fn($r) => $r['days_to_complete'] !== null)->avg('days_to_complete'), 2) 
                        : 0,
                    'by_category' => $requests->groupBy('category')->map->count(),
                    'by_property' => $requests->groupBy('property_id')->map->sum('cost'),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Preventive Maintenance Schedule
     */
    public function preventiveMaintenanceSchedule(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $propertyId = $request->get('property_id');
            $unitId = $request->get('unit_id');
            $category = $request->get('category');
            $search = $request->get('search');

            // For now, we'll use maintenance requests with scheduled dates
            // In a full implementation, you'd have a separate preventive maintenance table
            $query = MaintenanceRequest::with(['property', 'unit', 'vendor'])
                ->where('status', 'pending')
                ->whereNotNull('scheduled_date');
            
            // Apply owner filtering for Owner users
            $this->applyOwnerFilter($query, 'maintenance');

            if ($dateFrom) {
                $query->whereDate('scheduled_date', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('scheduled_date', '<=', $dateTo);
            }
            if ($propertyId) {
                $query->where('property_id', $propertyId);
            }
            if ($unitId) {
                $query->where('unit_id', $unitId);
            }
            if ($category) {
                $query->where('category', $category);
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%");
                });
            }

            $schedules = $query->orderBy('scheduled_date')->get();

            $data = $schedules->map(function($schedule) {
                $daysUntil = $schedule->scheduled_date ? now()->diffInDays($schedule->scheduled_date, false) : null;

                return [
                    'id' => $schedule->id,
                    'title' => $schedule->title,
                    'property_name' => $schedule->property?->name ?? 'N/A',
                    'unit_number' => $schedule->unit?->unit_number ?? 'N/A',
                    'vendor_name' => $schedule->vendor?->name ?? 'N/A',
                    'category' => $schedule->category,
                    'priority' => $schedule->priority,
                    'scheduled_date' => $schedule->scheduled_date?->format('Y-m-d'),
                    'days_until' => $daysUntil,
                    'estimated_cost' => $schedule->cost ?? 0,
                    'description' => $schedule->description,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_scheduled' => $schedules->count(),
                    'upcoming_7_days' => $schedules->filter(fn($s) => $s->scheduled_date && $s->scheduled_date->diffInDays(now()) <= 7)->count(),
                    'upcoming_30_days' => $schedules->filter(fn($s) => $s->scheduled_date && $s->scheduled_date->diffInDays(now()) <= 30)->count(),
                    'by_category' => $schedules->groupBy('category')->map->count(),
                    'total_estimated_cost' => $schedules->sum('cost'),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Maintenance Request Status Report
     */
    public function maintenanceStatus(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $propertyId = $request->get('property_id');
            $priority = $request->get('priority');
            $status = $request->get('status');
            $search = $request->get('search');

            $query = MaintenanceRequest::with(['property', 'unit', 'vendor']);
            
            // Apply owner filtering for Owner users
            $this->applyOwnerFilter($query, 'maintenance');

            if ($dateFrom) {
                $query->whereDate('created_at', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('created_at', '<=', $dateTo);
            }
            if ($propertyId) {
                $query->where('property_id', $propertyId);
            }
            if ($priority) {
                $query->where('priority', $priority);
            }
            if ($status) {
                $query->where('status', $status);
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%");
                });
            }

            $requests = $query->get();

            $data = $requests->map(function($request) {
                $daysOpen = $request->created_at->diffInDays(now());
                $daysToComplete = $request->completed_date ? $request->created_at->diffInDays($request->completed_date) : null;

                return [
                    'id' => $request->id,
                    'title' => $request->title,
                    'property_name' => $request->property?->name ?? 'N/A',
                    'unit_number' => $request->unit?->unit_number ?? 'N/A',
                    'vendor_name' => $request->vendor?->name ?? 'N/A',
                    'category' => $request->category,
                    'priority' => $request->priority,
                    'status' => $request->status,
                    'cost' => $request->cost ?? 0,
                    'days_open' => $daysOpen,
                    'days_to_complete' => $daysToComplete,
                    'requested_date' => $request->requested_date?->format('Y-m-d'),
                    'completed_date' => $request->completed_date?->format('Y-m-d'),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_requests' => $requests->count(),
                    'pending' => $requests->where('status', 'pending')->count(),
                    'in_progress' => $requests->where('status', 'in_progress')->count(),
                    'completed' => $requests->where('status', 'completed')->count(),
                    'urgent' => $requests->where('priority', 'urgent')->count(),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * ============================================
     * LEGAL & COMPLIANCE REPORTS
     * ============================================
     */

    /**
     * Active Legal Cases Report
     */
    public function activeLegalCases(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $propertyId = $request->get('property_id');
            $status = $request->get('status');
            $priority = $request->get('priority');
            $search = $request->get('search');

            $query = LegalCase::with(['property', 'contract']);
            
            // Apply owner filtering for Owner users
            $this->applyOwnerFilter($query, 'legal');

            if ($dateFrom) {
                $query->whereDate('created_at', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('created_at', '<=', $dateTo);
            }
            if ($propertyId) {
                $query->where('property_id', $propertyId);
            }
            if ($status) {
                $query->where('status', $status);
            }
            if ($priority) {
                $query->where('priority', $priority);
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('case_number', 'like', "%{$search}%")
                      ->orWhere('title', 'like', "%{$search}%")
                      ->orWhere('file_number', 'like', "%{$search}%");
                });
            }

            $cases = $query->get();

            $data = $cases->map(function($case) {
                $totalExpenses = $case->expenses()->sum('amount');

                return [
                    'id' => $case->id,
                    'case_number' => $case->case_number,
                    'file_number' => $case->file_number,
                    'title' => $case->title,
                    'property_name' => $case->property?->name ?? 'N/A',
                    'contract_id' => $case->contract?->contract_id ?? 'N/A',
                    'status' => $case->status,
                    'priority' => $case->priority,
                    'case_type' => $case->type ?? 'N/A',
                    'claim_amount' => $case->claim_amount,
                    'total_expenses' => $totalExpenses,
                    'court_name' => $case->court_name ?? 'N/A',
                    'lawyer_name' => $case->lawyer_name ?? 'N/A',
                    'filing_date' => $case->created_at->format('Y-m-d'),
                    'next_hearing_date' => $case->expected_resolution?->format('Y-m-d') ?? 'N/A',
                    'created_at' => $case->created_at->format('Y-m-d'),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_cases' => $cases->count(),
                    'active_cases' => $cases->where('status', 'active')->count(),
                    'total_claim_amount' => $cases->sum('claim_amount'),
                    'total_expenses' => $cases->sum(fn($c) => $c->expenses()->sum('amount')),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Legal Expenses Report
     */
    public function legalExpenses(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $caseId = $request->get('case_id');
            $category = $request->get('category');
            $search = $request->get('search');

            $query = DB::table('legal_case_expenses')
                ->join('legal_cases', 'legal_case_expenses.legal_case_id', '=', 'legal_cases.id')
                ->join('properties', 'legal_cases.property_id', '=', 'properties.id')
                ->select('legal_case_expenses.*', 'legal_cases.case_number', 'legal_cases.title', 'legal_cases.file_number');
            
            // Apply owner filtering for Owner users
            $user = auth()->user();
            if ($user && $user instanceof \App\Models\User) {
                if (!$user->relationLoaded('userRole')) {
                    $user->load('userRole');
                }
                if ($user->hasRole('owner') && $user->contact_id) {
                    $query->where('properties.owner_id', $user->contact_id);
                }
            }

            if ($dateFrom) {
                $query->whereDate('legal_case_expenses.expense_date', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('legal_case_expenses.expense_date', '<=', $dateTo);
            }
            if ($caseId) {
                $query->where('legal_case_expenses.legal_case_id', $caseId);
            }
            if ($category) {
                $query->where('legal_case_expenses.category', $category);
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('legal_cases.case_number', 'like', "%{$search}%")
                      ->orWhere('legal_case_expenses.description', 'like', "%{$search}%");
                });
            }

            $expenses = $query->get();

            $data = $expenses->map(function($expense) {
                return [
                    'id' => $expense->id,
                    'case_number' => $expense->case_number,
                    'file_number' => $expense->file_number,
                    'case_title' => $expense->title,
                    'category' => $expense->category,
                    'description' => $expense->description,
                    'amount' => $expense->amount,
                    'expense_date' => $expense->expense_date,
                    'created_at' => $expense->created_at,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_expenses' => $expenses->sum('amount'),
                    'by_category' => $expenses->groupBy('category')->map->sum('amount'),
                    'by_case' => $expenses->groupBy('case_number')->map->sum('amount'),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * ============================================
     * TENANT & CONTACT REPORTS
     * ============================================
     */

    /**
     * Tenant Directory Report
     */
    public function tenantDirectory(Request $request): JsonResponse
    {
        try {
            $type = $request->get('type', 'tenant');
            $propertyId = $request->get('property_id');
            $search = $request->get('search');

            $query = Contact::where('type', $type);
            
            // Apply owner filtering for Owner users
            $this->applyOwnerFilter($query, 'contact');

            if ($propertyId) {
                $query->whereHas('tenantContracts', function($q) use ($propertyId) {
                    $q->where('property_id', $propertyId)
                      ->whereNull('terminated_at')
                      ->where('start_date', '<=', now())
                      ->where('end_date', '>=', now());
                });
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%")
                      ->orWhere('phone', 'like', "%{$search}%");
                });
            }

            $contacts = $query->get();

            $data = $contacts->map(function($contact) {
                try {
                    $activeContract = $contact->tenantContracts()
                        ->whereNull('terminated_at')
                        ->where('start_date', '<=', now())
                        ->where('end_date', '>=', now())
                        ->with(['property', 'unit'])
                        ->first();

                    return [
                        'id' => $contact->id,
                        'name' => $contact->name,
                        'email' => $contact->email ?? 'N/A',
                        'phone' => $contact->phone ?? 'N/A',
                        'id_number' => $contact->id_number ?? 'N/A',
                        'address' => $contact->address ?? 'N/A',
                        'property_name' => $activeContract?->property?->name ?? $activeContract?->property_name ?? 'N/A',
                        'unit_number' => $activeContract?->unit?->unit_number ?? $activeContract?->unit_number ?? 'N/A',
                        'contract_id' => $activeContract?->contract_id ?? 'N/A',
                        'rent_amount' => $activeContract?->rent_amount ?? 0,
                        'contract_start' => $activeContract?->start_date?->format('Y-m-d') ?? 'N/A',
                        'contract_end' => $activeContract?->end_date?->format('Y-m-d') ?? 'N/A',
                    ];
                } catch (\Exception $e) {
                    \Log::error('Error processing contact in tenant directory: ' . $contact->id, ['error' => $e->getMessage()]);
                    return [
                        'id' => $contact->id,
                        'name' => $contact->name,
                        'email' => $contact->email ?? 'N/A',
                        'phone' => $contact->phone ?? 'N/A',
                        'id_number' => $contact->id_number ?? 'N/A',
                        'address' => $contact->address ?? 'N/A',
                        'property_name' => 'N/A',
                        'unit_number' => 'N/A',
                        'contract_id' => 'N/A',
                        'rent_amount' => 0,
                        'contract_start' => 'N/A',
                        'contract_end' => 'N/A',
                    ];
                }
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_tenants' => $contacts->count(),
                    'with_active_contracts' => $contacts->filter(function($c) {
                        try {
                            return $c->tenantContracts()
                                ->whereNull('terminated_at')
                                ->where('start_date', '<=', now())
                                ->where('end_date', '>=', now())
                                ->exists();
                        } catch (\Exception $e) {
                            return false;
                        }
                    })->count(),
                ]
            ]);
        } catch (\Exception $e) {
            \Log::error('Tenant Directory Report Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ], 500);
        }
    }

    /**
     * Tenant Communication Log
     */
    public function tenantCommunicationLog(Request $request): JsonResponse
    {
        try {
            $tenantId = $request->get('tenant_id');
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $propertyId = $request->get('property_id');
            $search = $request->get('search');

            // This would typically come from a communication log table
            // For now, we'll use contract comments/audit logs as a proxy
            $query = DB::table('contract_audit_logs')
                ->join('contracts', 'contract_audit_logs.contract_id', '=', 'contracts.id')
                ->join('contacts', 'contracts.tenant_id', '=', 'contacts.id')
                ->join('properties', 'contracts.property_id', '=', 'properties.id')
                ->select(
                    'contract_audit_logs.id',
                    'contract_audit_logs.action',
                    'contract_audit_logs.details',
                    'contract_audit_logs.user_name',
                    'contract_audit_logs.created_at',
                    'contracts.contract_id',
                    'contracts.property_name',
                    'contracts.unit_number',
                    'contracts.tenant_id',
                    'contacts.name as tenant_name',
                    'contacts.email as tenant_email',
                    'contacts.phone as tenant_phone'
                )
                ->where(function($q) {
                    $q->where('contract_audit_logs.action', 'like', '%communication%')
                      ->orWhere('contract_audit_logs.details', 'like', '%email%')
                      ->orWhere('contract_audit_logs.details', 'like', '%call%')
                      ->orWhere('contract_audit_logs.details', 'like', '%message%');
                });
            
            // Apply owner filtering for Owner users
            $user = auth()->user();
            if ($user && $user instanceof \App\Models\User) {
                if (!$user->relationLoaded('userRole')) {
                    $user->load('userRole');
                }
                if ($user->hasRole('owner') && $user->contact_id) {
                    $query->where('properties.owner_id', $user->contact_id);
                }
            }

            if ($tenantId) {
                $query->where('contracts.tenant_id', $tenantId);
            }
            if ($dateFrom) {
                $query->whereDate('contract_audit_logs.created_at', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('contract_audit_logs.created_at', '<=', $dateTo);
            }
            if ($propertyId) {
                $query->where('contracts.property_id', $propertyId);
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('contacts.name', 'like', "%{$search}%")
                      ->orWhere('contract_audit_logs.details', 'like', "%{$search}%");
                });
            }

            $communications = $query->orderBy('contract_audit_logs.created_at', 'desc')->get();

            $data = $communications->map(function($comm) {
                return [
                    'id' => $comm->id,
                    'tenant_name' => $comm->tenant_name ?? 'N/A',
                    'tenant_email' => $comm->tenant_email ?? 'N/A',
                    'tenant_phone' => $comm->tenant_phone ?? 'N/A',
                    'contract_id' => $comm->contract_id ?? 'N/A',
                    'property_name' => $comm->property_name ?? 'N/A',
                    'unit_number' => $comm->unit_number ?? 'N/A',
                    'communication_type' => $comm->action ?? 'N/A',
                    'subject' => $comm->details ?? 'N/A',
                    'date' => $comm->created_at ? date('Y-m-d H:i:s', strtotime($comm->created_at)) : 'N/A',
                    'user' => $comm->user_name ?? 'System',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_communications' => $communications->count(),
                    'by_tenant' => $communications->groupBy('tenant_id')->map->count(),
                    'by_type' => $communications->groupBy('action')->map->count(),
                ]
            ]);
        } catch (\Exception $e) {
            \Log::error('Tenant Communication Log Report Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ], 500);
        }
    }

    /**
     * Tenant Payment History Report
     */
    public function tenantPaymentHistory(Request $request): JsonResponse
    {
        try {
            $tenantId = $request->get('tenant_id');
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $search = $request->get('search');

            $query = DB::table('payments')
                ->join('contracts', 'payments.contract_id', '=', 'contracts.id')
                ->join('contacts', 'contracts.tenant_id', '=', 'contacts.id')
                ->join('properties', 'contracts.property_id', '=', 'properties.id')
                ->select('payments.*', 'contracts.contract_id', 'contracts.property_name', 'contracts.unit_number', 'contacts.name as tenant_name');
            
            // Apply owner filtering for Owner users
            $user = auth()->user();
            if ($user && $user instanceof \App\Models\User) {
                if (!$user->relationLoaded('userRole')) {
                    $user->load('userRole');
                }
                if ($user->hasRole('owner') && $user->contact_id) {
                    $query->where('properties.owner_id', $user->contact_id);
                }
            }

            if ($tenantId) {
                $query->where('contracts.tenant_id', $tenantId);
            }
            if ($dateFrom) {
                $query->whereDate('payments.payment_date', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('payments.payment_date', '<=', $dateTo);
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('contacts.name', 'like', "%{$search}%")
                      ->orWhere('contracts.contract_id', 'like', "%{$search}%");
                });
            }

            $payments = $query->orderBy('payments.payment_date', 'desc')->get();

            $data = $payments->map(function($payment) {
                return [
                    'id' => $payment->id,
                    'tenant_name' => $payment->tenant_name,
                    'contract_id' => $payment->contract_id,
                    'property_name' => $payment->property_name,
                    'unit_number' => $payment->unit_number,
                    'amount' => $payment->amount,
                    'payment_method' => $payment->payment_method,
                    'payment_date' => $payment->payment_date,
                    'reference' => $payment->reference,
                    'status' => $payment->status,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_payments' => $payments->count(),
                    'total_amount' => $payments->sum('amount'),
                    'by_method' => $payments->groupBy('payment_method')->map->sum('amount'),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * ============================================
     * OPERATIONAL REPORTS
     * ============================================
     */

    /**
     * User Activity Report
     */
    public function userActivity(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $userName = $request->get('user_name');
            $search = $request->get('search');

            // Use contract audit logs which have user_name and user_role fields
            $query = ContractAuditLog::with(['contract']);

            if ($dateFrom) {
                $query->whereDate('log_date', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('log_date', '<=', $dateTo);
            }
            if ($userName) {
                $query->where('user_name', 'like', "%{$userName}%");
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('action', 'like', "%{$search}%")
                      ->orWhere('details', 'like', "%{$search}%")
                      ->orWhere('user_name', 'like', "%{$search}%");
                });
            }

            $logs = $query->orderBy('log_date', 'desc')
                ->orderBy('log_time', 'desc')
                ->get();

            $data = $logs->map(function($log) {
                return [
                    'id' => $log->id,
                    'user_name' => $log->user_name ?? 'System',
                    'user_role' => $log->user_role ?? 'N/A',
                    'action' => $log->action,
                    'details' => $log->details,
                    'category' => $log->category,
                    'contract_id' => $log->contract?->contract_id ?? 'N/A',
                    'log_date' => $log->log_date?->format('Y-m-d') ?? 'N/A',
                    'log_time' => $log->log_time ?? 'N/A',
                    'created_at' => $log->created_at->format('Y-m-d H:i:s'),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'summary' => [
                    'total_activities' => $logs->count(),
                    'by_user' => $logs->groupBy('user_name')->map->count(),
                    'by_action' => $logs->groupBy('action')->map->count(),
                    'by_category' => $logs->groupBy('category')->map->count(),
                ]
            ]);
        } catch (\Exception $e) {
            \Log::error('User Activity Report Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ], 500);
        }
    }

    /**
     * ============================================
     * EXPORT FUNCTIONS
     * ============================================
     */

    /**
     * Export report to CSV/Excel
     */
    public function exportExcel(Request $request, string $reportType): \Illuminate\Http\Response
    {
        try {
            // Get report data
            $method = $this->getReportMethod($reportType);
            if (!$method) {
                return response()->json(['success' => false, 'message' => 'Invalid report type'], 400);
            }

            $response = $this->$method($request);
            $data = json_decode($response->getContent(), true);

            if (!$data['success']) {
                return response()->json($data, 500);
            }

            $reportData = $data['data'];
            if (empty($reportData)) {
                return response()->json(['success' => false, 'message' => 'No data to export'], 404);
            }

            // Generate CSV
            $filename = $reportType . '_' . now()->format('Y-m-d') . '.csv';
            $headers = array_keys($reportData[0] ?? []);
            
            $output = fopen('php://output', 'w');
            
            // Set headers for download
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Pragma: no-cache');
            header('Expires: 0');

            // Add BOM for UTF-8 Excel compatibility
            echo "\xEF\xBB\xBF";

            // Write headers
            fputcsv($output, $headers);

            // Write data
            foreach ($reportData as $row) {
                fputcsv($output, array_values($row));
            }

            fclose($output);
            exit;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to export report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Export report to PDF
     */
    public function exportPDF(Request $request, string $reportType): \Illuminate\Http\Response
    {
        try {
            // Get report data
            $method = $this->getReportMethod($reportType);
            if (!$method) {
                return response()->json(['success' => false, 'message' => 'Invalid report type'], 400);
            }

            $response = $this->$method($request);
            $data = json_decode($response->getContent(), true);

            if (!$data['success']) {
                return response()->json($data, 500);
            }

            $reportData = $data['data'];
            $summary = $data['summary'] ?? [];

            // Generate HTML for PDF
            $html = $this->generateReportHTML($reportType, $reportData, $summary, $request->all());

            // Generate PDF
            $options = new Options();
            $options->set('isRemoteEnabled', true);
            $options->set('isHtml5ParserEnabled', true);
            $options->set('defaultFont', 'DejaVu Sans');
            
            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();
            
            $filename = $reportType . '_' . now()->format('Y-m-d') . '.pdf';
            
            return response($dompdf->output(), 200)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate PDF',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get report method name from report type
     */
    private function getReportMethod(string $reportType): ?string
    {
        $methods = [
            'property-performance' => 'propertyPerformance',
            'unit-occupancy' => 'unitOccupancy',
            'unit-availability' => 'unitAvailability',
            'property-roi' => 'propertyROI',
            'property-portfolio-summary' => 'propertyPortfolioSummary',
            'active-contracts' => 'activeContracts',
            'expiring-contracts' => 'expiringContracts',
            'contract-renewal' => 'contractRenewal',
            'rent-roll' => 'rentRoll',
            'maintenance-cost' => 'maintenanceCost',
            'maintenance-status' => 'maintenanceStatus',
            'maintenance-history' => 'maintenanceHistory',
            'preventive-maintenance-schedule' => 'preventiveMaintenanceSchedule',
            'active-legal-cases' => 'activeLegalCases',
            'legal-expenses' => 'legalExpenses',
            'tenant-directory' => 'tenantDirectory',
            'tenant-payment-history' => 'tenantPaymentHistory',
            'tenant-communication-log' => 'tenantCommunicationLog',
            'user-activity' => 'userActivity',
        ];

        return $methods[$reportType] ?? null;
    }

    /**
     * Generate HTML for PDF report
     */
    private function generateReportHTML(string $reportType, array $data, array $summary, array $params): string
    {
        $title = ucwords(str_replace('-', ' ', $reportType));
        $dateFrom = $params['date_from'] ?? 'N/A';
        $dateTo = $params['date_to'] ?? 'N/A';

        $html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>' . $title . '</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; }
        h1 { text-align: center; color: #333; }
        .summary { margin: 20px 0; padding: 10px; background: #f5f5f5; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th { background: #4a5568; color: white; padding: 8px; text-align: left; }
        td { padding: 6px; border: 1px solid #ddd; }
        tr:nth-child(even) { background: #f9f9f9; }
        .footer { margin-top: 30px; text-align: center; color: #666; font-size: 8px; }
    </style>
</head>
<body>
    <h1>' . $title . '</h1>
    <div class="summary">
        <p><strong>Date Range:</strong> ' . $dateFrom . ' to ' . $dateTo . '</p>
        <p><strong>Generated:</strong> ' . now()->format('Y-m-d H:i:s') . '</p>
    </div>';

        if (!empty($summary)) {
            $html .= '<div class="summary"><h3>Summary</h3><ul>';
            foreach ($summary as $key => $value) {
                if (is_array($value)) {
                    $html .= '<li><strong>' . ucwords(str_replace('_', ' ', $key)) . ':</strong> ' . json_encode($value) . '</li>';
                } else {
                    $html .= '<li><strong>' . ucwords(str_replace('_', ' ', $key)) . ':</strong> ' . $value . '</li>';
                }
            }
            $html .= '</ul></div>';
        }

        if (!empty($data)) {
            $html .= '<table><thead><tr>';
            foreach (array_keys($data[0]) as $header) {
                $html .= '<th>' . ucwords(str_replace('_', ' ', $header)) . '</th>';
            }
            $html .= '</tr></thead><tbody>';

            foreach ($data as $row) {
                $html .= '<tr>';
                foreach ($row as $cell) {
                    $html .= '<td>' . htmlspecialchars($cell ?? '') . '</td>';
                }
                $html .= '</tr>';
            }

            $html .= '</tbody></table>';
        } else {
            $html .= '<p>No data available for this report.</p>';
        }

        $html .= '<div class="footer">Generated by Property Management System</div>
</body>
</html>';

        return $html;
    }
    
    /**
     * Get PDC Earned vs Unearned Report
     * 
     * Shows breakdown of cleared (earned) vs pending (unearned) post-dated cheques
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function pdcEarnedUnearnedReport(Request $request): JsonResponse
    {
        try {
            $branchId = $request->input('branch_id');
            $startDate = $request->input('start_date');
            $endDate = $request->input('end_date');
            
            $accountingService = app(\App\Services\AccountingService::class);
            $report = $accountingService->getPDCSummary($branchId, $startDate, $endDate);
            
            return response()->json([
                'success' => true,
                'data' => $report,
                'message' => 'PDC Earned vs Unearned report generated successfully'
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate PDC report: ' . $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Get PDC Earned vs Unearned Report as PDF
     * 
     * @param Request $request
     * @return \Illuminate\Http\Response
     */
    public function pdcEarnedUnearnedReportPdf(Request $request)
    {
        try {
            $branchId = $request->input('branch_id');
            $startDate = $request->input('start_date', now()->startOfYear()->format('Y-m-d'));
            $endDate = $request->input('end_date', now()->format('Y-m-d'));
            
            $accountingService = app(\App\Services\AccountingService::class);
            $report = $accountingService->getPDCSummary($branchId, $startDate, $endDate);
            
            // Generate HTML for PDF
            $html = $this->generatePdcReportHtml($report, $startDate, $endDate);
            
            // Create PDF
            $options = new Options();
            $options->set('isHtml5ParserEnabled', true);
            $options->set('isRemoteEnabled', true);
            
            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();
            
            return response($dompdf->output())
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'attachment; filename="pdc-earned-unearned-report.pdf"');
                
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate PDF: ' . $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Generate HTML for PDC Report PDF
     */
    private function generatePdcReportHtml(array $report, string $startDate, string $endDate): string
    {
        $summary = $report['summary'];
        
        $html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>PDC Earned vs Unearned Report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; margin: 20px; }
        h1 { text-align: center; color: #333; margin-bottom: 5px; }
        h2 { color: #4a5568; margin-top: 20px; border-bottom: 2px solid #4a5568; padding-bottom: 5px; }
        .subtitle { text-align: center; color: #666; margin-bottom: 20px; }
        .summary-box { background: #f0f4f8; padding: 15px; border-radius: 5px; margin: 20px 0; }
        .summary-grid { display: table; width: 100%; }
        .summary-row { display: table-row; }
        .summary-cell { display: table-cell; padding: 8px; width: 33%; text-align: center; }
        .summary-value { font-size: 18px; font-weight: bold; color: #2d3748; }
        .summary-label { font-size: 9px; color: #718096; }
        .earned { color: #38a169; }
        .unearned { color: #dd6b20; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 9px; }
        th { background: #4a5568; color: white; padding: 8px; text-align: left; }
        td { padding: 6px; border: 1px solid #e2e8f0; }
        tr:nth-child(even) { background: #f7fafc; }
        .amount { text-align: right; }
        .status-cleared { color: #38a169; font-weight: bold; }
        .status-pending { color: #dd6b20; }
        .total-row { background: #edf2f7 !important; font-weight: bold; }
        .footer { margin-top: 30px; text-align: center; color: #a0aec0; font-size: 8px; border-top: 1px solid #e2e8f0; padding-top: 10px; }
    </style>
</head>
<body>
    <h1>PDC Earned vs Unearned Report</h1>
    <p class="subtitle">Period: ' . $startDate . ' to ' . $endDate . '</p>
    
    <div class="summary-box">
        <div class="summary-grid">
            <div class="summary-row">
                <div class="summary-cell">
                    <div class="summary-value">' . number_format($summary['total_pdc_amount'], 2) . '</div>
                    <div class="summary-label">TOTAL PDC AMOUNT</div>
                    <div class="summary-label">(' . $summary['total_pdc_count'] . ' cheques)</div>
                </div>
                <div class="summary-cell">
                    <div class="summary-value earned">' . number_format($summary['earned_amount'], 2) . '</div>
                    <div class="summary-label">EARNED (CLEARED)</div>
                    <div class="summary-label">(' . $summary['earned_count'] . ' cheques - ' . $summary['earned_percentage'] . '%)</div>
                </div>
                <div class="summary-cell">
                    <div class="summary-value unearned">' . number_format($summary['unearned_amount'], 2) . '</div>
                    <div class="summary-label">UNEARNED (PENDING)</div>
                    <div class="summary-label">(' . $summary['unearned_count'] . ' cheques)</div>
                </div>
            </div>
        </div>
    </div>';

        // Earned cheques table
        if (!empty($report['earned']['cheques'])) {
            $html .= '<h2 class="earned">Earned Revenue (Cleared Cheques)</h2>
            <table>
                <thead>
                    <tr>
                        <th>Cheque #</th>
                        <th>Tenant</th>
                        <th>Property</th>
                        <th>Unit</th>
                        <th>Fee Item</th>
                        <th>Due Date</th>
                        <th>Cleared Date</th>
                        <th class="amount">Amount</th>
                    </tr>
                </thead>
                <tbody>';
            
            foreach ($report['earned']['cheques'] as $cheque) {
                $html .= '<tr>
                    <td>' . htmlspecialchars($cheque['cheque_number'] ?? '') . '</td>
                    <td>' . htmlspecialchars($cheque['tenant_name'] ?? '') . '</td>
                    <td>' . htmlspecialchars($cheque['property_name'] ?? '') . '</td>
                    <td>' . htmlspecialchars($cheque['unit_number'] ?? '') . '</td>
                    <td>' . htmlspecialchars($cheque['fee_item'] ?? '') . '</td>
                    <td>' . ($cheque['due_date'] ?? '') . '</td>
                    <td>' . ($cheque['clearance_date'] ?? '') . '</td>
                    <td class="amount">' . number_format($cheque['amount'], 2) . '</td>
                </tr>';
            }
            
            $html .= '<tr class="total-row">
                <td colspan="7">Total Earned</td>
                <td class="amount">' . number_format($report['earned']['total_amount'], 2) . '</td>
            </tr>
            </tbody></table>';
        }

        // Unearned cheques table
        if (!empty($report['unearned']['cheques'])) {
            $html .= '<h2 class="unearned">Unearned Revenue (Pending Cheques)</h2>
            <table>
                <thead>
                    <tr>
                        <th>Cheque #</th>
                        <th>Tenant</th>
                        <th>Property</th>
                        <th>Unit</th>
                        <th>Fee Item</th>
                        <th>Due Date</th>
                        <th>Status</th>
                        <th class="amount">Amount</th>
                    </tr>
                </thead>
                <tbody>';
            
            foreach ($report['unearned']['cheques'] as $cheque) {
                $html .= '<tr>
                    <td>' . htmlspecialchars($cheque['cheque_number'] ?? '') . '</td>
                    <td>' . htmlspecialchars($cheque['tenant_name'] ?? '') . '</td>
                    <td>' . htmlspecialchars($cheque['property_name'] ?? '') . '</td>
                    <td>' . htmlspecialchars($cheque['unit_number'] ?? '') . '</td>
                    <td>' . htmlspecialchars($cheque['fee_item'] ?? '') . '</td>
                    <td>' . ($cheque['due_date'] ?? '') . '</td>
                    <td class="status-pending">' . ucfirst($cheque['status'] ?? 'pending') . '</td>
                    <td class="amount">' . number_format($cheque['amount'], 2) . '</td>
                </tr>';
            }
            
            $html .= '<tr class="total-row">
                <td colspan="7">Total Unearned</td>
                <td class="amount">' . number_format($report['unearned']['total_amount'], 2) . '</td>
            </tr>
            </tbody></table>';
        }

        $html .= '<div class="footer">
            Generated on ' . now()->format('Y-m-d H:i:s') . ' | Property Management System
        </div>
</body>
</html>';

        return $html;
    }
}

