<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SecurityDepositDeduction;
use App\Services\SecurityDepositService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

class SecurityDepositDeductionsController extends Controller
{
    protected SecurityDepositService $securityDepositService;

    public function __construct(SecurityDepositService $securityDepositService)
    {
        $this->securityDepositService = $securityDepositService;
    }

    /**
     * Display a listing of deduction requests
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $filters = $request->only([
                'status', 'deposit_id', 'deduction_type', 'search', 'per_page'
            ]);

            $deductions = $this->securityDepositService->getDeductionRequests($filters);

            return response()->json([
                'success' => true,
                'data' => $deductions->items(),
                'pagination' => [
                    'current_page' => $deductions->currentPage(),
                    'last_page' => $deductions->lastPage(),
                    'per_page' => $deductions->perPage(),
                    'total' => $deductions->total()
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch deduction requests',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created deduction request
     */
    public function store(Request $request): JsonResponse
    {
        // Debug logging
        \Log::info('Deduction request received', [
            'data' => $request->all(),
            'headers' => $request->headers->all()
        ]);
        
        $validator = Validator::make($request->all(), [
            'deposit_id' => 'required|exists:security_deposits,id',
            'deduction_type' => 'required|in:DAMAGE_REPAIR,CLEANING_FEE,UNPAID_UTILITIES,LATE_FEES,BREACH_OF_CONTRACT,OTHER',
            'amount' => 'required|numeric|min:0.01',
            'reason' => 'required|string|max:1000',
            'maintenance_request_id' => 'nullable|exists:maintenance_requests,id',
            'related_payable_id' => 'nullable|exists:payables,id',
        ]);

        if ($validator->fails()) {
            \Log::error('Deduction validation failed', [
                'errors' => $validator->errors()->toArray(),
                'request_data' => $request->all()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $deposit = \App\Models\SecurityDeposit::findOrFail($request->deposit_id);
            
            $deduction = $this->securityDepositService->requestDeduction(
                $deposit,
                $request->deduction_type,
                $request->amount,
                $request->reason,
                $request->maintenance_request_id,
                $request->related_payable_id
            );

            return response()->json([
                'success' => true,
                'message' => 'Deduction request created successfully',
                'data' => $deduction->load(['deposit', 'maintenanceRequest', 'relatedPayable'])
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create deduction request',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified deduction request
     */
    public function show(string $id): JsonResponse
    {
        try {
            $deduction = SecurityDepositDeduction::with([
                'deposit.contract.property',
                'deposit.tenant',
                'maintenanceRequest',
                'relatedPayable',
                'approver',
                'creator',
                'updater'
            ])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $deduction
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Deduction request not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified deduction request
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'nullable|string|max:1000',
            'amount' => 'nullable|numeric|min:0.01',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $deduction = SecurityDepositDeduction::findOrFail($id);
            
            if ($deduction->status !== 'PENDING') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot update non-pending deduction request'
                ], 400);
            }

            $deduction->update([
                'reason' => $request->reason ?? $deduction->reason,
                'amount' => $request->amount ?? $deduction->amount,
                'updated_by' => auth()->id()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Deduction request updated successfully',
                'data' => $deduction->fresh()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update deduction request',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Approve a deduction request
     */
    public function approve(Request $request, string $id): JsonResponse
    {
        // Debug logging
        \Log::info('Approving deduction request', [
            'deduction_id' => $id,
            'request_data' => $request->all(),
            'headers' => $request->headers->all()
        ]);
        
        $validator = Validator::make($request->all(), [
            'approval_notes' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            \Log::error('Deduction approval validation failed', [
                'deduction_id' => $id,
                'errors' => $validator->errors()->toArray(),
                'request_data' => $request->all()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $deduction = SecurityDepositDeduction::findOrFail($id);
            $approver = auth()->user();
            
            $this->securityDepositService->approveDeduction(
                $deduction, 
                $approver, 
                $request->approval_notes
            );

            return response()->json([
                'success' => true,
                'message' => 'Deduction request approved successfully',
                'data' => $deduction->fresh()->load(['deposit', 'approver'])
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to approve deduction request',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reject a deduction request
     */
    public function reject(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'rejection_notes' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $deduction = SecurityDepositDeduction::findOrFail($id);
            $rejector = auth()->user();
            
            $this->securityDepositService->rejectDeduction(
                $deduction, 
                $rejector, 
                $request->rejection_notes
            );

            return response()->json([
                'success' => true,
                'message' => 'Deduction request rejected successfully',
                'data' => $deduction->fresh()->load(['deposit', 'approver'])
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to reject deduction request',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified deduction request
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $deduction = SecurityDepositDeduction::findOrFail($id);
            
            if ($deduction->status !== 'PENDING') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete non-pending deduction request'
                ], 400);
            }

            $deduction->delete();

            return response()->json([
                'success' => true,
                'message' => 'Deduction request deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete deduction request',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get deduction types
     */
    public function getDeductionTypes(): JsonResponse
    {
        $types = [
            'MAINTENANCE' => 'Maintenance',
            'DAMAGE' => 'Damage',
            'CLEANING' => 'Cleaning',
            'UNPAID_RENT' => 'Unpaid Rent',
            'PENALTY' => 'Penalty',
            'UTILITIES' => 'Utilities',
            'OTHER' => 'Other',
        ];

        return response()->json([
            'success' => true,
            'data' => $types
        ]);
    }
}
