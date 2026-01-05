<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\AppliesAccessControl;
use App\Models\Payable;
use App\Models\PaymentCategory;
use App\Services\AccountingService;
use App\Models\FinanceAuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Payable Approval Controller - Approval Workflow Operations
 * 
 * Handles:
 * - submitForApproval() - Submit payable for approval
 * - approve() - Approve payable and create journal entry
 * - reject() - Reject payable with remarks
 * - updateStatus() - Update payable status
 * - getContractorBankAccounts() - Get contractor bank accounts for approval
 * 
 * Split from monolithic PayablesController for better maintainability
 */
class PayableApprovalController extends Controller
{
    use AppliesAccessControl;
    
    protected $accountingService;

    public function __construct(AccountingService $accountingService)
    {
        $this->accountingService = $accountingService;
    }

    /**
     * Submit payable for approval
     * 
     * @param Payable $payable
     * @return JsonResponse
     */
    public function submitForApproval(Payable $payable): JsonResponse
    {
        try {
            if (!$payable->canEdit()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Payment cannot be submitted - already in approval process'
                ], 400);
            }

            $payable->submitForApproval();

            FinanceAuditLog::create([
                'transaction_type' => 'PAYABLE',
                'transaction_id' => $payable->id,
                'action' => 'SUBMIT_FOR_APPROVAL',
                'user_id' => auth()->id(),
                'user_name' => auth()->user()->name ?? 'System',
                'details' => ['approval_status' => 'PENDING_APPROVAL'],
                'amount' => $payable->amount,
                'branch_id' => $payable->branch_id
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Payment submitted for approval',
                'data' => $payable->fresh()
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to submit payable for approval', [
                'payable_id' => $payable->id,
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to submit for approval',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Approve a payable
     * Creates journal entry and updates status
     * 
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function approve(Request $request, $id): JsonResponse
    {
        try {
            // Handle ID format (payable_123 or just 123)
            $realId = $id;
            if (str_starts_with($id, 'payable_')) {
                $realId = substr($id, 8);
            }
            
            $payable = Payable::find($realId);
            if (!$payable) {
                return response()->json([
                    'success' => false,
                    'message' => 'Payable not found'
                ], 404);
            }

            // Allow approval from DRAFT or PENDING_APPROVAL status
            if (!in_array($payable->approval_status, ['DRAFT', 'PENDING_APPROVAL'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Payment cannot be approved from current status: ' . $payable->approval_status
                ], 400);
            }

            DB::beginTransaction();

            // AUTO-ASSIGN debit account if not set (for dynamic payment categories)
            if (!$payable->debit_account_id && $payable->payment_for) {
                $this->autoAssignDebitAccount($payable);
            }

            $payable->approve(auth()->id(), $request->remarks ?? 'Approved');
            $payable->load(['contractor', 'debitAccount', 'creditAccount']);

            // IMPORTANT: Create journal entry ONLY when approved (financial impact)
            if ($payable->debit_account_id && $payable->credit_account_id) {
                try {
                    $journalEntry = $this->accountingService->createPayableJournalEntry($payable);
                    
                    if ($journalEntry) {
                        $payable->update(['journal_entry_id' => $journalEntry->id]);
                        
                        Log::info('Journal entry created for approved payable', [
                            'payable_id' => $payable->id,
                            'voucher_number' => $payable->voucher_number,
                            'journal_entry_id' => $journalEntry->id,
                            'journal_entry_number' => $journalEntry->entry_number,
                            'amount' => $payable->amount
                        ]);
                    }
                } catch (\Exception $jeError) {
                    Log::error('Failed to create journal entry for approved payable', [
                        'payable_id' => $payable->id,
                        'voucher_number' => $payable->voucher_number,
                        'error' => $jeError->getMessage()
                    ]);
                    // Don't fail the approval if journal entry fails
                }
            } else {
                Log::warning('Payable approved but missing GL accounts', [
                    'payable_id' => $payable->id,
                    'voucher_number' => $payable->voucher_number,
                    'debit_account_id' => $payable->debit_account_id,
                    'credit_account_id' => $payable->credit_account_id
                ]);
            }

            FinanceAuditLog::create([
                'transaction_type' => 'PAYABLE',
                'transaction_id' => $payable->id,
                'action' => 'APPROVE',
                'user_id' => auth()->id(),
                'user_name' => auth()->user()->name ?? 'System',
                'details' => [
                    'approval_status' => 'APPROVED',
                    'remarks' => $request->remarks ?? 'Approved'
                ],
                'amount' => $payable->amount,
                'branch_id' => $payable->branch_id
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Payment approved successfully. Financial impact has been applied to Chart of Accounts.',
                'data' => $payable->fresh()->load(['approver'])
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('Failed to approve payable', [
                'payable_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to approve payment',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reject a payable
     * 
     * @param Request $request
     * @param Payable $payable
     * @return JsonResponse
     */
    public function reject(Request $request, Payable $payable): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'remarks' => 'required|string|max:500'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Rejection remarks are required',
                    'errors' => $validator->errors()
                ], 422);
            }

            if ($payable->approval_status !== 'PENDING_APPROVAL') {
                return response()->json([
                    'success' => false,
                    'message' => 'Payment is not pending approval'
                ], 400);
            }

            $payable->reject(auth()->id(), $request->remarks);

            FinanceAuditLog::create([
                'transaction_type' => 'PAYABLE',
                'transaction_id' => $payable->id,
                'action' => 'REJECT',
                'user_id' => auth()->id(),
                'user_name' => auth()->user()->name ?? 'System',
                'details' => [
                    'approval_status' => 'REJECTED',
                    'remarks' => $request->remarks
                ],
                'amount' => $payable->amount,
                'branch_id' => $payable->branch_id
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Payment rejected',
                'data' => $payable->fresh()
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to reject payable', [
                'payable_id' => $payable->id,
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to reject payment',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update payable status
     * 
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function updateStatus(Request $request, $id): JsonResponse
    {
        try {
            $payable = Payable::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'status' => 'required|in:PENDING,PAID,CANCELLED',
                'remarks' => 'nullable|string|max:500'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            DB::beginTransaction();

            $oldStatus = $payable->status;
            $payable->status = $request->status;
            $payable->updated_by = auth()->id();
            
            if ($request->has('remarks')) {
                $payable->remarks = $request->remarks;
            }
            
            $payable->save();

            FinanceAuditLog::create([
                'transaction_type' => 'PAYABLE',
                'transaction_id' => $payable->id,
                'action' => 'UPDATE_STATUS',
                'user_id' => auth()->id(),
                'user_name' => auth()->user()->name ?? 'System',
                'details' => [
                    'old_status' => $oldStatus,
                    'new_status' => $request->status,
                    'remarks' => $request->remarks
                ],
                'amount' => $payable->amount,
                'branch_id' => $payable->branch_id
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Status updated successfully',
                'data' => $payable->fresh()
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('Failed to update payable status', [
                'payable_id' => $id,
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to update status',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get contractor bank accounts for approval process
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function getContractorBankAccounts(Request $request): JsonResponse
    {
        try {
            $contractorId = $request->contractor_id;
            
            if (!$contractorId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Contractor ID is required'
                ], 422);
            }

            $contractor = \App\Models\Contact::with('bankAccounts')
                ->where('id', $contractorId)
                ->where('contact_type', 'VENDOR')
                ->first();

            if (!$contractor) {
                return response()->json([
                    'success' => false,
                    'message' => 'Contractor not found'
                ], 404);
            }

            return response()->json([
                'success' => true,
                'data' => $contractor->bankAccounts
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch contractor bank accounts', [
                'contractor_id' => $request->contractor_id,
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch bank accounts',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Auto-assign debit account based on payment category
     * 
     * @param Payable $payable
     * @return void
     */
    protected function autoAssignDebitAccount(Payable $payable): void
    {
        // Convert payment_for to category name format
        $categoryName = str_replace('_', ' ', $payable->payment_for);
        $categoryName = ucwords(strtolower($categoryName));
        
        $paymentCategory = PaymentCategory::where('name', $categoryName)
            ->where('is_active', true)
            ->first();
        
        if ($paymentCategory) {
            $mappedAccount = $paymentCategory->getMappedAccount($payable->branch_id);
            if ($mappedAccount) {
                $payable->update(['debit_account_id' => $mappedAccount->id]);
                
                Log::info('Auto-assigned debit account for payment category', [
                    'payable_id' => $payable->id,
                    'category' => $categoryName,
                    'account' => $mappedAccount->account_code . ' - ' . $mappedAccount->account_name
                ]);
            } else {
                Log::warning('Payment category found but no mapped account', [
                    'payable_id' => $payable->id,
                    'category' => $categoryName,
                    'account_code' => $paymentCategory->account_code
                ]);
            }
        }
    }
}
