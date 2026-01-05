<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class CityController extends Controller
{
    /**
     * Get all cities
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = City::with('branch');

            // Filter by active status
            if ($request->has('active')) {
                $query->where('is_active', filter_var($request->active, FILTER_VALIDATE_BOOLEAN));
            }

            // Search
            if ($request->has('search')) {
                $query->where(function($q) use ($request) {
                    $q->where('name', 'like', '%' . $request->search . '%')
                      ->orWhere('code', 'like', '%' . $request->search . '%');
                });
            }

            $cities = $query->orderBy('name')->get();

            return response()->json([
                'success' => true,
                'data' => $cities
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch cities',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get user's accessible cities
     */
    public function getUserCities(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            if ($user->isSuperAdmin()) {
                $cities = City::active()->orderBy('name')->get();
            } else {
                $cities = $user->cities()->where('cities.is_active', true)->orderBy('cities.name')->get();
            }

            return response()->json([
                'success' => true,
                'data' => $cities
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch user cities',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get cities for a specific user (Super Admin only)
     */
    public function getUserCitiesById(Request $request, $userId): JsonResponse
    {
        try {
            $user = User::with('cities')->findOrFail($userId);
            
            return response()->json([
                'success' => true,
                'data' => $user->cities
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch user cities',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Create city (Super Admin only)
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'country' => 'required|string|max:255',
            'code' => 'required|string|max:10|unique:cities',
            'branch_id' => 'nullable|exists:branches,id',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $data = $request->all();
            
            // Auto-generate code if not provided
            if (empty($data['code'])) {
                $cityName = preg_replace('/\s+/', '', $data['name']); // Remove spaces
                $code = strtoupper(substr($cityName, 0, 3));
                
                // If code is less than 3 characters, pad it
                if (strlen($code) < 3) {
                    $code = str_pad($code, 3, 'X', STR_PAD_RIGHT);
                }
                
                // Ensure code is unique
                $originalCode = $code;
                $counter = 1;
                while (City::where('code', $code)->exists()) {
                    $code = substr($originalCode, 0, 2) . $counter;
                    $counter++;
                    if ($counter > 9) {
                        $code = substr($originalCode, 0, 1) . $counter;
                    }
                }
                
                $data['code'] = $code;
            }

            $city = City::create($data);

            return response()->json([
                'success' => true,
                'message' => 'City created successfully',
                'data' => $city
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create city',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update city (Super Admin only)
     */
    public function update(Request $request, $id): JsonResponse
    {
        $city = City::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => 'string|max:255',
            'country' => 'string|max:255',
            'code' => 'string|max:10|unique:cities,code,' . $id,
            'branch_id' => 'nullable|exists:branches,id',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $city->update($request->all());

            return response()->json([
                'success' => true,
                'message' => 'City updated successfully',
                'data' => $city
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update city',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete city (Super Admin only)
     */
    public function destroy($id): JsonResponse
    {
        try {
            $city = City::findOrFail($id);
            
            // Check if city has properties
            if ($city->properties()->count() > 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete city with existing properties'
                ], 400);
            }

            $city->delete();

            return response()->json([
                'success' => true,
                'message' => 'City deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete city',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Assign cities to user (Super Admin only)
     */
    public function assignCitiesToUser(Request $request, $userId): JsonResponse
    {
        Log::info('CityController::assignCitiesToUser - Request received', [
            'user_id' => $userId,
            'request_data' => $request->all(),
            'city_ids' => $request->city_ids
        ]);

        $validator = Validator::make($request->all(), [
            'city_ids' => 'required|array',
            'city_ids.*' => 'exists:cities,id',
        ]);

        if ($validator->fails()) {
            Log::warning('CityController::assignCitiesToUser - Validation failed', [
                'errors' => $validator->errors()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $user = User::findOrFail($userId);
            
            Log::info('CityController::assignCitiesToUser - Before sync', [
                'user_id' => $user->id,
                'current_cities' => $user->cities()->pluck('cities.id')->toArray(),
                'new_cities' => $request->city_ids
            ]);

            $syncResult = $user->cities()->sync($request->city_ids);
            
            Log::info('CityController::assignCitiesToUser - After sync', [
                'sync_result' => $syncResult,
                'updated_cities' => $user->cities()->pluck('cities.id')->toArray()
            ]);

            // Refresh the user to get updated relationship
            $user->load('cities');

            return response()->json([
                'success' => true,
                'message' => 'Cities assigned successfully',
                'data' => $user->cities
            ]);
        } catch (\Exception $e) {
            Log::error('CityController::assignCitiesToUser - Exception', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to assign cities',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
