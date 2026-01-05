<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UnitCollection;
use App\Http\Resources\UnitResource;
use App\Http\Requests\StoreUnitRequest;
use App\Http\Requests\UpdateUnitRequest;
use App\Models\Unit;
use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

class UnitController extends Controller
{
    /**
     * Display a listing of units.
     * Can be filtered by property_id and other parameters.
     */
    public function index(Request $request, $property = null)
    {
        try {
            $user = auth()->user();
            
            \Log::info('UnitController::index - User check', [
                'user' => $user ? $user->id : 'null',
                'authenticated' => auth()->check(),
                'guard' => auth()->getDefaultDriver()
            ]);
            
            // Load property with city, country, address and type information
            $query = Unit::with('property:id,name,reference,city,city_id,country,address,type');

            // Apply city-based access control (only if user is authenticated)
            if ($user && $user instanceof \App\Models\User) {
                try {
                    // Load userRole relationship if not already loaded
                    if (!$user->relationLoaded('userRole')) {
                        $user->load('userRole');
                    }
                    
                    \Log::info('UnitController::index - User authenticated', [
                        'user_id' => $user->id,
                        'user_name' => $user->name,
                        'is_super_admin' => $user->isSuperAdmin()
                    ]);
                    
                    if (!$user->isSuperAdmin()) {
                        // Check if user is an Owner - if so, filter by their contact_id (via property owner_id)
                        if ($user->hasRole('owner') && $user->contact_id) {
                            \Log::info('UnitController::index - Owner user, filtering by contact_id', [
                                'user_id' => $user->id,
                                'contact_id' => $user->contact_id
                            ]);
                            // Filter units by property's owner_id
                            $query->whereHas('property', function($q) use ($user) {
                                $q->where('owner_id', $user->contact_id);
                            });
                        } else {
                            // For other non-super-admin users, apply city-based filtering
                        $accessibleCityIds = $user->getAccessibleCityIds();
                        
                        \Log::info('UnitController::index - City filtering', [
                            'user_id' => $user->id,
                            'accessible_city_ids' => $accessibleCityIds,
                            'city_count' => count($accessibleCityIds)
                        ]);
                        
                        if (empty($accessibleCityIds)) {
                            // User has no cities assigned, return empty result
                            \Log::warning('UnitController::index - User has no accessible cities', [
                                'user_id' => $user->id
                            ]);
                            return new UnitCollection(
                                Unit::query()->whereRaw('1 = 0')->paginate(15)
                            );
                        }
                        
                        // Filter units by property's city_id
                        $query->whereHas('property', function($q) use ($accessibleCityIds) {
                            $q->whereIn('city_id', $accessibleCityIds);
                        });
                        
                        \Log::info('UnitController::index - Applied city filter', [
                            'city_ids' => $accessibleCityIds
                        ]);
                        }
                    } else {
                        \Log::info('UnitController::index - Super admin, showing all units');
                    }
                } catch (\Exception $e) {
                    \Log::warning('Error applying city filter to units: ' . $e->getMessage(), [
                        'user_id' => $user->id ?? 'unknown',
                        'exception' => $e,
                        'trace' => $e->getTraceAsString()
                    ]);
                    // If there's an error with filtering, return empty result for security
                    return new UnitCollection(
                        Unit::query()->whereRaw('1 = 0')->paginate(15)
                    );
                }
            } else {
                // No authenticated user - return empty result for security
                \Log::warning('UnitController::index - No authenticated user', [
                    'auth_check' => auth()->check(),
                    'user' => $user ? 'exists but wrong type' : 'null'
                ]);
                return new UnitCollection(
                    Unit::query()->whereRaw('1 = 0')->paginate(15)
                );
            }

            // Filter by property if specified (either as route parameter or query parameter)
            $propertyId = $property ?: $request->get('property_id');
            
            if ($propertyId) {
                // Verify property exists
                if (!Property::where('id', $propertyId)->exists()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Property not found',
                        'error' => 'PROPERTY_NOT_FOUND'
                    ], 404);
                }
                
                $query->forProperty($propertyId);
            }

            // Search functionality
            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('unit_number', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%")
                      ->orWhereHas('property', function ($propQuery) use ($search) {
                          $propQuery->where('name', 'like', "%{$search}%");
                      });
                });
            }

            // Filter by unit type
            if ($request->filled('type')) {
                $types = is_array($request->type) ? $request->type : [$request->type];
                $query->whereIn('type', $types);
            }

            // Filter by status
            if ($request->filled('status')) {
                $statuses = is_array($request->status) ? $request->status : [$request->status];
                $query->whereIn('status', $statuses);
            }

            // Filter by area range
            if ($request->filled('min_area')) {
                $query->where('area', '>=', $request->min_area);
            }
            if ($request->filled('max_area')) {
                $query->where('area', '<=', $request->max_area);
            }

            // Filter by bedrooms
            if ($request->filled('bedrooms')) {
                $bedrooms = is_array($request->bedrooms) ? $request->bedrooms : [$request->bedrooms];
                $query->whereIn('bedrooms', $bedrooms);
            }

            // Filter by bathrooms
            if ($request->filled('bathrooms')) {
                $bathrooms = is_array($request->bathrooms) ? $request->bathrooms : [$request->bathrooms];
                $query->whereIn('bathrooms', $bathrooms);
            }

            // Filter by floor
            if ($request->filled('floor')) {
                $floors = is_array($request->floor) ? $request->floor : [$request->floor];
                $query->whereIn('floor', $floors);
            }

            // Filter by furnished status
            if ($request->filled('is_furnished')) {
                $query->where('is_furnished', filter_var($request->is_furnished, FILTER_VALIDATE_BOOLEAN));
            }

            // Filter by active status (default to active only)
            $includeInactive = $request->filled('include_inactive') && 
                              filter_var($request->include_inactive, FILTER_VALIDATE_BOOLEAN);
            if (!$includeInactive) {
                $query->active();
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'unit_number');
            $sortOrder = $request->get('sort_order', 'asc');
            
            $allowedSorts = ['unit_number', 'type', 'status', 'area', 'floor', 'created_at', 'updated_at'];
            if (in_array($sortBy, $allowedSorts)) {
                $query->orderBy($sortBy, $sortOrder);
            } else {
                $query->orderBy('unit_number', 'asc');
            }

            // Pagination
            $perPage = min($request->get('limit', 15), 100); // Max 100 items per page
            $units = $query->paginate($perPage);
            
            \Log::info('UnitController::index - Query results', [
                'total_units' => $units->total(),
                'current_page' => $units->currentPage(),
                'per_page' => $units->perPage(),
                'count' => $units->count()
            ]);

            return new UnitCollection($units);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch units',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created unit.
     */
    public function store(StoreUnitRequest $request)
    {
        try {
            $validatedData = $request->validated();

            // Verify property exists
            $property = Property::find($validatedData['property_id']);
            if (!$property) {
                return response()->json([
                    'success' => false,
                    'message' => 'Property not found',
                    'error' => 'PROPERTY_NOT_FOUND'
                ], 404);
            }

            $unit = Unit::create($validatedData);
            $unit->load('property:id,name,reference');

            return response()->json([
                'success' => true,
                'message' => 'Unit created successfully',
                'data' => new UnitResource($unit)
            ], 201);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create unit',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified unit.
     */
    public function show(string $id)
    {
        try {
            $unit = Unit::with('property')->findOrFail($id);
            
            return response()->json([
                'success' => true,
                'data' => new UnitResource($unit)
            ]);

        } catch (ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unit not found',
                'error' => 'UNIT_NOT_FOUND'
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch unit',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update the specified unit.
     */
    public function update(UpdateUnitRequest $request, string $id)
    {
        try {
            $unit = Unit::findOrFail($id);
            $validatedData = $request->validated();

            // If property_id is being changed, verify new property exists
            if (isset($validatedData['property_id']) && $validatedData['property_id'] !== $unit->property_id) {
                $property = Property::find($validatedData['property_id']);
                if (!$property) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Property not found',
                        'error' => 'PROPERTY_NOT_FOUND'
                    ], 404);
                }
            }

            $unit->update($validatedData);
            $unit->load('property:id,name,reference');

            return response()->json([
                'success' => true,
                'message' => 'Unit updated successfully',
                'data' => new UnitResource($unit)
            ]);

        } catch (ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unit not found',
                'error' => 'UNIT_NOT_FOUND'
            ], 404);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update unit',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified unit (soft delete).
     */
    public function destroy(string $id)
    {
        try {
            $unit = Unit::findOrFail($id);
            $unit->delete(); // Soft delete

            return response()->json([
                'success' => true,
                'message' => 'Unit deleted successfully'
            ]);

        } catch (ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unit not found',
                'error' => 'UNIT_NOT_FOUND'
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete unit',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get units summary/statistics for a property.
     */
    public function summary(Request $request)
    {
        try {
            $query = Unit::query();
            
            // Filter by property if specified
            if ($request->filled('property_id')) {
                $propertyId = $request->property_id;
                
                // Verify property exists
                if (!Property::where('id', $propertyId)->exists()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Property not found',
                        'error' => 'PROPERTY_NOT_FOUND'
                    ], 404);
                }
                
                $query->forProperty($propertyId);
            }

            $query->active(); // Only active units

            // Get counts by status
            $statusCounts = $query->selectRaw('status, count(*) as count')
                                 ->groupBy('status')
                                 ->pluck('count', 'status')
                                 ->toArray();

            // Get counts by type
            $typeCounts = $query->selectRaw('type, count(*) as count')
                               ->groupBy('type')
                               ->pluck('count', 'type')
                               ->toArray();

            // Get area statistics
            $areaStats = $query->selectRaw('
                AVG(area) as average_area,
                SUM(area) as total_area,
                MIN(area) as min_area,
                MAX(area) as max_area
            ')->first();

            $totalUnits = array_sum($statusCounts);
            $occupancyRate = $totalUnits > 0 ? 
                (($statusCounts['occupied'] ?? 0) / $totalUnits) * 100 : 0;

            return response()->json([
                'success' => true,
                'data' => [
                    'total_units' => $totalUnits,
                    'vacant_units' => $statusCounts['vacant'] ?? 0,
                    'occupied_units' => $statusCounts['occupied'] ?? 0,
                    'reserved_units' => $statusCounts['reserved'] ?? 0,
                    'units_for_rent' => $statusCounts['for_rent'] ?? 0,
                    'units_for_sale' => $statusCounts['for_sale'] ?? 0,
                    'units_under_maintenance' => $statusCounts['under_maintenance'] ?? 0,
                    'units_by_type' => $typeCounts,
                    'units_by_status' => $statusCounts,
                    'occupancy_rate' => round($occupancyRate, 2),
                    'average_area' => round($areaStats->average_area ?? 0, 2),
                    'total_area' => round($areaStats->total_area ?? 0, 2),
                    'min_area' => $areaStats->min_area ?? 0,
                    'max_area' => $areaStats->max_area ?? 0,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to get units summary',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
