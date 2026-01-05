<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cheque;
use App\Models\Contract;
use App\Models\PaymentPlan;
use App\Models\FinancialVoucher;
use App\Services\AccountingService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;
use Dompdf\Dompdf;
use Dompdf\Options;

class ChequeController extends Controller
{
    protected $accountingService;

    public function __construct(AccountingService $accountingService)
    {
        $this->accountingService = $accountingService;
    }

    /**
     * Generate voucher number with optional branch prefix
     */
    private function generateVoucherNumber(?int $branchId = null): string
    {
        $prefix = '';
        if ($branchId) {
            $branch = \App\Models\Branch::find($branchId);
            if ($branch && $branch->code) {
                $prefix = $branch->code . '-';
            }
        }
        
        $lastVoucher = \App\Models\FinancialVoucher::orderBy('id', 'desc')->first();
        $lastNumber = $lastVoucher ? (int) preg_replace('/[^0-9]/', '', $lastVoucher->voucher_number) : 0;
        $nextNumber = $lastNumber + 1;
        return $prefix . str_pad($nextNumber, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Apply city/branch-based access control to a cheque query
     * Returns the accessible city IDs or null if user is super admin
     */
    private function getAccessibleCityIdsForUser(): ?array
    {
        $user = auth()->user();
        
        if (!$user || !($user instanceof \App\Models\User) || $user->isSuperAdmin()) {
            return null; // No filtering needed
        }
        
        return $user->getAccessibleCityIds();
    }

    /**
     * Apply city filter to a cheque query builder
     */
    private function applyCityFilter($query, ?array $accessibleCityIds)
    {
        if ($accessibleCityIds === null) {
            return $query; // Super admin - no filter
        }
        
        if (empty($accessibleCityIds)) {
            // User has no cities - return query that matches nothing
            return $query->whereRaw('1 = 0');
        }
        
        return $query->whereHas('property', function($q) use ($accessibleCityIds) {
            $q->whereIn('city_id', $accessibleCityIds);
        });
    }
    /**
     * Display a listing of cheques
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            
            // DEBUG: Write to file to confirm code is being executed
            file_put_contents(storage_path('logs/cheque_debug.txt'), date('Y-m-d H:i:s') . " - ChequeController@index called\n", FILE_APPEND);
            file_put_contents(storage_path('logs/cheque_debug.txt'), "User: " . ($user ? $user->name . " (ID: " . $user->id . ")" : "null") . "\n", FILE_APPEND);
            
            // DEBUG: Log user info
            \Log::info('ChequeController@index - User check', [
                'user_id' => $user ? $user->id : null,
                'user_name' => $user ? $user->name : null,
                'is_user_model' => $user instanceof \App\Models\User,
                'is_super_admin' => $user && $user instanceof \App\Models\User ? $user->isSuperAdmin() : 'N/A'
            ]);
            
            $query = Cheque::with(['contract', 'tenant', 'property.owner', 'unit']);

            // Exclude issued cheques - they should only appear in /cheques/issued-cheques
            $query->where(function($q) {
                $q->whereNull('cheque_type')
                  ->orWhere('cheque_type', '!=', 'issued');
            });
            
            // Apply city-based access control
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                $accessibleCityIds = $user->getAccessibleCityIds();
                
                // DEBUG: Log accessible cities
                \Log::info('ChequeController@index - City filter', [
                    'user_id' => $user->id,
                    'accessible_city_ids' => $accessibleCityIds
                ]);
                
                if (empty($accessibleCityIds)) {
                    // User has no cities assigned, return empty result
                    \Log::info('ChequeController@index - No cities, returning empty');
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
                
                // Filter cheques by property's city_id
                $query->whereHas('property', function($q) use ($accessibleCityIds) {
                    $q->whereIn('city_id', $accessibleCityIds);
                });
                
                // DEBUG: Log query
                \Log::info('ChequeController@index - Query with filter', [
                    'sql' => $query->toSql(),
                    'bindings' => $query->getBindings()
                ]);
            } else {
                \Log::info('ChequeController@index - No filter applied (super admin or no user)');
            }

            // Apply filters
            if ($request->has('status') && $request->status !== 'all') {
                $query->where('status', $request->status);
            }

            if ($request->has('contract_id')) {
                $query->where('contract_id', $request->contract_id);
            }

            if ($request->has('tenant_id')) {
                $query->where('tenant_id', $request->tenant_id);
            }

            if ($request->has('property_id')) {
                $query->where('property_id', $request->property_id);
            }

            // Due date filters
            if ($request->has('due_date_from')) {
                $query->whereDate('due_date', '>=', $request->due_date_from);
            }
            if ($request->has('due_date_to')) {
                $query->whereDate('due_date', '<=', $request->due_date_to);
            }

            // Issue date filters
            if ($request->has('issue_date_from')) {
                $query->whereDate('issue_date', '>=', $request->issue_date_from);
            }
            if ($request->has('issue_date_to')) {
                $query->whereDate('issue_date', '<=', $request->issue_date_to);
            }

            if ($request->has('overdue') && $request->overdue == 'true') {
                $query->overdue();
            }

            if ($request->has('due_today') && $request->due_today == 'true') {
                $query->dueToday();
            }

            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('cheque_number', 'like', "%{$search}%")
                      ->orWhere('tenant_name', 'like', "%{$search}%")
                      ->orWhere('property_name', 'like', "%{$search}%")
                      ->orWhere('bank_name', 'like', "%{$search}%");
                });
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'due_date');
            $sortOrder = $request->get('sort_order', 'asc');
            $query->orderBy($sortBy, $sortOrder);


            // Pagination
            $perPage = $request->get('per_page', 15);
            $cheques = $query->paginate($perPage);

            // Add computed properties and transform to camelCase for frontend
            $transformedCheques = $cheques->getCollection()->map(function ($cheque) {
                $cheque->append(['is_overdue', 'days_until_due', 'days_overdue', 'formatted_amount', 'status_display', 'status_color', 'owner_name', 'replaced_display']);
                
                // Transform to camelCase for frontend compatibility
                return [
                    'id' => $cheque->id,
                    'chequeNumber' => $cheque->cheque_number,
                    'amount' => (float) $cheque->amount,
                    'currency' => $cheque->currency ?? 'AED',
                    'method' => $cheque->method,
                    
                    // Dates
                    'issueDate' => $cheque->issue_date?->format('Y-m-d'),
                    'dueDate' => $cheque->due_date?->format('Y-m-d'),
                    'submissionDate' => $cheque->submission_date?->format('Y-m-d'),
                    'depositDate' => $cheque->deposit_date?->format('Y-m-d'),
                    'clearanceDate' => $cheque->clearance_date?->format('Y-m-d'),
                    'bounceDate' => $cheque->bounce_date?->format('Y-m-d'),
                    'returnDate' => $cheque->return_date?->format('Y-m-d'),
                    'statusDate' => $cheque->status_date?->toISOString(),
                    'holdDate' => $cheque->hold_date?->format('Y-m-d'),
                    
                    // Bank details
                    'bankName' => $cheque->bank_name,
                    'accountNumber' => $cheque->account_number,
                    
                    // Status
                    'status' => $cheque->status,
                    'isOnHold' => $cheque->is_on_hold,
                    
                    // Additional fields
                    'receipt' => $cheque->receipt,
                    'receivedFrom' => $cheque->received_from,
                    'feeItem' => $cheque->fee_item,
                    'payTo' => $cheque->pay_to,
                    'ownerName' => $cheque->owner_name,
                    'replaced' => $cheque->replaced,
                    
                    // Contract/Property/Unit/Tenant
                    'contractId' => $cheque->contract_id,
                    'contractReference' => $cheque->contract_reference,
                    'propertyId' => $cheque->property_id,
                    'propertyName' => $cheque->property_name,
                    'unitId' => $cheque->unit_id,
                    'unitNumber' => $cheque->unit_number,
                    'tenantId' => $cheque->tenant_id,
                    'tenantName' => $cheque->tenant_name,
                    'paymentPlanId' => $cheque->payment_plan_id,
                    
                    // Replacement info
                    'replacedByChequeId' => $cheque->replaced_by_cheque_id,
                    'replacementStatus' => $cheque->replacement_status,
                    'partialPaidAmount' => $cheque->partial_paid_amount,
                    'replacedDisplay' => $cheque->replaced_display,
                    
                    // Notes and reasons
                    'notes' => $cheque->notes,
                    'holdReason' => $cheque->hold_reason,
                    'cancelReason' => $cheque->cancel_reason,
                    'returnReason' => $cheque->return_reason,
                    'bounceReason' => $cheque->bounce_reason,
                    
                    // Voucher info
                    'voucherNumber' => $cheque->voucher_number,
                    'processingDays' => $cheque->processing_days,
                    
                    // Status transition fields
                    'submittedToBank' => $cheque->submitted_to_bank,
                    'handedOverTo' => $cheque->handed_over_to,
                    'holdNotes' => $cheque->hold_notes,
                    'cancelNotes' => $cheque->cancel_notes,
                    'statusUpdatedBy' => $cheque->status_updated_by,
                    'statusUpdatedAt' => $cheque->status_updated_at?->toISOString(),
                    
                    // Computed properties
                    'isOverdue' => $cheque->is_overdue,
                    'daysUntilDue' => $cheque->days_until_due,
                    'daysOverdue' => $cheque->days_overdue,
                    'formattedAmount' => $cheque->formatted_amount,
                    'statusDisplay' => $cheque->status_display,
                    'statusColor' => $cheque->status_color,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $transformedCheques->values()->all(),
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
                'message' => 'Failed to fetch cheques',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created cheque
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'cheque_number' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0',
            'due_date' => 'required|date',
            'bank_name' => 'required|string|max:255',
            'contract_id' => 'sometimes|exists:contracts,id',
            'tenant_id' => 'sometimes|exists:contacts,id',
            'property_id' => 'sometimes|exists:properties,id',
            'unit_id' => 'sometimes|exists:units,id',
            'payment_plan_id' => 'sometimes|exists:payment_plans,id',
            'status' => 'sometimes|string|in:new,submitted,cleared,bounced,on_hold,cancelled',
            'currency' => 'sometimes|string|max:3',
            'account_number' => 'sometimes|string|max:255',
            'fee_item' => 'sometimes|string|max:255',
            'notes' => 'sometimes|string'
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

            $chequeData = $request->all();
            
            // Set default values
            $chequeData['status'] = $chequeData['status'] ?? Cheque::STATUS_NEW;
            $chequeData['currency'] = $chequeData['currency'] ?? 'AED';
            $chequeData['issue_date'] = $chequeData['issue_date'] ?? now()->toDateString();

            // If contract is provided, auto-fill related data
            if (isset($chequeData['contract_id'])) {
                $contract = Contract::find($chequeData['contract_id']);
                if ($contract) {
                    $chequeData['contract_reference'] = $contract->reference;
                    $chequeData['property_id'] = $contract->property_id;
                    $chequeData['property_name'] = $contract->property_name;
                    $chequeData['unit_id'] = $contract->unit_id;
                    $chequeData['unit_number'] = $contract->unit_number;
                    $chequeData['tenant_id'] = $contract->tenant_id;
                    $chequeData['tenant_name'] = $contract->tenant_name;
                }
            }

            $cheque = Cheque::create($chequeData);

            // Log creation event
            $cheque->logEvent(Cheque::EVENT_SUBMIT, Auth::id() ?? 1, Auth::user()->name ?? 'System', 'Cheque created');

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Cheque created successfully',
                'data' => $cheque->load(['contract', 'tenant', 'property', 'unit'])
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to create cheque',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified cheque
     */
    public function show(string $id): JsonResponse
    {
        try {
            $cheque = Cheque::with(['contract', 'tenant', 'property', 'unit', 'events', 'vouchers', 'files'])
                           ->findOrFail($id);

            $cheque->append(['is_overdue', 'days_until_due', 'days_overdue', 'formatted_amount', 'status_display', 'status_color']);

            return response()->json([
                'success' => true,
                'data' => $cheque
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Cheque not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified cheque
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'cheque_number' => 'sometimes|string|max:255',
            'amount' => 'sometimes|numeric|min:0',
            'due_date' => 'sometimes|date',
            'issue_date' => 'sometimes|nullable|date',
            'bank_name' => 'sometimes|string|max:255',
            'account_number' => 'sometimes|string|max:255',
            'fee_item' => 'sometimes|string|max:255',
            'notes' => 'sometimes|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $cheque = Cheque::findOrFail($id);

            // Only allow editing cheques with "new" status
            if ($cheque->status !== Cheque::STATUS_NEW) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only cheques with "New" status can be edited'
                ], 400);
            }

            DB::beginTransaction();

            // Capture old values before update
            $oldData = [
                'cheque_number' => $cheque->cheque_number,
                'amount' => $cheque->amount,
                'due_date' => $cheque->due_date ? $cheque->due_date->format('Y-m-d') : null,
                'issue_date' => $cheque->issue_date ? $cheque->issue_date->format('Y-m-d') : null,
                'bank_name' => $cheque->bank_name,
            ];

            $cheque->update($request->all());

            // Capture new values after update
            $newData = [
                'cheque_number' => $cheque->cheque_number,
                'amount' => $cheque->amount,
                'due_date' => $cheque->due_date ? $cheque->due_date->format('Y-m-d') : null,
                'issue_date' => $cheque->issue_date ? $cheque->issue_date->format('Y-m-d') : null,
                'bank_name' => $cheque->bank_name,
            ];

            // Build change log
            $changes = [];
            foreach ($oldData as $field => $oldValue) {
                $newValue = $newData[$field] ?? null;
                if ($oldValue != $newValue) {
                    $fieldLabel = ucwords(str_replace('_', ' ', $field));
                    $oldDisplay = $field === 'amount' ? number_format((float)$oldValue, 2) : ($oldValue ?? 'N/A');
                    $newDisplay = $field === 'amount' ? number_format((float)$newValue, 2) : ($newValue ?? 'N/A');
                    $changes[] = "{$fieldLabel}: {$oldDisplay} → {$newDisplay}";
                }
            }

            // Log update event with detailed changes
            $userName = Auth::check() ? Auth::user()->name : 'System';
            $remarks = count($changes) > 0 ? implode(' | ', $changes) : 'No changes detected';
            $cheque->logEvent('update', Auth::id() ?? 1, $userName, $remarks);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Cheque updated successfully',
                'data' => $cheque->fresh(['contract', 'tenant', 'property', 'unit'])
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Failed to update cheque', [
                'cheque_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to update cheque',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified cheque
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $cheque = Cheque::findOrFail($id);
            
            DB::beginTransaction();
            
            // Log deletion event before deleting
            $cheque->logEvent('delete', Auth::id() ?? 1, Auth::user()->name ?? 'System', 'Cheque deleted');
            
            $cheque->delete();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Cheque deleted successfully'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete cheque',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Submit cheque for processing
     */
    public function submit(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'remarks' => 'sometimes|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $cheque = Cheque::findOrFail($id);

            if ($cheque->status !== Cheque::STATUS_NEW) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only new cheques can be submitted'
                ], 400);
            }

            DB::beginTransaction();

            $cheque->submit(
                Auth::id() ?? 1,
                Auth::user()->name ?? 'System',
                $request->get('remarks')
            );

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Cheque submitted successfully',
                'data' => $cheque->fresh()
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to submit cheque',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Clear cheque
     */
    public function clear(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'voucher_number' => 'sometimes|string',
            'remarks' => 'sometimes|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $cheque = Cheque::findOrFail($id);

            if (!in_array($cheque->status, [Cheque::STATUS_SUBMITTED, Cheque::STATUS_PENDING])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only submitted cheques can be cleared'
                ], 400);
            }

            DB::beginTransaction();

            $cheque->clear(
                Auth::id() ?? 1,
                Auth::user()->name ?? 'System',
                $request->get('voucher_number'),
                $request->get('remarks')
            );

            // 🆕 ACCOUNTING INTEGRATION: Create receipt voucher for cleared cheque
            $receiptVoucher = null;
            try {
                // Check if Chart of Accounts exists before attempting accounting integration
                $chartOfAccountsExists = \App\Models\ChartOfAccount::count() > 0;
                
                if (!$chartOfAccountsExists) {
                    \Log::warning('🔍 Chart of Accounts not found - creating receipt voucher without accounting integration for cheque clearance');
                    // Create receipt voucher without accounting integration
                    $receiptVoucher = \App\Models\FinancialVoucher::create([
                        'voucher_number' => $this->generateVoucherNumber(),
                        'voucher_type' => 'RECEIPT',
                        'voucher_date' => $cheque->clearance_date ?? now()->toDateString(),
                        'contract_id' => $cheque->contract_id,
                        'tenant_id' => $cheque->tenant_id,
                        'cheque_id' => $cheque->id,
                        'amount' => $cheque->amount,
                        'payment_method' => 'CHEQUE',
                        'payment_reference' => $cheque->cheque_number,
                        'fee_item' => $cheque->fee_item,
                        'receipt_from' => $cheque->tenant_name ?? 'Unknown',
                        'property_name' => $cheque->property_name ?? 'Unknown',
                        'unit_number' => $cheque->unit_number ?? 'Unknown',
                        'bank_account' => $cheque->account_number . ' - ' . $cheque->bank_name,
                        'status' => 'POSTED',
                        'created_by' => auth()->id() ?? 1
                    ]);
                    \Log::info('🔍 Receipt voucher created (no accounting) for cheque clearance:', ['voucher_number' => $receiptVoucher->voucher_number ?? 'N/A']);
                } else {
                    try {
                        $receiptVoucher = $this->accountingService->createReceiptFromCheque($cheque);
                    } catch (\Exception $accountingError) {
                        \Log::warning('🔍 Accounting service failed - creating receipt voucher without accounting integration for cheque clearance: ' . $accountingError->getMessage());
                        // Fallback to direct voucher creation when accounting service fails
                        $receiptVoucher = \App\Models\FinancialVoucher::create([
                            'voucher_number' => $this->generateVoucherNumber(),
                            'voucher_type' => 'RECEIPT',
                            'voucher_date' => $cheque->clearance_date ?? now()->toDateString(),
                            'contract_id' => $cheque->contract_id,
                            'tenant_id' => $cheque->tenant_id,
                            'cheque_id' => $cheque->id,
                            'amount' => $cheque->amount,
                            'payment_method' => 'CHEQUE',
                            'payment_reference' => $cheque->cheque_number,
                            'fee_item' => $cheque->fee_item,
                            'receipt_from' => $cheque->tenant_name ?? 'Unknown',
                            'property_name' => $cheque->property_name ?? 'Unknown',
                            'unit_number' => $cheque->unit_number ?? 'Unknown',
                            'bank_account' => $cheque->account_number . ' - ' . $cheque->bank_name,
                            'status' => 'POSTED',
                            'created_by' => auth()->id() ?? 1
                        ]);
                        \Log::info('🔍 Receipt voucher created (fallback) for cheque clearance:', ['voucher_number' => $receiptVoucher->voucher_number ?? 'N/A']);
                    }
                }
            } catch (\Exception $accountingError) {
                \Log::error('Accounting integration error in cheque clearance: ' . $accountingError->getMessage());
                // Don't fail the cheque clearance if accounting fails
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Cheque cleared successfully',
                'data' => $cheque->fresh(),
                'receipt_voucher' => $receiptVoucher ? [
                    'voucher_number' => $receiptVoucher->voucher_number,
                    'amount' => $receiptVoucher->amount,
                    'fee_item' => $receiptVoucher->fee_item
                ] : null
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to clear cheque',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reconcile cheques from bank statement file
     */
    public function reconcile(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'file' => 'required|file|mimes:csv,txt,xlsx,xls|max:10240', // 10MB max
            'cheque_type' => 'required|in:regular,issued',
            'bank_name' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $file = $request->file('file');
            $chequeType = $request->input('cheque_type'); // 'regular' or 'issued'
            $bankName = $request->input('bank_name');

            // Parse the bank statement file
            $transactions = $this->parseBankStatement($file);

            if (empty($transactions)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No transactions found in the file'
                ], 400);
            }

            $matchedCheques = [];
            $unmatchedTransactions = [];
            $alreadyMatched = []; // Track matched cheque numbers to skip duplicates

            DB::beginTransaction();

            foreach ($transactions as $index => $transaction) {
                $chqRefNo = trim($transaction['CHQ/REF NO'] ?? '');
                
                // Skip if no cheque reference number
                if (empty($chqRefNo)) {
                    continue;
                }

                // Skip if this cheque number was already matched
                if (isset($alreadyMatched[$chqRefNo])) {
                    continue;
                }

                // Determine amount based on cheque type
                if ($chequeType === 'issued') {
                    $amount = $this->parseAmount($transaction['CREDIT'] ?? '0');
                    if ($amount <= 0) {
                        continue; // Skip if no credit
                    }
                } else {
                    $amount = $this->parseAmount($transaction['DEBIT'] ?? '0');
                    if ($amount <= 0) {
                        continue; // Skip if no debit
                    }
                }

                // Find matching cheque
                $query = Cheque::where('cheque_number', $chqRefNo)
                    ->where('amount', $amount)
                    ->where('bank_name', $bankName)
                    ->where('status', Cheque::STATUS_SUBMITTED);

                // Filter by cheque type
                if ($chequeType === 'issued') {
                    $query->where('cheque_type', 'issued');
                } else {
                    $query->where(function($q) {
                        $q->whereNull('cheque_type')
                          ->orWhere('cheque_type', '!=', 'issued');
                    });
                }

                $cheque = $query->first();

                if ($cheque) {
                    // Clear the cheque
                    $cheque->clear(
                        Auth::id() ?? 1,
                        Auth::user()->name ?? 'System',
                        null, // voucher_number
                        'Reconciled from bank statement'
                    );

                    $matchedCheques[] = [
                        'cheque_id' => $cheque->id,
                        'cheque_number' => $cheque->cheque_number,
                        'amount' => $cheque->amount,
                        'vendor_name' => $cheque->pay_to ?? $cheque->tenant_name ?? 'N/A',
                        'status' => $cheque->status,
                        'clearance_date' => $cheque->clearance_date,
                    ];

                    // Mark this cheque number as matched
                    $alreadyMatched[$chqRefNo] = true;
                } else {
                    $unmatchedTransactions[] = [
                        'row' => $index + 1,
                        'chq_ref_no' => $chqRefNo,
                        'amount' => $amount,
                        'transaction_date' => $transaction['TRANS DATE'] ?? $transaction['VALUE DATE'] ?? 'N/A',
                    ];
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Reconciliation completed',
                'data' => [
                    'total_transactions' => count($transactions),
                    'matched_count' => count($matchedCheques),
                    'unmatched_count' => count($unmatchedTransactions),
                    'matched_cheques' => $matchedCheques,
                    'unmatched_transactions' => $unmatchedTransactions,
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Reconciliation error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to reconcile cheques',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Parse bank statement file (CSV or Excel)
     */
    private function parseBankStatement($file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $transactions = [];

        if (in_array($extension, ['csv', 'txt'])) {
            $transactions = $this->parseCSV($file);
        } elseif (in_array($extension, ['xlsx', 'xls'])) {
            // For Excel files, we'll need to install PhpSpreadsheet or use a simple approach
            // For now, return empty array and log a message
            \Log::warning('Excel file parsing not yet implemented. Please use CSV format.');
            return [];
        }

        return $transactions;
    }

    /**
     * Parse CSV file
     */
    private function parseCSV($file): array
    {
        $transactions = [];
        $handle = fopen($file->getRealPath(), 'r');
        
        if ($handle === false) {
            return [];
        }

        // Read header row
        $headers = fgetcsv($handle);
        if ($headers === false) {
            fclose($handle);
            return [];
        }

        // Normalize headers (remove spaces, convert to uppercase)
        $headers = array_map(function($header) {
            return strtoupper(trim($header));
        }, $headers);

        // Read data rows
        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) !== count($headers)) {
                continue; // Skip malformed rows
            }

            $transaction = [];
            foreach ($headers as $index => $header) {
                $transaction[$header] = trim($row[$index] ?? '');
            }

            // Only add transactions that have a CHQ/REF NO
            if (!empty($transaction['CHQ/REF NO'])) {
                $transactions[] = $transaction;
            }
        }

        fclose($handle);
        return $transactions;
    }

    /**
     * Parse amount string to float
     */
    private function parseAmount(string $amountStr): float
    {
        // Remove commas, spaces, and currency symbols
        $cleaned = preg_replace('/[^\d.-]/', '', $amountStr);
        return (float) $cleaned;
    }

    /**
     * Bounce cheque
     */
    public function bounce(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $cheque = Cheque::findOrFail($id);

            if (!in_array($cheque->status, [Cheque::STATUS_SUBMITTED, Cheque::STATUS_CLEARED, Cheque::STATUS_PENDING])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only submitted or cleared cheques can be bounced'
                ], 400);
            }

            DB::beginTransaction();

            $cheque->bounce(
                Auth::id() ?? 1,
                Auth::user()->name ?? 'System',
                $request->get('reason')
            );

            // 🆕 ACCOUNTING INTEGRATION: Create reversal and penalty entries for bounced cheque
            $accountingResults = [];
            try {
                $accountingResults = $this->accountingService->createChequeBounced($cheque, $request->get('reason'));
            } catch (\Exception $accountingError) {
                \Log::error('Accounting integration error in cheque bounce: ' . $accountingError->getMessage());
                // Don't fail the cheque bounce if accounting fails
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Cheque bounced successfully',
                'data' => $cheque->fresh(),
                'accounting_impact' => [
                    'reversal_created' => isset($accountingResults['reversal']),
                    'penalty_created' => isset($accountingResults['penalty']),
                    'penalty_amount' => isset($accountingResults['penalty']) ? $accountingResults['penalty']->amount : 0
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to bounce cheque',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Hold cheque
     */
    public function hold(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $cheque = Cheque::findOrFail($id);

            if ($cheque->is_on_hold) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cheque is already on hold'
                ], 400);
            }

            DB::beginTransaction();

            $cheque->hold(
                Auth::id() ?? 1,
                Auth::user()->name ?? 'System',
                $request->get('reason')
            );

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Cheque put on hold successfully',
                'data' => $cheque->fresh()
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to hold cheque',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Unhold cheque
     */
    public function unhold(Request $request, string $id): JsonResponse
    {
        try {
            $cheque = Cheque::findOrFail($id);

            if (!$cheque->is_on_hold) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cheque is not on hold'
                ], 400);
            }

            DB::beginTransaction();

            $cheque->unhold(
                Auth::id() ?? 1,
                Auth::user()->name ?? 'System',
                $request->get('remarks')
            );

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Cheque removed from hold successfully',
                'data' => $cheque->fresh()
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to unhold cheque',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Cancel cheque
     */
    public function cancel(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string',
            'notes' => 'sometimes|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $cheque = Cheque::findOrFail($id);

            if ($cheque->status === Cheque::STATUS_CLEARED) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cleared cheques cannot be cancelled'
                ], 400);
            }

            // Check if status transition is allowed
            if (!$cheque->canTransitionTo(Cheque::STATUS_CANCELLED)) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot cancel cheque with status: {$cheque->status}"
                ], 400);
            }

            DB::beginTransaction();

            $reason = $request->get('reason');
            $notes = $request->get('notes');

            // Calculate partial payment summary (if any) to support smart "Replaced Cash" handling
            $alreadyPaid = (float) ($cheque->partial_paid_amount ?? 0);
            $chequeAmount = (float) $cheque->amount;
            $remainingAmount = max($chequeAmount - $alreadyPaid, 0);
            
            // Parse notes if it's a JSON string (for replaced cheque/cash details)
            $replacementData = null;
            if (($reason === 'Replaced cheque' || $reason === 'Replaced Cash') && $notes) {
                try {
                    $replacementData = json_decode($notes, true);
                } catch (\Exception $e) {
                    // If not JSON, treat as plain text
                    $replacementData = null;
                }
            }
            
            // Validate Replaced Cash: cash amount must equal remaining amount (or may be omitted when already fully paid)
            if ($reason === 'Replaced Cash' && $replacementData) {
                $cashAmount = isset($replacementData['cashAmount']) ? (float) $replacementData['cashAmount'] : 0;

                // When there is a remaining balance, enforce that cash amount matches the remaining amount exactly
                if ($remainingAmount > 0) {
                    if (abs($cashAmount - $remainingAmount) > 0.01) {
                        return response()->json([
                            'success' => false,
                            'message' => "Cash amount ({$cashAmount}) must equal the remaining cheque amount ({$remainingAmount}) to cancel this cheque.",
                        ], 422);
                    }
                }
                // If remainingAmount <= 0, cheque is already fully paid via partial payments – no extra cash required
            }

            // Store cash amount in replaced field if reason is "Replaced Cash"
            $replacedValue = null;
            if ($reason === 'Replaced Cash' && $replacementData) {
                $cashAmount = isset($replacementData['cashAmount']) ? (float) $replacementData['cashAmount'] : 0;

                // Prefer the total actually received (partial + this cash) when tracking replacement info
                $replacementTotal = $alreadyPaid + $cashAmount;

                if ($replacementTotal > 0) {
                    $replacedValue = number_format($replacementTotal, 2);
                }
            }
            
            // Build remarks string - include replacement cheque number if available
            $remarks = $reason;
            $replacedChequeNumber = null;
            $replacedChequeDueDate = null;
            $replacedChequeBankName = null;
            
            if ($reason === 'Replaced cheque' && $replacementData) {
                $replacedChequeNumber = $replacementData['replacedChequeNumber'] ?? null;
                $replacedChequeDueDate = $replacementData['replacedChequeDueDate'] ?? null;
                $replacedChequeBankName = $replacementData['replacedChequeBankName'] ?? null;
                
                if ($replacedChequeNumber) {
                    $remarks = "Status changed from {$cheque->status} to cancelled: {$reason}";
                }
            }
            
            $cheque->transitionTo(
                Cheque::STATUS_CANCELLED,
                Auth::id() ?? 1,
                Auth::user()->name ?? 'System',
                [
                    'reason' => $reason,
                    'notes' => $notes,
                    'remarks' => $remarks,
                    'replacement_cheque_number' => $replacedChequeNumber
                ]
            );
            
            // Update replaced field if Replaced Cash
            if ($replacedValue) {
                $cheque->update(['replaced' => $replacedValue]);
            }

            $newCheque = null;
            $receiptNumber = null;
            
            // If reason is "Replaced cheque", create a new cheque
            if ($reason === 'Replaced cheque' && $replacementData && $replacedChequeNumber && $replacedChequeDueDate && $replacedChequeBankName) {
                    // Create new cheque with replacement details
                    // Modify fee_item to avoid unique constraint violation
                    $originalFeeItem = $cheque->fee_item ?? 'Rent Payment';
                    $replacementFeeItem = $originalFeeItem . ' (Replacement)';
                    
                    $newChequeData = [
                        'cheque_number' => $replacedChequeNumber,
                        'amount' => $cheque->amount,
                        'currency' => $cheque->currency ?? 'AED',
                        'method' => 'Cheque',
                        'issue_date' => now()->toDateString(),
                        'due_date' => $replacedChequeDueDate,
                        'bank_name' => $replacedChequeBankName,
                        'status' => Cheque::STATUS_NEW,
                        'contract_id' => $cheque->contract_id,
                        'contract_reference' => $cheque->contract_reference,
                        'property_id' => $cheque->property_id,
                        'property_name' => $cheque->property_name,
                        'unit_id' => $cheque->unit_id,
                        'unit_number' => $cheque->unit_number,
                        'tenant_id' => $cheque->tenant_id,
                        'tenant_name' => $cheque->tenant_name,
                        'received_from' => $cheque->received_from,
                        'fee_item' => $replacementFeeItem,
                        'pay_to' => $cheque->pay_to,
                        'notes' => "Replacement cheque for cancelled cheque {$cheque->cheque_number}",
                        'replaced_by_cheque_id' => $cheque->id,
                        'replacement_status' => Cheque::REPLACEMENT_REPLACED,
                    ];

                    $newCheque = Cheque::create($newChequeData);
                    
                    // Update original cheque's replaced field with the new cheque number
                    $cheque->update(['replaced' => $newCheque->cheque_number]);

                    // Add comment to contract (no receipt voucher for replaced cheque - no financial impact)
                    if ($cheque->contract_id) {
                        try {
                            $contract = Contract::find($cheque->contract_id);
                            if ($contract) {
                                // Add comment to contract
                                try {
                                    DB::table('contract_history')->insert([
                                        'contract_id' => $contract->id,
                                        'type' => 'COMMENT',
                                        'note' => "Cheque number {$cheque->cheque_number} canceled and replaced with New cheque {$newCheque->cheque_number}",
                                        'user_name' => 'System',
                                        'transaction_date' => now(),
                                        'created_at' => now(),
                                        'updated_at' => now(),
                                    ]);
                                } catch (\Exception $commentError) {
                                    // Log but don't fail the transaction if comment insertion fails
                                    \Log::warning('Failed to add comment to contract history: ' . $commentError->getMessage(), [
                                        'contract_id' => $contract->id,
                                        'cheque_id' => $cheque->id,
                                        'new_cheque_id' => $newCheque->id
                                    ]);
                                }
                            }
                        } catch (\Exception $error) {
                            // Log but don't fail the transaction
                            \Log::warning('Failed to add comment for replacement cheque: ' . $error->getMessage(), [
                                'cheque_id' => $cheque->id,
                                'new_cheque_id' => $newCheque->id,
                                'contract_id' => $cheque->contract_id
                            ]);
                        }
                    }
            }
            
            // If reason is "Replaced Cash", create a receipt voucher (only for remaining amount if any)
            if ($reason === 'Replaced Cash' && $replacementData) {
                $cashAmount = isset($replacementData['cashAmount']) ? (float) $replacementData['cashAmount'] : 0;

                // Determine how much should be receipted now: when there is a remaining balance, that balance
                // should be collected; when already fully paid via partials, no additional receipt is needed.
                $amountToReceipt = $remainingAmount > 0 ? $remainingAmount : 0.0;

                if ($amountToReceipt > 0 && $cheque->contract_id) {
                            $contract = Contract::find($cheque->contract_id);
                            if ($contract) {
                                // Determine branch_id from contract's property
                                $branchId = null;
                                if ($contract->property_id) {
                                    $property = \App\Models\Property::find($contract->property_id);
                                    if ($property && $property->city && $property->city->branch_id) {
                                        $branchId = $property->city->branch_id;
                                    }
                                }
                                if (!$branchId) {
                                    $branchId = auth()->user()->branch_id ?? 1;
                                }
                                
                                // Generate receipt number
                                $receiptNumber = \App\Models\Payable::generateReceiptNumber($branchId);
                                
                                // Create receipt voucher
                                $voucherNumber = $this->generateVoucherNumber($branchId);
                                
                                $receiptVoucher = FinancialVoucher::create([
                                    'voucher_number' => $voucherNumber,
                                    'receipt_number' => $receiptNumber,
                                    'voucher_type' => 'RECEIPT',
                                    'voucher_date' => now()->toDateString(),
                                    'contract_id' => $contract->id,
                                    'tenant_id' => $contract->tenant_id,
                                    'cheque_id' => $cheque->id,
                                    'amount' => $amountToReceipt,
                                    'payment_method' => 'CASH',
                                    'payment_reference' => "Cash replacement for cheque {$cheque->cheque_number}",
                                    'fee_item' => ($cheque->fee_item ?? 'Rent Payment') . ' - Replacement',
                                    'receipt_from' => $contract->tenant_name ?? 'Unknown',
                                    'property_name' => $contract->property_name ?? 'Unknown',
                                    'unit_number' => $contract->unit_number ?? 'Unknown',
                                    'bank_account' => null,
                                    'status' => 'POSTED',
                                'approval_status' => 'APPROVED',
                                    'created_by' => Auth::id() ?? 1,
                                    'notes' => "Receipt for cash replacement of cancelled cheque {$cheque->cheque_number}"
                                ]);

                                // Create journal entry for the receipt
                                try {
                                    $this->createJournalEntryForReceipt($receiptVoucher, $cheque->contract_id);
                                   } catch (\Exception $jeError) {
                                    \Log::error('Failed to create journal entry for cash replacement receipt', [
                                        'voucher_id' => $receiptVoucher->id,
                                        'error' => $jeError->getMessage()
                                    ]);
                                    // We continue as the receipt itself is created
                                }
    
                                // Add comment to contract
                                try {
                                    DB::table('contract_history')->insert([
                                        'contract_id' => $contract->id,
                                        'type' => 'COMMENT',
                                        'note' => "Cheque number {$cheque->cheque_number} canceled and replaced with Cash payment of {$cashAmount}",
                                        'user_name' => 'System',
                                        'transaction_date' => now(),
                                        'created_at' => now(),
                                        'updated_at' => now(),
                                    ]);
                                } catch (\Exception $commentError) {
                                    \Log::warning('Failed to add comment to contract history: ' . $commentError->getMessage(), [
                                        'contract_id' => $contract->id,
                                        'cheque_id' => $cheque->id
                                    ]);
                                }
                            }
                }

                // Update partial payment tracking to reflect the cash replacement so that reporting/UI
                // recognise the cheque as fully (or partially) recovered even though the final payment
                // happened via cancellation.
                $finalPaidAmount = min($chequeAmount, $alreadyPaid + $amountToReceipt);
                $cheque->partial_paid_amount = $finalPaidAmount;

                if ($finalPaidAmount >= $chequeAmount) {
                    $cheque->replacement_status = Cheque::REPLACEMENT_REPLACED;
                    $cheque->replaced = number_format($finalPaidAmount, 2);
                } elseif ($finalPaidAmount > 0) {
                    $cheque->replacement_status = Cheque::REPLACEMENT_PARTIAL;
                    $cheque->replaced = number_format($finalPaidAmount, 2);
                }

                $cheque->save();
            }

            DB::commit();

            $response = [
                'success' => true,
                'message' => 'Cheque cancelled successfully',
                'data' => $cheque->fresh(['events', 'contract', 'tenant', 'property', 'unit'])
            ];

            if ($newCheque) {
                $response['new_cheque'] = $newCheque->load(['contract', 'tenant', 'property', 'unit']);
                // Only include receipt_number for Replaced Cash, not for Replaced cheque
                if ($reason === 'Replaced Cash' && isset($receiptNumber) && $receiptNumber) {
                    $response['receipt_number'] = $receiptNumber;
                }
            } elseif (isset($receiptNumber) && $receiptNumber) {
                // For Replaced Cash without new cheque
                $response['receipt_number'] = $receiptNumber;
            }

            return response()->json($response);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Failed to cancel cheque', [
                'cheque_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to cancel cheque',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Transition cheque to submitted status with bank details
     */
    public function submitToBank(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'submitted_to_bank' => 'required|string',
            'handed_over_to' => 'nullable|string',
            'date' => 'required|date'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $cheque = Cheque::findOrFail($id);

            // Check if status transition is allowed
            if (!$cheque->canTransitionTo(Cheque::STATUS_SUBMITTED)) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot submit cheque with status: {$cheque->status}. Only 'new', 'on_hold', or 'bounced' cheques can be submitted."
                ], 400);
            }

            DB::beginTransaction();

            $handedOverTo = $request->get('handed_over_to');
            $remarks = "Submitted to bank: {$request->get('submitted_to_bank')}";
            if ($handedOverTo) {
                $remarks .= ", Handed over to: {$handedOverTo}";
            }

            $cheque->transitionTo(
                Cheque::STATUS_SUBMITTED,
                Auth::id() ?? 1,
                Auth::user()->name ?? 'System',
                [
                    'submitted_to_bank' => $request->get('submitted_to_bank'),
                    'handed_over_to' => $handedOverTo,
                    'date' => $request->get('date'),
                    'remarks' => $remarks
                ]
            );

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Cheque submitted to bank successfully',
                'data' => $cheque->fresh(['events', 'contract', 'tenant', 'property', 'unit'])
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to submit cheque to bank',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Put cheque on hold with details
     */
    public function putOnHold(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'hold_date' => 'required|date',
            'reason' => 'required|string',
            'notes' => 'sometimes|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $cheque = Cheque::findOrFail($id);

            // Check if status transition is allowed
            if (!$cheque->canTransitionTo(Cheque::STATUS_ON_HOLD)) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot put cheque on hold with status: {$cheque->status}"
                ], 400);
            }

            DB::beginTransaction();

            $cheque->transitionTo(
                Cheque::STATUS_ON_HOLD,
                Auth::id() ?? 1,
                Auth::user()->name ?? 'System',
                [
                    'hold_date' => $request->get('hold_date'),
                    'reason' => $request->get('reason'),
                    'notes' => $request->get('notes'),
                    'remarks' => "Put on hold: {$request->get('reason')}"
                ]
            );

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Cheque put on hold successfully',
                'data' => $cheque->fresh(['events', 'contract', 'tenant', 'property', 'unit'])
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to put cheque on hold',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get filtered cheques by status
     */
    public function getByStatus(Request $request, string $status): JsonResponse
    {
        try {
            $validStatuses = ['new', 'submitted', 'cleared', 'bounced', 'on_hold', 'cancelled', 'all'];
            
            if (!in_array($status, $validStatuses)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid status parameter'
                ], 400);
            }

            $query = Cheque::with(['contract', 'tenant', 'property.owner', 'unit']);

            // Exclude issued cheques - they should only appear in /cheques/issued-cheques
            $query->where(function($q) {
                $q->whereNull('cheque_type')
                  ->orWhere('cheque_type', '!=', 'issued');
            });

            if ($status !== 'all') {
                $query->where('status', $status);
            }

            // Apply additional filters
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('cheque_number', 'like', "%{$search}%")
                      ->orWhere('tenant_name', 'like', "%{$search}%")
                      ->orWhere('property_name', 'like', "%{$search}%")
                      ->orWhere('bank_name', 'like', "%{$search}%");
                });
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'due_date');
            $sortOrder = $request->get('sort_order', 'asc');
            $query->orderBy($sortBy, $sortOrder);

            // Pagination
            $perPage = $request->get('per_page', 15);
            $cheques = $query->paginate($perPage);

            // Add computed properties
            $cheques->getCollection()->transform(function ($cheque) {
                $cheque->append(['is_overdue', 'days_until_due', 'days_overdue', 'formatted_amount', 'status_display', 'status_color', 'owner_name', 'replaced_display']);
                return $cheque;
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
                'message' => 'Failed to fetch cheques',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get cheque with full audit trail
     */
    public function getWithAuditTrail(string $id): JsonResponse
    {
        try {
            $cheque = Cheque::with([
                'contract',
                'tenant',
                'property.owner',
                'unit',
                'events' => function($query) {
                    $query->orderBy('timestamp', 'desc');
                },
                'vouchers',
                'files'
            ])->findOrFail($id);

            $cheque->append([
                'is_overdue',
                'days_until_due',
                'days_overdue',
                'formatted_amount',
                'status_display',
                'status_color',
                'owner_name'
            ]);

            // Format events for timeline
            $timeline = $cheque->events->map(function($event) {
                $data = [
                    'id' => $event->id,
                    'type' => $event->event_type,
                    'timestamp' => $event->timestamp->format('Y-m-d H:i:s'),
                    'date' => $event->timestamp->format('M d, Y'),
                    'time' => $event->timestamp->format('h:i A'),
                    'user_id' => $event->user_id,
                    'user_name' => $event->user_name,
                    'remarks' => $event->remarks,
                    'replacement_cheque_number' => $event->replacement_cheque_number,
                    'relative_time' => $event->timestamp->diffForHumans()
                ];
                
                // Include receipt voucher information if available
                if ($event->receipt_voucher_id && $event->receiptVoucher) {
                    $data['receipt_voucher'] = [
                        'id' => $event->receiptVoucher->id,
                        'voucher_number' => $event->receiptVoucher->voucher_number,
                        'receipt_number' => $event->receiptVoucher->receipt_number,
                        'amount' => $event->receiptVoucher->amount
                    ];
                }
                
                return $data;
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'cheque' => $cheque,
                    'timeline' => $timeline,
                    'allowed_transitions' => $cheque->getAllowedTransitions()
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Cheque not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Get cheque statistics
     */
    public function statistics(): JsonResponse
    {
        try {
            // Base query to exclude issued cheques
            $baseQuery = Cheque::where(function($q) {
                $q->whereNull('cheque_type')
                  ->orWhere('cheque_type', '!=', 'issued');
            });

            $stats = [
                'total_cheques' => (clone $baseQuery)->count(),
                'pending_cheques' => (clone $baseQuery)->pending()->count(),
                'cleared_cheques' => (clone $baseQuery)->cleared()->count(),
                'bounced_cheques' => (clone $baseQuery)->bounced()->count(),
                'overdue_cheques' => (clone $baseQuery)->overdue()->count(),
                'due_today' => (clone $baseQuery)->dueToday()->count(),
                'on_hold' => (clone $baseQuery)->onHold()->count(),
                'total_amount' => (clone $baseQuery)->sum('amount'),
                'pending_amount' => (clone $baseQuery)->pending()->sum('amount'),
                'cleared_amount' => (clone $baseQuery)->cleared()->sum('amount'),
                'bounced_amount' => (clone $baseQuery)->bounced()->sum('amount')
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

    /**
     * Get cheques by contract
     */
    public function getByContract(string $contractId): JsonResponse
    {
        try {
            $contract = Contract::findOrFail($contractId);
            $cheques = $contract->cheques()
                              ->with(['events', 'vouchers'])
                              ->orderBy('due_date')
                              ->get();

            $cheques->transform(function ($cheque) {
                $cheque->append(['is_overdue', 'days_until_due', 'days_overdue', 'formatted_amount', 'status_display', 'status_color']);
                return $cheque;
            });

            return response()->json([
                'success' => true,
                'data' => $cheques
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch contract cheques',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Add partial payment to a bounced or on-hold cheque
     */
    public function addPartialPayment(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'partial_amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            'payment_method' => 'sometimes|string|in:cash,bank_transfer',
            'notes' => 'sometimes|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $cheque = Cheque::findOrFail($id);
            
            // Validate cheque status
            if (!in_array($cheque->status, [Cheque::STATUS_BOUNCED, Cheque::STATUS_ON_HOLD]) && 
                !$cheque->is_on_hold) {
                return response()->json([
                    'success' => false,
                    'message' => 'Partial payment can only be added to bounced or on-hold cheques'
                ], 400);
            }

            $partialAmount = $request->get('partial_amount');
            $currentPartial = $cheque->partial_paid_amount ?? 0;
            $totalPaid = $currentPartial + $partialAmount;
            $remainingAmount = $cheque->amount - $totalPaid;

            // Validate amount
            if ($partialAmount > $cheque->amount) {
                return response()->json([
                    'success' => false,
                    'message' => 'Partial amount cannot exceed cheque amount'
                ], 400);
            }

            if ($totalPaid > $cheque->amount) {
                return response()->json([
                    'success' => false,
                    'message' => 'Total partial payments cannot exceed cheque amount'
                ], 400);
            }

            DB::beginTransaction();

            // Update partial payment amount
            $cheque->partial_paid_amount = $totalPaid;
            
            // Update replacement status
            if ($totalPaid >= $cheque->amount) {
                $cheque->replacement_status = Cheque::REPLACEMENT_REPLACED;
                $cheque->replaced = number_format($totalPaid, 2);
            } elseif ($totalPaid > 0) {
                $cheque->replacement_status = Cheque::REPLACEMENT_PARTIAL;
                $cheque->replaced = number_format($totalPaid, 2);
            }

            $cheque->save();

            // Log the partial payment event
            $remarks = sprintf(
                "Partial payment of %s added. Total paid: %s, Remaining: %s",
                number_format($partialAmount, 2),
                number_format($totalPaid, 2),
                number_format($remainingAmount, 2)
            );
            
            if ($request->has('notes')) {
                $remarks .= " - " . $request->get('notes');
            }

            // Create receipt voucher for partial payment (before logging event so we can link it)
            // Map payment method from request to voucher format
            $paymentMethodMap = [
                'cash' => 'CASH',
                'bank_transfer' => 'BANK_TRANSFER'
            ];
            $voucherPaymentMethod = $paymentMethodMap[$request->get('payment_method', 'cash')] ?? 'CASH';
            
            // Get payment reference and bank account details
            $paymentReference = $cheque->cheque_number;
            $bankAccount = null;
            
            if ($request->get('payment_method') === 'bank_transfer') {
                $bankAccount = ($cheque->account_number ?? '') . ' - ' . ($cheque->bank_name ?? '');
            }
            
            // Determine branch_id from cheque's contract
            $branchId = null;
            if ($cheque->contract_id) {
                $contract = \App\Models\Contract::find($cheque->contract_id);
                if ($contract && $contract->property_id) {
                    $property = \App\Models\Property::find($contract->property_id);
                    // Use city_id to load City model (not the city string field)
                    if ($property && $property->city_id) {
                        $city = \App\Models\City::find($property->city_id);
                        if ($city && $city->branch_id) {
                            $branchId = $city->branch_id;
                        }
                    }
                }
            }
            if (!$branchId) {
                $branchId = auth()->user()->branch_id ?? 1;
            }
            
            // Create receipt voucher
            $voucherNumber = $this->generateVoucherNumber($branchId);
            $receiptVoucher = FinancialVoucher::create([
                'voucher_number' => $voucherNumber,
                'voucher_type' => 'RECEIPT',
                'voucher_date' => $request->get('payment_date'),
                'contract_id' => $cheque->contract_id,
                'tenant_id' => $cheque->tenant_id,
                'cheque_id' => $cheque->id,
                'amount' => $partialAmount,
                'payment_method' => $voucherPaymentMethod,
                'payment_reference' => $paymentReference ?? $cheque->cheque_number,
                'fee_item' => ($cheque->fee_item ?? 'Partial Payment') . ' - Part ' . $voucherNumber,
                'receipt_from' => $cheque->tenant_name ?? 'Unknown',
                'property_name' => $cheque->property_name ?? 'Unknown',
                'unit_number' => $cheque->unit_number ?? 'Unknown',
                'bank_account' => $bankAccount,
                'notes' => $request->has('notes') ? "Partial payment for cheque #{$cheque->cheque_number}. {$request->get('notes')}" : "Partial payment for cheque #{$cheque->cheque_number}",
                'receipt_number' => \App\Models\Payable::generateReceiptNumber($branchId),
                'status' => 'POSTED',
                'approval_status' => 'APPROVED',
                'created_by' => Auth::id() ?? 1
            ]);
            
            // Create journal entry for the receipt
            try {
                $this->createJournalEntryForReceipt($receiptVoucher, $cheque->contract_id);
            } catch (\Exception $jeError) {
                \Log::error('Failed to create journal entry for partial payment receipt', [
                    'voucher_id' => $receiptVoucher->id,
                    'error' => $jeError->getMessage()
                ]);
                // We continue as the receipt itself is created
            }
            
            \Log::info('Receipt voucher created for partial payment:', [
                'voucher_number' => $receiptVoucher->voucher_number,
                'cheque_id' => $cheque->id,
                'amount' => $partialAmount
            ]);

            // Log the partial payment event with receipt voucher link
            $cheque->logEvent(Cheque::EVENT_PARTIAL_PAYMENT, Auth::id() ?? 1, Auth::user()->name ?? 'System', $remarks, $receiptVoucher->id);

            DB::commit();

            // Refresh the cheque to get updated data
            $cheque->refresh();
            
            // Append replaced_display for the response
            $cheque->append(['replaced_display']);

            return response()->json([
                'success' => true,
                'message' => 'Partial payment added successfully',
                'data' => $cheque,
                'payment_summary' => [
                    'partial_amount' => $partialAmount,
                    'total_paid' => $totalPaid,
                    'remaining_amount' => $remainingAmount,
                    'replacement_status' => $cheque->replacement_status
                ]
            ]);

        } catch (\Illuminate\Database\QueryException $e) {
            DB::rollBack();
            \Log::error('Partial payment database error: ' . $e->getMessage(), [
                'cheque_id' => $id,
                'request_data' => $request->all(),
                'sql' => $e->getSql(),
                'bindings' => $e->getBindings(),
            ]);
            
            // Check if it's an enum constraint error
            if (str_contains($e->getMessage(), 'event_type') || str_contains($e->getMessage(), 'enum')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Database migration required. Please run: php artisan migrate',
                    'error' => config('app.debug') ? $e->getMessage() : 'The partial_payment event type is not available. Please run migrations.'
                ], 500);
            }
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to add partial payment',
                'error' => config('app.debug') ? $e->getMessage() : 'A database error occurred while processing the partial payment'
            ], 500);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Partial payment error: ' . $e->getMessage(), [
                'cheque_id' => $id,
                'request_data' => $request->all(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to add partial payment',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while processing the partial payment'
            ], 500);
        }
    }

    /**
     * Get dashboard report data
     */
    public function getDashboardReport(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            
            // Get accessible city IDs for current user
            $accessibleCityIds = $this->getAccessibleCityIdsForUser();

            // Helper function to create filtered query
            $createFilteredQuery = function() use ($accessibleCityIds) {
                $query = Cheque::query();
                return $this->applyCityFilter($query, $accessibleCityIds);
            };

            // Basic statistics with city filter
            $totalCheques = $createFilteredQuery()->count();
            $totalAmount = $createFilteredQuery()->sum('amount');
            $clearedCount = $createFilteredQuery()->cleared()->count();
            $clearedAmount = $createFilteredQuery()->cleared()->sum('amount');
            $bouncedCount = $createFilteredQuery()->bounced()->count();
            $bouncedAmount = $createFilteredQuery()->bounced()->sum('amount');
            $onHoldCount = $createFilteredQuery()->onHold()->count();
            $onHoldAmount = $createFilteredQuery()->onHold()->sum('amount');
            $overdueCount = $createFilteredQuery()->overdue()->count();
            $overdueAmount = $createFilteredQuery()->overdue()->sum('amount');

            // Partial payment statistics with city filter
            $partialPaymentCount = $createFilteredQuery()->where('replacement_status', Cheque::REPLACEMENT_PARTIAL)->count();
            $partialPaymentAmount = $createFilteredQuery()->where('replacement_status', Cheque::REPLACEMENT_PARTIAL)->sum('partial_paid_amount');
            $totalPartialPaid = $createFilteredQuery()->whereNotNull('partial_paid_amount')->where('partial_paid_amount', '>', 0)->sum('partial_paid_amount');

            // Recovery statistics with city filter
            $bouncedWithPartial = $createFilteredQuery()->bounced()->whereNotNull('partial_paid_amount')->where('partial_paid_amount', '>', 0)->count();
            $bouncedRecoveredAmount = $createFilteredQuery()->bounced()->whereNotNull('partial_paid_amount')->where('partial_paid_amount', '>', 0)->sum('partial_paid_amount');
            $recoveryRate = $bouncedAmount > 0 ? ($bouncedRecoveredAmount / $bouncedAmount) * 100 : 0;

            // Calculate rates
            $clearanceRate = $totalCheques > 0 ? ($clearedCount / $totalCheques) * 100 : 0;
            $bounceRate = $totalCheques > 0 ? ($bouncedCount / $totalCheques) * 100 : 0;

            // Top problem tenants (most bounced cheques) with city filter
            $topProblemTenantsQuery = $createFilteredQuery()->bounced()
                ->select('tenant_id', 'tenant_name', DB::raw('COUNT(*) as bounce_count'), DB::raw('SUM(amount) as bounce_amount'))
                ->whereNotNull('tenant_id')
                ->groupBy('tenant_id', 'tenant_name')
                ->orderBy('bounce_count', 'desc')
                ->limit(10);
            $topProblemTenants = $topProblemTenantsQuery->get();

            // Top problem banks (most bounced cheques) with city filter
            $topProblemBanksQuery = $createFilteredQuery()->bounced()
                ->select('bank_name', DB::raw('COUNT(*) as bounce_count'), DB::raw('SUM(amount) as bounce_amount'))
                ->whereNotNull('bank_name')
                ->groupBy('bank_name')
                ->orderBy('bounce_count', 'desc')
                ->limit(5);
            $topProblemBanks = $topProblemBanksQuery->get();

            return response()->json([
                'success' => true,
                'data' => [
                    'summary' => [
                        'total_cheques' => $totalCheques,
                        'total_amount' => (float) $totalAmount,
                        'cleared_count' => $clearedCount,
                        'cleared_amount' => (float) $clearedAmount,
                        'bounced_count' => $bouncedCount,
                        'bounced_amount' => (float) $bouncedAmount,
                        'on_hold_count' => $onHoldCount,
                        'on_hold_amount' => (float) $onHoldAmount,
                        'overdue_count' => $overdueCount,
                        'overdue_amount' => (float) $overdueAmount,
                    ],
                    'partial_payments' => [
                        'count' => $partialPaymentCount,
                        'amount' => (float) $partialPaymentAmount,
                        'total_paid' => (float) $totalPartialPaid,
                    ],
                    'recovery' => [
                        'bounced_with_partial' => $bouncedWithPartial,
                        'recovered_amount' => (float) $bouncedRecoveredAmount,
                        'recovery_rate' => round($recoveryRate, 2),
                    ],
                    'rates' => [
                        'clearance_rate' => round($clearanceRate, 2),
                        'bounce_rate' => round($bounceRate, 2),
                    ],
                    'top_problem_tenants' => $topProblemTenants,
                    'top_problem_banks' => $topProblemBanks,
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('Dashboard report error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch dashboard report',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    /**
     * Get bounced recovery report
     */
    public function getBouncedRecoveryReport(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $status = $request->get('status'); // all, pending, partial, replaced

            $query = Cheque::bounced()->with(['contract', 'tenant', 'property', 'unit']);
            
            // Apply city/branch filter
            $accessibleCityIds = $this->getAccessibleCityIdsForUser();
            $this->applyCityFilter($query, $accessibleCityIds);

            if ($dateFrom) {
                $query->whereDate('bounce_date', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('bounce_date', '<=', $dateTo);
            }

            if ($status && $status !== 'all') {
                if ($status === 'pending') {
                    $query->where(function($q) {
                        $q->whereNull('replacement_status')
                          ->orWhere('replacement_status', Cheque::REPLACEMENT_PENDING);
                    });
                } elseif ($status === 'partial') {
                    $query->where('replacement_status', Cheque::REPLACEMENT_PARTIAL);
                } elseif ($status === 'replaced') {
                    $query->where('replacement_status', Cheque::REPLACEMENT_REPLACED);
                }
            }

            $cheques = $query->orderBy('bounce_date', 'desc')->get();

            $cheques->transform(function ($cheque) {
                $daysSinceBounce = $cheque->bounce_date ? now()->diffInDays($cheque->bounce_date) : 0;
                $remainingAmount = $cheque->amount - ($cheque->partial_paid_amount ?? 0);
                $recoveryPercentage = $cheque->amount > 0 ? (($cheque->partial_paid_amount ?? 0) / $cheque->amount) * 100 : 0;

                return [
                    'id' => $cheque->id,
                    'cheque_number' => $cheque->cheque_number,
                    'amount' => (float) $cheque->amount,
                    'bounce_date' => $cheque->bounce_date?->format('Y-m-d'),
                    'bounce_reason' => $cheque->bounce_reason,
                    'days_since_bounce' => $daysSinceBounce,
                    'partial_paid_amount' => (float) ($cheque->partial_paid_amount ?? 0),
                    'remaining_amount' => (float) $remainingAmount,
                    'recovery_percentage' => round($recoveryPercentage, 2),
                    'replacement_status' => $cheque->replacement_status,
                    'tenant_name' => $cheque->tenant_name,
                    'property_name' => $cheque->property_name,
                    'unit_number' => $cheque->unit_number,
                    'contract_reference' => $cheque->contract_reference,
                ];
            });

            // Summary statistics
            $totalBounced = $cheques->count();
            $totalBouncedAmount = $cheques->sum('amount');
            $totalRecovered = $cheques->sum('partial_paid_amount');
            $totalRemaining = $totalBouncedAmount - $totalRecovered;
            $overallRecoveryRate = $totalBouncedAmount > 0 ? ($totalRecovered / $totalBouncedAmount) * 100 : 0;
            $averageDaysSinceBounce = $cheques->avg('days_since_bounce');

            return response()->json([
                'success' => true,
                'data' => [
                    'cheques' => $cheques,
                    'summary' => [
                        'total_bounced' => $totalBounced,
                        'total_bounced_amount' => (float) $totalBouncedAmount,
                        'total_recovered' => (float) $totalRecovered,
                        'total_remaining' => (float) $totalRemaining,
                        'overall_recovery_rate' => round($overallRecoveryRate, 2),
                        'average_days_since_bounce' => round($averageDaysSinceBounce, 2),
                    ]
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('Bounced recovery report error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch bounced recovery report',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    /**
     * Get partial payment report
     */
    public function getPartialPaymentReport(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');

            $query = Cheque::whereNotNull('partial_paid_amount')
                ->where('partial_paid_amount', '>', 0)
                ->with(['contract', 'tenant', 'property', 'unit', 'events' => function($q) {
                    $q->where('event_type', Cheque::EVENT_PARTIAL_PAYMENT)->orderBy('timestamp', 'desc');
                }]);
            
            // Apply city/branch filter
            $accessibleCityIds = $this->getAccessibleCityIdsForUser();
            $this->applyCityFilter($query, $accessibleCityIds);

            if ($dateFrom) {
                $query->whereHas('events', function($q) use ($dateFrom) {
                    $q->where('event_type', Cheque::EVENT_PARTIAL_PAYMENT)
                      ->whereDate('timestamp', '>=', $dateFrom);
                });
            }
            if ($dateTo) {
                $query->whereHas('events', function($q) use ($dateTo) {
                    $q->where('event_type', Cheque::EVENT_PARTIAL_PAYMENT)
                      ->whereDate('timestamp', '<=', $dateTo);
                });
            }

            $cheques = $query->orderBy('updated_at', 'desc')->get();

            $cheques->transform(function ($cheque) {
                $remainingAmount = $cheque->amount - ($cheque->partial_paid_amount ?? 0);
                $paymentPercentage = $cheque->amount > 0 ? (($cheque->partial_paid_amount ?? 0) / $cheque->amount) * 100 : 0;
                
                // Get last partial payment date
                $lastPaymentEvent = $cheque->events->first();
                $daysSinceLastPayment = $lastPaymentEvent ? now()->diffInDays($lastPaymentEvent->timestamp) : 0;

                return [
                    'id' => $cheque->id,
                    'cheque_number' => $cheque->cheque_number,
                    'original_amount' => (float) $cheque->amount,
                    'partial_paid_amount' => (float) ($cheque->partial_paid_amount ?? 0),
                    'remaining_amount' => (float) $remainingAmount,
                    'payment_percentage' => round($paymentPercentage, 2),
                    'replacement_status' => $cheque->replacement_status,
                    'status' => $cheque->status,
                    'last_payment_date' => $lastPaymentEvent?->timestamp?->format('Y-m-d'),
                    'days_since_last_payment' => $daysSinceLastPayment,
                    'tenant_name' => $cheque->tenant_name,
                    'property_name' => $cheque->property_name,
                    'unit_number' => $cheque->unit_number,
                    'contract_reference' => $cheque->contract_reference,
                ];
            });

            // Summary statistics
            $totalCheques = $cheques->count();
            $totalOriginalAmount = $cheques->sum('original_amount');
            $totalPaid = $cheques->sum('partial_paid_amount');
            $totalRemaining = $cheques->sum('remaining_amount');
            $averagePaymentPercentage = $cheques->avg('payment_percentage');
            $fullyReplaced = $cheques->where('replacement_status', Cheque::REPLACEMENT_REPLACED)->count();
            $partiallyPaid = $cheques->where('replacement_status', Cheque::REPLACEMENT_PARTIAL)->count();

            return response()->json([
                'success' => true,
                'data' => [
                    'cheques' => $cheques,
                    'summary' => [
                        'total_cheques' => $totalCheques,
                        'total_original_amount' => (float) $totalOriginalAmount,
                        'total_paid' => (float) $totalPaid,
                        'total_remaining' => (float) $totalRemaining,
                        'average_payment_percentage' => round($averagePaymentPercentage, 2),
                        'fully_replaced' => $fullyReplaced,
                        'partially_paid' => $partiallyPaid,
                    ]
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('Partial payment report error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch partial payment report',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    /**
     * Get status distribution report
     */
    public function getStatusDistributionReport(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            
            // Apply city/branch filter
            $accessibleCityIds = $this->getAccessibleCityIdsForUser();

            $query = Cheque::query();
            $this->applyCityFilter($query, $accessibleCityIds);

            if ($dateFrom) {
                $query->whereDate('created_at', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('created_at', '<=', $dateTo);
            }

            // Get distribution by status
            $statusQuery = Cheque::query();
            $this->applyCityFilter($statusQuery, $accessibleCityIds);
            $statusDistribution = $statusQuery->select('status', DB::raw('COUNT(*) as count'), DB::raw('SUM(amount) as total_amount'))
                ->groupBy('status')
                ->get()
                ->map(function ($item) {
                    return [
                        'status' => $item->status,
                        'count' => $item->count,
                        'amount' => (float) $item->total_amount,
                    ];
                });

            // Get replacement status distribution
            $replacementQuery = Cheque::whereNotNull('replacement_status');
            $this->applyCityFilter($replacementQuery, $accessibleCityIds);
            $replacementDistribution = $replacementQuery->select('replacement_status', DB::raw('COUNT(*) as count'), DB::raw('SUM(partial_paid_amount) as total_paid'))
                ->groupBy('replacement_status')
                ->get()
                ->map(function ($item) {
                    return [
                        'replacement_status' => $item->replacement_status,
                        'count' => $item->count,
                        'total_paid' => (float) ($item->total_paid ?? 0),
                    ];
                });

            // Calculate rates
            $totalCheques = $query->count();
            $totalAmount = $query->sum('amount');
            $clearedCount = (clone $query)->where('status', Cheque::STATUS_CLEARED)->count();
            $clearedAmount = (clone $query)->where('status', Cheque::STATUS_CLEARED)->sum('amount');
            $bouncedCount = (clone $query)->where('status', Cheque::STATUS_BOUNCED)->count();
            $bouncedAmount = (clone $query)->where('status', Cheque::STATUS_BOUNCED)->sum('amount');

            $clearanceRate = $totalCheques > 0 ? ($clearedCount / $totalCheques) * 100 : 0;
            $bounceRate = $totalCheques > 0 ? ($bouncedCount / $totalCheques) * 100 : 0;

            return response()->json([
                'success' => true,
                'data' => [
                    'status_distribution' => $statusDistribution,
                    'replacement_distribution' => $replacementDistribution,
                    'summary' => [
                        'total_cheques' => $totalCheques,
                        'total_amount' => (float) $totalAmount,
                        'cleared_count' => $clearedCount,
                        'cleared_amount' => (float) $clearedAmount,
                        'bounced_count' => $bouncedCount,
                        'bounced_amount' => (float) $bouncedAmount,
                        'clearance_rate' => round($clearanceRate, 2),
                        'bounce_rate' => round($bounceRate, 2),
                    ]
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('Status distribution report error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch status distribution report',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    /**
     * Get aging analysis report
     */
    public function getAgingAnalysisReport(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $status = $request->get('status'); // all, overdue, on_hold, bounced

            $query = Cheque::query();
            
            // Apply city/branch filter
            $accessibleCityIds = $this->getAccessibleCityIdsForUser();
            $this->applyCityFilter($query, $accessibleCityIds);

            if ($dateFrom) {
                $query->whereDate('due_date', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('due_date', '<=', $dateTo);
            }

            if ($status && $status !== 'all') {
                if ($status === 'overdue') {
                    $query->overdue();
                } elseif ($status === 'on_hold') {
                    $query->onHold();
                } elseif ($status === 'bounced') {
                    $query->bounced();
                }
            } else {
                // Default: show all non-cleared, non-cancelled cheques
                $query->whereNotIn('status', [Cheque::STATUS_CLEARED, Cheque::STATUS_CANCELLED]);
            }

            $cheques = $query->with(['contract', 'tenant', 'property', 'unit'])->get();

            $cheques->transform(function ($cheque) {
                $daysOverdue = 0;
                $daysOnHold = 0;
                $daysSinceBounce = 0;
                $agingBucket = '0-30';

                if ($cheque->due_date) {
                    $daysOverdue = max(0, now()->diffInDays($cheque->due_date));
                    if ($cheque->due_date < now() && !in_array($cheque->status, [Cheque::STATUS_CLEARED, Cheque::STATUS_CANCELLED])) {
                        if ($daysOverdue <= 30) {
                            $agingBucket = '0-30';
                        } elseif ($daysOverdue <= 60) {
                            $agingBucket = '31-60';
                        } elseif ($daysOverdue <= 90) {
                            $agingBucket = '61-90';
                        } else {
                            $agingBucket = '90+';
                        }
                    } else {
                        $agingBucket = 'Not Due';
                    }
                }

                if ($cheque->hold_date) {
                    $daysOnHold = now()->diffInDays($cheque->hold_date);
                }

                if ($cheque->bounce_date) {
                    $daysSinceBounce = now()->diffInDays($cheque->bounce_date);
                }

                return [
                    'id' => $cheque->id,
                    'cheque_number' => $cheque->cheque_number,
                    'amount' => (float) $cheque->amount,
                    'due_date' => $cheque->due_date?->format('Y-m-d'),
                    'status' => $cheque->status,
                    'days_overdue' => $daysOverdue,
                    'days_on_hold' => $daysOnHold,
                    'days_since_bounce' => $daysSinceBounce,
                    'aging_bucket' => $agingBucket,
                    'tenant_name' => $cheque->tenant_name,
                    'property_name' => $cheque->property_name,
                    'unit_number' => $cheque->unit_number,
                    'contract_reference' => $cheque->contract_reference,
                ];
            });

            // Group by aging bucket
            $agingBuckets = [
                '0-30' => ['count' => 0, 'amount' => 0],
                '31-60' => ['count' => 0, 'amount' => 0],
                '61-90' => ['count' => 0, 'amount' => 0],
                '90+' => ['count' => 0, 'amount' => 0],
                'Not Due' => ['count' => 0, 'amount' => 0],
            ];

            foreach ($cheques as $cheque) {
                $bucket = $cheque['aging_bucket'];
                if (isset($agingBuckets[$bucket])) {
                    $agingBuckets[$bucket]['count']++;
                    $agingBuckets[$bucket]['amount'] += $cheque['amount'];
                }
            }

            $totalCheques = $cheques->count();
            $totalAmount = $cheques->sum('amount');
            $overdueCount = $cheques->where('days_overdue', '>', 0)->count();
            $overdueAmount = $cheques->where('days_overdue', '>', 0)->sum('amount');
            $averageDaysOverdue = $cheques->where('days_overdue', '>', 0)->avg('days_overdue');

            return response()->json([
                'success' => true,
                'data' => [
                    'current' => $agingBuckets['Not Due'],
                    'days_1_30' => $agingBuckets['0-30'],
                    'days_31_60' => $agingBuckets['31-60'],
                    'days_61_90' => $agingBuckets['61-90'],
                    'days_over_90' => $agingBuckets['90+'],
                    'cheques' => $cheques,
                    'summary' => [
                        'total_cheques' => $totalCheques,
                        'total_amount' => (float) $totalAmount,
                        'overdue_count' => $overdueCount,
                        'overdue_amount' => (float) $overdueAmount,
                        'average_days_overdue' => round($averageDaysOverdue, 2),
                    ]
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('Aging analysis report error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch aging analysis report',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    /**
     * Get tenant payment behavior report
     */
    public function getTenantBehaviorReport(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');

            $query = Cheque::whereNotNull('tenant_id')
                ->with(['contract', 'tenant', 'property', 'unit']);
            
            // Apply city/branch filter
            $accessibleCityIds = $this->getAccessibleCityIdsForUser();
            $this->applyCityFilter($query, $accessibleCityIds);

            if ($dateFrom) {
                $query->whereDate('created_at', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('created_at', '<=', $dateTo);
            }

            $cheques = $query->get();

            // Group by tenant
            $tenantData = [];
            foreach ($cheques as $cheque) {
                $tenantId = $cheque->tenant_id;
                if (!$tenantId) continue;

                if (!isset($tenantData[$tenantId])) {
                    $tenantData[$tenantId] = [
                        'tenant_id' => $tenantId,
                        'tenant_name' => $cheque->tenant_name,
                        'total_cheques' => 0,
                        'total_amount' => 0,
                        'cleared_count' => 0,
                        'cleared_amount' => 0,
                        'bounced_count' => 0,
                        'bounced_amount' => 0,
                        'partial_payment_count' => 0,
                        'partial_payment_amount' => 0,
                        'on_hold_count' => 0,
                        'on_hold_amount' => 0,
                        'overdue_count' => 0,
                        'overdue_amount' => 0,
                    ];
                }

                $tenantData[$tenantId]['total_cheques']++;
                $tenantData[$tenantId]['total_amount'] += $cheque->amount;

                if ($cheque->status === Cheque::STATUS_CLEARED) {
                    $tenantData[$tenantId]['cleared_count']++;
                    $tenantData[$tenantId]['cleared_amount'] += $cheque->amount;
                } elseif ($cheque->status === Cheque::STATUS_BOUNCED) {
                    $tenantData[$tenantId]['bounced_count']++;
                    $tenantData[$tenantId]['bounced_amount'] += $cheque->amount;
                }

                if ($cheque->partial_paid_amount && $cheque->partial_paid_amount > 0) {
                    $tenantData[$tenantId]['partial_payment_count']++;
                    $tenantData[$tenantId]['partial_payment_amount'] += $cheque->partial_paid_amount;
                }

                if ($cheque->is_on_hold) {
                    $tenantData[$tenantId]['on_hold_count']++;
                    $tenantData[$tenantId]['on_hold_amount'] += $cheque->amount;
                }

                if ($cheque->due_date && $cheque->due_date < now() && 
                    !in_array($cheque->status, [Cheque::STATUS_CLEARED, Cheque::STATUS_CANCELLED])) {
                    $tenantData[$tenantId]['overdue_count']++;
                    $tenantData[$tenantId]['overdue_amount'] += $cheque->amount;
                }
            }

            // Calculate metrics for each tenant
            $tenantReports = [];
            foreach ($tenantData as $tenantId => $data) {
                $clearanceRate = $data['total_cheques'] > 0 ? ($data['cleared_count'] / $data['total_cheques']) * 100 : 0;
                $bounceRate = $data['total_cheques'] > 0 ? ($data['bounced_count'] / $data['total_cheques']) * 100 : 0;
                $partialPaymentRate = $data['total_cheques'] > 0 ? ($data['partial_payment_count'] / $data['total_cheques']) * 100 : 0;
                
                // Calculate reliability score (0-100)
                $reliabilityScore = 100;
                $reliabilityScore -= ($bounceRate * 0.5); // Deduct for bounce rate
                $reliabilityScore -= ($data['overdue_count'] > 0 ? ($data['overdue_count'] / $data['total_cheques']) * 30 : 0); // Deduct for overdue
                $reliabilityScore = max(0, min(100, $reliabilityScore));

                $tenantReports[] = [
                    ...$data,
                    'clearance_rate' => round($clearanceRate, 2),
                    'bounce_rate' => round($bounceRate, 2),
                    'partial_payment_rate' => round($partialPaymentRate, 2),
                    'reliability_score' => round($reliabilityScore, 2),
                ];
            }

            // Sort by reliability score (ascending - worst first)
            usort($tenantReports, function($a, $b) {
                return $a['reliability_score'] <=> $b['reliability_score'];
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'tenants' => $tenantReports,
                    'summary' => [
                        'total_tenants' => count($tenantReports),
                        'high_risk_tenants' => count(array_filter($tenantReports, fn($t) => $t['reliability_score'] < 50)),
                        'medium_risk_tenants' => count(array_filter($tenantReports, fn($t) => $t['reliability_score'] >= 50 && $t['reliability_score'] < 75)),
                        'low_risk_tenants' => count(array_filter($tenantReports, fn($t) => $t['reliability_score'] >= 75)),
                    ]
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('Tenant behavior report error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch tenant behavior report',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    /**
     * Get replacement status report
     */
    public function getReplacementStatusReport(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $status = $request->get('status'); // all, pending, partial, replaced

            $query = Cheque::where(function($q) {
                    $q->whereNotNull('replacement_status')
                      ->orWhere(function($q2) {
                          $q2->where('status', Cheque::STATUS_BOUNCED)
                             ->whereNull('replacement_status');
                      });
                })
                ->with(['contract', 'tenant', 'property', 'unit']);
            
            // Apply city/branch filter
            $accessibleCityIds = $this->getAccessibleCityIdsForUser();
            $this->applyCityFilter($query, $accessibleCityIds);

            if ($dateFrom) {
                $query->whereDate('bounce_date', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('bounce_date', '<=', $dateTo);
            }

            if ($status && $status !== 'all') {
                if ($status === 'pending') {
                    $query->where(function($q) {
                        $q->whereNull('replacement_status')
                          ->orWhere('replacement_status', Cheque::REPLACEMENT_PENDING);
                    });
                } elseif ($status === 'partial') {
                    $query->where('replacement_status', Cheque::REPLACEMENT_PARTIAL);
                } elseif ($status === 'replaced') {
                    $query->where('replacement_status', Cheque::REPLACEMENT_REPLACED);
                }
            }

            $cheques = $query->orderBy('bounce_date', 'desc')->get();

            $cheques->transform(function ($cheque) {
                $daysSinceBounce = $cheque->bounce_date ? now()->diffInDays($cheque->bounce_date) : 0;
                $remainingAmount = $cheque->amount - ($cheque->partial_paid_amount ?? 0);
                $replacementPercentage = $cheque->amount > 0 ? (($cheque->partial_paid_amount ?? 0) / $cheque->amount) * 100 : 0;

                return [
                    'id' => $cheque->id,
                    'cheque_number' => $cheque->cheque_number,
                    'original_amount' => (float) $cheque->amount,
                    'bounce_date' => $cheque->bounce_date?->format('Y-m-d'),
                    'days_since_bounce' => $daysSinceBounce,
                    'partial_paid_amount' => (float) ($cheque->partial_paid_amount ?? 0),
                    'remaining_amount' => (float) $remainingAmount,
                    'replacement_percentage' => round($replacementPercentage, 2),
                    'replacement_status' => $cheque->replacement_status ?? 'pending',
                    'replaced_by_cheque_id' => $cheque->replaced_by_cheque_id,
                    'tenant_name' => $cheque->tenant_name,
                    'property_name' => $cheque->property_name,
                    'unit_number' => $cheque->unit_number,
                    'contract_reference' => $cheque->contract_reference,
                ];
            });

            // Summary statistics
            $totalPending = $cheques->where('replacement_status', 'pending')->count();
            $totalPartial = $cheques->where('replacement_status', Cheque::REPLACEMENT_PARTIAL)->count();
            $totalReplaced = $cheques->where('replacement_status', Cheque::REPLACEMENT_REPLACED)->count();
            $totalAmount = $cheques->sum('original_amount');
            $totalPaid = $cheques->sum('partial_paid_amount');
            $totalRemaining = $cheques->sum('remaining_amount');
            $completionRate = $cheques->count() > 0 ? (($totalReplaced + $totalPartial) / $cheques->count()) * 100 : 0;

            return response()->json([
                'success' => true,
                'data' => [
                    'cheques' => $cheques,
                    'summary' => [
                        'total_pending' => $totalPending,
                        'total_partial' => $totalPartial,
                        'total_replaced' => $totalReplaced,
                        'total_amount' => (float) $totalAmount,
                        'total_paid' => (float) $totalPaid,
                        'total_remaining' => (float) $totalRemaining,
                        'completion_rate' => round($completionRate, 2),
                    ]
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('Replacement status report error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch replacement status report',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    /**
     * Get collection efficiency report
     */
    public function getCollectionEfficiencyReport(Request $request): JsonResponse
    {
        try {
            $period = $request->get('period', 'monthly'); // monthly, quarterly, yearly
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');

            $query = Cheque::query();
            
            // Apply city/branch filter
            $accessibleCityIds = $this->getAccessibleCityIdsForUser();
            $this->applyCityFilter($query, $accessibleCityIds);

            if ($dateFrom) {
                $query->whereDate('created_at', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('created_at', '<=', $dateTo);
            }

            $cheques = $query->get();

            // Calculate metrics
            $totalIssued = $cheques->count();
            $totalIssuedAmount = $cheques->sum('amount');
            
            $clearedCount = $cheques->where('status', Cheque::STATUS_CLEARED)->count();
            $clearedAmount = $cheques->where('status', Cheque::STATUS_CLEARED)->sum('amount');
            
            $bouncedCount = $cheques->where('status', Cheque::STATUS_BOUNCED)->count();
            $bouncedAmount = $cheques->where('status', Cheque::STATUS_BOUNCED)->sum('amount');
            
            $recoveredCount = $cheques->where('status', Cheque::STATUS_BOUNCED)
                ->whereNotNull('partial_paid_amount')
                ->where('partial_paid_amount', '>', 0)
                ->count();
            $recoveredAmount = $cheques->where('status', Cheque::STATUS_BOUNCED)
                ->whereNotNull('partial_paid_amount')
                ->where('partial_paid_amount', '>', 0)
                ->sum('partial_paid_amount');

            // Calculate rates
            $collectionRate = $totalIssued > 0 ? ($clearedCount / $totalIssued) * 100 : 0;
            $bounceRate = $totalIssued > 0 ? ($bouncedCount / $totalIssued) * 100 : 0;
            $recoveryRate = $bouncedAmount > 0 ? ($recoveredAmount / $bouncedAmount) * 100 : 0;
            
            // Collection efficiency score (weighted)
            $efficiencyScore = ($collectionRate * 0.6) + ($recoveryRate * 0.4);

            // Group by period for trend analysis
            $periodData = [];
            foreach ($cheques as $cheque) {
                $periodKey = match($period) {
                    'monthly' => $cheque->created_at->format('Y-m'),
                    'quarterly' => $cheque->created_at->format('Y') . '-Q' . ceil($cheque->created_at->month / 3),
                    'yearly' => $cheque->created_at->format('Y'),
                    default => $cheque->created_at->format('Y-m'),
                };

                if (!isset($periodData[$periodKey])) {
                    $periodData[$periodKey] = [
                        'period' => $periodKey,
                        'issued_count' => 0,
                        'issued_amount' => 0,
                        'cleared_count' => 0,
                        'cleared_amount' => 0,
                        'bounced_count' => 0,
                        'bounced_amount' => 0,
                        'recovered_count' => 0,
                        'recovered_amount' => 0,
                    ];
                }

                $periodData[$periodKey]['issued_count']++;
                $periodData[$periodKey]['issued_amount'] += $cheque->amount;

                if ($cheque->status === Cheque::STATUS_CLEARED) {
                    $periodData[$periodKey]['cleared_count']++;
                    $periodData[$periodKey]['cleared_amount'] += $cheque->amount;
                } elseif ($cheque->status === Cheque::STATUS_BOUNCED) {
                    $periodData[$periodKey]['bounced_count']++;
                    $periodData[$periodKey]['bounced_amount'] += $cheque->amount;

                    if ($cheque->partial_paid_amount && $cheque->partial_paid_amount > 0) {
                        $periodData[$periodKey]['recovered_count']++;
                        $periodData[$periodKey]['recovered_amount'] += $cheque->partial_paid_amount;
                    }
                }
            }

            // Calculate rates for each period
            $trendData = [];
            foreach ($periodData as $period => $data) {
                $collectionRate = $data['issued_count'] > 0 ? ($data['cleared_count'] / $data['issued_count']) * 100 : 0;
                $bounceRate = $data['issued_count'] > 0 ? ($data['bounced_count'] / $data['issued_count']) * 100 : 0;
                $recoveryRate = $data['bounced_amount'] > 0 ? ($data['recovered_amount'] / $data['bounced_amount']) * 100 : 0;

                $trendData[] = [
                    ...$data,
                    'collection_rate' => round($collectionRate, 2),
                    'bounce_rate' => round($bounceRate, 2),
                    'recovery_rate' => round($recoveryRate, 2),
                ];
            }

            // Sort by period
            usort($trendData, function($a, $b) {
                return $a['period'] <=> $b['period'];
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'summary' => [
                        'total_issued' => $totalIssued,
                        'total_issued_amount' => (float) $totalIssuedAmount,
                        'cleared_count' => $clearedCount,
                        'cleared_amount' => (float) $clearedAmount,
                        'bounced_count' => $bouncedCount,
                        'bounced_amount' => (float) $bouncedAmount,
                        'recovered_count' => $recoveredCount,
                        'recovered_amount' => (float) $recoveredAmount,
                        'collection_rate' => round($collectionRate, 2),
                        'bounce_rate' => round($bounceRate, 2),
                        'recovery_rate' => round($recoveryRate, 2),
                        'efficiency_score' => round($efficiencyScore, 2),
                    ],
                    'trends' => $trendData,
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('Collection efficiency report error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch collection efficiency report',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    /**
     * Get on-hold cheques report
     */
    public function getOnHoldReport(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');

            $query = Cheque::onHold()->with(['contract', 'tenant', 'property', 'unit']);
            
            // Apply city/branch filter
            $accessibleCityIds = $this->getAccessibleCityIdsForUser();
            $this->applyCityFilter($query, $accessibleCityIds);

            if ($dateFrom) {
                $query->whereDate('hold_date', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('hold_date', '<=', $dateTo);
            }

            $cheques = $query->orderBy('hold_date', 'desc')->get();

            $cheques->transform(function ($cheque) {
                $daysOnHold = $cheque->hold_date ? now()->diffInDays($cheque->hold_date) : 0;
                $remainingAmount = $cheque->amount - ($cheque->partial_paid_amount ?? 0);
                $resolutionStatus = 'pending';

                if ($cheque->status === Cheque::STATUS_CLEARED) {
                    $resolutionStatus = 'resolved_cleared';
                } elseif ($cheque->status === Cheque::STATUS_BOUNCED) {
                    $resolutionStatus = 'resolved_bounced';
                } elseif ($cheque->status === Cheque::STATUS_CANCELLED) {
                    $resolutionStatus = 'resolved_cancelled';
                } elseif ($cheque->status === Cheque::STATUS_SUBMITTED) {
                    $resolutionStatus = 'resolved_submitted';
                }

                return [
                    'id' => $cheque->id,
                    'cheque_number' => $cheque->cheque_number,
                    'amount' => (float) $cheque->amount,
                    'hold_date' => $cheque->hold_date?->format('Y-m-d'),
                    'hold_reason' => $cheque->hold_reason,
                    'days_on_hold' => $daysOnHold,
                    'partial_paid_amount' => (float) ($cheque->partial_paid_amount ?? 0),
                    'remaining_amount' => (float) $remainingAmount,
                    'status' => $cheque->status,
                    'resolution_status' => $resolutionStatus,
                    'tenant_name' => $cheque->tenant_name,
                    'property_name' => $cheque->property_name,
                    'unit_number' => $cheque->unit_number,
                    'contract_reference' => $cheque->contract_reference,
                ];
            });

            // Summary statistics
            $totalOnHold = $cheques->count();
            $totalOnHoldAmount = $cheques->sum('amount');
            $resolvedCount = $cheques->where('resolution_status', '!=', 'pending')->count();
            $pendingCount = $cheques->where('resolution_status', 'pending')->count();
            $averageDaysOnHold = $cheques->avg('days_on_hold');
            $totalPartialPaid = $cheques->sum('partial_paid_amount');
            $totalRemaining = $cheques->sum('remaining_amount');

            // Group by hold reason
            $holdReasons = [];
            foreach ($cheques as $cheque) {
                $reason = $cheque['hold_reason'] ?? 'Other';
                if (!isset($holdReasons[$reason])) {
                    $holdReasons[$reason] = ['count' => 0, 'amount' => 0];
                }
                $holdReasons[$reason]['count']++;
                $holdReasons[$reason]['amount'] += $cheque['amount'];
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'cheques' => $cheques,
                    'summary' => [
                        'total_on_hold' => $totalOnHold,
                        'total_on_hold_amount' => (float) $totalOnHoldAmount,
                        'resolved_count' => $resolvedCount,
                        'pending_count' => $pendingCount,
                        'average_days_on_hold' => round($averageDaysOnHold, 2),
                        'total_partial_paid' => (float) $totalPartialPaid,
                        'total_remaining' => (float) $totalRemaining,
                        'resolution_rate' => $totalOnHold > 0 ? round(($resolvedCount / $totalOnHold) * 100, 2) : 0,
                    ],
                    'hold_reasons' => $holdReasons,
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('On-hold report error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch on-hold report',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    /**
     * Generate PDF for a report
     */
    public function generateReportPDF(Request $request, string $reportType): \Illuminate\Http\Response
    {
        try {
            $params = $request->all();
            
            // Get report data based on type
            $reportData = null;
            switch ($reportType) {
                case 'dashboard':
                    $response = $this->getDashboardReport($request);
                    $reportData = json_decode($response->getContent(), true);
                    break;
                case 'bounced-recovery':
                    $response = $this->getBouncedRecoveryReport($request);
                    $reportData = json_decode($response->getContent(), true);
                    break;
                case 'partial-payment':
                    $response = $this->getPartialPaymentReport($request);
                    $reportData = json_decode($response->getContent(), true);
                    break;
                case 'status-distribution':
                    $response = $this->getStatusDistributionReport($request);
                    $reportData = json_decode($response->getContent(), true);
                    break;
                case 'aging-analysis':
                    $response = $this->getAgingAnalysisReport($request);
                    $reportData = json_decode($response->getContent(), true);
                    break;
                case 'tenant-behavior':
                    $response = $this->getTenantBehaviorReport($request);
                    $reportData = json_decode($response->getContent(), true);
                    break;
                case 'replacement-status':
                    $response = $this->getReplacementStatusReport($request);
                    $reportData = json_decode($response->getContent(), true);
                    break;
                case 'collection-efficiency':
                    $response = $this->getCollectionEfficiencyReport($request);
                    $reportData = json_decode($response->getContent(), true);
                    break;
                case 'on-hold':
                    $response = $this->getOnHoldReport($request);
                    $reportData = json_decode($response->getContent(), true);
                    break;
                default:
                    return response()->json([
                        'success' => false,
                        'message' => 'Invalid report type'
                    ], 400);
            }

            if (!$reportData || !$reportData['success']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to fetch report data'
                ], 500);
            }

            // Generate HTML content for PDF
            $html = $this->generateReportHTML($reportType, $reportData['data'], $params);

            // Generate PDF using DomPDF
            $options = new Options();
            $options->set('isRemoteEnabled', true);
            $options->set('isHtml5ParserEnabled', true);
            $options->set('defaultFont', 'DejaVu Sans');
            
            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();
            
            $filename = 'cheque-report-' . $reportType . '-' . now()->format('Y-m-d') . '.pdf';
            
            return response($dompdf->output(), 200)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');

        } catch (\Exception $e) {
            \Log::error('PDF generation error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate PDF',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    /**
     * Generate HTML content for report PDF
     */
    private function generateReportHTML(string $reportType, array $data, array $params): string
    {
        $title = ucfirst(str_replace('-', ' ', $reportType)) . ' Report';
        $date = now()->format('Y-m-d H:i:s');
        
        $html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>' . htmlspecialchars($title) . '</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        h1 { color: #333; border-bottom: 2px solid #333; padding-bottom: 10px; }
        h2 { color: #666; margin-top: 30px; }
        table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; font-weight: bold; }
        .summary { background-color: #f9f9f9; padding: 15px; margin: 20px 0; border-radius: 5px; }
        .summary-item { margin: 10px 0; }
        .label { font-weight: bold; }
        .footer { margin-top: 40px; padding-top: 20px; border-top: 1px solid #ddd; text-align: center; color: #666; }
    </style>
</head>
<body>
    <h1>' . htmlspecialchars($title) . '</h1>
    <p><strong>Generated:</strong> ' . htmlspecialchars($date) . '</p>';

        // Add report-specific content
        switch ($reportType) {
            case 'dashboard':
                $html .= $this->generateDashboardHTML($data);
                break;
            case 'bounced-recovery':
                $html .= $this->generateBouncedRecoveryHTML($data);
                break;
            case 'partial-payment':
                $html .= $this->generatePartialPaymentHTML($data);
                break;
            case 'status-distribution':
                $html .= $this->generateStatusDistributionHTML($data);
                break;
            case 'aging-analysis':
                $html .= $this->generateAgingAnalysisHTML($data);
                break;
            case 'tenant-behavior':
                $html .= $this->generateTenantBehaviorHTML($data);
                break;
            case 'replacement-status':
                $html .= $this->generateReplacementStatusHTML($data);
                break;
            case 'collection-efficiency':
                $html .= $this->generateCollectionEfficiencyHTML($data);
                break;
            case 'on-hold':
                $html .= $this->generateOnHoldHTML($data);
                break;
        }

        $html .= '
    <div class="footer">
        <p>Generated by Property Management System</p>
    </div>
</body>
</html>';

        return $html;
    }

    /**
     * Generate HTML for dashboard report
     */
    private function generateDashboardHTML(array $data): string
    {
        $html = '<h2>Summary</h2><div class="summary">';
        if (isset($data['summary'])) {
            foreach ($data['summary'] as $key => $value) {
                $html .= '<div class="summary-item"><span class="label">' . ucfirst(str_replace('_', ' ', $key)) . ':</span> ' . $value . '</div>';
            }
        }
        $html .= '</div>';
        return $html;
    }

    /**
     * Generate HTML for bounced recovery report
     */
    private function generateBouncedRecoveryHTML(array $data): string
    {
        $html = '<h2>Summary</h2><div class="summary">';
        if (isset($data['summary'])) {
            foreach ($data['summary'] as $key => $value) {
                $html .= '<div class="summary-item"><span class="label">' . ucfirst(str_replace('_', ' ', $key)) . ':</span> ' . $value . '</div>';
            }
        }
        $html .= '</div>';
        
        if (isset($data['cheques']) && count($data['cheques']) > 0) {
            $html .= '<h2>Bounced Cheques</h2><table><tr><th>Cheque #</th><th>Amount</th><th>Bounce Date</th><th>Days Since</th><th>Partial Paid</th><th>Remaining</th><th>Recovery %</th><th>Status</th></tr>';
            foreach ($data['cheques'] as $cheque) {
                $html .= '<tr>';
                $html .= '<td>' . htmlspecialchars($cheque['cheque_number'] ?? '') . '</td>';
                $html .= '<td>' . number_format($cheque['amount'] ?? 0, 2) . '</td>';
                $html .= '<td>' . htmlspecialchars($cheque['bounce_date'] ?? '') . '</td>';
                $html .= '<td>' . ($cheque['days_since_bounce'] ?? 0) . '</td>';
                $html .= '<td>' . number_format($cheque['partial_paid_amount'] ?? 0, 2) . '</td>';
                $html .= '<td>' . number_format($cheque['remaining_amount'] ?? 0, 2) . '</td>';
                $html .= '<td>' . ($cheque['recovery_percentage'] ?? 0) . '%</td>';
                $html .= '<td>' . htmlspecialchars($cheque['replacement_status'] ?? '') . '</td>';
                $html .= '</tr>';
            }
            $html .= '</table>';
        }
        return $html;
    }

    /**
     * Generate HTML for other reports (simplified versions)
     */
    private function generatePartialPaymentHTML(array $data): string
    {
        return $this->generateBouncedRecoveryHTML($data); // Similar structure
    }

    private function generateStatusDistributionHTML(array $data): string
    {
        return $this->generateDashboardHTML($data); // Similar structure
    }

    private function generateAgingAnalysisHTML(array $data): string
    {
        return $this->generateBouncedRecoveryHTML($data); // Similar structure
    }

    private function generateTenantBehaviorHTML(array $data): string
    {
        return $this->generateBouncedRecoveryHTML($data); // Similar structure
    }

    private function generateReplacementStatusHTML(array $data): string
    {
        return $this->generateBouncedRecoveryHTML($data); // Similar structure
    }

    private function generateCollectionEfficiencyHTML(array $data): string
    {
        return $this->generateDashboardHTML($data); // Similar structure
    }

    private function generateOnHoldHTML(array $data): string
    {
        return $this->generateBouncedRecoveryHTML($data); // Similar structure
    }

    /**
     * Get edit history report - all cheque update events
     */
    public function editHistoryReport(Request $request): JsonResponse
    {
        try {
            // Apply city/branch filter
            $accessibleCityIds = $this->getAccessibleCityIdsForUser();
            
            $query = \App\Models\ChequeEvent::with(['cheque' => function($q) {
                $q->with(['property', 'unit', 'tenant']);
            }])
            ->where('event_type', 'update')
            ->orderBy('timestamp', 'desc');
            
            // Filter by accessible cities through cheque->property relationship
            if ($accessibleCityIds !== null) {
                if (empty($accessibleCityIds)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereHas('cheque.property', function($q) use ($accessibleCityIds) {
                        $q->whereIn('city_id', $accessibleCityIds);
                    });
                }
            }

            // Apply filters
            if ($request->has('date_from') && $request->date_from) {
                $query->whereDate('timestamp', '>=', $request->date_from);
            }
            if ($request->has('date_to') && $request->date_to) {
                $query->whereDate('timestamp', '<=', $request->date_to);
            }
            if ($request->has('user_id') && $request->user_id) {
                $query->where('user_id', $request->user_id);
            }
            if ($request->has('cheque_number') && $request->cheque_number) {
                $query->whereHas('cheque', function($q) use ($request) {
                    $q->where('cheque_number', 'like', '%' . $request->cheque_number . '%');
                });
            }
            if ($request->has('property_id') && $request->property_id) {
                $query->whereHas('cheque', function($q) use ($request) {
                    $q->where('property_id', $request->property_id);
                });
            }

            // Get total count for summary
            $totalEdits = $query->count();
            
            // Get unique cheques edited
            $uniqueCheques = (clone $query)->distinct('cheque_id')->count('cheque_id');
            
            // Get unique users who made edits
            $uniqueUsers = (clone $query)->distinct('user_id')->count('user_id');

            // Pagination
            $perPage = $request->get('per_page', 20);
            $events = $query->paginate($perPage);

            // Transform data
            $transformedEvents = $events->getCollection()->map(function ($event) {
                $cheque = $event->cheque;
                return [
                    'id' => $event->id,
                    'cheque_id' => $event->cheque_id,
                    'cheque_number' => $cheque?->cheque_number ?? 'N/A',
                    'property_name' => $cheque?->property_name ?? $cheque?->property?->name ?? 'N/A',
                    'unit_number' => $cheque?->unit_number ?? $cheque?->unit?->unit_number ?? 'N/A',
                    'tenant_name' => $cheque?->tenant_name ?? $cheque?->tenant?->name ?? 'N/A',
                    'amount' => $cheque?->amount ?? 0,
                    'due_date' => $cheque?->due_date?->format('Y-m-d') ?? 'N/A',
                    'bank_name' => $cheque?->bank_name ?? 'N/A',
                    'status' => $cheque?->status ?? 'N/A',
                    'event_type' => $event->event_type,
                    'remarks' => $event->remarks,
                    'user_id' => $event->user_id,
                    'user_name' => $event->user_name,
                    'timestamp' => $event->timestamp,
                    'date' => $event->timestamp ? date('Y-m-d', strtotime($event->timestamp)) : null,
                    'time' => $event->timestamp ? date('H:i:s', strtotime($event->timestamp)) : null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'summary' => [
                        'total_edits' => $totalEdits,
                        'unique_cheques_edited' => $uniqueCheques,
                        'unique_users' => $uniqueUsers,
                    ],
                    'events' => $transformedEvents->values()->all(),
                ],
                'pagination' => [
                    'current_page' => $events->currentPage(),
                    'last_page' => $events->lastPage(),
                    'per_page' => $events->perPage(),
                    'total' => $events->total()
                ]
            ]);

        } catch (\Exception $e) {
            \Log::error('Edit history report error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch edit history',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Generate HTML for edit history report
     */
    private function generateEditHistoryHTML(array $data): string
    {
        $html = '<h2>Summary</h2><div class="summary">';
        if (isset($data['summary'])) {
            foreach ($data['summary'] as $key => $value) {
                $html .= '<div class="summary-item"><span class="label">' . ucfirst(str_replace('_', ' ', $key)) . ':</span> ' . $value . '</div>';
            }
        }
        $html .= '</div>';
        
        if (isset($data['events']) && count($data['events']) > 0) {
            $html .= '<h2>Edit History</h2><table><tr><th>Date/Time</th><th>Cheque #</th><th>Property</th><th>Unit</th><th>Amount</th><th>Changed By</th><th>Remarks</th></tr>';
            foreach ($data['events'] as $event) {
                $html .= '<tr>';
                $html .= '<td>' . htmlspecialchars($event['timestamp'] ?? '') . '</td>';
                $html .= '<td>' . htmlspecialchars($event['cheque_number'] ?? '') . '</td>';
                $html .= '<td>' . htmlspecialchars($event['property_name'] ?? '') . '</td>';
                $html .= '<td>' . htmlspecialchars($event['unit_number'] ?? '') . '</td>';
                $html .= '<td>' . number_format($event['amount'] ?? 0, 2) . '</td>';
                $html .= '<td>' . htmlspecialchars($event['user_name'] ?? '') . '</td>';
                $html .= '<td>' . htmlspecialchars($event['remarks'] ?? '') . '</td>';
                $html .= '</tr>';
            }
            $html .= '</table>';
        }
        return $html;
    }

    /**
     * Helper to create Journal Entry for manually created receipts
     */
    private function createJournalEntryForReceipt(FinancialVoucher $voucher, int $contractId)
    {
        $contract = Contract::find($contractId);
        if (!$contract) {
             throw new \Exception("Contract not found for JE creation");
        }

        $branchId = $this->accountingService->getBranchIdFromContract($contract);
        $feeItem = $voucher->fee_item;
        
        // Remove suffix for account mapping lookup if present (e.g. " - Replacement")
        $baseFeeItem = preg_replace('/ - (Replacement|Part .*)$/', '', $feeItem);
        
        // 1. Get Credit Account (Income)
        // Logic adapted from AccountingService::createReceiptVoucher
        $account = $this->accountingService->getAccountForFeeItemDynamic($baseFeeItem, $branchId);
        
        $feeItemModel = \App\Models\FeeItem::where('name', $baseFeeItem)->first();
        $belongsTo = $feeItemModel ? $feeItemModel->belongs_to : 'LANDLORD';
        
        if ($belongsTo === 'MANAGEMENT') {
            $creditAccount = $account;
            $creditDescription = "Management income from {$baseFeeItem}";
        } else {
             if ($contract->owner_payable_account_id) {
                $creditAccount = \App\Models\ChartOfAccount::find($contract->owner_payable_account_id);
                if (!$creditAccount) {
                    $creditAccount = $account; // Fallback
                }
                $creditDescription = "Owner rental income - {$baseFeeItem}";
            } else {
                $creditAccount = $account;
                $creditDescription = "Income from {$baseFeeItem}";
            }
        }
        
        // 2. Get Debit Account (Payment Method)
        $paymentAccount = $this->accountingService->getAccountForPaymentMethod($voucher->payment_method, $branchId);
        
        // 3. Create Journal Entry
        $journalEntry = $this->accountingService->createJournalEntry(
            'RECEIPT_VOUCHER',
            $voucher->id,
            "Receipt voucher for {$feeItem} - {$contract->contract_reference}",
            $voucher->voucher_date,
            $branchId
        );
        
        // 4. Add Lines
        $this->accountingService->addJournalEntryLine($journalEntry, $paymentAccount, $voucher->amount, 0, "Receipt from {$contract->tenant_name}");
        $this->accountingService->addJournalEntryLine($journalEntry, $creditAccount, 0, $voucher->amount, $creditDescription);
        
        // 5. Post
        $journalEntry->post();
        
        // 6. Link to Voucher
        $voucher->update(['journal_entry_id' => $journalEntry->id]);
        
        return $journalEntry;
    }
}