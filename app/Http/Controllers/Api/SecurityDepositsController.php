<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SecurityDeposit;
use App\Models\SecurityDepositDeduction;
use App\Services\SecurityDepositService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

class SecurityDepositsController extends Controller
{
    protected SecurityDepositService $securityDepositService;

    public function __construct(SecurityDepositService $securityDepositService)
    {
        $this->securityDepositService = $securityDepositService;
    }

    /**
     * Display a listing of security deposits
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $filters = $request->only([
                'status', 'contract_id', 'tenant_id', 'search', 
                'date_from', 'date_to', 'per_page'
            ]);

            $deposits = $this->securityDepositService->getDeposits($filters);

            return response()->json([
                'success' => true,
                'data' => $deposits->items(),
                'pagination' => [
                    'current_page' => $deposits->currentPage(),
                    'last_page' => $deposits->lastPage(),
                    'per_page' => $deposits->perPage(),
                    'total' => $deposits->total()
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch security deposits',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created security deposit
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'receipt_voucher_id' => 'required|exists:financial_vouchers,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $receipt = \App\Models\FinancialVoucher::find($request->receipt_voucher_id);
            $deposit = $this->securityDepositService->createFromReceipt($receipt);

            return response()->json([
                'success' => true,
                'message' => 'Security deposit created successfully',
                'data' => $deposit->load(['contract', 'tenant', 'receiptVoucher'])
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create security deposit',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified security deposit
     */
    public function show(string $id): JsonResponse
    {
        try {
            $deposit = SecurityDeposit::with([
                'contract.property',
                'tenant',
                'receiptVoucher',
                'refundPayable',
                'deductions.relatedPayable',
                'deductions.maintenanceRequest',
                'creator',
                'updater'
            ])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $deposit
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Security deposit not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified security deposit
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'notes' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $deposit = SecurityDeposit::findOrFail($id);
            
            $deposit->update([
                'notes' => $request->notes,
                'updated_by' => auth()->id()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Security deposit updated successfully',
                'data' => $deposit->fresh()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update security deposit',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified security deposit
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $deposit = SecurityDeposit::findOrFail($id);
            
            if ($deposit->status !== 'ACTIVE') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete non-active security deposit'
                ], 400);
            }

            $deposit->delete();

            return response()->json([
                'success' => true,
                'message' => 'Security deposit deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete security deposit',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Process refund for security deposit
     */
    public function processRefund(Request $request, string $id): JsonResponse
    {
        try {
            $deposit = SecurityDeposit::findOrFail($id);
            $processor = auth()->user();
            
            $payable = $this->securityDepositService->processRefund($deposit, $processor);

            return response()->json([
                'success' => true,
                'message' => 'Security deposit refund processed successfully',
                'data' => [
                    'deposit' => $deposit->fresh(),
                    'payable' => $payable
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to process refund',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get statistics for security deposits
     */
    public function statistics(): JsonResponse
    {
        try {
            $stats = [
                'total_deposits' => SecurityDeposit::count(),
                'active_deposits' => SecurityDeposit::active()->count(),
                'refunded_deposits' => SecurityDeposit::refunded()->count(),
                'forfeited_deposits' => SecurityDeposit::forfeited()->count(),
                'total_amount_held' => SecurityDeposit::active()->sum('current_balance'),
                'total_deductions' => SecurityDepositDeduction::approved()->sum('amount'),
                'pending_deductions' => SecurityDepositDeduction::pending()->count(),
            ];

            return response()->json([
                'success' => true,
                'data' => $stats
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch statistics',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
