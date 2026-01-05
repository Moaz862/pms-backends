<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Leave;
use App\Models\HrContract;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class LeaveController extends Controller
{
    /**
     * Display a listing of leave requests
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            
            $query = Leave::with(['employee', 'creator', 'approver']);
            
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
                        'message' => 'No leave requests found'
                    ]);
                }
                
                // Filter leave requests by employee's city_id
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

            // Filter by leave type
            if ($request->has('leave_type')) {
                $query->where('leave_type', $request->leave_type);
            }

            // Filter by date range
            if ($request->has('start_date')) {
                $query->where('start_date', '>=', $request->start_date);
            }

            if ($request->has('end_date')) {
                $query->where('end_date', '<=', $request->end_date);
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('reason', 'like', "%{$search}%")
                      ->orWhereHas('employee', function($empQuery) use ($search) {
                          $empQuery->where('name', 'like', "%{$search}%");
                      });
                });
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'start_date');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            // Pagination
            $perPage = $request->get('per_page', 15);
            $leaves = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $leaves,
                'message' => 'Leave requests retrieved successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error retrieving leave requests: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created leave request
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'employee_id' => 'required|exists:contacts,id',
                'leave_type' => 'required|in:sick,casual,emergency,unpaid,other',
                'start_date' => 'required|date',
                'end_date' => 'required|date|after_or_equal:start_date',
                'days' => 'required|numeric|min:0.5',
                'reason' => 'required|string|max:1000',
                'status' => 'nullable|in:pending,approved,rejected',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            $leave = Leave::create([
                'employee_id' => $request->employee_id,
                'leave_type' => $request->leave_type,
                'start_date' => $request->start_date,
                'end_date' => $request->end_date,
                'days' => $request->days,
                'reason' => $request->reason,
                'status' => $request->status ?? 'pending',
                'created_by' => Auth::id(),
            ]);

            $leave->load(['employee', 'creator', 'approver']);

            return response()->json([
                'success' => true,
                'data' => $leave,
                'message' => 'Leave request created successfully'
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error creating leave request: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified leave request
     */
    public function show($id): JsonResponse
    {
        try {
            $leave = Leave::with(['employee', 'creator', 'approver'])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $leave,
                'message' => 'Leave request retrieved successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Leave request not found'
            ], 404);
        }
    }

    /**
     * Update the specified leave request
     */
    public function update(Request $request, $id): JsonResponse
    {
        try {
            $leave = Leave::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'leave_type' => 'sometimes|in:sick,casual,emergency,unpaid,other',
                'start_date' => 'sometimes|date',
                'end_date' => 'sometimes|date|after_or_equal:start_date',
                'days' => 'sometimes|numeric|min:0.5',
                'reason' => 'sometimes|string|max:1000',
                'status' => 'sometimes|in:pending,approved,rejected',
                'approved_by' => 'nullable|exists:users,id',
                'approved_at' => 'nullable|date',
                'rejection_reason' => 'nullable|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            $updateData = $request->only([
                'leave_type', 'start_date', 'end_date', 'days', 'reason', 'status',
                'approved_by', 'rejection_reason'
            ]);

            if ($request->has('status') && $request->status === 'approved') {
                $updateData['approved_at'] = now();
                if (!$request->has('approved_by')) {
                    $updateData['approved_by'] = Auth::id();
                }
            }

            $leave->update($updateData);
            $leave->load(['employee', 'creator', 'approver']);

            return response()->json([
                'success' => true,
                'data' => $leave,
                'message' => 'Leave request updated successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error updating leave request: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified leave request
     */
    public function destroy($id): JsonResponse
    {
        try {
            $leave = Leave::findOrFail($id);
            $leave->delete();

            return response()->json([
                'success' => true,
                'message' => 'Leave request deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error deleting leave request: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Approve leave request
     */
    public function approve(Request $request, $id): JsonResponse
    {
        try {
            $leave = Leave::findOrFail($id);

            if ($leave->status === 'approved') {
                return response()->json([
                    'success' => false,
                    'message' => 'Leave request is already approved'
                ], 409);
            }

            $leave->update([
                'status' => 'approved',
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);

            $leave->load(['employee', 'creator', 'approver']);

            return response()->json([
                'success' => true,
                'data' => $leave,
                'message' => 'Leave request approved successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error approving leave request: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reject leave request
     */
    public function reject(Request $request, $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'rejection_reason' => 'required|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            $leave = Leave::findOrFail($id);

            if ($leave->status === 'rejected') {
                return response()->json([
                    'success' => false,
                    'message' => 'Leave request is already rejected'
                ], 409);
            }

            $leave->update([
                'status' => 'rejected',
                'rejection_reason' => $request->rejection_reason,
            ]);

            $leave->load(['employee', 'creator', 'approver']);

            return response()->json([
                'success' => true,
                'data' => $leave,
                'message' => 'Leave request rejected successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error rejecting leave request: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get leave statistics
     */
    public function statistics(Request $request): JsonResponse
    {
        try {
            $query = Leave::query();

            if ($request->has('employee_id')) {
                $query->where('employee_id', $request->employee_id);
            }

            if ($request->has('year')) {
                $query->whereYear('start_date', $request->year);
            }

            $stats = [
                'total_requests' => $query->count(),
                'pending' => (clone $query)->where('status', 'pending')->count(),
                'approved' => (clone $query)->where('status', 'approved')->count(),
                'rejected' => (clone $query)->where('status', 'rejected')->count(),
                'total_days' => (clone $query)->where('status', 'approved')->sum('days'),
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
     * Get leave balance for an employee
     * Calculates accrued leave and used leave based on contract hire date
     */
    public function getLeaveBalance(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'employee_id' => 'required|exists:contacts,id',
                'as_of_date' => 'nullable|date',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            $employeeId = $request->employee_id;
            $asOfDate = $request->has('as_of_date') 
                ? Carbon::parse($request->as_of_date) 
                : Carbon::today();

            // Get the employee's contract (hire date)
            $contract = HrContract::where('employee_id', $employeeId)
                ->orderBy('contract_start_date', 'asc')
                ->first();

            if (!$contract) {
                return response()->json([
                    'success' => false,
                    'message' => 'No contract found for this employee'
                ], 404);
            }

            $hireDate = Carbon::parse($contract->contract_start_date);
            
            // Calculate accrued leave
            $accruedLeave = $this->calculateAccruedLeave($hireDate, $asOfDate);
            
            // Calculate used leave (working days from approved leaves)
            $usedLeave = $this->calculateUsedLeave($employeeId, $asOfDate);
            
            // Calculate balance
            $balance = $accruedLeave - $usedLeave;

            return response()->json([
                'success' => true,
                'data' => [
                    'employee_id' => $employeeId,
                    'hire_date' => $hireDate->format('Y-m-d'),
                    'as_of_date' => $asOfDate->format('Y-m-d'),
                    'accrued_leave' => round($accruedLeave, 2),
                    'used_leave' => round($usedLeave, 2),
                    'balance' => round($balance, 2),
                ],
                'message' => 'Leave balance retrieved successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error calculating leave balance: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Calculate accrued leave based on hire date
     * Accrual starts one full month after hire date
     * Each completed month from hire date → +2.5 days
     */
    private function calculateAccruedLeave(Carbon $hireDate, Carbon $asOfDate): float
    {
        // Accrual starts one full month after hire date
        $accrualStartDate = $hireDate->copy()->addMonth();
        
        // If as_of_date is before accrual start date, no leave has accrued
        if ($asOfDate->lt($accrualStartDate)) {
            return 0;
        }

        // Calculate completed months from accrual start date to as_of_date
        // We count full months only
        $monthsAccrued = $hireDate->diffInMonths($asOfDate);
        
        // Each completed month = 2.5 days
        return $monthsAccrued * 2.5;
    }

    /**
     * Calculate used leave (working days from approved leave requests)
     * Counts only working days (Mon-Fri) from approved leaves on or before as_of_date
     */
    private function calculateUsedLeave(string $employeeId, Carbon $asOfDate): float
    {
        // Get all approved leave requests for this employee on or before as_of_date
        $approvedLeaves = Leave::where('employee_id', $employeeId)
            ->where('status', 'approved')
            ->where('end_date', '<=', $asOfDate->format('Y-m-d'))
            ->get();

        $totalWorkingDays = 0;

        foreach ($approvedLeaves as $leave) {
            $startDate = Carbon::parse($leave->start_date);
            $endDate = Carbon::parse($leave->end_date);
            
            // Count working days (Mon-Fri) in the leave period
            $workingDays = $this->countWorkingDays($startDate, $endDate);
            $totalWorkingDays += $workingDays;
        }

        return $totalWorkingDays;
    }

    /**
     * Count working days (Monday to Friday) between two dates (inclusive)
     */
    private function countWorkingDays(Carbon $startDate, Carbon $endDate): int
    {
        $count = 0;
        $current = $startDate->copy();

        while ($current->lte($endDate)) {
            // Check if it's a weekday (Monday = 1, Friday = 5)
            if ($current->dayOfWeek >= Carbon::MONDAY && $current->dayOfWeek <= Carbon::FRIDAY) {
                $count++;
            }
            $current->addDay();
        }

        return $count;
    }
}

