<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payable;
use App\Models\FinancialVoucher;
use App\Models\Contact;
use App\Models\Property;
use App\Models\Unit;
use App\Services\AccountingService;
use App\Models\FinanceAuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PayablesController extends Controller
{
    protected $accountingService;

    public function __construct(AccountingService $accountingService)
    {
        $this->accountingService = $accountingService;
    }
    
    /**
     * Helper method to apply branch filtering
     */
    private function applyBranchFilter($query, $request, $user = null)
    {
        if (!$user) {
            $user = auth()->user();
        }
        
        if (!$user) {
            return $query;
        }
        
        // Super admins see all branches
        if ($user->isSuperAdmin()) {
            return $query;
        }
        
        // Get user's accessible branch IDs
        $accessibleBranchIds = $user->getAccessibleBranchIds();
        
        if (empty($accessibleBranchIds)) {
            // User has no branch access, return empty result
            $query->whereRaw('1 = 0');
        } else {
            // Filter by accessible branches
            $query->whereIn('branch_id', $accessibleBranchIds);
        }
        
        return $query;
    }
    
    /**
     * Get branch_id from property or user's default branch
     */
    private function getBranchIdForPayable($propertyId = null): ?int
    {
        // Try to get branch from property's city
        if ($propertyId) {
            $property = \App\Models\Property::with('city.branch')->find($propertyId);
            if ($property) {
                // Use getRelation to access the relationship, not the attribute
                $cityRelation = $property->getRelation('city');
                if ($cityRelation && $cityRelation->branch) {
                    return $cityRelation->branch->id;
                }
            }
        }
        
        // Fallback to user's default branch
        $user = auth()->user();
        if ($user && method_exists($user, 'getDefaultBranchId')) {
            return $user->getDefaultBranchId();
        }
        
        return null;
    }
    
    /**
     * Display a listing of payables
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            
            // Fetch from Payables table
            $payablesQuery = Payable::with(['contractor', 'property', 'unit', 'creator', 'updater']);
            
            // Apply branch filtering
            $this->applyBranchFilter($payablesQuery, $request, $user);

            // Apply filters to Payables
            if ($request->has('status') && $request->status !== 'ALL') {
                $payablesQuery->where('status', $request->status);
            }

            if ($request->has('payment_type') && $request->payment_type !== 'ALL') {
                $payablesQuery->where('payment_type', $request->payment_type);
            }

            if ($request->has('payment_for') && $request->payment_for !== 'ALL') {
                $payablesQuery->where('payment_for', $request->payment_for);
            }

            if ($request->has('contractor_id')) {
                $payablesQuery->where('contractor_id', $request->contractor_id);
            }

            if ($request->has('search')) {
                $search = $request->search;
                $payablesQuery->where(function($q) use ($search) {
                    $q->where('voucher_number', 'like', "%{$search}%")
                      ->orWhere('receipt_number', 'like', "%{$search}%")
                      ->orWhere('remarks', 'like', "%{$search}%")
                      ->orWhere('pay_to', 'like', "%{$search}%")
                      ->orWhereHas('contractor', function($subQ) use ($search) {
                          $subQ->where('name', 'like', "%{$search}%");
                      });
                });
            }

            // Date range filter for Payables
            if ($request->has('start_date') && $request->has('end_date')) {
                $payablesQuery->whereBetween('payment_date', [$request->start_date, $request->end_date]);
            }

            $payables = $payablesQuery->orderBy('created_at', 'desc')->get();

            // Transform Payables
            $payablesData = $payables->map(function($payable) {
                // Determine payee name: Contractor Name OR pay_to field
                $payeeName = $payable->contractor ? $payable->contractor->name : ($payable->pay_to ?? 'Unknown');
                
                return [
                    'id' => $payable->id, // Removed prefix to be cleaner, or keep 'payable_' if frontend expects string IDs
                    // Keeping 'payable_' prefix might be safer if frontend relies on string IDs from previous implementation, 
                    // but since we are separating, let's stick to simple IDs or standard source if needed.
                    // User asked for separation, so simpler might be better, but let's check frontend parsing.
                    // Previous implementation used 'payable_' prefix. Let's keep a flexible structure.
                    'id_display' => $payable->id, 
                    'source' => 'payable',
                    'voucher_number' => $payable->voucher_number,
                    'receipt_number' => $payable->receipt_number,
                    'contractor' => [
                        'id' => $payable->contractor_id,
                        'name' => $payeeName
                    ],
                    'payment_date' => $payable->payment_date,
                    'amount' => $payable->amount,
                    'payment_type' => $payable->payment_type,
                    'cheque_number' => $payable->cheque_number,
                    'invoice_number' => $payable->invoice_number,
                    'payment_for' => $payable->payment_for,
                    'property' => $payable->property ? [
                        'id' => $payable->property->id,
                        'name' => $payable->property->name
                    ] : null,
                    'unit' => $payable->unit ? [
                        'id' => $payable->unit->id,
                        'unit_number' => $payable->unit->unit_number
                    ] : null,
                    'bank_account' => $payable->bank_account,
                    'remarks' => $payable->remarks,
                    'status' => $payable->status,
                    'creator' => $payable->creator ? [
                        'id' => $payable->creator->id,
                        'name' => $payable->creator->name
                    ] : null,
                    'created_at' => $payable->created_at,
                    'updated_at' => $payable->updated_at
                ];
            });

            // Pagination (manual slicing since we used get(), or we can use paginate() directly)
            // Using logic from previous implementation for consistency
            $perPage = $request->get('per_page', 15);
            $currentPage = $request->get('page', 1);
            $total = $payablesData->count();
            $offset = ($currentPage - 1) * $perPage;
            $paginatedData = $payablesData->slice($offset, $perPage)->values();

            return response()->json([
                'success' => true,
                'data' => $paginatedData,
                'pagination' => [
                    'current_page' => (int) $currentPage,
                    'last_page' => (int) ceil($total / $perPage),
                    'per_page' => (int) $perPage,
                    'total' => $total
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('Payables index error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch payables',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created payable
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'contractor_id' => 'nullable|exists:contacts,id',
            'pay_to' => 'nullable|string|max:255',
            'payment_date' => 'required|date',
            'amount' => 'required|numeric|min:0',
            'payment_type' => 'required|in:CHEQUE,CASH,BANK_TRANSFER',
            'cheque_number' => 'nullable|string|max:50',
            'bank_transfer_number' => 'nullable|string|max:255',
            'payment_for' => 'required|in:GENERAL,BUILDING_EXPENSES,OFFICE_EXPENSES,ADVANCE_PAYMENT,BANK_DEPOSIT,OWNER_PAYMENTS,PETTY_CASH_FEEDING,REFUND_TO_CUSTOMER,DEBT_NOTE_ADJUSTMENT,ADJUSTMENT,SUPPLIER_PAYMENTS,CASH_FEEDING,CASH_TRANSFER',
            'property_id' => 'nullable|exists:properties,id',
            'unit_id' => 'nullable|exists:units,id',
            'bank_account' => 'nullable|string|max:255',
            'remarks' => 'nullable|string',
            'handed_over_to' => 'nullable|string|max:255',
            'status' => 'nullable|in:PENDING,PAID',
            'owner_account_id' => 'nullable|exists:chart_of_accounts,id',
            'owner_account_name' => 'nullable|string|max:255',
            'invoice_number' => 'nullable|string|max:100',
            'contract_id' => 'nullable|exists:contracts,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            DB::beginTransaction();

            $data = $request->all();
            $data['voucher_number'] = Payable::generateVoucherNumber();
            $data['receipt_number'] = Payable::generateReceiptNumber();
            $data['created_by'] = auth()->id();
            
            // Auto-assign branch_id from property or user's default branch
            if (!isset($data['branch_id']) || empty($data['branch_id'])) {
                $data['branch_id'] = $this->getBranchIdForPayable($data['property_id'] ?? null);
            }
            
            // Ensure payment_date is properly formatted
            if (isset($data['payment_date'])) {
                $data['payment_date'] = \Carbon\Carbon::parse($data['payment_date'])->format('Y-m-d');
            }
            
            // If owner_account_id is provided for OWNER_PAYMENTS, use it as credit_account_id
            if ($request->payment_for === 'OWNER_PAYMENTS' && $request->owner_account_id) {
                $data['credit_account_id'] = $request->owner_account_id;
                Log::info('Using owner account for payment', [
                    'owner_account_id' => $request->owner_account_id,
                    'owner_account_name' => $request->owner_account_name
                ]);
            }

            // Map from_account_id and to_account_id to debit_account_id and credit_account_id if provided
            if ($request->has('from_account_id') && $request->from_account_id) {
                $data['debit_account_id'] = $request->from_account_id;
            }
            if ($request->has('to_account_id') && $request->to_account_id) {
                $data['credit_account_id'] = $request->to_account_id;
            }
            
            // Set default approval_status to DRAFT if not provided
            if (!isset($data['approval_status'])) {
                $data['approval_status'] = 'DRAFT';
            }
            
            $payable = Payable::create($data);
            $payable->load(['contractor', 'property', 'unit', 'creator', 'updater', 'debitAccount', 'creditAccount', 'vendorPayableAccount']);

            // IMPORTANT: Only create journal entry if payment is APPROVED
            // No financial impact unless approved
            if ($payable->approval_status === 'APPROVED' && $payable->debit_account_id && $payable->debitAccount) {
                try {
                    $contractorName = $payable->contractor ? $payable->contractor->name : 'Unknown';
                    $journalEntry = $this->accountingService->createJournalEntry(
                        'PAYABLE',
                        $payable->id,
                        "Payment to {$contractorName} - {$payable->voucher_number}",
                        $payable->payment_date
                    );

                    // Add debit line (expense account)
                    $this->accountingService->addJournalEntryLine(
                        $journalEntry,
                        $payable->debitAccount,
                        $payable->amount,
                        0,
                        "Payment for {$payable->payment_for}"
                    );

                    // Add credit line - use vendor payable account if exists, otherwise use payment method account
                    $creditAccount = $payable->vendorPayableAccount ?: $payable->creditAccount;
                    if (!$creditAccount) {
                        // Fallback: get payment method account
                        $branchId = $payable->branch_id;
                        $creditAccount = $this->accountingService->getAccountForPaymentMethod($payable->payment_type, $branchId);
                    }

                    if ($creditAccount) {
                        $this->accountingService->addJournalEntryLine(
                            $journalEntry,
                            $creditAccount,
                            0,
                            $payable->amount,
                            $payable->vendorPayableAccount 
                                ? "Vendor payable - {$contractorName}"
                                : "Payment via {$payable->payment_type}"
                        );
                    }

                    // Post journal entry automatically
                    $journalEntry->post();

                    // Link payable to journal entry (if payables table has journal_entry_id column)
                    if (DB::getSchemaBuilder()->hasColumn('payables', 'journal_entry_id')) {
                        $payable->update(['journal_entry_id' => $journalEntry->id]);
                    }

                    Log::info('Journal entry created for approved payable', [
                        'payable_id' => $payable->id,
                        'journal_entry_id' => $journalEntry->id,
                        'amount' => $payable->amount
                    ]);
                } catch (\Exception $jeError) {
                    // Log error but don't fail payable creation
                    Log::error('Failed to create journal entry for payable', [
                        'payable_id' => $payable->id,
                        'error' => $jeError->getMessage(),
                        'trace' => $jeError->getTraceAsString()
                    ]);
                }
            } else {
                Log::warning('Payable created without journal entry - accounts not assigned', [
                    'payable_id' => $payable->id,
                    'debit_account_id' => $payable->debit_account_id,
                    'credit_account_id' => $payable->credit_account_id
                ]);
            }

            // Check if this is a petty cash replenishment
            if ($payable->payment_for === 'PETTY_CASH_FEEDING') {
                // Get or create main petty cash fund
                $fund = \App\Models\PettyCashFund::first();
                if (!$fund) {
                    $fund = \App\Models\PettyCashFund::create([
                        'fund_name' => 'Main Petty Cash',
                        'current_balance' => 0,
                        'initial_amount' => 0,
                        'status' => 'ACTIVE',
                        'created_by' => auth()->id()
                    ]);
                }

                // Create petty cash replenishment
                $replenishment = \App\Models\PettyCashReplenishment::create([
                    'fund_id' => $fund->id,
                    'replenishment_number' => \App\Models\PettyCashReplenishment::generateReplenishmentNumber(),
                    'request_date' => $payable->payment_date,
                    'amount' => $payable->amount,
                    'reason' => $payable->remarks ?? 'Replenishment via Payable',
                    'status' => 'PROCESSED',
                    'payable_id' => $payable->id,
                    'receipt_voucher_id' => $payable->receipt_number,
                    'processed_at' => now(),
                    'created_by' => auth()->id()
                ]);

                // Update petty cash fund balance
                $fund->updateBalance($payable->amount, 'replenishment');

                \Log::info('Petty cash replenishment created from payable', [
                    'payable_id' => $payable->id,
                    'replenishment_id' => $replenishment->id,
                    'amount' => $payable->amount
                ]);
            }

            // Audit Log
            FinanceAuditLog::create([
                'transaction_type' => 'PAYABLE',
                'transaction_id' => $payable->id,
                'action' => 'CREATE',
                'user_id' => auth()->id(),
                'user_name' => auth()->user() ? auth()->user()->name : 'System',
                'user_role' => auth()->user() ? auth()->user()->role : null,
                'details' => $payable->toArray(),
                'amount' => $payable->amount,
                'ip_address' => $request->ip(),
                'branch_id' => $payable->branch_id
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Payable created successfully',
                'data' => $payable
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            
            // Log the full error for debugging
            \Log::error('Failed to create payable', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'data' => $request->all()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to create payable',
                'error' => $e->getMessage(),
                'trace' => config('app.debug') ? $e->getTraceAsString() : null
            ], 500);
        }
    }

    /**
     * Display the specified payable
     */
    public function show(Payable $payable): JsonResponse
    {
        $payable->load(['contractor', 'property', 'unit', 'creator', 'updater', 'approver', 'items', 'linkedContract']);

        return response()->json([
            'success' => true,
            'data' => $payable
        ]);
    }

    /**
     * Update the specified payable
     */
    /**
     * Update the specified payable
     */
    public function update(Request $request, $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'contractor_id' => 'sometimes|required|exists:contacts,id',
            'payment_date' => 'sometimes|required|date',
            'amount' => 'sometimes|required|numeric|min:0',
            'payment_type' => 'sometimes|required|in:CHEQUE,CASH,BANK_TRANSFER',
            'bank_transfer_number' => 'nullable|string|max:255',
            'payment_for' => 'sometimes|required|string',
            'property_id' => 'nullable|exists:properties,id',
            'unit_id' => 'nullable|exists:units,id',
            'bank_account' => 'nullable|string|max:255',
            'remarks' => 'nullable|string',
            'handed_over_to' => 'nullable|string|max:255',
            'invoice_number' => 'nullable|string|max:100',
            'contract_id' => 'nullable|exists:contracts,id',
            'debit_account_id' => 'nullable|exists:chart_of_accounts,id',
            'credit_account_id' => 'nullable|exists:chart_of_accounts,id',
            'owner_account_id' => 'nullable|exists:chart_of_accounts,id',
            'owner_account_name' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            DB::beginTransaction();

                $data = $request->all();
                $data['updated_by'] = auth()->id();

                // Map from_account_id and to_account_id to debit_account_id and credit_account_id if provided
                if ($request->has('from_account_id') && $request->from_account_id) {
                    $data['debit_account_id'] = $request->from_account_id;
                }
                if ($request->has('to_account_id') && $request->to_account_id) {
                    $data['credit_account_id'] = $request->to_account_id;
                }

                // If owner_account_id is provided for OWNER_PAYMENTS, use it as credit_account_id
                if (isset($data['payment_for']) && $data['payment_for'] === 'OWNER_PAYMENTS' && isset($data['owner_account_id'])) {
                    $data['credit_account_id'] = $data['owner_account_id'];
                }

            if (str_starts_with($id, 'payable_')) {
                $realId = substr($id, 8);
                $payable = Payable::find($realId);
                if (!$payable) throw new \Exception('Payable not found');

                // IMPORTANT: Prevent editing if payment is approved
                if ($payable->approval_status === 'APPROVED') {
                    return response()->json([
                        'success' => false,
                        'message' => 'Cannot edit payment - it has been approved and financial impact has been applied'
                    ], 400);
                }

                // Check if status is changing to PAID and payment_for is PETTY_CASH_FEEDING
                if (isset($data['status']) && $data['status'] === 'PAID' && 
                    $payable->payment_for === 'PETTY_CASH_FEEDING' && 
                    $payable->status !== 'PAID') {
                    $this->processPettyCashReplenishment($payable);
                }
                
                $payable->update($data);
                $payable->load(['contractor', 'property', 'unit', 'creator', 'updater']);
                $responseData = $payable;

            } elseif (str_starts_with($id, 'voucher_')) {
                $realId = substr($id, 8);
                $voucher = FinancialVoucher::find($realId);
                if (!$voucher) throw new \Exception('Voucher not found');

                // Map fields for voucher update
                $updateData = [];
                if (isset($data['amount'])) $updateData['amount'] = $data['amount'];
                if (isset($data['payment_date'])) $updateData['voucher_date'] = $data['payment_date'];
                if (isset($data['remarks'])) $updateData['notes'] = $data['remarks'];
                // Add more mappings as needed
                
                $voucher->update($updateData);
                $responseData = $voucher;

            } else {
                 // Try legacy ID
                 $payable = Payable::find($id);
                 if (!$payable) throw new \Exception('Payable not found');
                 $payable->update($data);
                 $responseData = $payable;
            }

            // Audit Log
            $auditType = 'PAYABLE';
            if (isset($responseData) && $responseData instanceof \App\Models\FinancialVoucher) {
                $auditType = 'PAYMENT_VOUCHER';
            }

            if (isset($responseData)) {
                FinanceAuditLog::create([
                    'transaction_type' => $auditType,
                    'transaction_id' => $responseData->id,
                    'action' => 'UPDATE',
                    'user_id' => auth()->id(),
                    'user_name' => auth()->user() ? auth()->user()->name : 'System',
                    'user_role' => auth()->user() ? auth()->user()->role : null,
                    'details' => $responseData->toArray(),
                    'amount' => $responseData->amount,
                    'ip_address' => $request->ip(),
                    'branch_id' => $responseData->branch_id ?? null
                ]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Updated successfully',
                'data' => $responseData
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified payable
     */
    public function destroy($id): JsonResponse
    {
        try {
            if (str_starts_with($id, 'payable_')) {
                $realId = substr($id, 8);
                $payable = Payable::find($realId);
                if ($payable) {
                    FinanceAuditLog::create([
                        'transaction_type' => 'PAYABLE',
                        'transaction_id' => $payable->id,
                        'action' => 'DELETE',
                        'user_id' => auth()->id(),
                        'user_name' => auth()->user() ? auth()->user()->name : 'System',
                        'user_role' => auth()->user() ? auth()->user()->role : null,
                        'details' => $payable->toArray(),
                        'amount' => $payable->amount,
                        'ip_address' => request()->ip()
                    ]);
                    $payable->delete();
                }
            } elseif (str_starts_with($id, 'voucher_')) {
                $realId = substr($id, 8);
                $voucher = FinancialVoucher::find($realId);
                if ($voucher) {
                    FinanceAuditLog::create([
                        'transaction_type' => 'PAYMENT_VOUCHER',
                        'transaction_id' => $voucher->id,
                        'action' => 'DELETE',
                        'user_id' => auth()->id(),
                        'user_name' => auth()->user() ? auth()->user()->name : 'System',
                        'user_role' => auth()->user() ? auth()->user()->role : null,
                        'details' => $voucher->toArray(),
                        'amount' => $voucher->amount,
                        'ip_address' => request()->ip(),
                        'branch_id' => $voucher->branch_id ?? null
                    ]);
                    $voucher->delete();
                }
            } else {
                 $payable = Payable::find($id);
                 if ($payable) {
                    FinanceAuditLog::create([
                        'transaction_type' => 'PAYABLE',
                        'transaction_id' => $payable->id,
                        'action' => 'DELETE',
                        'user_id' => auth()->id(),
                        'user_name' => auth()->user() ? auth()->user()->name : 'System',
                        'user_role' => auth()->user() ? auth()->user()->role : null,
                        'details' => $payable->toArray(),
                        'amount' => $payable->amount,
                        'ip_address' => request()->ip(),
                        'branch_id' => $payable->branch_id
                    ]);
                    $payable->delete();
                 }
            }

            return response()->json([
                'success' => true,
                'message' => 'Deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update the status of a payable or voucher
     */
    public function updateStatus(Request $request, $id): JsonResponse
    {
        $request->validate([
            'status' => 'required|in:PENDING,PAID',
        ]);

        $status = $request->status;

        try {
            if (str_starts_with($id, 'payable_')) {
                $realId = substr($id, 8); // Remove 'payable_' prefix
                $payable = Payable::find($realId);
                
                if (!$payable) {
                    return response()->json(['success' => false, 'message' => 'Payable not found'], 404);
                }

                // Check if status is changing to PAID and payment_for is PETTY_CASH_FEEDING
                if ($status === 'PAID' && 
                    $payable->payment_for === 'PETTY_CASH_FEEDING' && 
                    $payable->status !== 'PAID') {
                    
                    // Process petty cash replenishment
                    $this->processPettyCashReplenishment($payable);
                }

                $payable->update(['status' => $status]);
                
                FinanceAuditLog::create([
                    'transaction_type' => 'PAYABLE',
                    'transaction_id' => $payable->id,
                    'action' => 'STATUS_CHANGE',
                    'user_id' => auth()->id(),
                    'user_name' => auth()->user() ? auth()->user()->name : 'System',
                    'user_role' => auth()->user() ? auth()->user()->role : null,
                    'details' => ['status' => $status],
                    'amount' => $payable->amount,
                    'ip_address' => $request->ip(),
                    'branch_id' => $payable->branch_id
                ]);

                return response()->json([
                    'success' => true, 
                    'message' => 'Payable status updated',
                    'data' => $payable
                ]);

            } elseif (str_starts_with($id, 'voucher_')) {
                $realId = substr($id, 8); // Remove 'voucher_' prefix
                $voucher = FinancialVoucher::find($realId);

                if (!$voucher) {
                    return response()->json(['success' => false, 'message' => 'Voucher not found'], 404);
                }

                // Map 'PAID' -> 'POSTED', 'PENDING' -> 'DRAFT' (or keep as is if system allows)
                // Based on index mapping: PENDING->DRAFT, PAID->POSTED
                $voucherStatus = $status === 'PAID' ? 'POSTED' : 'DRAFT';
                
                $voucher->update(['status' => $voucherStatus]);

                FinanceAuditLog::create([
                    'transaction_type' => 'PAYMENT_VOUCHER',
                    'transaction_id' => $voucher->id,
                    'action' => 'STATUS_CHANGE',
                    'user_id' => auth()->id(),
                    'user_name' => auth()->user() ? auth()->user()->name : 'System',
                    'user_role' => auth()->user() ? auth()->user()->role : null,
                    'details' => ['status' => $voucherStatus],
                    'amount' => $voucher->amount,
                    'ip_address' => $request->ip(),
                    'branch_id' => $voucher->branch_id ?? null
                ]);

                return response()->json([
                    'success' => true, 
                    'message' => 'Voucher status updated',
                    'data' => $voucher
                ]);
            } else {
                // Try treating as plain ID (legacy support for Payables)
                $payable = Payable::find($id);
                if ($payable) {
                    $payable->update(['status' => $status]);
                    
                    FinanceAuditLog::create([
                        'transaction_type' => 'PAYABLE',
                        'transaction_id' => $payable->id,
                        'action' => 'STATUS_CHANGE',
                        'user_id' => auth()->id(),
                        'user_name' => auth()->user() ? auth()->user()->name : 'System',
                        'user_role' => auth()->user() ? auth()->user()->role : null,
                        'details' => ['status' => $status],
                        'amount' => $payable->amount,
                        'ip_address' => $request->ip(),
                        'branch_id' => $payable->branch_id
                    ]);

                    return response()->json([
                        'success' => true, 
                        'message' => 'Payable status updated',
                        'data' => $payable
                    ]);
                }
                
                return response()->json(['success' => false, 'message' => 'Invalid ID format'], 400);
            }

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update status',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Generate receipt for payable
     */
    public function generateReceipt($id): JsonResponse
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

            $payable->load(['contractor', 'property', 'unit', 'creator', 'debitAccount', 'creditAccount']);
            
            // Generate receipt data
            $receiptData = [
                'receipt_number' => $payable->receipt_number,
                'voucher_number' => $payable->voucher_number,
                'voucher_manual_number' => $payable->voucher_manual_number ?? '',
                'date' => $payable->payment_date,
                'contractor_name' => $payable->contractor?->name ?? 'Unknown',
                'contractor_email' => $payable->contractor?->email ?? '',
                'contractor_phone' => $payable->contractor?->phone ?? '',
                'amount' => $payable->amount,
                'payment_type' => $payable->payment_type,
                'cheque_number' => $payable->cheque_number,
                'bank_transfer_number' => $payable->bank_transfer_number,
                'payment_for' => $payable->payment_for,
                'property_name' => $payable->property?->name,
                'unit_number' => $payable->unit?->unit_number,
                'bank_account' => $payable->bank_account,
                'bank_name' => $payable->bank_name ?? '',
                'account_no' => $payable->account_no ?? '',
                'remarks' => $payable->remarks,
                'handed_over_to' => $payable->handed_over_to,
                'status' => $payable->status,
                'approval_status' => $payable->approval_status,
                'created_by' => $payable->creator?->name ?? 'Unknown',
                'created_at' => $payable->created_at,
                'invoice_number' => $payable->invoice_number,
                'debit_account_code' => $payable->debitAccount?->account_code ?? '',
                'debit_account_name' => $payable->debitAccount?->account_name ?? '',
                'credit_account_code' => $payable->creditAccount?->account_code ?? '',
                'credit_account_name' => $payable->creditAccount?->account_name ?? '',
            ];

            return response()->json([
                'success' => true,
                'message' => 'Receipt generated successfully',
                'data' => $receiptData
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate receipt',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get contractors (contacts with type=contractor)
     */
    public function getContractors(): JsonResponse
    {
        try {
            $contractors = Contact::where('type', 'contractor')
                ->select('id', 'name', 'email', 'phone')
                ->orderBy('name')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $contractors
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch contractors',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get properties with their units
     */
    public function getProperties(): JsonResponse
    {
        try {
            $properties = Property::with(['units' => function($query) {
                $query->select('id', 'property_id', 'unit_number', 'rent_amount');
            }])
            ->select('id', 'name', 'address', 'city', 'country')
            ->orderBy('name')
            ->get();

            return response()->json([
                'success' => true,
                'data' => $properties
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch properties',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get bank accounts for a specific contractor
     */
    public function getContractorBankAccounts(Request $request): JsonResponse
    {
        try {
            $contractorId = $request->get('contractor_id');
            
            if (!$contractorId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Contractor ID is required'
                ], 400);
            }

            $contractor = Contact::find($contractorId);
            if (!$contractor) {
                return response()->json([
                    'success' => false,
                    'message' => 'Contractor not found'
                ], 404);
            }

            // Get bank accounts for this contractor
            $bankAccounts = $contractor->bankAccounts()->get([
                'id', 'bank_name', 'account_number'
            ]);

            return response()->json([
                'success' => true,
                'data' => $bankAccounts
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch contractor bank accounts',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Process petty cash replenishment when payable is marked as PAID
     */
    private function processPettyCashReplenishment($payable)
    {
        try {
            // Import required models
            $pettyCashFund = \App\Models\PettyCashFund::firstOrCreate(
                ['fund_name' => 'Main Petty Cash Fund'],
                [
                    'current_balance' => 0,
                    'initial_amount' => 0,
                    'status' => 'ACTIVE',
                    'created_by' => auth()->id(),
                    'updated_by' => auth()->id()
                ]
            );

            // Create replenishment record
            $replenishment = new \App\Models\PettyCashReplenishment();
            $replenishment->replenishment_number = \App\Models\PettyCashReplenishment::generateReplenishmentNumber();
            $replenishment->fund_id = $pettyCashFund->id;
            $replenishment->request_date = now();
            $replenishment->amount = $payable->amount;
            $replenishment->reason = 'Petty cash replenishment from payable: ' . $payable->voucher_number;
            $replenishment->status = 'PROCESSED';
            $replenishment->payable_id = $payable->id;
            $replenishment->processed_at = now();
            $replenishment->created_by = auth()->id();
            $replenishment->updated_by = auth()->id();
            $replenishment->save();

            // Update fund balance
            $pettyCashFund->updateBalance($replenishment->amount, 'replenishment');

            \Log::info("Petty cash replenishment processed", [
                'payable_id' => $payable->id,
                'replenishment_id' => $replenishment->id,
                'amount' => $replenishment->amount,
                'fund_balance' => $pettyCashFund->current_balance
            ]);

        } catch (\Exception $e) {
            \Log::error("Failed to process petty cash replenishment", [
                'payable_id' => $payable->id,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * ============================================
     * PAYMENT VOUCHER & PDC PAYABLE METHODS
     * (Merged from PayableController)
     * ============================================
     */

    /**
     * Create payment voucher
     */
    public function createPaymentVoucher(Request $request): JsonResponse
    {
        $request->validate([
            'vendor_name' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'payment_category' => 'required|string|in:General,Building Expenses,Office Expenses,Advance Payment,Bank Deposit,Owner Payments,Petty Cash Feeding,Refund to Customer,Debt Note Adjustment,Adjustment,Supplier Payments,Cash Feeding,Cash Transfer',
            'payment_method' => 'required|string|in:CASH,BANK_TRANSFER,CHEQUE',
            'invoice_number' => 'nullable|string|max:255',
            'property_name' => 'nullable|string|max:255',
            'notes' => 'nullable|string'
        ]);

        try {
            $voucher = $this->accountingService->createPaymentVoucher(
                $request->vendor_name,
                $request->amount,
                $request->payment_category,
                $request->payment_method,
                $request->invoice_number,
                $request->notes
            );

            return response()->json([
                'success' => true,
                'message' => 'Payment voucher created successfully',
                'data' => $voucher
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create payment voucher',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create PDC payable
     */
    public function createPDCPayable(Request $request): JsonResponse
    {
        $request->validate([
            'vendor_name' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'payment_category' => 'required|string|in:General,Building Expenses,Office Expenses,Advance Payment,Bank Deposit,Owner Payments,Petty Cash Feeding,Refund to Customer,Debt Note Adjustment,Adjustment,Supplier Payments,Cash Feeding,Cash Transfer',
            'cheque_number' => 'required|string|max:255',
            'cheque_date' => 'required|date',
            'bank_name' => 'nullable|string|max:255',
            'invoice_number' => 'nullable|string|max:255',
            'notes' => 'nullable|string'
        ]);

        try {
            // Create PDC payable record (no accounting impact yet)
            $pdcPayable = DB::table('pdc_payables')->insertGetId([
                'vendor_name' => $request->vendor_name,
                'amount' => $request->amount,
                'payment_category' => $request->payment_category,
                'cheque_number' => $request->cheque_number,
                'cheque_date' => $request->cheque_date,
                'bank_name' => $request->bank_name,
                'invoice_number' => $request->invoice_number,
                'notes' => $request->notes,
                'status' => 'PENDING',
                'created_by' => auth()->id() ?? 1,
                'created_at' => now(),
                'updated_at' => now()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'PDC payable created successfully',
                'data' => [
                    'id' => $pdcPayable,
                    'vendor_name' => $request->vendor_name,
                    'amount' => $request->amount,
                    'cheque_number' => $request->cheque_number,
                    'status' => 'PENDING'
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create PDC payable',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Clear PDC payable (create payment voucher)
     */
    public function clearPDCPayable(Request $request, $id): JsonResponse
    {
        $request->validate([
            'payment_method' => 'required|string|in:CASH,BANK_TRANSFER,CHEQUE',
            'payment_reference' => 'nullable|string|max:255'
        ]);

        try {
            // Get PDC payable record
            $pdcPayable = DB::table('pdc_payables')->where('id', $id)->first();
            
            if (!$pdcPayable) {
                return response()->json([
                    'success' => false,
                    'message' => 'PDC payable not found'
                ], 404);
            }

            if ($pdcPayable->status !== 'PENDING') {
                return response()->json([
                    'success' => false,
                    'message' => 'PDC payable is not in pending status'
                ], 400);
            }

            // Create payment voucher
            $voucher = $this->accountingService->createPaymentVoucher(
                $pdcPayable->vendor_name,
                $pdcPayable->amount,
                $pdcPayable->payment_category,
                $request->payment_method,
                $pdcPayable->invoice_number,
                $pdcPayable->notes
            );

            // Update PDC payable status
            DB::table('pdc_payables')
                ->where('id', $id)
                ->update([
                    'status' => 'CLEARED',
                    'payment_voucher_id' => $voucher->id,
                    'cleared_at' => now(),
                    'updated_at' => now()
                ]);

            return response()->json([
                'success' => true,
                'message' => 'PDC payable cleared successfully',
                'data' => $voucher
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to clear PDC payable',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get payment vouchers
     */
    public function getPaymentVouchers(Request $request): JsonResponse
    {
        try {
            $query = FinancialVoucher::payments()->with(['journalEntry']);

            // Apply owner filtering for Owner users
            $user = auth()->user();
            if ($user && $user instanceof \App\Models\User) {
                if (!$user->relationLoaded('userRole')) {
                    $user->load('userRole');
                }
                if ($user->hasRole('owner') && $user->contact_id) {
                    $query->where(function($q) use ($user) {
                        $q->whereHas('contract.property', function($propertyQuery) use ($user) {
                            $propertyQuery->where('owner_id', $user->contact_id);
                        })->orWhereNull('contract_id'); // Include payments without contracts (general expenses)
                    });
                }
            }

            // Filter by date range
            if ($request->has('start_date') && $request->has('end_date')) {
                $query->whereBetween('voucher_date', [$request->start_date, $request->end_date]);
            }

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Filter by payment category
            if ($request->has('payment_category')) {
                $query->where('payment_category', $request->payment_category);
            }

            // Search by vendor or invoice
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('payment_to', 'like', "%{$search}%")
                      ->orWhere('invoice_number', 'like', "%{$search}%")
                      ->orWhere('voucher_number', 'like', "%{$search}%");
                });
            }

            $vouchers = $query->orderBy('voucher_date', 'desc')->paginate(20);

            return response()->json([
                'success' => true,
                'data' => $vouchers
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch payment vouchers',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get PDC payables
     */
    public function getPDCPayables(Request $request): JsonResponse
    {
        try {
            $query = DB::table('pdc_payables');

            // Apply owner filtering for Owner users
            // Note: PDC payables don't have direct property linkage, so we'll skip filtering for now
            // If you need to filter PDC payables by owner, you'll need to add property_id to pdc_payables table
            $user = auth()->user();
            if ($user && $user instanceof \App\Models\User) {
                if (!$user->relationLoaded('userRole')) {
                    $user->load('userRole');
                }
                // PDC payables filtering can be added here if property linkage is added
            }

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Filter by payment category
            if ($request->has('payment_category')) {
                $query->where('payment_category', $request->payment_category);
            }

            // Search by vendor or cheque number
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('vendor_name', 'like', "%{$search}%")
                      ->orWhere('cheque_number', 'like', "%{$search}%")
                      ->orWhere('invoice_number', 'like', "%{$search}%");
                });
            }

            $payables = $query->orderBy('created_at', 'desc')->paginate(20);

            return response()->json([
                'success' => true,
                'data' => $payables
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch PDC payables',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get payment categories
     */
    public function getPaymentCategories(): JsonResponse
    {
        try {
            $categories = config('accounting.payment_category_accounts');
            
            $formattedCategories = collect($categories)->map(function($account, $category) {
                return [
                    'value' => $category,
                    'label' => $category,
                    'account_code' => $account['account_code'],
                    'account_name' => $account['account_name']
                ];
            })->values();

            return response()->json([
                'success' => true,
                'data' => $formattedCategories
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch payment categories',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Submit payable for approval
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
            return response()->json([
                'success' => false,
                'message' => 'Failed to submit for approval',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Approve a payable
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

            $payable->approve(auth()->id(), $request->remarks ?? 'Approved via mark as paid');
            $payable->load(['contractor', 'debitAccount', 'creditAccount', 'vendorPayableAccount']);

            // IMPORTANT: Create journal entry ONLY when approved (financial impact)
            // Preserve approval workflow - only create journal entry after approval
            if ($payable->debit_account_id && $payable->debitAccount) {
                try {
                    $contractorName = $payable->contractor ? $payable->contractor->name : 'Unknown';
                    $journalEntry = $this->accountingService->createJournalEntry(
                        'PAYABLE',
                        $payable->id,
                        "Payment to {$contractorName} - {$payable->voucher_number}",
                        $payable->payment_date
                    );

                    // Add debit line (expense account)
                    $this->accountingService->addJournalEntryLine(
                        $journalEntry,
                        $payable->debitAccount,
                        $payable->amount,
                        0,
                        "Payment for {$payable->payment_for}"
                    );

                    // Add credit line - use vendor payable account if exists, otherwise use payment method account
                    $creditAccount = $payable->vendorPayableAccount ?: $payable->creditAccount;
                    if (!$creditAccount) {
                        // Fallback: get payment method account
                        $branchId = $payable->branch_id;
                        $creditAccount = $this->accountingService->getAccountForPaymentMethod($payable->payment_type, $branchId);
                    }

                    if ($creditAccount) {
                        $this->accountingService->addJournalEntryLine(
                            $journalEntry,
                            $creditAccount,
                            0,
                            $payable->amount,
                            $payable->vendorPayableAccount 
                                ? "Vendor payable - {$contractorName}"
                                : "Payment via {$payable->payment_type}"
                        );
                    }

                    // Post journal entry automatically
                    $journalEntry->post();

                    // Link payable to journal entry (if payables table has journal_entry_id column)
                    if (DB::getSchemaBuilder()->hasColumn('payables', 'journal_entry_id')) {
                        $payable->update(['journal_entry_id' => $journalEntry->id]);
                    }

                    Log::info('Journal entry created for approved payable', [
                        'payable_id' => $payable->id,
                        'journal_entry_id' => $journalEntry->id,
                        'amount' => $payable->amount
                    ]);
                } catch (\Exception $jeError) {
                    Log::error('Failed to create journal entry for approved payable', [
                        'payable_id' => $payable->id,
                        'error' => $jeError->getMessage()
                    ]);
                    // Don't fail the approval if journal entry fails, but log it
                }
            }

            FinanceAuditLog::create([
                'transaction_type' => 'PAYABLE',
                'transaction_id' => $payable->id,
                'action' => 'APPROVE',
                'user_id' => auth()->id(),
                'user_name' => auth()->user()->name ?? 'System',
                'details' => [
                    'approval_status' => 'APPROVED',
                    'remarks' => $request->remarks ?? 'Approved via mark as paid'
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
            return response()->json([
                'success' => false,
                'message' => 'Failed to approve payment',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reject a payable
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
                'data' => $payable->fresh()->load(['approver'])
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to reject payment',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Add line item to a payable (Multi-Units)
     */
    public function addItem(Request $request, Payable $payable): JsonResponse
    {
        try {
            if (!$payable->canEdit()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot add items - payment is not editable'
                ], 400);
            }

            $validator = Validator::make($request->all(), [
                'account_id' => 'nullable|exists:chart_of_accounts,id',
                'account_code' => 'nullable|string|max:50',
                'account_name' => 'nullable|string|max:255',
                'amount' => 'required|numeric|min:0.01',
                'property_id' => 'nullable|exists:properties,id',
                'unit_id' => 'nullable|exists:units,id',
                'invoice_number' => 'nullable|string|max:100',
                'contract_id' => 'nullable|exists:contracts,id',
                'receipt_number' => 'nullable|string|max:100',
                'fee_item' => 'nullable|string|max:100',
                'description' => 'nullable|string'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $data = $request->all();
            $data['sequence'] = $payable->items()->count() + 1;

            $item = $payable->items()->create($data);

            // Update payable to be multi-unit and sync total
            $payable->is_multi_unit = true;
            $payable->save();
            $payable->syncAmountWithItems();

            return response()->json([
                'success' => true,
                'message' => 'Line item added',
                'data' => $item,
                'payable' => $payable->fresh()->load(['items'])
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to add line item',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update a line item
     */
    public function updateItem(Request $request, Payable $payable, $itemId): JsonResponse
    {
        try {
            if (!$payable->canEdit()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot update items - payment is not editable'
                ], 400);
            }

            $item = $payable->items()->find($itemId);
            if (!$item) {
                return response()->json([
                    'success' => false,
                    'message' => 'Line item not found'
                ], 404);
            }

            $validator = Validator::make($request->all(), [
                'account_id' => 'nullable|exists:chart_of_accounts,id',
                'amount' => 'sometimes|numeric|min:0.01',
                'property_id' => 'nullable|exists:properties,id',
                'unit_id' => 'nullable|exists:units,id',
                'invoice_number' => 'nullable|string|max:100',
                'contract_id' => 'nullable|exists:contracts,id',
                'fee_item' => 'nullable|string|max:100',
                'description' => 'nullable|string'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'errors' => $validator->errors()
                ], 422);
            }

            $item->update($request->all());
            $payable->syncAmountWithItems();

            return response()->json([
                'success' => true,
                'message' => 'Line item updated',
                'data' => $item->fresh(),
                'payable' => $payable->fresh()->load(['items'])
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update line item',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete a line item
     */
    public function deleteItem(Payable $payable, $itemId): JsonResponse
    {
        try {
            if (!$payable->canEdit()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete items - payment is not editable'
                ], 400);
            }

            $item = $payable->items()->find($itemId);
            if (!$item) {
                return response()->json([
                    'success' => false,
                    'message' => 'Line item not found'
                ], 404);
            }

            $item->delete();
            
            // If no more items, mark as not multi-unit
            if ($payable->items()->count() === 0) {
                $payable->is_multi_unit = false;
                $payable->save();
            } else {
                $payable->syncAmountWithItems();
            }

            return response()->json([
                'success' => true,
                'message' => 'Line item deleted',
                'payable' => $payable->fresh()->load(['items'])
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete line item',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store payable with multiple items (Multi-Units)
     */
    public function storeWithItems(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'contractor_id' => 'nullable|exists:contacts,id',
            'pay_to' => 'nullable|string|max:255',
            'payment_date' => 'required|date',
            'payment_type' => 'required|in:CHEQUE,CASH,BANK_TRANSFER',
            'payment_for' => 'required|string',
            'remarks' => 'nullable|string',
            'invoice_number' => 'nullable|string|max:100',
            'contract_id' => 'nullable|exists:contracts,id',
            'items' => 'required|array|min:1',
            'items.*.account_id' => 'nullable|exists:chart_of_accounts,id',
            'items.*.amount' => 'required|numeric|min:0.01',
            'items.*.property_id' => 'nullable|exists:properties,id',
            'items.*.unit_id' => 'nullable|exists:units,id',
            'items.*.invoice_number' => 'nullable|string|max:100',
            'items.*.contract_id' => 'nullable|exists:contracts,id',
            'items.*.fee_item' => 'nullable|string|max:100',
            'items.*.description' => 'nullable|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            DB::beginTransaction();

            // Calculate total from items
            $totalAmount = collect($request->items)->sum('amount');

            // Create the main payable
            $payable = Payable::create([
                'voucher_number' => Payable::generateVoucherNumber(),
                'receipt_number' => Payable::generateReceiptNumber(),
                'contractor_id' => $request->contractor_id,
                'pay_to' => $request->pay_to,
                'payment_date' => $request->payment_date,
                'amount' => $totalAmount,
                'payment_type' => $request->payment_type,
                'payment_for' => $request->payment_for,
                'remarks' => $request->remarks,
                'invoice_number' => $request->invoice_number,
                'contract_id' => $request->contract_id,
                'is_multi_unit' => true,
                'approval_status' => 'DRAFT',
                'status' => 'PENDING',
                'created_by' => auth()->id(),
                'branch_id' => $this->getBranchIdForPayable($request->items[0]['property_id'] ?? null)
            ]);

            // Create line items
            foreach ($request->items as $index => $itemData) {
                $payable->items()->create([
                    'account_id' => $itemData['account_id'] ?? null,
                    'account_code' => $itemData['account_code'] ?? null,
                    'account_name' => $itemData['account_name'] ?? null,
                    'amount' => $itemData['amount'],
                    'property_id' => $itemData['property_id'] ?? null,
                    'unit_id' => $itemData['unit_id'] ?? null,
                    'invoice_number' => $itemData['invoice_number'] ?? null,
                    'contract_id' => $itemData['contract_id'] ?? null,
                    'receipt_number' => $itemData['receipt_number'] ?? null,
                    'fee_item' => $itemData['fee_item'] ?? null,
                    'description' => $itemData['description'] ?? null,
                    'sequence' => $index + 1
                ]);
            }

            // Audit log
            FinanceAuditLog::create([
                'transaction_type' => 'PAYABLE',
                'transaction_id' => $payable->id,
                'action' => 'CREATE_MULTI_UNIT',
                'user_id' => auth()->id(),
                'user_name' => auth()->user()->name ?? 'System',
                'details' => [
                    'items_count' => count($request->items),
                    'total_amount' => $totalAmount
                ],
                'amount' => $totalAmount,
                'branch_id' => $payable->branch_id
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Multi-unit payment created successfully',
                'data' => $payable->fresh()->load(['items', 'contractor', 'property'])
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create multi-unit payable', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create multi-unit payment',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Fix missing journal entries for payables that are PAID but missing JV entries
     * This method retroactively creates journal entries for payments that should have them
     */
    public function fixMissingJournalEntries(Request $request): JsonResponse
    {
        try {
            $receiptNumbers = $request->input('receipt_numbers', []); // Optional: specific receipt numbers
            $autoApprove = $request->input('auto_approve', true); // Auto-approve if not approved
            
            DB::beginTransaction();

            // Find payables that are PAID but missing journal entries
            $query = \App\Models\Payable::where('status', 'PAID')
                ->where(function($q) {
                    $q->whereNull('journal_entry_id')
                      ->orWhere('journal_entry_id', '');
                });

            // If specific receipt numbers provided, filter by them
            if (!empty($receiptNumbers) && is_array($receiptNumbers)) {
                $query->whereIn('receipt_number', $receiptNumbers);
            }

            $payables = $query->get();
            $fixed = [];
            $errors = [];

            foreach ($payables as $payable) {
                try {
                    // Reload relationships
                    $payable->load(['contractor', 'debitAccount', 'creditAccount']);

                    // Step 1: Assign accounts if missing
                    if (!$payable->debit_account_id || !$payable->credit_account_id) {
                        $payable->assignAccounts();
                        $payable->refresh();
                        $payable->load(['debitAccount', 'creditAccount']);
                    }

                    // Step 2: Check if accounts are valid
                    if (!$payable->debit_account_id || !$payable->credit_account_id) {
                        $errors[] = [
                            'receipt_number' => $payable->receipt_number,
                            'error' => 'Missing debit or credit account. Cannot assign automatically.'
                        ];
                        continue;
                    }

                    if (!$payable->debitAccount || !$payable->creditAccount) {
                        $errors[] = [
                            'receipt_number' => $payable->receipt_number,
                            'error' => 'Debit or credit account not found in Chart of Accounts.'
                        ];
                        continue;
                    }

                    // Step 3: Approve if not approved (if auto_approve is true)
                    if ($autoApprove && !in_array($payable->approval_status, ['APPROVED'])) {
                        $payable->approve(auth()->id(), 'Auto-approved during journal entry fix');
                        $payable->refresh();
                    }

                    // Step 4: Create journal entry if not exists
                    if (!$payable->journal_entry_id) {
                        $contractorName = $payable->contractor ? $payable->contractor->name : 'Unknown';
                        $journalEntry = $this->accountingService->createJournalEntry(
                            'PAYABLE',
                            $payable->id,
                            "Payment to {$contractorName} - {$payable->voucher_number}",
                            $payable->payment_date
                        );

                        // Add debit line (expense account)
                        $this->accountingService->addJournalEntryLine(
                            $journalEntry,
                            $payable->debitAccount,
                            $payable->amount,
                            0,
                            "Payment for {$payable->payment_for}"
                        );

                        // Add credit line (cash/bank account)
                        $this->accountingService->addJournalEntryLine(
                            $journalEntry,
                            $payable->creditAccount,
                            0,
                            $payable->amount,
                            "Payment via {$payable->payment_type}"
                        );

                        // Post journal entry automatically
                        $journalEntry->post();

                        // Link payable to journal entry
                        $payable->update(['journal_entry_id' => $journalEntry->id]);

                        Log::info('Journal entry created for payable during fix', [
                            'payable_id' => $payable->id,
                            'receipt_number' => $payable->receipt_number,
                            'journal_entry_id' => $journalEntry->id,
                            'amount' => $payable->amount
                        ]);

                        $fixed[] = [
                            'receipt_number' => $payable->receipt_number,
                            'voucher_number' => $payable->voucher_number,
                            'amount' => $payable->amount,
                            'journal_entry_id' => $journalEntry->id,
                            'debit_account' => $payable->debitAccount->account_name,
                            'credit_account' => $payable->creditAccount->account_name,
                            'approval_status' => $payable->approval_status
                        ];
                    }
                } catch (\Exception $e) {
                    $errors[] = [
                        'receipt_number' => $payable->receipt_number ?? 'Unknown',
                        'error' => $e->getMessage()
                    ];
                    Log::error('Failed to fix journal entry for payable', [
                        'payable_id' => $payable->id ?? null,
                        'receipt_number' => $payable->receipt_number ?? null,
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString()
                    ]);
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => count($fixed) . ' journal entries created successfully',
                'fixed' => $fixed,
                'errors' => $errors,
                'total_processed' => $payables->count()
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to fix missing journal entries', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fix missing journal entries',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
