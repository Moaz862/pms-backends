<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Shift;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;

class ShiftController extends Controller
{
    /**
     * Display a listing of shifts
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            
            $query = Shift::query();
            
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
                        'message' => 'No shifts found'
                    ]);
                }
                
                // Filter shifts by employee's city_id
                $query->whereHas('employee', function($q) use ($accessibleCityIds) {
                    $q->whereIn('city_id', $accessibleCityIds);
                });
            }

            // Filter by employee
            if ($request->has('employee_id')) {
                $query->where('employee_id', $request->employee_id);
            }

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Filter by date range
            if ($request->has('date_from')) {
                $query->where('start_date', '>=', $request->date_from);
            }

            if ($request->has('date_to')) {
                $query->where('end_date', '<=', $request->date_to);
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%");
                });
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'start_date');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            // Load relationships
            $query->with(['employee', 'creator']);

            // Pagination
            $perPage = $request->get('per_page', 15);
            $shifts = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $shifts,
                'message' => 'Shifts retrieved successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error retrieving shifts: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created shift
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'employee_id' => 'required|exists:contacts,id',
                'name' => 'required|string|max:255',
                'start_time' => 'required|date_format:H:i',
                'end_time' => 'required|date_format:H:i',
                'start_date' => 'required|date',
                'end_date' => 'nullable|date|after_or_equal:start_date',
                'description' => 'nullable|string|max:1000',
                'status' => 'nullable|in:active,inactive',
            ]);

            // Custom validation: end_time must be after start_time only if same day
            $validator->after(function ($validator) use ($request) {
                $startDate = $request->get('start_date');
                $endDate = $request->get('end_date') ?? $startDate;
                $startTime = $request->get('start_time');
                $endTime = $request->get('end_time');
                
                // If same day, end_time must be after start_time
                if ($startDate === $endDate) {
                    $startMinutes = $this->timeToMinutes($startTime);
                    $endMinutes = $this->timeToMinutes($endTime);
                    
                    if ($endMinutes <= $startMinutes) {
                        $validator->errors()->add(
                            'end_time',
                            'The end time must be after the start time for same day shifts. For overnight shifts, please set a different end date.'
                        );
                    }
                }
            });

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            $shift = Shift::create([
                'employee_id' => $request->employee_id,
                'name' => $request->name,
                'start_time' => $request->start_time,
                'end_time' => $request->end_time,
                'start_date' => $request->start_date,
                'end_date' => $request->end_date ?? $request->start_date,
                'description' => $request->description,
                'status' => $request->status ?? 'active',
                'created_by' => Auth::id(),
            ]);

            $shift->load(['employee', 'creator']);

            return response()->json([
                'success' => true,
                'data' => $shift,
                'message' => 'Shift created successfully'
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error creating shift: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified shift
     */
    public function show($id): JsonResponse
    {
        try {
            $shift = Shift::with(['employee', 'creator'])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $shift,
                'message' => 'Shift retrieved successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Shift not found'
            ], 404);
        }
    }

    /**
     * Update the specified shift
     */
    public function update(Request $request, $id): JsonResponse
    {
        try {
            $shift = Shift::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'name' => 'sometimes|string|max:255',
                'start_time' => 'sometimes|date_format:H:i',
                'end_time' => 'sometimes|date_format:H:i|after:start_time',
                'start_date' => 'sometimes|date',
                'end_date' => 'nullable|date|after_or_equal:start_date',
                'description' => 'nullable|string|max:1000',
                'status' => 'sometimes|in:active,inactive',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            $shift->update($request->only([
                'name', 'start_time', 'end_time', 'start_date', 'end_date', 'description', 'status'
            ]));

            $shift->load(['employee', 'creator']);

            return response()->json([
                'success' => true,
                'data' => $shift,
                'message' => 'Shift updated successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error updating shift: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified shift
     */
    public function destroy($id): JsonResponse
    {
        try {
            $shift = Shift::findOrFail($id);
            $shift->delete();

            return response()->json([
                'success' => true,
                'message' => 'Shift deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error deleting shift: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get shift statistics
     */
    public function statistics(Request $request): JsonResponse
    {
        try {
            $query = Shift::query();

            if ($request->has('employee_id')) {
                $query->where('employee_id', $request->employee_id);
            }

            $stats = [
                'total_shifts' => $query->count(),
                'active' => (clone $query)->where('status', 'active')->count(),
                'inactive' => (clone $query)->where('status', 'inactive')->count(),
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
     * Convert time string (H:i) to minutes
     */
    private function timeToMinutes(string $time): int
    {
        $parts = explode(':', $time);
        return (int)$parts[0] * 60 + (int)($parts[1] ?? 0);
    }
}

