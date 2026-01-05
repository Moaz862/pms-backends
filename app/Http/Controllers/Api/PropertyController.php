<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePropertyRequest;
use App\Http\Requests\UpdatePropertyRequest;
use App\Http\Resources\PropertyCollection;
use App\Http\Resources\PropertyResource;
use App\Models\Property;
use App\Models\City;
use App\Models\ChartOfAccount;
use App\Services\PropertyBankAccountService;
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
                ->with(['owner.bankAccounts', 'realEstate.bankAccounts', 'serviceProvider.bankAccounts', 'units', 'city.branch', 'bankAccount'])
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
            $property = Property::with(['owner.bankAccounts', 'realEstate.bankAccounts', 'serviceProvider.bankAccounts', 'units', 'ownerRevenueAccount', 'bankAccount'])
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
                'data' => new PropertyResource($property->load(['owner.bankAccounts', 'realEstate.bankAccounts', 'serviceProvider.bankAccounts', 'bankAccount'])),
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
                // City filter is a string (city name), find matching city IDs (partial match)
                $cities = City::where('name', 'LIKE', '%' . $cityFilter . '%')->get();
                
                if ($cities->isNotEmpty()) {
                    $cityIds = $cities->pluck('id')->toArray();
                    
                    // If user is authenticated and not super admin, filter by accessible cities
                    if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                        $accessibleCityIds = $user->getAccessibleCityIds();
                        
                        // Intersect matching cities with accessible cities
                        $allowedCityIds = array_intersect($cityIds, $accessibleCityIds);
                        
                        if (!empty($allowedCityIds)) {
                            $query->whereIn('city_id', array_values($allowedCityIds));
                        } else {
                            // No accessible cities match the search, return empty
                            $query->whereRaw('1 = 0');
                        }
                    } else {
                        // Super admin or no user - apply filter normally
                        $query->whereIn('city_id', $cityIds);
                    }
                } else {
                    // No cities found matching the search, return empty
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

    /**
     * Create a new bank account for a property.
     * POST /properties/{id}/create-bank-account
     * 
     * @param Property $property
     * @param Request $request
     * @param PropertyBankAccountService $bankAccountService
     * @return JsonResponse
     */
    public function createBankAccount(Property $property, Request $request, PropertyBankAccountService $bankAccountService): JsonResponse
    {
        try {
            $user = auth()->user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized',
                    'error' => 'User not authenticated'
                ], 401);
            }

            // Get user's branch - use default branch or from request
            $branchId = $request->input('branch_id') ?? $user->getDefaultBranchId();
            
            if (!$branchId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Branch not found',
                    'error' => 'User has no assigned branch'
                ], 400);
            }

            // Check if user has access to this branch
            if (!$user->isSuperAdmin() && !$user->hasAccessToBranch($branchId)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Access denied',
                    'error' => 'You do not have access to this branch'
                ], 403);
            }

            // Create or get existing bank account
            $bankAccount = $bankAccountService->getOrCreateForBranch($property, $branchId);
            
            if (!$bankAccount) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to create bank account',
                    'error' => 'Could not create bank account. Ensure property has an owner and COA is properly configured.'
                ], 500);
            }

            // Assign the bank account to the property
            $property->bank_account_id = $bankAccount->id;
            $property->save();

            return response()->json([
                'success' => true,
                'message' => 'Bank account created and assigned successfully',
                'data' => [
                    'id' => $bankAccount->id,
                    'name' => $bankAccount->account_name,
                    'code' => $bankAccount->account_code,
                    'branch_id' => $bankAccount->branch_id
                ]
            ], 201);

        } catch (\Exception $e) {
            Log::error('Error creating bank account for property: ' . $e->getMessage(), [
                'property_id' => $property->id,
                'exception' => $e
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create bank account',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    /**
     * Get available bank accounts for a branch.
     * GET /properties/bank-accounts
     * 
     * @param Request $request
     * @param PropertyBankAccountService $bankAccountService
     * @return JsonResponse
     */
    public function getBankAccounts(Request $request, PropertyBankAccountService $bankAccountService): JsonResponse
    {
        try {
            $user = auth()->user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized',
                    'error' => 'User not authenticated'
                ], 401);
            }

            // Get branch_id from request or user's default branch
            $branchId = $request->input('branch_id') ?? $user->getDefaultBranchId();
            
            // For super admin without specific branch, get all bank accounts
            if (!$branchId && $user->isSuperAdmin()) {
                // Get all bank accounts across all branches
                $bankAccounts = \App\Models\ChartOfAccount::where('account_type', 'asset')
                    ->where('is_active', true)
                    ->where(function($q) {
                        $q->where('account_name', 'like', '%Bank%')
                          ->orWhere('account_code', 'like', '1010-%');
                    })
                    ->whereNotNull('parent_account_id')
                    ->orderBy('account_name')
                    ->get();
                    
                return response()->json([
                    'success' => true,
                    'message' => 'Bank accounts retrieved successfully',
                    'data' => $bankAccounts->map(function ($account) {
                        return [
                            'id' => $account->id,
                            'name' => $account->account_name,
                            'code' => $account->account_code,
                            'branch_id' => $account->branch_id
                        ];
                    })
                ]);
            }
            
            if (!$branchId) {
                return response()->json([
                    'success' => true,
                    'message' => 'No branch specified',
                    'data' => []
                ]);
            }

            // Check if user has access to this branch
            if (!$user->isSuperAdmin() && !$user->hasAccessToBranch($branchId)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Access denied',
                    'error' => 'You do not have access to this branch'
                ], 403);
            }

            // Get bank accounts for the branch
            $bankAccounts = $bankAccountService->getBankAccountsForBranch($branchId);

            return response()->json([
                'success' => true,
                'message' => 'Bank accounts retrieved successfully',
                'data' => $bankAccounts->map(function ($account) {
                    return [
                        'id' => $account->id,
                        'name' => $account->account_name,
                        'code' => $account->account_code,
                        'branch_id' => $account->branch_id
                    ];
                })
            ]);

        } catch (\Exception $e) {
            Log::error('Error fetching bank accounts: ' . $e->getMessage(), [
                'exception' => $e
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve bank accounts',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    /**
     * Assign an existing bank account to a property.
     * PUT /properties/{id}/assign-bank-account
     * 
     * @param Property $property
     * @param Request $request
     * @return JsonResponse
     */
    public function assignBankAccount(Property $property, Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized',
                    'error' => 'User not authenticated'
                ], 401);
            }

            $request->validate([
                'bank_account_id' => 'nullable|integer|exists:chart_of_accounts,id'
            ]);

            $bankAccountId = $request->input('bank_account_id');

            // If bank_account_id is null, remove the assignment
            if ($bankAccountId === null) {
                $property->bank_account_id = null;
                $property->save();

                return response()->json([
                    'success' => true,
                    'message' => 'Bank account removed from property',
                    'data' => new PropertyResource($property->load('bankAccount'))
                ]);
            }

            // Verify the bank account exists and user has access
            $bankAccount = ChartOfAccount::find($bankAccountId);
            
            if (!$bankAccount) {
                return response()->json([
                    'success' => false,
                    'message' => 'Bank account not found',
                    'error' => 'The specified bank account does not exist'
                ], 404);
            }

            // Check branch access
            if (!$user->isSuperAdmin() && $bankAccount->branch_id && !$user->hasAccessToBranch($bankAccount->branch_id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Access denied',
                    'error' => 'You do not have access to this bank account\'s branch'
                ], 403);
            }

            // Assign the bank account
            $property->bank_account_id = $bankAccountId;
            $property->save();

            return response()->json([
                'success' => true,
                'message' => 'Bank account assigned successfully',
                'data' => new PropertyResource($property->load('bankAccount'))
            ]);

        } catch (\Exception $e) {
            Log::error('Error assigning bank account to property: ' . $e->getMessage(), [
                'property_id' => $property->id,
                'exception' => $e
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to assign bank account',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }
}
