<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class AttendanceController extends Controller
{
    /**
     * Display a listing of attendance records
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            
            $query = Attendance::with(['employee']);
            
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
                        'message' => 'No attendance records found'
                    ]);
                }
                
                // Filter attendance by employee's city_id
                $query->whereHas('employee', function($q) use ($accessibleCityIds) {
                    $q->whereIn('city_id', $accessibleCityIds);
                });
            }

            // Filter by employee
            if ($request->has('employee_id')) {
                $query->where('employee_id', $request->employee_id);
            }

            // Filter by date range
            if ($request->has('date_from')) {
                $query->whereDate('date', '>=', $request->date_from);
            }

            if ($request->has('date_to')) {
                $query->whereDate('date', '<=', $request->date_to);
            }

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Filter by date
            if ($request->has('date')) {
                $query->whereDate('date', $request->date);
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
            $sortBy = $request->get('sort_by', 'date');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            // Pagination
            $perPage = $request->get('per_page', 15);
            $attendance = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $attendance,
                'message' => 'Attendance records retrieved successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error retrieving attendance records: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created attendance record
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'employee_id' => 'required|exists:contacts,id',
                'date' => 'required|date',
                'check_in' => 'nullable|date_format:H:i',
                'check_out' => 'nullable|date_format:H:i|after:check_in',
                'status' => 'required|in:present,absent,late,early_leave,on_leave',
                'notes' => 'nullable|string|max:1000',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Check if attendance already exists for this employee and date
            $existing = Attendance::where('employee_id', $request->employee_id)
                ->whereDate('date', $request->date)
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => false,
                    'message' => 'Attendance record already exists for this date'
                ], 409);
            }

            $attendance = Attendance::create([
                'employee_id' => $request->employee_id,
                'date' => $request->date,
                'check_in' => $request->check_in,
                'check_out' => $request->check_out,
                'status' => $request->status,
                'notes' => $request->notes,
                'created_by' => Auth::id(),
            ]);

            $attendance->load('employee');

            return response()->json([
                'success' => true,
                'data' => $attendance,
                'message' => 'Attendance record created successfully'
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error creating attendance record: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified attendance record
     */
    public function show($id): JsonResponse
    {
        try {
            $attendance = Attendance::with(['employee'])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $attendance,
                'message' => 'Attendance record retrieved successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Attendance record not found'
            ], 404);
        }
    }

    /**
     * Update the specified attendance record
     */
    public function update(Request $request, $id): JsonResponse
    {
        try {
            $attendance = Attendance::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'date' => 'sometimes|date',
                'check_in' => 'nullable|date_format:H:i',
                'check_out' => 'nullable|date_format:H:i|after:check_in',
                'status' => 'sometimes|in:present,absent,late,early_leave,on_leave',
                'notes' => 'nullable|string|max:1000',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            $attendance->update($request->only([
                'date', 'check_in', 'check_out', 'status', 'notes'
            ]));

            $attendance->load('employee');

            return response()->json([
                'success' => true,
                'data' => $attendance,
                'message' => 'Attendance record updated successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error updating attendance record: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified attendance record
     */
    public function destroy($id): JsonResponse
    {
        try {
            $attendance = Attendance::findOrFail($id);
            $attendance->delete();

            return response()->json([
                'success' => true,
                'message' => 'Attendance record deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error deleting attendance record: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get attendance statistics
     */
    public function statistics(Request $request): JsonResponse
    {
        try {
            $query = Attendance::query();

            // Filter by date range
            if ($request->has('date_from')) {
                $query->whereDate('date', '>=', $request->date_from);
            }

            if ($request->has('date_to')) {
                $query->whereDate('date', '<=', $request->date_to);
            }

            // Filter by employee
            if ($request->has('employee_id')) {
                $query->where('employee_id', $request->employee_id);
            }

            $stats = [
                'total_records' => $query->count(),
                'present' => (clone $query)->where('status', 'present')->count(),
                'absent' => (clone $query)->where('status', 'absent')->count(),
                'late' => (clone $query)->where('status', 'late')->count(),
                'early_leave' => (clone $query)->where('status', 'early_leave')->count(),
                'on_leave' => (clone $query)->where('status', 'on_leave')->count(),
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
     * Check in an employee
     */
    public function checkIn(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'employee_id' => 'required|exists:contacts,id',
                'date' => 'nullable|date',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            $date = $request->date ?? Carbon::today()->toDateString();
            $checkInTime = Carbon::now()->format('H:i');

            // Check if already checked in
            $existing = Attendance::where('employee_id', $request->employee_id)
                ->whereDate('date', $date)
                ->first();

            if ($existing && $existing->check_in) {
                return response()->json([
                    'success' => false,
                    'message' => 'Employee already checked in for this date'
                ], 409);
            }

            if ($existing) {
                $existing->update([
                    'check_in' => $checkInTime,
                    'status' => 'present',
                ]);
                $attendance = $existing->fresh(['employee']);
            } else {
                $attendance = Attendance::create([
                    'employee_id' => $request->employee_id,
                    'date' => $date,
                    'check_in' => $checkInTime,
                    'status' => 'present',
                    'created_by' => Auth::id(),
                ]);
                $attendance->load('employee');
            }

            return response()->json([
                'success' => true,
                'data' => $attendance,
                'message' => 'Check-in recorded successfully'
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error recording check-in: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Check out an employee
     */
    public function checkOut(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'employee_id' => 'required|exists:contacts,id',
                'date' => 'nullable|date',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            $date = $request->date ?? Carbon::today()->toDateString();
            $checkOutTime = Carbon::now()->format('H:i');

            $attendance = Attendance::where('employee_id', $request->employee_id)
                ->whereDate('date', $date)
                ->firstOrFail();

            if ($attendance->check_out) {
                return response()->json([
                    'success' => false,
                    'message' => 'Employee already checked out for this date'
                ], 409);
            }

            $attendance->update([
                'check_out' => $checkOutTime,
            ]);

            $attendance->load('employee');

            return response()->json([
                'success' => true,
                'data' => $attendance,
                'message' => 'Check-out recorded successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error recording check-out: ' . $e->getMessage()
            ], 500);
        }
    }
}

