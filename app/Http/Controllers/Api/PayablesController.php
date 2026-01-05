<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\AppliesAccessControl;
use App\Models\Payable;
use App\Models\FinancialVoucher;
use App\Models\Contact;
use App\Models\Property;
use App\Models\Unit;
use App\Models\PaymentCategory;
use App\Services\AccountingService;
use App\Models\FinanceAuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PayablesController extends Controller
{
    use AppliesAccessControl;
    
    protected $accountingService;

    public function __construct(AccountingService $accountingService)
    {
        $this->accountingService = $accountingService;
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
            
            // Apply city filtering using trait method
            $this->applyCityFilter($payablesQuery, $request, $user);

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

            if ($request->has('search') && !empty($request->search)) {
                $search = $request->search;
                $payablesQuery->where(function($q) use ($search) {
                    $q->where('voucher_number', 'like', "%{$search}%")
                      ->orWhere('receipt_number', 'like', "%{$search}%")
                      ->orWhere('remarks', 'like', "%{$search}%")
                      ->orWhere('pay_to', 'like', "%{$search}%")
                      ->orWhere('cheque_number', 'like', "%{$search}%")
                      ->orWhere('invoice_number', 'like', "%{$search}%")
                      ->orWhere('bank_account', 'like', "%{$search}%")
                      ->orWhereHas('contractor', function($subQ) use ($search) {
                          $subQ->where('name', 'like', "%{$search}%")
                               ->orWhere('email', 'like', "%{$search}%")
                               ->orWhere('mobile', 'like', "%{$search}%");
                      })
                      ->orWhereHas('property', function($subQ) use ($search) {
                          $subQ->where('name', 'like', "%{$search}%")
                               ->orWhere('reference', 'like', "%{$search}%");
                      })
                      ->orWhereHas('unit', function($subQ) use ($search) {
                          $subQ->where('unit_number', 'like', "%{$search}%");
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
     * Get valid payment category values (including legacy and database categories)
     */
    private function getValidPaymentCategories(): array
    {
        // Legacy hardcoded categories (for backward compatibility)
        $legacyCategories = [
            'GENERAL',
            'BUILDING_EXPENSES',
            'OFFICE_EXPENSES',
            'ADVANCE_PAYMENT',
            'BANK_DEPOSIT',
            'OWNER_PAYMENTS',
            'PETTY_CASH_FEEDING',
            'REFUND_TO_CUSTOMER',
            'DEBT_NOTE_ADJUSTMENT',
            'ADJUSTMENT',
            'SUPPLIER_PAYMENTS',
            'CASH_FEEDING',
            'CASH_TRANSFER'
        ];

        // Get categories from database
        $dbCategories = PaymentCategory::where('is_active', true)
            ->pluck('name')
            ->map(function($name) {
                // Convert to uppercase with underscores (e.g., "Weekly Purchase" -> "WEEKLY_PURCHASE")
                return strtoupper(str_replace(' ', '_', $name));
            })
            ->toArray();

        // Combine and return unique values
        return array_unique(array_merge($legacyCategories, $dbCategories));
    }

    /**
     * Store a newly created payable
     */
    public function store(Request $request): JsonResponse
    {
        // Get valid payment categories dynamically
        $validPaymentCategories = $this->getValidPaymentCategories();
        $paymentForRule = 'required|in:' . implode(',', $validPaymentCategories);

        $validator = Validator::make($request->all(), [
            'contractor_id' => 'nullable|exists:contacts,id',
            'pay_to' => 'nullable|string|max:255',
            'payment_date' => 'required|date',
            'amount' => 'required|numeric|min:0',
            'payment_type' => 'required|in:CHEQUE,CASH,BANK_TRANSFER',
            'cheque_number' => 'nullable|string|max:50',
            'bank_transfer_number' => 'nullable|string|max:255',
            'payment_for' => $paymentForRule,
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

        // ============================================================
        // LOGICAL VALIDATION: Contact type vs Payment type matching
        // ============================================================
        if ($request->contractor_id && $request->payment_for) {
            $contractor = Contact::find($request->contractor_id);
            if ($contractor) {
                $contactType = strtoupper(trim($contractor->type ?? $contractor->contact_type ?? ''));
                $paymentFor = $request->payment_for;
                
                $errors = [];
                
                // Validate Vendor/Service cannot do Petty Cash or Owner/Employee payments
                if (in_array($contactType, ['VENDOR', 'SERVICE', 'SUPPLIER', 'SERVICE_PROVIDER', 'CONTRACTOR'])) {
                    if (in_array($paymentFor, ['PETTY_CASH_FEEDING', 'OWNER_PAYMENTS', 'EMPLOYEE_PAYMENT'])) {
                        $errors[] = "Vendors/Suppliers cannot be used for {$paymentFor}. Please select a contact with Contact Source Type = Vendor/Service.";
                    }
                }
                
                // Validate Owner can only do Owner Payments
                if ($contactType === 'OWNER') {
                    if ($paymentFor !== 'OWNER_PAYMENTS') {
                        $errors[] = "Owners can only be used for OWNER_PAYMENTS. Please select Contact Source Type = Owner Payment.";
                    }
                }
                
                // Validate Employee can only do Employee Payment or Petty Cash
                if ($contactType === 'EMPLOYEE') {
                    if (!in_array($paymentFor, ['EMPLOYEE_PAYMENT', 'PETTY_CASH_FEEDING'])) {
                        $errors[] = "Employees can only be used for EMPLOYEE_PAYMENT or PETTY_CASH_FEEDING. Please select Contact Source Type = Employee Payment.";
                    }
                }
                
                // Validate Supplier Payments must use Vendor/Supplier
                if ($paymentFor === 'SUPPLIER_PAYMENTS') {
                    if (!in_array($contactType, ['VENDOR', 'SERVICE', 'SUPPLIER', 'SERVICE_PROVIDER', 'CONTRACTOR'])) {
                        $errors[] = "SUPPLIER_PAYMENTS requires a Vendor/Supplier contact. Please select Contact Source Type = Vendor/Service.";
                    }
                }
                
                // Validate Owner Payments must use Owner
                if ($paymentFor === 'OWNER_PAYMENTS') {
                    if ($contactType !== 'OWNER') {
                        $errors[] = "OWNER_PAYMENTS requires an Owner contact. Please select Contact Source Type = Owner Payment. (Contact type found: {$contactType})";
                    }
                }
                
                // Validate Employee Payment must use Employee
                if ($paymentFor === 'EMPLOYEE_PAYMENT') {
                    if ($contactType !== 'EMPLOYEE') {
                        $errors[] = "EMPLOYEE_PAYMENT requires an Employee contact. Please select Contact Source Type = Employee Payment.";
                    }
                }
                
                // Validate Petty Cash must use Employee
                if ($paymentFor === 'PETTY_CASH_FEEDING') {
                    if ($contactType !== 'EMPLOYEE') {
                        $errors[] = "PETTY_CASH_FEEDING requires an Employee contact. Please select Contact Source Type = Employee Payment.";
                    }
                }
                
                if (!empty($errors)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Contact type mismatch with payment type',
                        'errors' => ['contact_payment_mismatch' => $errors]
                    ], 422);
                }
            }
        }
        // ============================================================
        // END LOGICAL VALIDATION
        // ============================================================

        try {
            DB::beginTransaction();

            $data = $request->all();
            
            // Auto-assign branch_id from property or user's default branch
            if (!isset($data['branch_id']) || empty($data['branch_id'])) {
                $data['branch_id'] = $this->getBranchIdForPayable($data['property_id'] ?? null);
            }
            
            $data['voucher_number'] = Payable::generateVoucherNumber();
            $data['receipt_number'] = Payable::generateReceiptNumber($data['branch_id']);
            $data['created_by'] = auth()->id() ?? 1; // Fallback to user ID 1 if not authenticated
            
            // Ensure payment_date is properly formatted
            if (isset($data['payment_date'])) {
                $data['payment_date'] = \Carbon\Carbon::parse($data['payment_date'])->format('Y-m-d');
            }
            
            // ============================================================
            // MANUAL ACCOUNT SELECTION (NO AUTO-CREATION)
            // ============================================================
            
            // Validate that required accounts are provided
            if (!$request->debit_account_id || !$request->credit_account_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Debit and Credit accounts are required',
                    'errors' => [
                        'debit_account_id' => $request->debit_account_id ? [] : ['Debit account must be selected'],
                        'credit_account_id' => $request->credit_account_id ? [] : ['Credit account must be selected']
                    ]
                ], 422);
            }
            
            // Verify both accounts exist and are active
            $debitAccount = \App\Models\ChartOfAccount::where('id', $request->debit_account_id)
                ->where('is_active', true)
                ->first();
            
            $creditAccount = \App\Models\ChartOfAccount::where('id', $request->credit_account_id)
                ->where('is_active', true)
                ->first();
            
            if (!$debitAccount) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid debit account selected',
                ], 422);
            }
            
            if (!$creditAccount) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid credit account selected',
                ], 422);
            }
            
            // Set the account IDs
            $data['debit_account_id'] = $debitAccount->id;
            $data['credit_account_id'] = $creditAccount->id;
            $data['debit_amount'] = $request->amount;
            $data['credit_amount'] = $request->amount;
            
            // Create journal narrative
            $contactName = $request->contractor_id ? (Contact::find($request->contractor_id)->name ?? 'Unknown') : 'Cash';
            $data['journal_narrative'] = "Payment to {$contactName} - {$request->payment_for}";
            if ($request->remarks) {
                $data['journal_narrative'] .= " | {$request->remarks}";
            }
            
            Log::info('Creating payable with manual account selection', [
                'debit_account' => $debitAccount->account_code . ' - ' . $debitAccount->account_name,
                'credit_account' => $creditAccount->account_code . ' - ' . $creditAccount->account_name,
                'amount' => $request->amount,
                'contact' => $contactName
            ]);
            
            // Set default approval_status to DRAFT if not provided
            if (!isset($data['approval_status'])) {
                $data['approval_status'] = 'DRAFT';
            }
            
            $payable = Payable::create($data);
            $payable->load(['contractor', 'property', 'unit', 'creator', 'updater', 'debitAccount', 'creditAccount']);

            // IMPORTANT: Only create journal entry if payment is APPROVED
            // No financial impact unless approved
            if ($payable->approval_status === 'APPROVED' && $payable->debit_account_id && $payable->credit_account_id) {
                try {
                    // USE AccountingService method - Single source of truth
                    $journalEntry = $this->accountingService->createPayableJournalEntry($payable);
                    
                    if ($journalEntry) {
                        // Link payable to journal entry
                        $payable->update(['journal_entry_id' => $journalEntry->id]);
                    }
                } catch (\Exception $jeError) {
                    // Log error but don't fail payable creation
                    Log::error('Failed to create journal entry for payable', [
                        'payable_id' => $payable->id,
                        'voucher_number' => $payable->voucher_number,
                        'error' => $jeError->getMessage(),
                        'trace' => $jeError->getTraceAsString()
                    ]);
                }
            } else {
                Log::warning('Payable created without journal entry - pending approval or accounts not assigned', [
                    'payable_id' => $payable->id,
                    'voucher_number' => $payable->voucher_number,
                    'approval_status' => $payable->approval_status,
                    'debit_account_id' => $payable->debit_account_id,
                    'credit_account_id' => $payable->credit_account_id
                ]);
            }

            // Check if this is a petty cash replenishment
            if ($payable->payment_for === 'PETTY_CASH_FEEDING') {
                // Get fund_id and custodian_id from request or use defaults
                $fundId = $request->petty_cash_fund_id ?? null;
                $custodianId = $request->custodian_id ?? auth()->id();
                
                // Get or create petty cash fund for this custodian
                $fund = null;
                if ($fundId) {
                    $fund = \App\Models\PettyCashFund::find($fundId);
                }
                
                if (!$fund) {
                    // Check if custodian already has a fund
                    $fund = \App\Models\PettyCashFund::where('custodian_id', $custodianId)
                        ->where('status', 'ACTIVE')
                        ->first();
                    
                    if (!$fund) {
                        // Create new fund for this custodian
                        $custodian = \App\Models\User::find($custodianId);
                        $custodianName = $custodian ? $custodian->name : 'User-' . $custodianId;
                        
                        // Get the GL account that was already created
                        $glAccount = $payable->debitAccount;
                        
                        $fund = \App\Models\PettyCashFund::create([
                            'fund_name' => 'Petty Cash - ' . $custodianName,
                            'custodian_id' => $custodianId,
                            'gl_account_id' => $glAccount ? $glAccount->id : null,
                            'fund_code' => $glAccount ? 'PC-' . substr($glAccount->account_code, -3) : null,
                            'current_balance' => 0,
                            'initial_amount' => $payable->amount,
                            'max_limit' => 20000.00,
                            'status' => 'ACTIVE',
                            'created_by' => auth()->id()
                        ]);
                        
                        Log::info('Created new petty cash fund for custodian', [
                            'fund_id' => $fund->id,
                            'custodian' => $custodianName,
                            'gl_account_id' => $fund->gl_account_id
                        ]);
                    }
                }

                // Create petty cash replenishment
                $replenishmentNumber = \App\Models\PettyCashReplenishment::generateReplenishmentNumber();
                
                Log::info('Generating petty cash replenishment', [
                    'fund_id' => $fund->id,
                    'replenishment_number' => $replenishmentNumber,
                    'amount' => $payable->amount
                ]);
                
                $replenishment = \App\Models\PettyCashReplenishment::create([
                    'fund_id' => $fund->id,
                    'replenishment_number' => $replenishmentNumber,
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
                    'fund_id' => $fund->id,
                    'replenishment_id' => $replenishment->id,
                    'amount' => $payable->amount,
                    'custodian_id' => $custodianId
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
            $user = auth()->user();
            
            // Start building query
            $query = Property::with(['units' => function($query) {
                $query->select('id', 'property_id', 'unit_number', 'rent_amount');
            }])
            ->select('id', 'name', 'address', 'city', 'country');
            
            // Apply city filtering (consistent with PropertyController)
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                $accessibleCityIds = $user->getAccessibleCityIds();
                
                if (empty($accessibleCityIds)) {
                    // User has no cities assigned - return empty result
                    $query->whereRaw('1 = 0');
                } else {
                    // Filter properties by accessible cities
                    $query->whereIn('city_id', $accessibleCityIds);
                }
            }
            // Super admins see all properties (no filter applied)
            
            $properties = $query->orderBy('name')->get();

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
                    'created_by' => auth()->id() ?? 1,
                    'updated_by' => auth()->id() ?? 1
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
            $replenishment->created_by = auth()->id() ?? 1;
            $replenishment->updated_by = auth()->id() ?? 1;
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

            // AUTO-ASSIGN debit account if not set (for dynamic payment categories)
            if (!$payable->debit_account_id && $payable->payment_for) {
                // Convert payment_for to category name format (e.g., WEEKLY_PURCHASE -> Weekly Purchase)
                $categoryName = str_replace('_', ' ', $payable->payment_for);
                $categoryName = ucwords(strtolower($categoryName));
                
                // Look up payment category in database
                $paymentCategory = PaymentCategory::where('name', $categoryName)
                    ->where('is_active', true)
                    ->first();
                
                if ($paymentCategory) {
                    // Get the mapped account for this category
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

            $payable->approve(auth()->id(), $request->remarks ?? 'Approved via mark as paid');
            $payable->load(['contractor', 'debitAccount', 'creditAccount', 'vendorPayableAccount', 'invoicePayments.vendorInvoice']);

            // IMPORTANT: Create journal entry ONLY when approved (financial impact)
            // Preserve approval workflow - only create journal entry after approval
            if ($payable->debit_account_id && $payable->credit_account_id) {
                try {
                    // USE AccountingService method - Single source of truth
                    $journalEntry = $this->accountingService->createPayableJournalEntry($payable);
                    
                    if ($journalEntry) {
                        // Link payable to journal entry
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
                    // Don't fail the approval if journal entry fails, but log it
                }
            } else {
                Log::warning('Payable approved but missing GL accounts', [
                    'payable_id' => $payable->id,
                    'voucher_number' => $payable->voucher_number,
                    'debit_account_id' => $payable->debit_account_id,
                    'credit_account_id' => $payable->credit_account_id
                ]);
            }

            // IMPORTANT: If this payment is allocated to vendor invoices, create their journal entries now
            // This ensures vendor invoice liabilities are recorded when payment is approved, not when invoice is approved
            if ($payable->invoicePayments && $payable->invoicePayments->count() > 0) {
                foreach ($payable->invoicePayments as $invoicePayment) {
                    $invoice = $invoicePayment->vendorInvoice;
                    
                    // Only create journal entry if invoice doesn't have one yet and has required accounts
                    if (!$invoice->journal_entry_id && $invoice->expense_account_id && $invoice->payable_account_id) {
                        try {
                            $invoice->createInvoiceJournalEntry();
                            
                            Log::info('Vendor invoice journal entry created when payment approved', [
                                'invoice_id' => $invoice->id,
                                'invoice_number' => $invoice->invoice_number,
                                'payable_id' => $payable->id,
                                'journal_entry_id' => $invoice->journal_entry_id,
                                'amount' => $invoice->total_amount
                            ]);
                        } catch (\Exception $invJeError) {
                            Log::error('Failed to create vendor invoice journal entry', [
                                'invoice_id' => $invoice->id,
                                'invoice_number' => $invoice->invoice_number,
                                'payable_id' => $payable->id,
                                'error' => $invJeError->getMessage()
                            ]);
                            // Don't fail the approval if invoice journal entry fails
                        }
                    }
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
            
            // Determine branch_id from first item's property or user's default
            $branchId = $this->getBranchIdForPayable($request->items[0]['property_id'] ?? null);

            // Create the main payable
            $payable = Payable::create([
                'voucher_number' => Payable::generateVoucherNumber(),
                'receipt_number' => Payable::generateReceiptNumber($branchId),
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
                'created_by' => auth()->id() ?? 1, // Fallback to user ID 1
                'branch_id' => $branchId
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

    /**
     * Fix payment_for field for payables created from issued cheques
     * This will update payables that have the wrong payment_for value
     */
    public function fixIssuedChequePaymentFor(Request $request): JsonResponse
    {
        try {
            // Get all payables that are linked to issued cheques
            $payables = Payable::whereNotNull('cheque_id')
                ->where('payment_type', 'CHEQUE')
                ->get();
            
            $updated = 0;
            $errors = [];
            
            foreach ($payables as $payable) {
                try {
                    // Get the associated cheque
                    $cheque = \App\Models\Cheque::find($payable->cheque_id);
                    
                    if ($cheque && $cheque->cheque_type === 'issued') {
                        // Try to get payment_for from multiple sources
                        $metadata = $cheque->metadata ?? [];
                        $paymentFor = $metadata['payment_for'] ?? $cheque->payment_for ?? null;
                        
                        \Log::info('Checking payable for update', [
                            'payable_id' => $payable->id,
                            'cheque_id' => $cheque->id,
                            'cheque_number' => $cheque->cheque_number,
                            'current_payment_for' => $payable->payment_for,
                            'cheque_payment_for' => $cheque->payment_for,
                            'metadata_payment_for' => $metadata['payment_for'] ?? null,
                            'resolved_payment_for' => $paymentFor
                        ]);
                        
                        if ($paymentFor) {
                            // Check if it's already in the correct format (e.g., REFUND_TO_CUSTOMER)
                            $validEnums = [
                                'GENERAL',
                                'BUILDING_EXPENSES',
                                'OFFICE_EXPENSES',
                                'ADVANCE_PAYMENT',
                                'BANK_DEPOSIT',
                                'OWNER_PAYMENTS',
                                'PETTY_CASH_FEEDING',
                                'REFUND_TO_CUSTOMER',
                                'DEBT_NOTE_ADJUSTMENT',
                                'ADJUSTMENT',
                                'SUPPLIER_PAYMENTS',
                                'CASH_FEEDING',
                                'CASH_TRANSFER',
                            ];
                            
                            $mappedValue = null;
                            
                            // If it's already a valid enum, use it directly
                            if (in_array($paymentFor, $validEnums)) {
                                $mappedValue = $paymentFor;
                            } else {
                                // Otherwise, try to map it
                                $normalizedCategory = ucwords(strtolower($paymentFor));
                                $map = [
                                    'General' => 'GENERAL',
                                    'Building Expenses' => 'BUILDING_EXPENSES',
                                    'Office Expenses' => 'OFFICE_EXPENSES',
                                    'Advance Payment' => 'ADVANCE_PAYMENT',
                                    'Bank Deposit' => 'BANK_DEPOSIT',
                                    'Owner Payments' => 'OWNER_PAYMENTS',
                                    'Petty Cash Feeding' => 'PETTY_CASH_FEEDING',
                                    'Refund To Customer' => 'REFUND_TO_CUSTOMER',
                                    'Debt Note Adjustment' => 'DEBT_NOTE_ADJUSTMENT',
                                    'Adjustment' => 'ADJUSTMENT',
                                    'Supplier Payments' => 'SUPPLIER_PAYMENTS',
                                    'Cash Feeding' => 'CASH_FEEDING',
                                    'Cash Transfer' => 'CASH_TRANSFER',
                                ];
                                
                                $mappedValue = $map[$normalizedCategory] ?? null;
                            }
                            
                            if ($mappedValue && $mappedValue !== $payable->payment_for) {
                                $oldValue = $payable->payment_for;
                                $payable->payment_for = $mappedValue;
                                $payable->save();
                                
                                $updated++;
                                
                                \Log::info('Fixed payment_for for payable', [
                                    'payable_id' => $payable->id,
                                    'voucher_number' => $payable->voucher_number,
                                    'cheque_number' => $cheque->cheque_number,
                                    'old_value' => $oldValue,
                                    'new_value' => $mappedValue,
                                    'from_cheque' => $paymentFor
                                ]);
                            }
                        }
                    }
                } catch (\Exception $e) {
                    $errors[] = [
                        'payable_id' => $payable->id,
                        'error' => $e->getMessage()
                    ];
                    
                    \Log::error('Error fixing payable', [
                        'payable_id' => $payable->id,
                        'error' => $e->getMessage()
                    ]);
                }
            }
            
            return response()->json([
                'success' => true,
                'message' => "Fixed payment_for for {$updated} payables",
                'updated' => $updated,
                'total_checked' => $payables->count(),
                'errors' => $errors
            ]);
            
        } catch (\Exception $e) {
            \Log::error('Error fixing issued cheque payment_for', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to fix payment_for: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get payables report with filters
     */
    public function reports(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            
            // Fetch from Payables table
            $payablesQuery = Payable::with(['contractor', 'property', 'unit', 'creator', 'updater', 'approver']);
            
            // Apply branch filtering
            $this->applyBranchFilter($payablesQuery, $request, $user);

            // Apply filters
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

            if ($request->has('property_id')) {
                $payablesQuery->where('property_id', $request->property_id);
            }

            if ($request->has('search')) {
                $search = $request->search;
                $payablesQuery->where(function($q) use ($search) {
                    $q->where('voucher_number', 'like', "%{$search}%")
                      ->orWhere('receipt_number', 'like', "%{$search}%")
                      ->orWhere('remarks', 'like', "%{$search}%")
                      ->orWhere('pay_to', 'like', "%{$search}%")
                      ->orWhere('cheque_number', 'like', "%{$search}%")
                      ->orWhere('invoice_number', 'like', "%{$search}%")
                      ->orWhereHas('contractor', function($subQ) use ($search) {
                          $subQ->where('name', 'like', "%{$search}%");
                      })
                      ->orWhereHas('property', function($subQ) use ($search) {
                          $subQ->where('name', 'like', "%{$search}%");
                      });
                });
            }

            // Date range filter
            if ($request->has('start_date') && $request->has('end_date')) {
                $payablesQuery->whereBetween('payment_date', [$request->start_date, $request->end_date]);
            } elseif ($request->has('start_date')) {
                $payablesQuery->where('payment_date', '>=', $request->start_date);
            } elseif ($request->has('end_date')) {
                $payablesQuery->where('payment_date', '<=', $request->end_date);
            }

            $payables = $payablesQuery->orderBy('payment_date', 'desc')->orderBy('created_at', 'desc')->get();

            // Transform data
            $reportData = $payables->map(function($payable) {
                $payeeName = $payable->contractor ? $payable->contractor->name : ($payable->pay_to ?? 'Unknown');
                
                return [
                    'id' => $payable->id,
                    'voucher_number' => $payable->voucher_number ?? 'N/A',
                    'receipt_number' => $payable->receipt_number ?? 'N/A',
                    'payment_date' => $payable->payment_date,
                    'contractor_name' => $payeeName,
                    'property_name' => $payable->property ? $payable->property->name : 'N/A',
                    'unit_number' => $payable->unit ? $payable->unit->unit_number : 'N/A',
                    'amount' => number_format($payable->amount, 2),
                    'payment_type' => $payable->payment_type,
                    'cheque_number' => $payable->cheque_number ?? 'N/A',
                    'invoice_number' => $payable->invoice_number ?? 'N/A',
                    'payment_for' => $payable->payment_for,
                    'status' => $payable->status,
                    'remarks' => $payable->remarks ?? '',
                    'created_by' => $payable->creator ? $payable->creator->name : 'N/A',
                    'approved_by' => $payable->approver ? $payable->approver->name : 'N/A',
                    'created_at' => $payable->created_at->format('Y-m-d H:i:s'),
                ];
            });

            // Calculate summary
            $summary = [
                'total_count' => $reportData->count(),
                'total_amount' => $payables->sum('amount'),
                'pending_count' => $payables->where('status', 'PENDING')->count(),
                'pending_amount' => $payables->where('status', 'PENDING')->sum('amount'),
                'paid_count' => $payables->where('status', 'PAID')->count(),
                'paid_amount' => $payables->where('status', 'PAID')->sum('amount'),
                'approved_count' => $payables->where('status', 'APPROVED')->count(),
                'approved_amount' => $payables->where('status', 'APPROVED')->sum('amount'),
            ];

            return response()->json([
                'success' => true,
                'data' => $reportData,
                'summary' => $summary,
                'filters' => $request->all()
            ]);

        } catch (\Exception $e) {
            \Log::error('Payables report error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate payables report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Export payables report to Excel/CSV
     */
    public function exportExcel(Request $request)
    {
        try {
            // Get report data
            $response = $this->reports($request);
            $data = json_decode($response->getContent(), true);

            if (!$data['success']) {
                return response()->json($data, 500);
            }

            $reportData = $data['data'];
            
            if (empty($reportData)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No data to export'
                ], 404);
            }

            // Generate CSV
            $filename = 'payables_report_' . now()->format('Y-m-d_His') . '.csv';
            
            $headers = [
                'Content-Type' => 'text/csv; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                'Pragma' => 'no-cache',
                'Expires' => '0'
            ];

            $callback = function() use ($reportData, $data) {
                $output = fopen('php://output', 'w');
                
                // Add BOM for UTF-8 Excel compatibility
                fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

                // Write header row
                $headerRow = [
                    'ID',
                    'Voucher Number',
                    'Receipt Number',
                    'Payment Date',
                    'Contractor/Payee',
                    'Property',
                    'Unit',
                    'Amount',
                    'Payment Type',
                    'Cheque Number',
                    'Invoice Number',
                    'Payment For',
                    'Status',
                    'Remarks',
                    'Created By',
                    'Approved By',
                    'Created At'
                ];
                fputcsv($output, $headerRow);

                // Write data rows
                foreach ($reportData as $row) {
                    fputcsv($output, [
                        $row['id'],
                        $row['voucher_number'],
                        $row['receipt_number'],
                        $row['payment_date'],
                        $row['contractor_name'],
                        $row['property_name'],
                        $row['unit_number'],
                        $row['amount'],
                        $row['payment_type'],
                        $row['cheque_number'],
                        $row['invoice_number'],
                        $row['payment_for'],
                        $row['status'],
                        $row['remarks'],
                        $row['created_by'],
                        $row['approved_by'],
                        $row['created_at']
                    ]);
                }

                // Add summary section
                if (isset($data['summary'])) {
                    $summary = $data['summary'];
                    fputcsv($output, []); // Empty row
                    fputcsv($output, ['SUMMARY']);
                    fputcsv($output, ['Total Records', $summary['total_count']]);
                    fputcsv($output, ['Total Amount', number_format($summary['total_amount'], 2)]);
                    fputcsv($output, ['Pending Count', $summary['pending_count']]);
                    fputcsv($output, ['Pending Amount', number_format($summary['pending_amount'], 2)]);
                    fputcsv($output, ['Paid Count', $summary['paid_count']]);
                    fputcsv($output, ['Paid Amount', number_format($summary['paid_amount'], 2)]);
                    fputcsv($output, ['Approved Count', $summary['approved_count']]);
                    fputcsv($output, ['Approved Amount', number_format($summary['approved_amount'], 2)]);
                }

                fclose($output);
            };

            return response()->stream($callback, 200, $headers);

        } catch (\Exception $e) {
            \Log::error('Export payables Excel error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to export report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Export payables report to PDF
     */
    public function exportPDF(Request $request)
    {
        try {
            // Get report data
            $response = $this->reports($request);
            $data = json_decode($response->getContent(), true);

            if (!$data['success']) {
                return response()->json($data, 500);
            }

            $reportData = $data['data'];
            $summary = $data['summary'] ?? [];
            
            if (empty($reportData)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No data to export'
                ], 404);
            }

            // Generate HTML for PDF
            $html = $this->generatePayablesPDFHTML($reportData, $summary, $request->all());

            // Generate PDF using dompdf
            $options = new \Dompdf\Options();
            $options->set('isHtml5ParserEnabled', true);
            $options->set('isPhpEnabled', true);
            $options->set('defaultFont', 'Arial');
            
            $dompdf = new \Dompdf\Dompdf($options);
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();

            $filename = 'payables_report_' . now()->format('Y-m-d_His') . '.pdf';
            
            return response($dompdf->output(), 200)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');

        } catch (\Exception $e) {
            \Log::error('Export payables PDF error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to export PDF',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Generate HTML for PDF report
     */
    private function generatePayablesPDFHTML($reportData, $summary, $filters)
    {
        $totalAmount = $summary['total_amount'] ?? 0;
        $totalCount = $summary['total_count'] ?? 0;
        
        $filterText = '';
        if (isset($filters['start_date']) && isset($filters['end_date'])) {
            $filterText .= "Date Range: {$filters['start_date']} to {$filters['end_date']}<br>";
        }
        if (isset($filters['status']) && $filters['status'] !== 'ALL') {
            $filterText .= "Status: {$filters['status']}<br>";
        }
        if (isset($filters['payment_type']) && $filters['payment_type'] !== 'ALL') {
            $filterText .= "Payment Type: {$filters['payment_type']}<br>";
        }
        if (isset($filters['payment_for']) && $filters['payment_for'] !== 'ALL') {
            $filterText .= "Payment For: {$filters['payment_for']}<br>";
        }

        $html = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <style>
                body {
                    font-family: Arial, sans-serif;
                    font-size: 10px;
                    margin: 20px;
                }
                .header {
                    text-align: center;
                    margin-bottom: 20px;
                    border-bottom: 2px solid #333;
                    padding-bottom: 10px;
                }
                .header h1 {
                    margin: 0;
                    font-size: 18px;
                    color: #333;
                }
                .header .subtitle {
                    font-size: 11px;
                    color: #666;
                    margin-top: 5px;
                }
                .filters {
                    margin-bottom: 15px;
                    padding: 10px;
                    background-color: #f5f5f5;
                    border-radius: 4px;
                }
                .filters strong {
                    display: block;
                    margin-bottom: 5px;
                }
                table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-bottom: 20px;
                }
                th {
                    background-color: #4a5568;
                    color: white;
                    padding: 8px 5px;
                    text-align: left;
                    font-size: 9px;
                    font-weight: bold;
                    border: 1px solid #2d3748;
                }
                td {
                    padding: 6px 5px;
                    border: 1px solid #e2e8f0;
                    font-size: 9px;
                }
                tr:nth-child(even) {
                    background-color: #f7fafc;
                }
                .summary {
                    margin-top: 20px;
                    padding: 15px;
                    background-color: #edf2f7;
                    border-radius: 4px;
                }
                .summary h3 {
                    margin: 0 0 10px 0;
                    font-size: 12px;
                }
                .summary-grid {
                    display: table;
                    width: 100%;
                }
                .summary-row {
                    display: table-row;
                }
                .summary-label {
                    display: table-cell;
                    padding: 5px;
                    font-weight: bold;
                    width: 40%;
                }
                .summary-value {
                    display: table-cell;
                    padding: 5px;
                    text-align: right;
                }
                .footer {
                    margin-top: 30px;
                    text-align: center;
                    font-size: 9px;
                    color: #666;
                    border-top: 1px solid #ccc;
                    padding-top: 10px;
                }
                .status-pending { color: #d97706; font-weight: bold; }
                .status-paid { color: #059669; font-weight: bold; }
                .status-approved { color: #2563eb; font-weight: bold; }
            </style>
        </head>
        <body>
            <div class="header">
                <h1>Payables Report</h1>
                <div class="subtitle">Generated on ' . now()->format('d M Y, h:i A') . '</div>
            </div>';

        if ($filterText) {
            $html .= '<div class="filters"><strong>Applied Filters:</strong>' . $filterText . '</div>';
        }

        $html .= '
            <table>
                <thead>
                    <tr>
                        <th style="width: 5%;">ID</th>
                        <th style="width: 8%;">Voucher #</th>
                        <th style="width: 7%;">Date</th>
                        <th style="width: 12%;">Contractor</th>
                        <th style="width: 10%;">Property</th>
                        <th style="width: 8%;">Amount</th>
                        <th style="width: 7%;">Type</th>
                        <th style="width: 8%;">Cheque #</th>
                        <th style="width: 10%;">Payment For</th>
                        <th style="width: 7%;">Status</th>
                        <th style="width: 12%;">Remarks</th>
                    </tr>
                </thead>
                <tbody>';

        foreach ($reportData as $row) {
            $statusClass = 'status-' . strtolower($row['status']);
            $html .= '
                    <tr>
                        <td>' . htmlspecialchars($row['id']) . '</td>
                        <td>' . htmlspecialchars($row['voucher_number']) . '</td>
                        <td>' . htmlspecialchars($row['payment_date']) . '</td>
                        <td>' . htmlspecialchars($row['contractor_name']) . '</td>
                        <td>' . htmlspecialchars($row['property_name']) . '</td>
                        <td style="text-align: right;">' . htmlspecialchars($row['amount']) . '</td>
                        <td>' . htmlspecialchars($row['payment_type']) . '</td>
                        <td>' . htmlspecialchars($row['cheque_number']) . '</td>
                        <td>' . htmlspecialchars(str_replace('_', ' ', $row['payment_for'])) . '</td>
                        <td class="' . $statusClass . '">' . htmlspecialchars($row['status']) . '</td>
                        <td>' . htmlspecialchars(substr($row['remarks'], 0, 50)) . '</td>
                    </tr>';
        }

        $html .= '
                </tbody>
            </table>

            <div class="summary">
                <h3>Summary</h3>
                <div class="summary-grid">
                    <div class="summary-row">
                        <div class="summary-label">Total Records:</div>
                        <div class="summary-value">' . number_format($summary['total_count']) . '</div>
                    </div>
                    <div class="summary-row">
                        <div class="summary-label">Total Amount:</div>
                        <div class="summary-value">AED ' . number_format($summary['total_amount'], 2) . '</div>
                    </div>
                    <div class="summary-row">
                        <div class="summary-label">Pending Count:</div>
                        <div class="summary-value">' . number_format($summary['pending_count']) . '</div>
                    </div>
                    <div class="summary-row">
                        <div class="summary-label">Pending Amount:</div>
                        <div class="summary-value">AED ' . number_format($summary['pending_amount'], 2) . '</div>
                    </div>
                    <div class="summary-row">
                        <div class="summary-label">Paid Count:</div>
                        <div class="summary-value">' . number_format($summary['paid_count']) . '</div>
                    </div>
                    <div class="summary-row">
                        <div class="summary-label">Paid Amount:</div>
                        <div class="summary-value">AED ' . number_format($summary['paid_amount'], 2) . '</div>
                    </div>
                    <div class="summary-row">
                        <div class="summary-label">Approved Count:</div>
                        <div class="summary-value">' . number_format($summary['approved_count']) . '</div>
                    </div>
                    <div class="summary-row">
                        <div class="summary-label">Approved Amount:</div>
                        <div class="summary-value">AED ' . number_format($summary['approved_amount'], 2) . '</div>
                    </div>
                </div>
            </div>

            <div class="footer">
                <p>This is a system generated report from Property Management System</p>
            </div>
        </body>
        </html>';

        return $html;
    }
    
    /**
     * Create payment with invoice allocations
     * This enables paying multiple invoices with a single payment
     */
    public function storeWithInvoiceAllocations(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'vendor_id' => 'required|exists:contacts,id',
            'payment_date' => 'required|date',
            'payment_type' => 'required|in:CHEQUE,CASH,BANK_TRANSFER',
            'cheque_number' => 'nullable|string|max:50',
            'bank_transfer_number' => 'nullable|string|max:255',
            'bank_account' => 'nullable|string|max:255',
            'remarks' => 'nullable|string',
            'expense_account_id' => 'required|exists:chart_of_accounts,id',
            'payable_account_id' => 'required|exists:chart_of_accounts,id',
            'invoice_allocations' => 'required|array|min:1',
            'invoice_allocations.*.invoice_id' => 'required|exists:vendor_invoices,id',
            'invoice_allocations.*.amount' => 'required|numeric|min:0.01',
            'invoice_allocations.*.vat_amount' => 'nullable|numeric|min:0',
            'invoice_allocations.*.discount' => 'nullable|numeric|min:0',
            'invoice_allocations.*.notes' => 'nullable|string|max:500',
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

            // Calculate total payment amount (including VAT)
            $totalAmount = collect($request->invoice_allocations)->sum(function($allocation) {
                return $allocation['amount'] + ($allocation['vat_amount'] ?? 0);
            });
            
            // Determine branch_id
            $branchId = $this->getBranchIdForPayable(null);

            // Create the payment voucher
            $paymentData = [
                'voucher_number' => \App\Models\Payable::generateVoucherNumber(),
                'receipt_number' => \App\Models\Payable::generateReceiptNumber($branchId),
                'contractor_id' => $request->vendor_id,
                'payment_date' => $request->payment_date,
                'amount' => $totalAmount,
                'payment_type' => $request->payment_type,
                'cheque_number' => $request->cheque_number,
                'payment_for' => 'SUPPLIER_PAYMENTS',
                'bank_account' => $request->bank_account,
                'remarks' => $request->remarks,
                'debit_account_id' => $request->expense_account_id,  // GL Account to debit (expense/asset)
                'credit_account_id' => $request->payable_account_id, // GL Account to credit (vendor payable)
                'status' => 'PENDING',
                'approval_status' => 'DRAFT',
                'created_by' => auth()->id() ?? 1, // Fallback to user ID 1
                'branch_id' => $branchId,
            ];

            $payment = \App\Models\Payable::create($paymentData);

            // NOTE: Journal entry creation REMOVED from here
            // It will be created when payment is approved via "Mark as Paid & Approve" in /finance/payables
            // This ensures GL is only updated after proper approval workflow
            
            \Log::info('Payment with invoice allocations created (awaiting approval)', [
                'payment_id' => $payment->id,
                'voucher_number' => $payment->voucher_number,
                'amount' => $totalAmount,
                'vendor_id' => $request->vendor_id,
                'status' => $payment->status,
                'approval_status' => $payment->approval_status,
                'note' => 'Journal entry will be created when payment is approved'
            ]);

            // Create invoice allocations and update invoices
            $invoiceAllocationsData = [];
            foreach ($request->invoice_allocations as $allocation) {
                $invoice = \App\Models\VendorInvoice::findOrFail($allocation['invoice_id']);

                // Validate invoice can be paid
                if (!$invoice->canBePaid()) {
                    throw new \Exception("Invoice {$invoice->invoice_number} cannot be paid in its current status");
                }

                // Validate allocation amount
                if ($allocation['amount'] > $invoice->outstanding_amount) {
                    throw new \Exception("Allocation amount exceeds outstanding amount for invoice {$invoice->invoice_number}");
                }

                // Record payment allocation
                $discount = $allocation['discount'] ?? 0;
                $notes = $allocation['notes'] ?? null;
                $vatAmount = $allocation['vat_amount'] ?? 0;
                $invoicePayment = $invoice->recordPayment($payment, $allocation['amount'], $discount, $notes, $vatAmount);
                
                $invoiceAllocationsData[] = [
                    'invoice' => $invoice,
                    'amount' => $allocation['amount'],
                    'allocation' => $invoicePayment
                ];
            }

            $payment->load(['contractor', 'creator', 'invoicePayments.vendorInvoice']);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Payment created with invoice allocations',
                'data' => $payment
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Failed to create payment with invoice allocations', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create payment',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get allocations for a payment
     */
    public function getAllocations($id): JsonResponse
    {
        try {
            $payment = \App\Models\Payable::with([
                'invoicePayments.vendorInvoice.vendor',
                'invoicePayments.vendorInvoice.property',
                'invoicePayments.vendorInvoice.unit'
            ])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $payment->invoicePayments
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch allocations',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Get unpaid invoices summary for a vendor
     */
    public function getVendorUnpaidInvoices(Request $request, $vendorId): JsonResponse
    {
        try {
            $invoices = \App\Models\VendorInvoice::where('vendor_id', $vendorId)
                ->unpaid()
                ->with(['property', 'unit', 'expenseAccount'])
                ->orderBy('due_date', 'asc')
                ->get();

            $summary = [
                'total_invoices' => $invoices->count(),
                'total_outstanding' => $invoices->sum('outstanding_amount'),
                'overdue_invoices' => $invoices->filter(fn($inv) => $inv->isOverdue())->count(),
                'overdue_amount' => $invoices->filter(fn($inv) => $inv->isOverdue())->sum('outstanding_amount'),
            ];

            return response()->json([
                'success' => true,
                'data' => [
                    'invoices' => $invoices,
                    'summary' => $summary
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch unpaid invoices',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
