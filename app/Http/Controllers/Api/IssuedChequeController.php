<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cheque;
use App\Services\AccountingService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;

class IssuedChequeController extends Controller
{
    protected $accountingService;

    // Status constants for issued cheques (same as regular cheques)
    const STATUS_NEW = 'new';
    const STATUS_SUBMITTED = 'submitted';
    const STATUS_CLEARED = 'cleared';
    const STATUS_CANCELLED = 'cancelled';

    public function __construct(AccountingService $accountingService)
    {
        $this->accountingService = $accountingService;
    }

    /**
     * Generate voucher number
     */
    private function generateVoucherNumber(): string
    {
        $lastVoucher = \App\Models\FinancialVoucher::orderBy('id', 'desc')->first();
        $lastNumber = $lastVoucher ? (int) $lastVoucher->voucher_number : 0;
        $nextNumber = $lastNumber + 1;
        return str_pad($nextNumber, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Display a listing of issued cheques
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            
            $query = Cheque::where('cheque_type', 'issued')
                ->orWhere(function($q) {
                    // Fallback: if cheque_type doesn't exist, use metadata or method field
                    $q->whereNull('contract_id')
                      ->whereNull('tenant_id')
                      ->whereNotNull('pay_to');
                });
            
            // Apply city-based access control
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                $accessibleCityIds = $user->getAccessibleCityIds();
                
                if (empty($accessibleCityIds)) {
                    // User has no cities assigned, return empty result
                    return response()->json([
                        'success' => true,
                        'data' => [],
                        'pagination' => [
                            'current_page' => 1,
                            'last_page' => 1,
                            'per_page' => 15,
                            'total' => 0
                        ]
                    ]);
                }
                
                // Filter issued cheques by property's city_id (if property is linked)
                // For issued cheques without property, they won't be visible to non-super-admins
                $query->whereHas('property', function($q) use ($accessibleCityIds) {
                    $q->whereIn('city_id', $accessibleCityIds);
                });
            }

            // Search filter
            if ($request->has('search') && $request->search) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('cheque_number', 'like', "%{$search}%")
                      ->orWhere('pay_to', 'like', "%{$search}%")
                      ->orWhere('notes', 'like', "%{$search}%");
                });
            }

            // Status filter
            if ($request->has('status') && $request->status) {
                $status = strtolower($request->status);
                // Map frontend status to backend status
                $statusMap = [
                    'NEW' => self::STATUS_NEW,
                    'SUBMITTED' => self::STATUS_SUBMITTED,
                    'CLEARED' => self::STATUS_CLEARED,
                    'CANCELLED' => self::STATUS_CANCELLED,
                ];
                $backendStatus = $statusMap[$status] ?? $status;
                $query->where('status', $backendStatus);
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'created_at');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            // Pagination
            $perPage = $request->get('per_page', 15);
            $cheques = $query->paginate($perPage);

            // Transform cheques for frontend
            $cheques->getCollection()->transform(function ($cheque) {
                return $this->transformIssuedCheque($cheque);
            });

            return response()->json([
                'success' => true,
                'data' => $cheques->items(),
                'pagination' => [
                    'current_page' => $cheques->currentPage(),
                    'last_page' => $cheques->lastPage(),
                    'per_page' => $cheques->perPage(),
                    'total' => $cheques->total()
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch issued cheques',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created issued cheque
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'cheque_number' => 'required|string|max:255',
            'vendor_name' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'issue_date' => 'required|date',
            'payment_purpose' => 'nullable|string',
            'payment_for' => 'required|string|max:255',
            'bank_name' => 'nullable|string|max:255',
            'account_number' => 'nullable|string|max:255',
            'property_id' => 'nullable|integer|exists:properties,id',
            'property_name' => 'nullable|string|max:255',
            'unit_id' => 'nullable|integer|exists:units,id',
            'unit_number' => 'nullable|string|max:255',
            'invoice_number' => 'nullable|string|max:255',
            'debit_account_id' => 'nullable|integer|exists:chart_of_accounts,id',
            'credit_account_id' => 'nullable|integer|exists:chart_of_accounts,id',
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

            $chequeData = [
                'cheque_number' => $request->cheque_number,
                'amount' => $request->amount,
                'currency' => $request->currency ?? 'AED',
                'issue_date' => $request->issue_date,
                'due_date' => $request->issue_date, // For issued cheques, due_date = issue_date
                'bank_name' => $request->bank_name ?? null,
                'account_number' => $request->account_number ?? null,
                'status' => self::STATUS_NEW,
                'pay_to' => $request->vendor_name,
                'notes' => $request->payment_purpose ?? '',
                'cheque_type' => 'issued',
                'property_id' => $request->property_id ?? null,
                'property_name' => $request->property_name ?? null,
                'unit_id' => $request->unit_id ?? null,
                'unit_number' => $request->unit_number ?? null,
                'invoice_number' => $request->invoice_number ?? null,
                'debit_account_id' => $request->debit_account_id ?? null,
                'credit_account_id' => $request->credit_account_id ?? null,
                'metadata' => [
                    'vendor_name' => $request->vendor_name,
                    'payment_purpose' => $request->payment_purpose ?? '',
                    'payment_for' => $request->payment_for,
                    'issued_cheque' => true,
                ],
            ];

            $cheque = Cheque::create($chequeData);

            // Log creation event
            $cheque->logEvent('created', Auth::id() ?? 1, Auth::user()->name ?? 'System', 'Issued cheque created');

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Issued cheque created successfully',
                'data' => $this->transformIssuedCheque($cheque)
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Failed to create issued cheque', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create issued cheque',
                'error' => $e->getMessage(),
                'trace' => config('app.debug') ? $e->getTraceAsString() : null
            ], 500);
        }
    }

    /**
     * Display the specified issued cheque
     */
    public function show(string $id): JsonResponse
    {
        try {
            $cheque = Cheque::where('id', $id)
                ->where(function($q) {
                    $q->where('cheque_type', 'issued')
                      ->orWhere(function($q2) {
                          $q2->whereNull('contract_id')
                             ->whereNull('tenant_id')
                             ->whereNotNull('pay_to');
                      });
                })
                ->firstOrFail();

            return response()->json([
                'success' => true,
                'data' => $this->transformIssuedCheque($cheque)
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Issued cheque not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Get issued cheque with full audit trail
     * Fetches cheque with events for timeline display
     */
    public function getWithAuditTrail(string $id): JsonResponse
    {
        try {
            $cheque = Cheque::where('id', $id)
                ->where(function($q) {
                    $q->where('cheque_type', 'issued')
                      ->orWhere(function($q2) {
                          $q2->whereNull('contract_id')
                             ->whereNull('tenant_id')
                             ->whereNotNull('pay_to');
                      });
                })
                ->with([
                    'events' => function($query) {
                        $query->orderBy('timestamp', 'desc');
                    }
                ])
                ->firstOrFail();

            // Format events for timeline
            $timeline = $cheque->events->map(function($event) {
                $timestamp = \Carbon\Carbon::parse($event->timestamp);
                return [
                    'id' => $event->id,
                    'type' => $event->event_type,
                    'timestamp' => $timestamp->format('Y-m-d H:i:s'),
                    'date' => $timestamp->format('M d, Y'),
                    'time' => $timestamp->format('h:i A'),
                    'user_id' => $event->user_id,
                    'user_name' => $event->user_name,
                    'remarks' => $event->remarks,
                    'relative_time' => $timestamp->diffForHumans()
                ];
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'cheque' => $this->transformIssuedCheque($cheque),
                    'timeline' => $timeline,
                    'allowed_transitions' => $this->getAllowedTransitions($cheque->status)
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to fetch issued cheque with audit trail', [
                'id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch issued cheque with audit trail',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get allowed transitions for issued cheque status
     */
    private function getAllowedTransitions(string $currentStatus): array
    {
        $allowedTransitions = [
            self::STATUS_NEW => [self::STATUS_SUBMITTED, self::STATUS_CANCELLED],
            self::STATUS_SUBMITTED => [self::STATUS_CLEARED, self::STATUS_CANCELLED],
            self::STATUS_CLEARED => [], // Terminal state
            self::STATUS_CANCELLED => [], // Terminal state
        ];

        return $allowedTransitions[$currentStatus] ?? [];
    }

    /**
     * Update the specified issued cheque
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'cheque_number' => 'sometimes|string|max:255',
            'vendor_name' => 'sometimes|string|max:255',
            'amount' => 'sometimes|numeric|min:0.01',
            'issue_date' => 'sometimes|date',
            'payment_purpose' => 'sometimes|string',
            'voucher_number' => 'nullable|string|max:255',
            'bank_name' => 'sometimes|string|max:255',
            'notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $cheque = Cheque::where('id', $id)
                ->where(function($q) {
                    $q->where('cheque_type', 'issued')
                      ->orWhere(function($q2) {
                          $q2->whereNull('contract_id')
                             ->whereNull('tenant_id')
                             ->whereNotNull('pay_to');
                      });
                })
                ->firstOrFail();

            DB::beginTransaction();

            $updateData = [];
            if ($request->has('cheque_number')) $updateData['cheque_number'] = $request->cheque_number;
            if ($request->has('amount')) $updateData['amount'] = $request->amount;
            if ($request->has('issue_date')) {
                $updateData['issue_date'] = $request->issue_date;
                $updateData['due_date'] = $request->issue_date;
            }
            if ($request->has('bank_name')) $updateData['bank_name'] = $request->bank_name;
            if ($request->has('account_number')) $updateData['account_number'] = $request->account_number;
            if ($request->has('voucher_number')) $updateData['voucher_number'] = $request->voucher_number;

            if ($request->has('vendor_name')) {
                $updateData['pay_to'] = $request->vendor_name;
                $metadata = $cheque->metadata ?? [];
                $metadata['vendor_name'] = $request->vendor_name;
                $updateData['metadata'] = $metadata;
            }

            if ($request->has('payment_purpose')) {
                $metadata = $cheque->metadata ?? [];
                $metadata['payment_purpose'] = $request->payment_purpose;
                $updateData['metadata'] = $metadata;
                $notes = $request->payment_purpose;
                if ($request->has('notes') && $request->notes) {
                    $notes .= "\n\n" . $request->notes;
                }
                $updateData['notes'] = $notes;
            } elseif ($request->has('notes')) {
                $metadata = $cheque->metadata ?? [];
                $paymentPurpose = $metadata['payment_purpose'] ?? '';
                $updateData['notes'] = $paymentPurpose . ($request->notes ? "\n\n" . $request->notes : '');
            }

            $cheque->update($updateData);

            // Log update event
            $cheque->logEvent('updated', Auth::id() ?? 1, Auth::user()->name ?? 'System', 'Issued cheque updated');

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Issued cheque updated successfully',
                'data' => $this->transformIssuedCheque($cheque->fresh())
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update issued cheque',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update issued cheque status
     */
    public function updateStatus(Request $request, string $id): JsonResponse
    {
        // Prepare validation rules
        $rules = [
            'status' => 'required|string|in:new,submitted,cleared,cancelled',
            'voucher_number' => 'nullable|string|max:255',
            'reason' => 'required_if:status,cancelled|nullable|string',
            'notes' => 'nullable|string',
        ];
        
        // Add conditional rules for submitted status
        if ($request->status === 'submitted') {
            $rules['submitted_to_bank'] = 'required|string|max:255';
            $rules['handed_over_to'] = 'required|string|max:255';
            $rules['date'] = 'required|date';
        } else {
            $rules['submitted_to_bank'] = 'nullable|string|max:255';
            $rules['handed_over_to'] = 'nullable|string|max:255';
            $rules['date'] = 'nullable|date';
        }
        
        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            \Log::error('Issued cheque status update validation failed', [
                'id' => $id,
                'request' => $request->all(),
                'errors' => $validator->errors()->toArray()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $cheque = Cheque::where('id', $id)
                ->where(function($q) {
                    $q->where('cheque_type', 'issued')
                      ->orWhere(function($q2) {
                          $q2->whereNull('contract_id')
                             ->whereNull('tenant_id')
                             ->whereNotNull('pay_to');
                      });
                })
                ->firstOrFail();

            DB::beginTransaction();

            $oldStatus = $cheque->status;
            $newStatus = $request->status;

            // Validate status transition
            if (!$this->canTransitionTo($oldStatus, $newStatus)) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot transition from {$oldStatus} to {$newStatus}",
                ], 400);
            }

            $userId = Auth::id() ?? 1;
            $userName = Auth::user() ? Auth::user()->name : 'System';

            $updateData = [
                'status' => $newStatus,
                'status_date' => now(),
                'status_updated_by' => $userId,
                'status_updated_at' => now(),
            ];

            switch ($newStatus) {
                case self::STATUS_SUBMITTED:
                    $updateData['submission_date'] = $request->date ?? now();
                    $updateData['submitted_to_bank'] = $request->submitted_to_bank ?? null;
                    $updateData['handed_over_to'] = $request->handed_over_to ?? null;
                    break;

                case self::STATUS_CLEARED:
                    $updateData['clearance_date'] = now();
                    if ($request->voucher_number) {
                        $updateData['voucher_number'] = $request->voucher_number;
                    }
                    break;

                case self::STATUS_CANCELLED:
                    $updateData['cancel_reason'] = $request->reason;
                    $updateData['cancel_notes'] = $request->notes;
                    break;
            }

            if ($request->notes && $newStatus !== self::STATUS_CANCELLED) {
                $updateData['notes'] = ($cheque->notes ?? '') . "\n\n" . $request->notes;
            }

            $cheque->update($updateData);

            // Log status change event
            $eventType = match($newStatus) {
                self::STATUS_SUBMITTED => 'submit',
                self::STATUS_CLEARED => 'clear',
                self::STATUS_CANCELLED => 'cancel',
                default => 'created' // Fallback to 'created' if status doesn't match (shouldn't happen for issued cheques)
            };

            $remarks = "Status changed from {$oldStatus} to {$newStatus}";
            if ($request->notes) {
                $remarks .= ": " . $request->notes;
            }

            $cheque->logEvent($eventType, $userId, $userName, $remarks);

            // 🆕 ACCOUNTING INTEGRATION: Create PAYABLE for cleared issued cheque
            // Modified to align with user requirement: /finance/payables uses Payable model
            $paymentVoucher = null;
            if ($newStatus === self::STATUS_CLEARED) {
                try {
                    // Check if Chart of Accounts exists before attempting accounting integration
                    $chartOfAccountsExists = \App\Models\ChartOfAccount::count() > 0;
                    
                    if (!$chartOfAccountsExists) {
                        \Log::warning('🔍 Chart of Accounts not found - creating payable without accounting integration for issued cheque clearance');
                        // Create PAYABLE without accounting integration
                        $metadata = $cheque->metadata ?? [];
                        // Get payment_for from cheque model first, then fallback to metadata
                        $paymentCategory = $cheque->payment_for ?? $metadata['payment_for'] ?? 'GENERAL';
                        $vendorName = $cheque->pay_to ?? $metadata['vendor_name'] ?? 'Unknown';
                        
                        // Debug logging
                        \Log::info('🔍 Creating payable from issued cheque', [
                            'cheque_id' => $cheque->id,
                            'cheque_number' => $cheque->cheque_number,
                            'cheque_payment_for' => $cheque->payment_for,
                            'metadata' => $metadata,
                            'payment_category_raw' => $paymentCategory,
                            'payment_category_mapped' => $this->mapPaymentForEnum($paymentCategory)
                        ]);
                        
                        // Try to find contractor contact
                        $contact = \App\Models\Contact::where('name', $vendorName)->first();
                        $contractorId = $contact ? $contact->id : null;
                        
                        // Determine branch_id from cheque's property
                        $branchId = null;
                        if ($cheque->property_id) {
                            $property = \App\Models\Property::find($cheque->property_id);
                            if ($property && $property->city && $property->city->branch_id) {
                                $branchId = $property->city->branch_id;
                            }
                        }
                        // Fallback to user's default branch if no property branch found
                        if (!$branchId && auth()->user()) {
                            $branchId = auth()->user()->branch_id ?? 1;
                        }
                        if (!$branchId) {
                            $branchId = 1; // Ultimate fallback
                        }
                        
                        // Generate receipt number (sequential across both Payables and FinancialVoucher)
                        $receiptNumber = \App\Models\Payable::generateReceiptNumber($branchId);
                        
                        // Generate voucher number for Payable (PV-YYYY-XXX)
                        $voucherNumber = \App\Models\Payable::generateVoucherNumber();
                        
                        $paymentVoucher = \App\Models\Payable::create([
                            'voucher_number' => $voucherNumber,
                            'receipt_number' => $receiptNumber,
                            'contractor_id' => $contractorId,
                            'pay_to' => $vendorName, // Store manual payee name
                            'payment_date' => $cheque->clearance_date ?? now()->toDateString(),
                            'amount' => $cheque->amount,
                            'payment_type' => 'CHEQUE',
                            'cheque_id' => $cheque->id,
                            'cheque_number' => $cheque->cheque_number,
                            'payment_for' => $this->mapPaymentForEnum($paymentCategory),
                            'property_id' => $cheque->property_id,
                            'unit_id' => $cheque->unit_id,
                            'invoice_number' => $cheque->invoice_number ?? null,
                            'debit_account_id' => $cheque->debit_account_id ?? null,
                            'credit_account_id' => $cheque->credit_account_id ?? null,
                            'bank_account' => $cheque->account_number && $cheque->bank_name 
                                ? $cheque->account_number . ' - ' . $cheque->bank_name 
                                : $cheque->bank_name ?? null,
                            'remarks' => $metadata['payment_purpose'] ?? $cheque->notes ?? null,
                            'status' => 'PAID', // Cleared means PAID
                            'approval_status' => 'APPROVED', // Auto-approve since cheque is cleared
                            'approved_by' => auth()->id(),
                            'approved_at' => now(),
                            'created_by' => auth()->id() ?? 1,
                            'branch_id' => $branchId
                        ]);
                        
                        // Create journal entry if accounts are provided
                        if ($paymentVoucher->debit_account_id && $paymentVoucher->credit_account_id) {
                            $paymentVoucher->load(['debitAccount', 'creditAccount']);
                            if ($paymentVoucher->debitAccount && $paymentVoucher->creditAccount) {
                                try {
                                    $journalEntry = $this->accountingService->createJournalEntry(
                                        'PAYABLE',
                                        $paymentVoucher->id,
                                        "Payment to {$vendorName} - {$paymentVoucher->voucher_number}",
                                        $paymentVoucher->payment_date
                                    );

                                    // Add debit line (expense account)
                                    $this->accountingService->addJournalEntryLine(
                                        $journalEntry,
                                        $paymentVoucher->debitAccount,
                                        $paymentVoucher->amount,
                                        0,
                                        "Payment for {$paymentVoucher->payment_for}"
                                    );

                                    // Add credit line (cash/bank account)
                                    $this->accountingService->addJournalEntryLine(
                                        $journalEntry,
                                        $paymentVoucher->creditAccount,
                                        0,
                                        $paymentVoucher->amount,
                                        "Payment via CHEQUE"
                                    );

                                    // Post journal entry automatically
                                    $journalEntry->post();

                                    // Link payable to journal entry
                                    if (\DB::getSchemaBuilder()->hasColumn('payables', 'journal_entry_id')) {
                                        $paymentVoucher->update(['journal_entry_id' => $journalEntry->id]);
                                    }

                                    \Log::info('Journal entry created for cleared issued cheque payable', [
                                        'payable_id' => $paymentVoucher->id,
                                        'journal_entry_id' => $journalEntry->id,
                                        'amount' => $paymentVoucher->amount
                                    ]);
                                } catch (\Exception $jeError) {
                                    \Log::error('Failed to create journal entry for cleared issued cheque payable', [
                                        'payable_id' => $paymentVoucher->id,
                                        'error' => $jeError->getMessage()
                                    ]);
                                }
                            }
                        }
                        
                        \Log::info('🔍 Payable created (no accounting) for issued cheque clearance:', ['voucher_number' => $paymentVoucher->voucher_number ?? 'N/A']);
                    } else {
                        // TODO: Update AccountingService to return Payable instead of FinancialVoucher for Issued Cheques
                        // For now, we manually creating Payable to ensure compliance with user request
                        // Even if AccountService is used, we prefer the new Payable model here.
                        
                         $metadata = $cheque->metadata ?? [];
                        // Get payment_for from cheque model first, then fallback to metadata
                        $paymentCategory = $cheque->payment_for ?? $metadata['payment_for'] ?? 'GENERAL';
                        $vendorName = $cheque->pay_to ?? $metadata['vendor_name'] ?? 'Unknown';
                        
                        // Debug logging
                        \Log::info('🔍 Creating payable from issued cheque (with Chart of Accounts)', [
                            'cheque_id' => $cheque->id,
                            'cheque_number' => $cheque->cheque_number,
                            'cheque_payment_for' => $cheque->payment_for,
                            'metadata' => $metadata,
                            'payment_category_raw' => $paymentCategory,
                            'payment_category_mapped' => $this->mapPaymentForEnum($paymentCategory)
                        ]);
                        
                        $contact = \App\Models\Contact::where('name', $vendorName)->first();
                        $contractorId = $contact ? $contact->id : null;
                        
                        // Determine branch_id from cheque's property
                        $branchId = null;
                        if ($cheque->property_id) {
                            $property = \App\Models\Property::find($cheque->property_id);
                            if ($property && $property->city && $property->city->branch_id) {
                                $branchId = $property->city->branch_id;
                            }
                        }
                        // Fallback to user's default branch if no property branch found
                        if (!$branchId && auth()->user()) {
                            $branchId = auth()->user()->branch_id ?? 1;
                        }
                        if (!$branchId) {
                            $branchId = 1; // Ultimate fallback
                        }
                        
                        $receiptNumber = \App\Models\Payable::generateReceiptNumber($branchId);
                        $voucherNumber = \App\Models\Payable::generateVoucherNumber();
                        
                        $paymentVoucher = \App\Models\Payable::create([
                            'voucher_number' => $voucherNumber,
                            'receipt_number' => $receiptNumber,
                            'contractor_id' => $contractorId,
                            'pay_to' => $vendorName,
                            'payment_date' => $cheque->clearance_date ?? now()->toDateString(),
                            'amount' => $cheque->amount,
                            'payment_type' => 'CHEQUE',
                            'cheque_id' => $cheque->id,
                            'cheque_number' => $cheque->cheque_number,
                            'payment_for' => $this->mapPaymentForEnum($paymentCategory),
                            'property_id' => $cheque->property_id,
                            'unit_id' => $cheque->unit_id,
                            'invoice_number' => $cheque->invoice_number ?? null,
                            'debit_account_id' => $cheque->debit_account_id ?? null,
                            'credit_account_id' => $cheque->credit_account_id ?? null,
                            'bank_account' => $cheque->account_number && $cheque->bank_name 
                                ? $cheque->account_number . ' - ' . $cheque->bank_name 
                                : $cheque->bank_name ?? null,
                            'remarks' => $metadata['payment_purpose'] ?? $cheque->notes ?? null,
                            'status' => 'PAID',
                            'approval_status' => 'APPROVED', // Auto-approve since cheque is cleared
                            'approved_by' => auth()->id(),
                            'approved_at' => now(),
                            'created_by' => auth()->id() ?? 1,
                            'branch_id' => $branchId
                        ]);
                        
                        // Create journal entry if accounts are provided
                        if ($paymentVoucher->debit_account_id && $paymentVoucher->credit_account_id) {
                            $paymentVoucher->load(['debitAccount', 'creditAccount']);
                            if ($paymentVoucher->debitAccount && $paymentVoucher->creditAccount) {
                                try {
                                    $journalEntry = $this->accountingService->createJournalEntry(
                                        'PAYABLE',
                                        $paymentVoucher->id,
                                        "Payment to {$vendorName} - {$paymentVoucher->voucher_number}",
                                        $paymentVoucher->payment_date
                                    );

                                    // Add debit line (expense account)
                                    $this->accountingService->addJournalEntryLine(
                                        $journalEntry,
                                        $paymentVoucher->debitAccount,
                                        $paymentVoucher->amount,
                                        0,
                                        "Payment for {$paymentVoucher->payment_for}"
                                    );

                                    // Add credit line (cash/bank account)
                                    $this->accountingService->addJournalEntryLine(
                                        $journalEntry,
                                        $paymentVoucher->creditAccount,
                                        0,
                                        $paymentVoucher->amount,
                                        "Payment via CHEQUE"
                                    );

                                    // Post journal entry automatically
                                    $journalEntry->post();

                                    // Link payable to journal entry
                                    if (\DB::getSchemaBuilder()->hasColumn('payables', 'journal_entry_id')) {
                                        $paymentVoucher->update(['journal_entry_id' => $journalEntry->id]);
                                    }

                                    \Log::info('Journal entry created for cleared issued cheque payable', [
                                        'payable_id' => $paymentVoucher->id,
                                        'journal_entry_id' => $journalEntry->id,
                                        'amount' => $paymentVoucher->amount
                                    ]);
                                } catch (\Exception $jeError) {
                                    \Log::error('Failed to create journal entry for cleared issued cheque payable', [
                                        'payable_id' => $paymentVoucher->id,
                                        'error' => $jeError->getMessage()
                                    ]);
                                }
                            }
                        }
                        
                        \Log::info('🔍 Payable created (fallback/manual) for issued cheque clearance:', ['voucher_number' => $paymentVoucher->voucher_number ?? 'N/A']);
                    }
                    
                    // Create Audit Log for the new Payable
                    if ($paymentVoucher) {
                        try {
                            \App\Models\FinanceAuditLog::create([
                                'transaction_type' => 'PAYABLE',
                                'transaction_id' => $paymentVoucher->id,
                                'action' => 'CREATE',
                                'user_id' => auth()->id(),
                                'user_name' => auth()->user() ? auth()->user()->name : 'System',
                                'user_role' => auth()->user() ? auth()->user()->role : null,
                                'details' => $paymentVoucher->toArray(),
                                'amount' => $paymentVoucher->amount,
                                'ip_address' => $request->ip()
                            ]);
                        } catch (\Exception $logError) {
                            \Log::error('Failed to create audit log for issued cheque payable: ' . $logError->getMessage());
                        }
                    }
                } catch (\Exception $accountingError) {
                    \Log::error('Accounting integration error in issued cheque clearance: ' . $accountingError->getMessage());
                    // Don't fail the cheque clearance if accounting fails
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Issued cheque status updated successfully',
                'data' => $this->transformIssuedCheque($cheque->fresh()),
                'payment_voucher' => $paymentVoucher ? [
                    'voucher_number' => $paymentVoucher->voucher_number,
                    'amount' => $paymentVoucher->amount,
                    'payment_type' => $paymentVoucher->payment_type
                ] : null
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Failed to update issued cheque status', [
                'id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to update issued cheque status',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Check if status transition is allowed
     */
    private function canTransitionTo(string $currentStatus, string $newStatus): bool
    {
        $allowedTransitions = [
            self::STATUS_NEW => [self::STATUS_SUBMITTED, self::STATUS_CANCELLED],
            self::STATUS_SUBMITTED => [self::STATUS_CLEARED, self::STATUS_CANCELLED],
            self::STATUS_CLEARED => [], // Terminal state
            self::STATUS_CANCELLED => [], // Terminal state
        ];

        return in_array($newStatus, $allowedTransitions[$currentStatus] ?? []);
    }

    /**
     * Map string payment category to Payable payment_for enum
     */
    private function mapPaymentForEnum(string $category): string
    {
        // Check if it's already in enum format (e.g., REFUND_TO_CUSTOMER)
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
        
        // If already in valid enum format, return as-is
        if (in_array($category, $validEnums)) {
            return $category;
        }
        
        // Normalize the category to title case for consistent mapping
        $normalizedCategory = ucwords(strtolower($category));
        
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
        
        return $map[$normalizedCategory] ?? 'GENERAL'; // Default fallback
    }

    /**
     * Transform cheque to issued cheque format with camelCase for frontend
     */
    private function transformIssuedCheque(Cheque $cheque): array
    {
        $metadata = $cheque->metadata ?? [];
        
        return [
            'id' => $cheque->id,
            'chequeNumber' => $cheque->cheque_number,
            'vendorName' => $cheque->pay_to ?? $metadata['vendor_name'] ?? '',
            'amount' => (float) $cheque->amount,
            'issueDate' => $cheque->issue_date?->format('Y-m-d'),
            'paymentPurpose' => $metadata['payment_purpose'] ?? $cheque->notes ?? '',
            'paymentFor' => $metadata['payment_for'] ?? null,
            'voucherNumber' => $cheque->voucher_number,
            'status' => strtoupper($cheque->status),
            'handedOverTo' => $cheque->handed_over_to,
            'handOverDate' => $cheque->submission_date?->format('Y-m-d'),
            'bankName' => $cheque->bank_name,
            'accountNumber' => $cheque->account_number,
            'notes' => $cheque->notes,
            'currency' => $cheque->currency ?? 'AED',
            'propertyName' => $cheque->property_name,
            'unitNumber' => $cheque->unit_number,
            'invoiceNumber' => $cheque->invoice_number,
            'debitAccountId' => $cheque->debit_account_id,
            'creditAccountId' => $cheque->credit_account_id,
            'createdAt' => $cheque->created_at?->format('Y-m-d H:i:s'),
            'updatedAt' => $cheque->updated_at?->format('Y-m-d H:i:s'),
        ];
    }
}

