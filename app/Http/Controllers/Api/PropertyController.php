<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePropertyRequest;
use App\Http\Requests\UpdatePropertyRequest;
use App\Http\Resources\PropertyCollection;
use App\Http\Resources\PropertyResource;
use App\Models\Property;
use App\Models\City;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PropertyController extends Controller
{
    /**
     * Display a listing of the resource with filtering, searching, and sorting.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            
            // Debug logging
            Log::info('PropertyController::index - User check', [
                'user' => $user ? $user->id : 'null',
                'authenticated' => auth()->check(),
                'guard' => auth()->getDefaultDriver()
            ]);
            
            $query = Property::query()
                ->with(['owner.bankAccounts', 'realEstate.bankAccounts', 'serviceProvider.bankAccounts', 'units', 'city.branch'])
                ->withCount([
                    'units',
                    'units as available_units_count' => function ($query) {
                        $query->where('status', 'VACANT');
                    }
                ]);

            // Apply city-based access control (only if user is authenticated)
            if ($user && $user instanceof \App\Models\User) {
                Log::info('PropertyController::index - User authenticated', [
                    'user_id' => $user->id,
                    'user_name' => $user->name
                ]);
                try {
                    // Load userRole relationship if not already loaded
                    if (!$user->relationLoaded('userRole')) {
                        $user->load('userRole');
                    }
                    
                    if (!$user->isSuperAdmin()) {
                        // Check if user is an Owner - if so, filter by their contact_id
                        if ($user->hasRole('owner') && $user->contact_id) {
                            Log::info('PropertyController::index - Owner user, filtering by contact_id', [
                                'user_id' => $user->id,
                                'contact_id' => $user->contact_id
                            ]);
                            $query->where('owner_id', $user->contact_id);
                        } else {
                            // For other non-super-admin users, apply city-based filtering
                        $accessibleCityIds = $user->getAccessibleCityIds();
                        
                        Log::info('PropertyController::index - City filtering', [
                            'user_id' => $user->id,
                            'accessible_city_ids' => $accessibleCityIds,
                            'city_count' => count($accessibleCityIds)
                        ]);
                        
                        if (empty($accessibleCityIds)) {
                            // User has no cities assigned, return empty result
                            Log::warning('PropertyController::index - User has no accessible cities', [
                                'user_id' => $user->id
                            ]);
                            return response()->json([
                                'success' => true,
                                'message' => 'Properties retrieved successfully',
                                'data' => new PropertyCollection(
                                    Property::query()->whereRaw('1 = 0')->paginate(10)
                                ),
                            ]);
                        }
                        
                        $query->whereIn('city_id', $accessibleCityIds);
                        Log::info('PropertyController::index - Applied city filter', [
                            'city_ids' => $accessibleCityIds,
                            'query_sql' => $query->toSql()
                        ]);
                        }
                    } else {
                        Log::info('PropertyController::index - Super admin, showing all properties');
                    }
                } catch (\Exception $e) {
                    Log::warning('Error applying city filter: ' . $e->getMessage(), [
                        'user_id' => $user->id ?? 'unknown',
                        'exception' => $e
                    ]);
                    // If there's an error with filtering, return empty result for security
                    return response()->json([
                        'success' => true,
                        'message' => 'Properties retrieved successfully',
                        'data' => new PropertyCollection(
                            Property::query()->whereRaw('1 = 0')->paginate(10)
                        ),
                    ]);
                }
            } else {
                // No authenticated user - return empty result for security
                Log::warning('PropertyController::index - No authenticated user', [
                    'auth_check' => auth()->check(),
                    'user' => $user ? 'exists but wrong type' : 'null'
                ]);
                return response()->json([
                    'success' => true,
                    'message' => 'Properties retrieved successfully',
                    'data' => new PropertyCollection(
                        Property::query()->whereRaw('1 = 0')->paginate(10)
                    ),
                ]);
            }

            // Apply filters
            $this->applyFilters($query, $request);

            // Apply search
            if ($request->filled('search')) {
                $query->search($request->search);
            }

            // Apply sorting
            $this->applySorting($query, $request);

            // Get per_page with default and max limit
            $perPage = min($request->get('per_page', 10), 100);

            // Paginate results
            $properties = $query->paginate($perPage);
            
            Log::info('PropertyController::index - Query results', [
                'total_properties' => $properties->total(),
                'current_page' => $properties->currentPage(),
                'per_page' => $properties->perPage()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Properties retrieved successfully',
                'data' => new PropertyCollection($properties),
            ]);

        } catch (\Exception $e) {
            Log::error('Error fetching properties: ' . $e->getMessage(), [
                'exception' => $e,
                'trace' => $e->getTraceAsString(),
                'user' => auth()->user() ? auth()->user()->id : 'not authenticated'
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve properties',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while fetching properties'
            ], 500);
        }
    }

    /**
     * Store a newly created property in storage.
     */
    public function store(StorePropertyRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();

            $property = Property::create($request->validated());

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Property created successfully',
                'data' => new PropertyResource($property->load('owner.bankAccounts', 'units')),
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error creating property: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to create property',
                'error' => 'An error occurred while creating the property'
            ], 500);
        }
    }

    /**
     * Display the specified property with relationships.
     */
    public function show(string $id): JsonResponse
    {
        try {
            $property = Property::with(['owner.bankAccounts', 'realEstate.bankAccounts', 'serviceProvider.bankAccounts', 'units'])
                ->withCount([
                    'units',
                    'units as available_units_count' => function ($query) {
                        $query->where('status', 'VACANT');
                    }
                ])
                ->where('id', $id)
                ->firstOrFail();

            return response()->json([
                'success' => true,
                'message' => 'Property retrieved successfully',
                'data' => new PropertyResource($property),
            ]);

        } catch (ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Property not found',
                'error' => 'The requested property could not be found'
            ], 404);

        } catch (\Exception $e) {
            Log::error('Error fetching property: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve property',
                'error' => 'An error occurred while fetching the property'
            ], 500);
        }
    }

    /**
     * Update the specified property in storage.
     */
    public function update(UpdatePropertyRequest $request, string $id): JsonResponse
    {
        try {
            DB::beginTransaction();

            $property = Property::findOrFail($id);
            $property->update($request->validated());

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Property updated successfully',
                'data' => new PropertyResource($property->load(['owner.bankAccounts', 'realEstate.bankAccounts', 'serviceProvider.bankAccounts'])),
            ]);

        } catch (ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Property not found',
                'error' => 'The requested property could not be found'
            ], 404);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error updating property: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to update property',
                'error' => 'An error occurred while updating the property'
            ], 500);
        }
    }

    /**
     * Remove the specified property from storage (soft delete).
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            DB::beginTransaction();

            $property = Property::findOrFail($id);
            $property->delete(); // This performs soft delete

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Property deleted successfully',
            ]);

        } catch (ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Property not found',
                'error' => 'The requested property could not be found'
            ], 404);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error deleting property: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete property',
                'error' => 'An error occurred while deleting the property'
            ], 500);
        }
    }

    /**
     * Apply filters to the query based on request parameters.
     */
    private function applyFilters($query, Request $request): void
    {
        // Filter by type
        if ($request->filled('type')) {
            $query->ofType($request->type);
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->withStatus($request->status);
        }

        // Filter by city - use city_id instead of string city field
        if ($request->filled('city') && $request->get('city') !== '') {
            $cityFilter = $request->get('city');
            $user = auth()->user();
            
            // If city filter is numeric, treat it as city_id
            if (is_numeric($cityFilter)) {
                $cityId = (int)$cityFilter;
                
                // If user is authenticated and not super admin, ensure city is accessible
                if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                    $accessibleCityIds = $user->getAccessibleCityIds();
                    if (in_array($cityId, $accessibleCityIds)) {
                        $query->where('city_id', $cityId);
                    } else {
                        // City not accessible, return empty
                        $query->whereRaw('1 = 0');
                    }
                } else {
                    // Super admin or no user - apply filter normally
                    $query->where('city_id', $cityId);
                }
            } else {
                // City filter is a string (city name), find city_id
                $city = City::whereRaw('LOWER(TRIM(name)) = LOWER(?)', [trim($cityFilter)])->first();
                if ($city) {
                    $cityId = $city->id;
                    
                    // If user is authenticated and not super admin, ensure city is accessible
                    if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                        $accessibleCityIds = $user->getAccessibleCityIds();
                        if (in_array($cityId, $accessibleCityIds)) {
                            $query->where('city_id', $cityId);
                        } else {
                            // City not accessible, return empty
                            $query->whereRaw('1 = 0');
                        }
                    } else {
                        // Super admin or no user - apply filter normally
                        $query->where('city_id', $cityId);
                    }
                } else {
                    // City not found, return empty
                    $query->whereRaw('1 = 0');
                }
            }
        }

        // Filter by owner
        if ($request->filled('owner_id')) {
            $query->ownedBy($request->owner_id);
        }

        // Filter by active status
        if ($request->filled('is_active')) {
            $isActive = filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN);
            $query->where('is_active', $isActive);
        }

        // Filter by price range
        if ($request->filled('min_price') || $request->filled('max_price')) {
            $query->priceRange($request->min_price, $request->max_price);
        }

        // Filter by area range
        if ($request->filled('min_area') || $request->filled('max_area')) {
            $query->areaRange($request->min_area, $request->max_area);
        }

        // Filter by amenities
        if ($request->filled('amenities')) {
            $amenities = is_array($request->amenities) 
                ? $request->amenities 
                : explode(',', $request->amenities);
            $query->hasAmenities($amenities);
        }

        // Filter by country
        if ($request->filled('country')) {
            $query->where('country', $request->country);
        }

        // Filter by state
        if ($request->filled('state')) {
            $query->where('state', $request->state);
        }

        // Filter by year built range
        if ($request->filled('min_year') || $request->filled('max_year')) {
            if ($request->filled('min_year')) {
                $query->where('year_built', '>=', $request->min_year);
            }
            if ($request->filled('max_year')) {
                $query->where('year_built', '<=', $request->max_year);
            }
        }

        // Filter properties with vacant units (if units relationship exists)
        if ($request->filled('has_vacant_units') && filter_var($request->has_vacant_units, FILTER_VALIDATE_BOOLEAN)) {
            // This would require the Units model and relationship to be implemented
            // $query->whereHas('units', function ($q) {
            //     $q->where('status', 'vacant');
            // });
        }
    }

    /**
     * Apply sorting to the query based on request parameters.
     */
    private function applySorting($query, Request $request): void
    {
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');

        // Validate sort direction
        $sortOrder = in_array(strtolower($sortOrder), ['asc', 'desc']) ? $sortOrder : 'desc';

        // Define allowed sort columns for security
        $allowedSorts = [
            'name',
            'reference',
            'type',
            'city',
            'country',
            'status',
            'market_value',
            'purchase_price',
            'total_area',
            'built_up_area',
            'year_built',
            'created_at',
            'updated_at',
        ];

        if (in_array($sortBy, $allowedSorts)) {
            $query->orderBy($sortBy, $sortOrder);
        } else {
            // Default sorting
            $query->orderBy('created_at', 'desc');
        }

        // Secondary sort by name for consistent results
        if ($sortBy !== 'name') {
            $query->orderBy('name', 'asc');
        }
    }
}
