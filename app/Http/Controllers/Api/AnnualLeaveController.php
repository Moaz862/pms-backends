<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\AnnualLeave;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;

class AnnualLeaveController extends Controller
{
    /**
     * Display a listing of annual leave records
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            
            $query = AnnualLeave::with(['employee']);
            
            // Apply city-based access control via employee relationship
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                $accessibleCityIds = $user->getAccessibleCityIds();
                
                if (empty($accessibleCityIds)) {
                    // User has no cities assigned, return empty result
                    return response()->json([
                        'success' => true,
                        'data' => [
                            'data' => [],
                            'current_page' => 1,
                            'last_page' => 1,
                            'per_page' => 15,
                            'total' => 0
                        ],
                        'message' => 'No annual leave records found'
                    ]);
                }
                
                // Filter annual leave by employee's city_id
                $query->whereHas('employee', function($q) use ($accessibleCityIds) {
                    $q->whereIn('city_id', $accessibleCityIds);
                });
            }

            // Filter by employee
            if ($request->has('employee_id')) {
                $query->where('employee_id', $request->employee_id);
            }

            // Filter by year
            if ($request->has('year')) {
                $query->where('year', $request->year);
            }

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->whereHas('employee', function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('employee_id', 'like', "%{$search}%");
                });
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'year');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            // Pagination
            $perPage = $request->get('per_page', 15);
            $annualLeaves = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $annualLeaves,
                'message' => 'Annual leave records retrieved successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error retrieving annual leave records: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created annual leave record
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'employee_id' => 'required|exists:contacts,id',
                'year' => 'required|integer|min:2000|max:2100',
                'total_days' => 'required|numeric|min:0',
                'used_days' => 'nullable|numeric|min:0',
                'remaining_days' => 'nullable|numeric|min:0',
                'status' => 'nullable|in:active,expired',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Check if annual leave already exists for this employee and year
            $existing = AnnualLeave::where('employee_id', $request->employee_id)
                ->where('year', $request->year)
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => false,
                    'message' => 'Annual leave record already exists for this employee and year'
                ], 409);
            }

            $usedDays = $request->used_days ?? 0;
            $remainingDays = $request->remaining_days ?? ($request->total_days - $usedDays);

            $annualLeave = AnnualLeave::create([
                'employee_id' => $request->employee_id,
                'year' => $request->year,
                'total_days' => $request->total_days,
                'used_days' => $usedDays,
                'remaining_days' => $remainingDays,
                'status' => $request->status ?? 'active',
                'created_by' => Auth::id(),
            ]);

            $annualLeave->load('employee');

            return response()->json([
                'success' => true,
                'data' => $annualLeave,
                'message' => 'Annual leave record created successfully'
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error creating annual leave record: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified annual leave record
     */
    public function show($id): JsonResponse
    {
        try {
            $annualLeave = AnnualLeave::with(['employee'])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $annualLeave,
                'message' => 'Annual leave record retrieved successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Annual leave record not found'
            ], 404);
        }
    }

    /**
     * Update the specified annual leave record
     */
    public function update(Request $request, $id): JsonResponse
    {
        try {
            $annualLeave = AnnualLeave::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'year' => 'sometimes|integer|min:2000|max:2100',
                'total_days' => 'sometimes|numeric|min:0',
                'used_days' => 'nullable|numeric|min:0',
                'remaining_days' => 'nullable|numeric|min:0',
                'status' => 'sometimes|in:active,expired',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            $updateData = $request->only(['year', 'total_days', 'used_days', 'status']);

            // Recalculate remaining days if total_days or used_days changed
            if ($request->has('total_days') || $request->has('used_days')) {
                $totalDays = $request->get('total_days', $annualLeave->total_days);
                $usedDays = $request->get('used_days', $annualLeave->used_days);
                $updateData['remaining_days'] = $totalDays - $usedDays;
            }

            $annualLeave->update($updateData);
            $annualLeave->load('employee');

            return response()->json([
                'success' => true,
                'data' => $annualLeave,
                'message' => 'Annual leave record updated successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error updating annual leave record: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified annual leave record
     */
    public function destroy($id): JsonResponse
    {
        try {
            $annualLeave = AnnualLeave::findOrFail($id);
            $annualLeave->delete();

            return response()->json([
                'success' => true,
                'message' => 'Annual leave record deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error deleting annual leave record: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get annual leave statistics
     */
    public function statistics(Request $request): JsonResponse
    {
        try {
            $query = AnnualLeave::query();

            if ($request->has('employee_id')) {
                $query->where('employee_id', $request->employee_id);
            }

            if ($request->has('year')) {
                $query->where('year', $request->year);
            }

            $stats = [
                'total_records' => $query->count(),
                'total_allocated_days' => (clone $query)->sum('total_days'),
                'total_used_days' => (clone $query)->sum('used_days'),
                'total_remaining_days' => (clone $query)->sum('remaining_days'),
                'active' => (clone $query)->where('status', 'active')->count(),
                'expired' => (clone $query)->where('status', 'expired')->count(),
            ];

            return response()->json([
                'success' => true,
                'data' => $stats,
                'message' => 'Statistics retrieved successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error retrieving statistics: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update used days (when leave is approved)
     */
    public function updateUsedDays(Request $request, $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'days' => 'required|numeric|min:0',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            $annualLeave = AnnualLeave::findOrFail($id);

            $newUsedDays = $annualLeave->used_days + $request->days;

            if ($newUsedDays > $annualLeave->total_days) {
                return response()->json([
                    'success' => false,
                    'message' => 'Used days cannot exceed total allocated days'
                ], 422);
            }

            $annualLeave->update([
                'used_days' => $newUsedDays,
                'remaining_days' => $annualLeave->total_days - $newUsedDays,
            ]);

            $annualLeave->load('employee');

            return response()->json([
                'success' => true,
                'data' => $annualLeave,
                'message' => 'Used days updated successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error updating used days: ' . $e->getMessage()
            ], 500);
        }
    }
}

