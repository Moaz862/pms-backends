<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\Cheque;
use App\Models\ContractUnit;
use App\Models\Unit;
use App\Models\Payment;
use App\Models\Property;
use App\Services\AccountingService;
use App\Services\OwnerAccountService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;
use Dompdf\Dompdf;
use Dompdf\Options;

class ContractController extends Controller
{
    protected $accountingService;
    protected $ownerAccountService;

    public function __construct(AccountingService $accountingService, OwnerAccountService $ownerAccountService)
    {
        $this->accountingService = $accountingService;
        $this->ownerAccountService = $ownerAccountService;
    }
    /**
     * Display a listing of contracts
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            
            $query = Contract::query();

            // Apply city-based access control (only if user is authenticated)
            if ($user && $user instanceof \App\Models\User) {
                try {
                    // Load userRole relationship if not already loaded
                    if (!$user->relationLoaded('userRole')) {
                        $user->load('userRole');
                    }
                    
                    if (!$user->isSuperAdmin()) {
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
                        
                        // Filter contracts by property's city_id
                        $query->whereHas('property', function($q) use ($accessibleCityIds) {
                            $q->whereIn('city_id', $accessibleCityIds);
                        });
                    }
                } catch (\Exception $e) {
                    \Log::warning('Error applying city filter to contracts: ' . $e->getMessage(), [
                        'user_id' => $user->id ?? 'unknown',
                        'exception' => $e
                    ]);
                    // If there's an error with filtering, return empty result for security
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
            } else {
                // No authenticated user - return empty result for security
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

            // Apply filters
            if ($request->has('status') && $request->status !== 'all') {
                $query->where('status', $request->status);
            }

            if ($request->has('property_type') && $request->property_type !== 'all') {
                $query->where('property_type', $request->property_type);
            }

            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('contract_id', 'like', "%{$search}%")
                      ->orWhere('tenant_name', 'like', "%{$search}%")
                      ->orWhere('property_name', 'like', "%{$search}%")
                      ->orWhere('reference', 'like', "%{$search}%")
                      ->orWhere('unit_number', 'like', "%{$search}%")
                      ->orWhereHas('property', function($pq) use ($search) {
                          $pq->where('city', 'like', "%{$search}%")
                             ->orWhere('country', 'like', "%{$search}%");
                      });
                });
            }

            // Individual field filters for more precise searching
            if ($request->has('reference') && $request->reference) {
                $query->where(function($q) use ($request) {
                    $q->where('reference', 'like', "%{$request->reference}%")
                      ->orWhere('contract_id', 'like', "%{$request->reference}%")
                      ->orWhere('tenant_name', 'like', "%{$request->reference}%");
                });
            }

            if ($request->has('property') && $request->property) {
                $query->where('property_name', 'like', "%{$request->property}%");
            }

            if ($request->has('unit') && $request->unit) {
                $query->where('unit_number', 'like', "%{$request->unit}%");
            }

            if ($request->has('tenant') && $request->tenant) {
                $query->where('tenant_name', 'like', "%{$request->tenant}%");
            }

            if ($request->has('owner') && $request->owner) {
                $query->where('property_owner', 'like', "%{$request->owner}%");
            }

            if ($request->has('branch') && $request->branch) {
                $query->whereHas('property', function($q) use ($request) {
                    $q->whereHas('cityRelation', function($cq) use ($request) {
                        $cq->whereHas('branch', function($bq) use ($request) {
                            $bq->where('name', 'like', "%{$request->branch}%");
                        });
                    });
                });
            }

            if ($request->has('city') && $request->city) {
                $query->whereHas('property', function($q) use ($request) {
                    $q->where('city', 'like', "%{$request->city}%");
                });
            }

            if ($request->has('country') && $request->country) {
                $query->whereHas('property', function($q) use ($request) {
                    $q->where('country', 'like', "%{$request->country}%");
                });
            }

            // Payment type filter
            if ($request->has('payment_type') && $request->payment_type && $request->payment_type !== 'ALL') {
                $query->where('payment_frequency', $request->payment_type);
            }

            // Date range filter for contract start date
            if ($request->has('start_date_from')) {
                $query->where('start_date', '>=', $request->start_date_from);
            }
            if ($request->has('start_date_to')) {
                $query->where('start_date', '<=', $request->start_date_to);
            }
            
            // Date range filter for contract end date
            if ($request->has('end_date_from')) {
                $query->where('end_date', '>=', $request->end_date_from);
            }
            if ($request->has('end_date_to')) {
                $query->where('end_date', '<=', $request->end_date_to);
            }
            
            // Legacy: Date range filter for created_at (keep for backward compatibility)
            if ($request->has('start_date') && $request->has('end_date') && !$request->has('start_date_from')) {
                $query->whereBetween('created_at', [$request->start_date, $request->end_date]);
            }

            // Pagination with eager loading to prevent N+1 queries
            $perPage = $request->get('per_page', 15);
            
            // Support fetching all contracts (for dropdowns, etc.)
            if ($request->has('all') && $request->get('all') == 'true') {
                $perPage = 10000; // Set a very high limit
            }
            
            // Ensure per_page doesn't exceed reasonable limits
            if ($perPage > 10000) {
                $perPage = 10000;
            }
            
            $contracts = $query
                ->with(['property', 'tenant', 'unit'])
                ->select([
                    'id', 'contract_id', 'reference', 'property_id', 'property_name', 
                    'property_type', 'unit_number', 'unit_id', 'tenant_id', 'tenant_name', 
                    'rent_amount', 'security_deposit', 'status', 'contract_type', 'unit_mode',
                    'start_date', 'end_date', 'property_owner', 'terminated_at', 'cheque_details', 
                    'created_at', 'updated_at'
                ])
                ->orderBy('created_at', 'desc')
                ->paginate($perPage);

            // Format the response to include city, country, branch_name, and unit status from relationships
            $formattedContracts = $contracts->getCollection()->map(function ($contract) {
                $data = $contract->toArray();
                $data['city'] = $contract->property ? $contract->property->city : null;
                $data['country'] = $contract->property ? $contract->property->country : null;
                
                // Get unit status - handle both single and multi-unit contracts
                // For active contracts, the unit should show as "occupied" regardless of DB value
                $unitStatus = null;
                $isContractActive = $this->isContractCurrentlyActive($contract);
                
                if ($isContractActive) {
                    // Active contracts always show unit as occupied
                    $unitStatus = 'occupied';
                } else {
                    // For non-active contracts, show actual unit status from database
                    if ($contract->unit_mode === 'multi') {
                        // For multi-unit contracts, get primary unit status or first unit status
                        $contractUnits = \App\Models\ContractUnit::where('contract_id', $contract->id)
                            ->with('unit')
                            ->orderBy('is_primary', 'desc')
                            ->first();
                        if ($contractUnits && $contractUnits->unit) {
                            $unitStatus = $contractUnits->unit->status;
                        }
                    } else {
                        // For single-unit contracts, use the direct unit relationship
                        $unitStatus = $contract->unit ? $contract->unit->status : null;
                    }
                }
                $data['unit_status'] = $unitStatus;
                
                // Determine payment type(s) from cheque_details
                $paymentType = 'CHEQUE'; // Default
                $chequeDetails = $contract->cheque_details ?? [];
                if (is_string($chequeDetails)) {
                    $chequeDetails = json_decode($chequeDetails, true) ?? [];
                }
                
                if (!empty($chequeDetails) && is_array($chequeDetails)) {
                    $paymentTypes = [];
                    foreach ($chequeDetails as $detail) {
                        $type = strtoupper($detail['payment_type'] ?? 'CHEQUE');
                        // Normalize payment type names
                        if ($type === 'BANK_TRANSFER' || $type === 'BANK TRANSFER') {
                            $type = 'BANK_TRANSFER';
                        }
                        $paymentTypes[] = $type;
                    }
                    
                    // Get unique payment types
                    $uniquePaymentTypes = array_unique($paymentTypes);
                    
                    if (count($uniquePaymentTypes) > 1) {
                        $paymentType = 'MIXED';
                    } elseif (count($uniquePaymentTypes) === 1) {
                        $paymentType = reset($uniquePaymentTypes);
                    }
                }
                $data['payment_type'] = $paymentType;
                
                // Get final settlement reference if exists
                $finalSettlement = \App\Models\FinalSettlement::where('contract_id', $contract->id)
                    ->orderBy('created_at', 'desc')
                    ->first();
                $data['settlement_number'] = $finalSettlement ? $finalSettlement->settlement_number : null;
                
                // Get branch_name through property -> city (by city_id) -> branch
                $branchName = null;
                if ($contract->property && $contract->property->city_id) {
                    $cityModel = \App\Models\City::with('branch')->find($contract->property->city_id);
                    if ($cityModel && $cityModel->branch) {
                        $branchName = $cityModel->branch->name;
                    }
                }
                $data['branch_name'] = $branchName;
                unset($data['property']); // Remove the property object, keep only city, country and branch_name
                unset($data['unit']); // Remove the unit object, keep only unit_status
                return $data;
            });

            $contracts->setCollection($formattedContracts);

            return response()->json([
                'success' => true,
                'data' => $contracts->items(),
                'pagination' => [
                    'current_page' => $contracts->currentPage(),
                    'last_page' => $contracts->lastPage(),
                    'per_page' => $contracts->perPage(),
                    'total' => $contracts->total()
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch contracts',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created contract
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'property_type' => 'required|string',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'rent_amount' => 'required|numeric|min:0',
            'payment_frequency' => 'required|string|in:MONTHLY,QUARTERLY,SEMI_ANNUAL,ANNUAL',
            'number_of_installments' => 'required|integer|min:1',
            'status' => 'sometimes|string|in:draft,active,expired,pending,terminated',
            'contract_type' => 'sometimes|string|in:new,renew',
            'renewal_type' => 'sometimes|string|in:NEW,RENEWAL',
            'original_contract_id' => 'sometimes|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            // Validate unit availability before creating contract
            // Skip unit check for renewals - same unit is being renewed (expected to be occupied/rented)
            $isRenewal = $request->has('contract_type') && $request->contract_type === 'renew'
                || $request->has('renewal_type') && $request->renewal_type === 'RENEWAL'
                || $request->has('original_contract_id') && $request->original_contract_id;
            
            if ($request->has('unit_id') && $request->unit_id && !$isRenewal) {
                $unit = \App\Models\Unit::find($request->unit_id);
                if (!$unit) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unit not found',
                        'error' => 'UNIT_NOT_FOUND'
                    ], 404);
                }
                
                if (!$unit->isAvailableForContract()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unit is not available for contract creation. Only vacant or reserved units can be used.',
                        'error' => 'UNIT_NOT_AVAILABLE',
                        'unit_status' => $unit->status
                    ], 422);
                }
            }

            DB::beginTransaction();

            $contractData = $request->all();
            
            // Debug: Log the dates being received
            \Log::info('📅 Contract Dates Received:', [
                'start_date' => $contractData['start_date'] ?? 'NOT_SET',
                'end_date' => $contractData['end_date'] ?? 'NOT_SET',
                'start_date_type' => gettype($contractData['start_date'] ?? null),
                'end_date_type' => gettype($contractData['end_date'] ?? null)
            ]);
            
            // Generate unique contract_id
            $contractData['contract_id'] = $this->generateContractId();
            \Log::info('Generated contract_id: ' . $contractData['contract_id']);
            
            // Set reference if not provided or empty
            if (empty($contractData['reference'])) {
                $contractData['reference'] = $contractData['contract_id'];
            }
            \Log::info('Contract reference: ' . $contractData['reference']);
            
            // Set default status as draft if not provided
            if (!isset($contractData['status'])) {
                $contractData['status'] = 'draft';
            }

            // Convert boolean strings to actual booleans
            $booleanFields = [
                'include_utilities', 'include_internet', 
                'include_cleaning', 'include_parking'
            ];

            foreach ($booleanFields as $field) {
                if (isset($contractData[$field])) {
                    $contractData[$field] = filter_var($contractData[$field], FILTER_VALIDATE_BOOLEAN);
                }
            }

            // Handle JSON fields
            if (isset($contractData['installment_schedule'])) {
                $contractData['installment_schedule'] = is_string($contractData['installment_schedule']) 
                    ? json_decode($contractData['installment_schedule'], true)
                    : $contractData['installment_schedule'];
            }

            if (isset($contractData['manual_installments'])) {
                $contractData['manual_installments'] = is_string($contractData['manual_installments']) 
                    ? json_decode($contractData['manual_installments'], true)
                    : $contractData['manual_installments'];
            }

            if (isset($contractData['cheque_details'])) {
                $contractData['cheque_details'] = is_string($contractData['cheque_details']) 
                    ? json_decode($contractData['cheque_details'], true)
                    : $contractData['cheque_details'];
            }

            // 🆕 OWNER ACCOUNT INTEGRATION: Ensure owner accounts exist before creating contract
            try {
                $property = Property::find($contractData['property_id']);
                if ($property && $property->owner_id) {
                    \Log::info('🏢 Ensuring owner accounts for contract creation', [
                        'property_id' => $property->id,
                        'property_name' => $property->name,
                        'owner_id' => $property->owner_id
                    ]);
                    
                    // Get or create owner revenue account
                    $ownerRevenueAccount = $this->ownerAccountService->getOrCreateOwnerRevenueAccount($property);
                    
                    // Get or create owner payable account
                    $ownerPayableAccount = $this->ownerAccountService->getOrCreateOwnerPayableAccount($property);
                    
                    if ($ownerRevenueAccount) {
                        $contractData['owner_revenue_account_id'] = $ownerRevenueAccount->id;
                        $contractData['owner_payable_account_id'] = $ownerPayableAccount ? $ownerPayableAccount->id : null;
                        
                        \Log::info('✅ Owner accounts linked to contract', [
                            'revenue_account_id' => $ownerRevenueAccount->id,
                            'revenue_account_code' => $ownerRevenueAccount->account_code,
                            'payable_account_id' => $ownerPayableAccount ? $ownerPayableAccount->id : null,
                            'payable_account_code' => $ownerPayableAccount ? $ownerPayableAccount->account_code : null
                        ]);
                    } else {
                        \Log::warning('⚠️ Owner revenue account could not be created - contract will proceed without accounting integration');
                    }
                } else {
                    \Log::warning('⚠️ Property or owner not found - contract will proceed without owner accounts', [
                        'property_id' => $contractData['property_id'] ?? 'NOT_SET',
                        'has_property' => isset($property),
                        'has_owner' => $property ? isset($property->owner_id) : false
                    ]);
                }
            } catch (\Exception $ownerAccountError) {
                \Log::error('❌ Owner account setup error: ' . $ownerAccountError->getMessage());
                \Log::error('Stack trace: ' . $ownerAccountError->getTraceAsString());
                // Don't fail contract creation if owner account setup fails
                \Log::warning('Contract creation will continue without owner account integration');
            }

            try {
            $contract = Contract::create($contractData);
                \Log::info('Contract created successfully with ID: ' . $contract->id);
                \Log::info('📅 Contract Dates Stored:', [
                    'start_date' => $contract->start_date?->format('Y-m-d'),
                    'end_date' => $contract->end_date?->format('Y-m-d'),
                    'start_date_raw' => $contract->getRawOriginal('start_date'),
                    'end_date_raw' => $contract->getRawOriginal('end_date')
                ]);
            } catch (\Exception $e) {
                \Log::error('Contract creation failed: ' . $e->getMessage());
                \Log::error('Contract data: ' . json_encode($contractData));
                \Log::error('Stack trace: ' . $e->getTraceAsString());
                throw $e;
            }

            // Create cheques from installment schedule
            if (isset($contractData['installment_schedule']) && is_array($contractData['installment_schedule'])) {
                try {
                    $this->createChequesFromSchedule($contract, $contractData);
                } catch (\Exception $chequeError) {
                    \Log::error('Cheque creation error: ' . $chequeError->getMessage());
                    \Log::error('Stack trace: ' . $chequeError->getTraceAsString());
                    throw $chequeError;
                }
            }

            // 🆕 ACCOUNTING INTEGRATION: Create receipt vouchers for immediate payments
            $receiptVouchers = [];
            \Log::info('🔍 Contract creation - paid_items data:', ['paid_items' => $contractData['paid_items'] ?? 'NOT_SET']);
            
            // Parse paid_items if it's a JSON string
            $paidItems = $contractData['paid_items'] ?? [];
            if (is_string($paidItems)) {
                $paidItems = json_decode($paidItems, true) ?? [];
            }
            
            if (is_array($paidItems) && !empty($paidItems)) {
                \Log::info('🔍 Processing paid_items:', ['count' => count($paidItems), 'items' => $paidItems]);
                try {
                    // Check if Chart of Accounts exists before attempting accounting integration
                    $chartOfAccountsExists = \App\Models\ChartOfAccount::count() > 0;
                    
                    if (!$chartOfAccountsExists) {
                        \Log::warning('🔍 Chart of Accounts not found - creating receipt vouchers without accounting integration');
                        // Create receipt vouchers without accounting integration
                        foreach ($paidItems as $paidItem) {
                            \Log::info('🔍 Creating receipt voucher (no accounting) for:', $paidItem);
                            if (in_array($paidItem['payment_type'], ['CASH', 'BANK_TRANSFER'])) {
                                try {
                                    // For Cash payments: PENDING status and approval
                                    // For other payments: POSTED status
                                    $isCashPayment = strtoupper($paidItem['payment_type']) === 'CASH';
                                    $voucherStatus = $isCashPayment ? 'PENDING' : 'POSTED';
                                    $approvalStatus = $isCashPayment ? 'PENDING' : 'DRAFT';
                                    
                                    $voucher = \App\Models\FinancialVoucher::create([
                                        'voucher_number' => $this->generateVoucherNumber(),
                                        'voucher_type' => 'RECEIPT',
                                        'voucher_date' => now()->toDateString(),
                                        'contract_id' => $contract->id,
                                        'tenant_id' => $contract->tenant_id,
                                        'amount' => $paidItem['amount'],
                                        'payment_method' => $paidItem['payment_type'],
                                        'payment_reference' => $paidItem['payment_reference'] ?? null,
                                        'fee_item' => $paidItem['fee_item'],
                                        'receipt_from' => $contract->tenant_name ?? 'Unknown',
                                        'property_name' => $contract->property_name ?? 'Unknown',
                                        'unit_number' => $contract->unit_number ?? 'Unknown',
                                        'bank_account' => $this->getBankAccountDetailsForPaidItem($paidItem, $contract)['account_number'] . ' - ' . $this->getBankAccountDetailsForPaidItem($paidItem, $contract)['bank_name'],
                                        'status' => $voucherStatus,
                                        'approval_status' => $approvalStatus,
                                        'created_by' => auth()->id() ?? 1
                                    ]);
                                    $receiptVouchers[] = $voucher;
                                    \Log::info('🔍 Receipt voucher created (no accounting):', ['voucher_number' => $voucher->voucher_number ?? 'N/A']);
                                } catch (\Exception $voucherError) {
                                    \Log::error('Receipt voucher creation error (no accounting): ' . $voucherError->getMessage());
                                }
                            }
                        }
                    } else {
                        foreach ($paidItems as $paidItem) {
                            \Log::info('🔍 Processing paid item:', $paidItem);
                            if (in_array($paidItem['payment_type'], ['CASH', 'BANK_TRANSFER'])) {
                                \Log::info('🔍 Creating receipt voucher for:', $paidItem);
                                // 🛡️ STABILITY: Get actual bank account details for the receipt voucher
                                $bankAccountDetails = $this->getBankAccountDetailsForPaidItem($paidItem, $contract);
                                
                                $voucher = $this->accountingService->createReceiptVoucher(
                                    $contract,
                                    $paidItem['fee_item'],
                                    $paidItem['amount'],
                                    $paidItem['payment_type'],
                                    $paidItem['payment_reference'] ?? null,
                                    $bankAccountDetails // Pass actual bank account details
                                );
                                $receiptVouchers[] = $voucher;
                                \Log::info('🔍 Receipt voucher created:', ['voucher_number' => $voucher->voucher_number ?? 'N/A']);
                            } else {
                                \Log::info('🔍 Skipping item (not Cash/Bank Transfer):', $paidItem);
                            }
                        }
                    }
                } catch (\Exception $accountingError) {
                    \Log::error('Accounting integration error: ' . $accountingError->getMessage());
                    \Log::error('Stack trace: ' . $accountingError->getTraceAsString());
                    // Don't fail contract creation if accounting fails
                    \Log::warning('Contract creation will continue without accounting integration');
                }
            } else {
                \Log::info('🔍 No paid_items found or not an array');
            }

            // Create audit log entry for contract creation
            try {
                DB::table('contract_audit_logs')->insert([
                    'contract_id' => $contract->id,
                    'log_date' => now()->toDateString(),
                    'log_time' => now()->toTimeString(),
                    'user_role' => 'Admin',
                    'user_name' => auth()->user()->name ?? 'System',
                    'action' => 'CONTRACT_CREATED',
                    'details' => "Contract created with reference: {$contract->reference}",
                    'references' => json_encode([$contract->reference]),
                    'accounting_impact' => "New contract added to system with rent amount: {$contract->rent_amount} AED",
                    'category' => 'CONTRACT',
                    'is_system_generated' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (\Exception $auditError) {
                \Log::error('Audit log creation error: ' . $auditError->getMessage());
                // Don't fail the contract creation if audit log fails
            }

            DB::commit();

            // Get the receipt that was just created
            $receipt = $contract->receipts()->latest()->first();
            $receiptNumber = $receipt ? $receipt->receipt_number : '00001';

            return response()->json([
                'success' => true,
                'message' => 'Contract created successfully',
                'data' => $contract,
                'receipt' => [
                    'number' => $receiptNumber,
                    'total_amount' => $receipt ? $receipt->total_amount : 0,
                    'id' => $receipt ? $receipt->id : null
                ],
                'receipt_vouchers' => $receiptVouchers,
                'accounting_impact' => [
                    'receipt_vouchers_generated' => count($receiptVouchers),
                    'voucher_numbers' => array_map(function($v) { return $v->voucher_number; }, $receiptVouchers)
                ]
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Contract creation error: ' . $e->getMessage());
            \Log::error('Stack trace: ' . $e->getTraceAsString());
            \Log::error('Request data: ' . json_encode($request->all()));
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to create contract',
                'error' => $e->getMessage(),
                'trace' => config('app.debug') ? $e->getTraceAsString() : null
            ], 500);
        }
    }

    /**
     * Display the specified contract
     */
    public function show(string $id): JsonResponse
    {
        try {
            $contract = Contract::findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $contract
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Contract not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified contract
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'property_type' => 'sometimes|string',
            'start_date' => 'sometimes|date',
            'end_date' => 'sometimes|date|after:start_date',
            'rent_amount' => 'sometimes|numeric|min:0',
            'payment_frequency' => 'sometimes|string|in:MONTHLY,QUARTERLY,SEMI_ANNUAL,ANNUAL',
            'number_of_installments' => 'sometimes|integer|min:1',
            'status' => 'sometimes|string|in:draft,active,expired,pending,terminated'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $contract = Contract::findOrFail($id);

            DB::beginTransaction();

            $contractData = $request->all();

            // Convert boolean strings to actual booleans
            $booleanFields = [
                'include_utilities', 'include_internet', 
                'include_cleaning', 'include_parking'
            ];

            foreach ($booleanFields as $field) {
                if (isset($contractData[$field])) {
                    $contractData[$field] = filter_var($contractData[$field], FILTER_VALIDATE_BOOLEAN);
                }
            }

            // Handle JSON fields
            if (isset($contractData['installment_schedule'])) {
                $contractData['installment_schedule'] = is_string($contractData['installment_schedule']) 
                    ? json_decode($contractData['installment_schedule'], true)
                    : $contractData['installment_schedule'];
            }

            if (isset($contractData['manual_installments'])) {
                $contractData['manual_installments'] = is_string($contractData['manual_installments']) 
                    ? json_decode($contractData['manual_installments'], true)
                    : $contractData['manual_installments'];
            }

            if (isset($contractData['cheque_details'])) {
                $contractData['cheque_details'] = is_string($contractData['cheque_details']) 
                    ? json_decode($contractData['cheque_details'], true)
                    : $contractData['cheque_details'];
            }

            $contract->update($contractData);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Contract updated successfully',
                'data' => $contract->fresh()
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update contract',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified contract
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $contract = Contract::findOrFail($id);
            $contract->delete();

            return response()->json([
                'success' => true,
                'message' => 'Contract deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete contract',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get contract statistics (cached for performance)
     */
    public function statistics(): JsonResponse
    {
        try {
            // Cache statistics for 5 minutes to improve performance
            $stats = cache()->remember('contract_statistics', 300, function() {
                return [
                    'total_contracts' => Contract::count(),
                    'active_contracts' => Contract::byStatus('active')->count(),
                    'draft_contracts' => Contract::byStatus('draft')->count(),
                    'expired_contracts' => Contract::expired()->count(),
                    'expiring_soon' => Contract::expiringSoon(30)->count(),
                    'total_revenue' => Contract::byStatus('active')->sum('rent_amount'),
                    'monthly_revenue' => Contract::byStatus('active')
                        ->whereMonth('created_at', now()->month)
                        ->sum('rent_amount'),
                ];
            });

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
     * Change contract status
     */
    public function changeStatus(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|string|in:draft,active,expired,pending,terminated'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $contract = Contract::findOrFail($id);
            $contract->update(['status' => $request->status]);

            return response()->json([
                'success' => true,
                'message' => 'Contract status updated successfully',
                'data' => $contract->fresh()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update contract status',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create cheques from contract installment schedule
     */
    private function createChequesFromSchedule(Contract $contract, array $contractData)
    {
        $installmentSchedule = $contractData['installment_schedule'] ?? [];
        $manualInstallments = $contractData['manual_installments'] ?? [];
        $chequeDetails = $contractData['cheque_details'] ?? [];
        $vatPercent = $contractData['vat_percent'] ?? 0;
        $primaryContractUnitId = $this->getPrimaryContractUnitId($contract);

        // 🛡️ DUPLICATION PREVENTION - Check for existing cheques
        $existingCheques = \App\Models\Cheque::where('contract_id', $contract->id)->count();
        if ($existingCheques > 0) {
            \Log::warning("🚨 DUPLICATION PREVENTION: Contract {$contract->contract_id} already has {$existingCheques} cheques. Skipping creation.");
            return;
        }

        // 🛡️ DUPLICATION PREVENTION - Validate allRows data integrity
        $allRows = $contractData['all_rows'] ?? [];
        if (is_string($allRows)) {
            $allRows = json_decode($allRows, true) ?? [];
        }
        
        if (!empty($allRows)) {
            $this->validateAllRowsIntegrity($allRows, $contract->contract_id);
        }

        // Generate sequential receipt number for all fee items
        // Get the next receipt number from counter
        $contractReceiptNumber = $this->getNextReceiptNumber();

        // Collect all fee items for unified receipt
        $allFeeItems = [];
        $totalAmount = 0;
        $chequeIndex = 0;

        // Process installment schedule
        foreach ($installmentSchedule as $index => $installment) {
            $chequeDetail = $chequeDetails[$chequeIndex] ?? [];
            $feeItem = $this->getOrdinalNumber($index + 1) . ' Installment';
            $amount = $installment['amount'] ?? 0;
            
            // Add to unified receipt
            $allFeeItems[] = [
                'type' => 'Installments',
                'item' => $feeItem,
                'amount' => $amount,
                    'due_date' => $this->formatDate($installment['dueDate'] ?? date('Y-m-d')),
                'payment_type' => !empty($chequeDetail['payment_type']) ? $chequeDetail['payment_type'] : 'Cheque',
                'cheque_number' => $chequeDetail['cheque_number'] ?? '',
                'bank_name' => $chequeDetail['bank_name'] ?? '',
                'is_paid' => $chequeDetail['paid'] ?? false
            ];
            $totalAmount += $amount;
            $chequeIndex++;
        }

        // Process VAT installments (if applicable)
        if ($vatPercent > 0 && in_array($contractData['property_type'] ?? '', ['Commercial', 'Industrial'])) {
            foreach ($installmentSchedule as $index => $installment) {
                $chequeDetail = $chequeDetails[$chequeIndex] ?? [];
                $feeItem = $this->getOrdinalNumber($index + 1) . ' VAT';
                $vatAmount = floor(($installment['amount'] ?? 0) * ($vatPercent / 100));
                
                // Add to unified receipt
                $allFeeItems[] = [
                    'type' => 'VAT',
                    'item' => $feeItem,
                    'amount' => $vatAmount,
                    'due_date' => $this->formatDate($installment['dueDate'] ?? date('Y-m-d')),
                    'payment_type' => !empty($chequeDetail['payment_type']) ? $chequeDetail['payment_type'] : 'Cheque',
                    'cheque_number' => $chequeDetail['cheque_number'] ?? '',
                    'bank_name' => $chequeDetail['bank_name'] ?? '',
                    'is_paid' => $chequeDetail['paid'] ?? false
                ];
                $totalAmount += $vatAmount;
                $chequeIndex++;
            }
        }

        // Process manual installments
        foreach ($manualInstallments as $manualInstallment) {
            $chequeDetail = $chequeDetails[$chequeIndex] ?? [];
            $amount = $manualInstallment['amount'] ?? 0;
            
            // Add to unified receipt
            $allFeeItems[] = [
                'type' => 'Manual Fees',
                'item' => $manualInstallment['feeItem'] ?? '',
                'amount' => $amount,
                    'due_date' => $this->formatDate($manualInstallment['dueDate'] ?? date('Y-m-d')),
                'payment_type' => !empty($chequeDetail['payment_type']) ? $chequeDetail['payment_type'] : 'Cheque',
                'cheque_number' => $chequeDetail['cheque_number'] ?? '',
                'bank_name' => $chequeDetail['bank_name'] ?? '',
                'is_paid' => $chequeDetail['paid'] ?? false
            ];
            $totalAmount += $amount;
            $chequeIndex++;
        }

        // Individual fees (Administration Fees, Security Deposit, etc.) are handled separately
        // through paid_items for Cash/Bank Transfer payments and through cheque_details for Cheque payments
        // They should NOT be added to the unified receipt to avoid duplication

        // 🛡️ DUPLICATION PREVENTION - Check for existing unified receipt
        $existingReceipt = $contract->receipts()
            ->where('voucher_type', 'Contract Fees')
            ->where('receipt_number', $contractReceiptNumber)
            ->first();
        
        if ($existingReceipt) {
            \Log::warning("🚨 DUPLICATION PREVENTION: Contract {$contract->contract_id} already has a unified receipt with number {$contractReceiptNumber}. Skipping receipt creation.");
        } else {
            // Create unified receipt record only if there are fee items and total amount > 0
            if ($totalAmount > 0 && !empty($allFeeItems)) {
            $contract->receipts()->create([
                'voucher_type' => 'Contract Fees',
                'total_amount' => $totalAmount,
                'pdf_url' => null, // Will be generated by frontend
                'pdf_filename' => null,
                'voucher_data' => json_encode($allFeeItems),
                'receipt_number' => $contractReceiptNumber, // Contract-specific receipt number
            ]);
                \Log::info("✅ Created unified receipt for contract {$contract->contract_id} with receipt number {$contractReceiptNumber}, total amount: {$totalAmount}");
            } else {
                \Log::warning("⚠️ Skipping receipt creation for contract {$contract->contract_id}: totalAmount={$totalAmount}, feeItemsCount=" . count($allFeeItems));
            }
        }

        // Create Tenancy Contract document record placeholder
        // PDF will be generated by frontend (same pattern as Contract Fees)
        // Use the same sequential receipt number as Contract Fees for consistency
        $existingContractDoc = $contract->receipts()
            ->where('voucher_type', 'Tenancy Contract')
            ->first();

        if (!$existingContractDoc) {
            $contract->receipts()->create([
                'voucher_type' => 'Tenancy Contract',
                'total_amount' => $contract->rent_amount,
                'pdf_url' => null, // Will be generated by frontend
                'pdf_filename' => null,
                'voucher_data' => null,
                'receipt_number' => $contractReceiptNumber, // Use sequential receipt number instead of CNT- format
            ]);
            \Log::info("✅ Created Tenancy Contract placeholder record for contract {$contract->contract_id} with receipt number {$contractReceiptNumber}");
        }

        // Create individual cheque records for each installment
        $this->createIndividualCheques($contract, $contractData, $contractReceiptNumber);
    }

    /**
     * Create individual cheque records for each installment
     * Only creates cheques if payment type is 'Cheque'
     */
    private function createIndividualCheques(Contract $contract, array $contractData, string $receiptNumber)
    {
        $installmentSchedule = $contractData['installment_schedule'] ?? [];
        $manualInstallments = $contractData['manual_installments'] ?? [];
        $chequeDetails = $contractData['cheque_details'] ?? [];
        $vatPercent = $contractData['vat_percent'] ?? 0;
        $primaryContractUnitId = $this->getPrimaryContractUnitId($contract); // Define the variable!

        $chequesCreated = 0;

        // 🚀 UNIFIED PROCESSING - Single loop for all items
        // Use frontend's allRows data for consistent processing
        $allRows = $contractData['all_rows'] ?? [];
        if (is_string($allRows)) {
            $allRows = json_decode($allRows, true) ?? [];
        }

        \Log::info("🔧 Unified processing - Total items to process: " . count($allRows));

        // If allRows is empty, fall back to legacy processing
        if (empty($allRows)) {
            \Log::info("⚠️ allRows is empty, falling back to legacy processing");
            
            // Legacy processing for installments
            $chequeIndex = 0;
            foreach ($installmentSchedule as $index => $installment) {
                $chequeDetail = $chequeDetails[$chequeIndex] ?? [];
                $paymentType = $chequeDetail['payment_type'] ?? 'Cheque';
                
                if (strtolower($paymentType) === 'cheque') {
                    \App\Models\Cheque::create([
                        'cheque_number' => $chequeDetail['cheque_number'] ?? '',
                        'amount' => $installment['amount'] ?? 0,
                        'currency' => 'AED',
                        'method' => 'Cheque',
                        'issue_date' => $contractData['start_date'] ?? date('Y-m-d'),
                        'due_date' => $installment['dueDate'] ?? date('Y-m-d'),
                        'bank_name' => $chequeDetail['bank_name'] ?? '',
                        'account_number' => $chequeDetail['account_number'] ?? '',
                        'status' => 'new',
                        'receipt' => $receiptNumber,
                        'received_from' => $contractData['tenant_name'] ?? '',
                        'fee_item' => $this->getOrdinalNumber($index + 1) . ' Installment',
                        'pay_to' => $contractData['property_owner_name'] ?? '',
                        'contract_id' => $contract->id,
                        'contract_unit_id' => $primaryContractUnitId,
                        'contract_reference' => $contract->contract_id,
                        'property_id' => $contractData['property_id'] ?? null,
                        'property_name' => $contractData['property_name'] ?? '',
                        'unit_id' => $contractData['unit_id'] ?? null,
                        'unit_number' => $contractData['unit_number'] ?? '',
                        'tenant_id' => $contractData['tenant_id'] ?? null,
                        'tenant_name' => $contractData['tenant_name'] ?? '',
                        'voucher_number' => $receiptNumber,
                        'is_on_hold' => false,
                        'notes' => 'Auto-generated from contract creation'
                    ]);
                    $chequesCreated++;
                }
            $chequeIndex++;
        }

            // Legacy processing for individual fees
        $individualFees = [
            ['field' => 'security_deposit', 'label' => 'Security Deposit'],
            ['field' => 'parking_fees', 'label' => 'Parking Fees'],
            ['field' => 'attestation_fees', 'label' => 'Attestation Fees'],
            ['field' => 'booking_fees', 'label' => 'Booking Fees'],
            ['field' => 'guarantee_cheque', 'label' => 'Guarantee Cheque'],
            ['field' => 'commission_fees', 'label' => 'Commission Fees'],
            ['field' => 'sewerage_fees', 'label' => 'Sewerage Fees'],
            ['field' => 'agent_commission', 'label' => 'Agent Commission'],
            ['field' => 'ejari_registration_fees', 'label' => 'Ejari Registration Fees'],
            ['field' => 'administration_fees', 'label' => 'Administration Fees'],
        ];

        foreach ($individualFees as $fee) {
            $feeAmount = $contractData[$fee['field']] ?? 0;
            
            if ($feeAmount > 0) {
                $chequeDetail = $chequeDetails[$chequeIndex] ?? [];
                    $paymentType = $chequeDetail['payment_type'] ?? 'Cheque';
                    
                    if (strtolower($paymentType) === 'cheque') {
                    \App\Models\Cheque::create([
                        'cheque_number' => $chequeDetail['cheque_number'] ?? '',
                        'amount' => $feeAmount,
                        'currency' => 'AED',
                        'method' => 'Cheque',
                        'issue_date' => $contractData['start_date'] ?? date('Y-m-d'),
                        'due_date' => $contractData['start_date'] ?? date('Y-m-d'),
                        'bank_name' => $chequeDetail['bank_name'] ?? '',
                        'account_number' => $chequeDetail['account_number'] ?? '',
                        'status' => 'new',
                        'receipt' => $receiptNumber,
                        'received_from' => $contractData['tenant_name'] ?? '',
                        'fee_item' => $fee['label'],
                        'pay_to' => $contractData['property_owner_name'] ?? '',
                        'contract_id' => $contract->id,
                        'contract_unit_id' => $primaryContractUnitId,
                        'contract_reference' => $contract->contract_id,
                        'property_id' => $contractData['property_id'] ?? null,
                        'property_name' => $contractData['property_name'] ?? '',
                        'unit_id' => $contractData['unit_id'] ?? null,
                        'unit_number' => $contractData['unit_number'] ?? '',
                        'tenant_id' => $contractData['tenant_id'] ?? null,
                        'tenant_name' => $contractData['tenant_name'] ?? '',
                        'voucher_number' => $receiptNumber,
                        'is_on_hold' => false,
                        'notes' => 'Auto-generated from contract creation'
                    ]);
                        $chequesCreated++;
                    }
                    $chequeIndex++;
                }
            }
        } else {
            // Process ALL items in one unified loop
            foreach ($allRows as $index => $row) {
                $chequeDetail = $chequeDetails[$index] ?? [];
                $paymentType = $chequeDetail['payment_type'] ?? 'Cheque';
                
                \Log::info("🔧 Processing item {$index}: {$row['feeItem']} - Payment type: {$paymentType}");
                
                // Route based on payment type
                if (strtolower($paymentType) === 'cheque') {
                    // Create cheque record for /cheques listing
                    \App\Models\Cheque::create([
                        'cheque_number' => $chequeDetail['cheque_number'] ?? '',
                        'amount' => $row['amount'] ?? 0,
                        'currency' => 'AED',
                        'method' => 'Cheque',
                        'issue_date' => $contractData['start_date'] ?? date('Y-m-d'),
                        'due_date' => $row['dueDate'] ?? $contractData['start_date'] ?? date('Y-m-d'),
                        'bank_name' => $chequeDetail['bank_name'] ?? '',
                        'account_number' => $chequeDetail['account_number'] ?? '',
                        'status' => 'new',
                        'receipt' => $receiptNumber,
                        'received_from' => $contractData['tenant_name'] ?? '',
                        'fee_item' => $row['feeItem'] ?? 'Unknown Fee',
                        'pay_to' => $contractData['property_owner_name'] ?? '',
                        'contract_id' => $contract->id,
                        'contract_unit_id' => $primaryContractUnitId,
                        'contract_reference' => $contract->contract_id,
                        'property_id' => $contractData['property_id'] ?? null,
                        'property_name' => $contractData['property_name'] ?? '',
                        'unit_id' => $contractData['unit_id'] ?? null,
                        'unit_number' => $contractData['unit_number'] ?? '',
                        'tenant_id' => $contractData['tenant_id'] ?? null,
                        'tenant_name' => $contractData['tenant_name'] ?? '',
                        'voucher_number' => $receiptNumber,
                        'is_on_hold' => false,
                        'notes' => 'Auto-generated from contract creation'
                    ]);
                    $chequesCreated++;
                    \Log::info("✅ Created cheque record for: {$row['feeItem']}");
                } else {
                    \Log::info("⏭️ Skipping cheque creation for: {$row['feeItem']} - Payment type: {$paymentType} (handled via paid_items)");
                }
            }
        }

        \Log::info("Created {$chequesCreated} cheque records for contract {$contract->contract_id}");
    }

    /**
     * 🛡️ DUPLICATION PREVENTION - Validate allRows data integrity
     */
    private function validateAllRowsIntegrity(array $allRows, string $contractId): void
    {
        $feeItems = array_column($allRows, 'feeItem');
        $uniqueFeeItems = array_unique($feeItems);
        
        if (count($feeItems) !== count($uniqueFeeItems)) {
            $duplicates = array_diff_assoc($feeItems, $uniqueFeeItems);
            \Log::error("🚨 DUPLICATION DETECTED in contract {$contractId}: " . implode(', ', $duplicates));
            throw new \Exception("Duplicate fee items detected: " . implode(', ', $duplicates));
        }
        
        \Log::info("✅ allRows validation passed for contract {$contractId} - No duplicates found");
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
     * 🛡️ STABILITY: Get bank account details for paid items
     * 
     * This method retrieves the actual bank account details from the contract creation
     * data to ensure accurate bank information in receipt vouchers.
     * 
     * @param array $paidItem The paid item data
     * @param Contract $contract The contract object
     * @return array Bank account details
     */
    private function getBankAccountDetailsForPaidItem(array $paidItem, Contract $contract): array
    {
        // Get allRows data to find the corresponding bank details
        $allRows = $contract->all_rows ?? [];
        if (is_string($allRows)) {
            $allRows = json_decode($allRows, true) ?? [];
        }
        
        $chequeDetails = $contract->cheque_details ?? [];
        if (is_string($chequeDetails)) {
            $chequeDetails = json_decode($chequeDetails, true) ?? [];
        }
        
        // Find the corresponding entry in allRows
        foreach ($allRows as $index => $row) {
            if ($row['feeItem'] === $paidItem['fee_item']) {
                // Find the corresponding cheque detail
                if (isset($chequeDetails[$index])) {
                    $chequeDetail = $chequeDetails[$index];
                    return [
                        'account_number' => $chequeDetail['account_number'] ?? '',
                        'bank_name' => $chequeDetail['bank_name'] ?? '',
                        'cheque_number' => $chequeDetail['cheque_number'] ?? ''
                    ];
                }
            }
        }
        
        // 🛡️ FALLBACK: If allRows is empty, search directly in chequeDetails
        if (empty($allRows) && !empty($chequeDetails)) {
            foreach ($chequeDetails as $chequeDetail) {
                if ($chequeDetail['fee_item'] === $paidItem['fee_item']) {
                    return [
                        'account_number' => $chequeDetail['account_number'] ?? '',
                        'bank_name' => $chequeDetail['bank_name'] ?? '',
                        'cheque_number' => $chequeDetail['cheque_number'] ?? ''
                    ];
                }
            }
        }
        
        // Fallback: Get real estate bank account for individual fees
        $realEstateAccount = $this->getRealEstateBankAccount($contract);
        return [
            'account_number' => $realEstateAccount['account_number'] ?? '',
            'bank_name' => $realEstateAccount['bank_name'] ?? '',
            'cheque_number' => ''
        ];
    }

    /**
     * Get real estate bank account for the contract's property
     */
    private function getRealEstateBankAccount($contract)
    {
        try {
            // Get property's real estate ID
            $property = DB::table('properties')->where('id', $contract->property_id)->first();
            if (!$property || !$property->real_estate_id) {
                return null;
            }
            
            // Get real estate bank account
            $bankAccount = DB::table('bank_accounts')
                ->where('contact_id', $property->real_estate_id)
                ->first();
            
            if ($bankAccount) {
                return [
                    'account_number' => $bankAccount->account_number,
                    'bank_name' => $bankAccount->bank_name
                ];
            }
            
            return null;
        } catch (Exception $e) {
            \Log::error('Error getting real estate bank account: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Get ordinal number suffix (1st, 2nd, 3rd, etc.)
     */
    private function getOrdinalNumber(int $number): string
    {
        if ($number === 1) return '1st';
        if ($number === 2) return '2nd';
        if ($number === 3) return '3rd';
        return $number . 'th';
    }

    /**
     * Format date from various formats to Y-m-d
     */
    private function formatDate(string $date): string
    {
        // Handle format: DD/MM/YYYY or MM/DD/YYYY
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $date, $matches)) {
            return "{$matches[3]}-{$matches[2]}-{$matches[1]}"; // Assuming DD/MM/YYYY format
        }
        
        // Handle format: YYYY-MM-DD (already correct)
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $date;
        }

        // Fallback: try to parse and format
        try {
            $dateObj = new \DateTime($date);
            return $dateObj->format('Y-m-d');
        } catch (\Exception $e) {
            return date('Y-m-d'); // Return current date as fallback
        }
    }

    /**
     * Upload receipt voucher PDF for a contract
     */
    public function uploadReceiptVoucher(Request $request, $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'pdf' => 'required|file|mimes:pdf|max:10240', // Max 10MB
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $contract = Contract::findOrFail($id);

            // Store the PDF file
            $file = $request->file('pdf');
            $fileName = 'receipt-' . $contract->reference . '-' . time() . '.pdf';
            $filePath = $file->storeAs('receipt-vouchers', $fileName, 'public');

            // Update contract with PDF path
            $contract->receipt_voucher_pdf = $filePath;
            $contract->save();

            return response()->json([
                'success' => true,
                'message' => 'Receipt voucher uploaded successfully',
                'data' => [
                    'pdf_path' => $filePath,
                    'pdf_url' => asset('storage/' . $filePath),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to upload receipt voucher',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Terminate a contract
     */
    public function terminate(Request $request, $id): JsonResponse
    {
        try {
            $contract = Contract::findOrFail($id);
            
            if ($contract->isTerminated()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Contract is already terminated',
                    'error' => 'ALREADY_TERMINATED'
                ], 400);
            }

            $validator = Validator::make($request->all(), [
                'reason' => 'nullable|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            DB::beginTransaction();

            $terminated = $contract->terminate(
                $request->input('reason'),
                auth()->id()
            );

            if (!$terminated) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to terminate contract',
                    'error' => 'TERMINATION_FAILED'
                ], 500);
            }

            // Create audit log entry for contract termination
            try {
                DB::table('contract_audit_logs')->insert([
                    'contract_id' => $contract->id,
                    'log_date' => now()->toDateString(),
                    'log_time' => now()->toTimeString(),
                    'user_role' => 'Admin',
                    'user_name' => auth()->user()->name ?? 'System',
                    'action' => 'CONTRACT_TERMINATED',
                    'details' => "Contract terminated - Reason: " . ($request->input('reason') ?? 'No reason provided'),
                    'references' => json_encode([$contract->reference, $contract->contract_id]),
                    'accounting_impact' => "Contract terminated, unit status changed to Vacant",
                    'category' => 'CONTRACT',
                    'is_system_generated' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (\Exception $auditError) {
                \Log::error('Audit log creation error for termination: ' . $auditError->getMessage());
                // Don't fail the termination if audit log fails
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Contract terminated successfully',
                'data' => [
                    'id' => $contract->id,
                    'contract_id' => $contract->contract_id,
                    'status' => $contract->getCurrentStatusAttribute(),
                    'terminated_at' => $contract->terminated_at,
                    'termination_reason' => $contract->termination_reason,
                    'unit_status' => $contract->unit ? $contract->unit->status : null
                ]
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Contract termination error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to terminate contract',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Save a generated receipt
     */
    public function saveReceipt(Request $request, $id): JsonResponse
    {
        try {
            $contract = Contract::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'voucher_type' => 'required|string|max:100',
                'total_amount' => 'required|numeric|min:0',
                'receipt_file' => 'required|file|mimes:pdf,html,txt|max:10240', // Accept PDF, HTML, or TXT (max 10MB)
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            DB::beginTransaction();

            $file = $request->file('receipt_file');
            $fileExtension = strtolower($file->getClientOriginalExtension());
            
            // Check if file is PDF (already generated) or HTML/TXT (needs conversion)
            if ($fileExtension === 'pdf') {
                // PDF file is already generated - save directly
                $fileName = 'contract-' . $contract->id . '-' . strtolower(str_replace(' ', '-', $request->voucher_type)) . '-' . time() . '.pdf';
                $filePath = 'contract-receipts/' . $fileName;
                
                // Save PDF directly to storage
                Storage::disk('public')->put($filePath, file_get_contents($file->getPathname()));
            } else {
                // HTML/TXT file - convert to PDF using DomPDF (backward compatibility)
                $htmlContent = file_get_contents($file->getPathname());
                
                // Ensure UTF-8 encoding is set in HTML if not already present
                if (stripos($htmlContent, 'charset') === false && stripos($htmlContent, '<head>') !== false) {
                    $htmlContent = str_replace('<head>', '<head><meta charset="UTF-8">', $htmlContent);
                }
                
                // Generate PDF using DomPDF
                $dompdf = new Dompdf();
                
                // Configure DomPDF options for better Arabic support
                $options = new Options();
                $options->set('isRemoteEnabled', true);
                $options->set('isHtml5ParserEnabled', true);
                $options->set('defaultFont', 'DejaVu Sans'); // DejaVu Sans supports Arabic
                $dompdf->setOptions($options);
                
                // Load HTML with UTF-8 encoding
                $dompdf->loadHtml($htmlContent, 'UTF-8');
                $dompdf->setPaper('A4', 'portrait');
                $dompdf->render();
                
                // Generate filename and save PDF
                $fileName = 'contract-' . $contract->id . '-' . strtolower(str_replace(' ', '-', $request->voucher_type)) . '-' . time() . '.pdf';
                $filePath = 'contract-receipts/' . $fileName;
                
                // Save PDF to storage
                Storage::disk('public')->put($filePath, $dompdf->output());
            }

            // Check if this is updating an existing placeholder record (e.g., Tenancy Contract)
            $existingReceipt = $contract->receipts()
                ->where('voucher_type', $request->voucher_type)
                ->whereNull('pdf_url')
                ->first();

            if ($existingReceipt) {
                // Update existing placeholder record
                $existingReceipt->update([
                    'total_amount' => $request->total_amount,
                    'pdf_url' => $filePath,
                    'pdf_filename' => $fileName,
                    'voucher_data' => $request->voucher_data ?? null,
                ]);
                $receipt = $existingReceipt;
                \Log::info("✅ Updated existing {$request->voucher_type} receipt with PDF");
            } else {
                // Create new receipt record
                $receipt = $contract->receipts()->create([
                    'voucher_type' => $request->voucher_type,
                    'total_amount' => $request->total_amount,
                    'pdf_url' => $filePath,
                    'pdf_filename' => $fileName,
                    'voucher_data' => $request->voucher_data ?? null,
                ]);
                \Log::info("✅ Created new {$request->voucher_type} receipt with PDF");
            }

            // Create audit log entry for receipt generation
            try {
                DB::table('contract_audit_logs')->insert([
                    'contract_id' => $contract->id,
                    'log_date' => now()->toDateString(),
                    'log_time' => now()->toTimeString(),
                    'user_role' => 'Admin',
                    'user_name' => auth()->user()->name ?? 'System',
                    'action' => 'RECEIPT_GENERATED',
                    'details' => "Receipt generated for {$request->voucher_type} - Amount: {$request->total_amount} AED",
                    'references' => json_encode([$contract->reference, $receipt->id]),
                    'accounting_impact' => "Receipt PDF generated and stored: {$fileName}",
                    'category' => 'PAYMENT',
                    'is_system_generated' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (\Exception $auditError) {
                \Log::error('Audit log creation error for receipt: ' . $auditError->getMessage());
                // Don't fail the receipt creation if audit log fails
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Receipt saved successfully',
                'data' => [
                    'id' => $receipt->id,
                    'voucher_type' => $receipt->voucher_type,
                    'total_amount' => $receipt->total_amount,
                    'pdf_url' => $receipt->full_pdf_url,
                    'generated_at' => $receipt->created_at,
                ]
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Receipt save error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to save receipt',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get all receipts for a contract
     */
    public function getReceipts($id): JsonResponse
    {
        try {
            $contract = Contract::findOrFail($id);
            $receipts = $contract->receipts()
                ->orderBy('created_at', 'desc')
                ->get()
                ->map(function ($receipt) {
                    return [
                        'id' => $receipt->id,
                        'voucher_type' => $receipt->voucher_type,
                        'total_amount' => $receipt->total_amount,
                        'pdf_url' => $receipt->full_pdf_url,
                        'pdf_filename' => $receipt->pdf_filename,
                        'generated_at' => $receipt->created_at,
                    ];
                });

            return response()->json([
                'success' => true,
                'data' => $receipts
            ], 200);

        } catch (\Exception $e) {
            \Log::error('Get receipts error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch receipts',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Serve receipt PDF file
     */
    public function serveReceiptPdf($filename)
    {
        try {
            $filePath = 'contract-receipts/' . $filename;
            
            if (!Storage::disk('public')->exists($filePath)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Receipt PDF not found'
                ], 404);
            }
            
            return Storage::disk('public')->response($filePath, $filename, [
                'Content-Type' => 'application/pdf',
            ]);
        } catch (\Exception $e) {
            \Log::error('Serve receipt PDF error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to serve receipt PDF',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get contract history
     */
    public function history($id): JsonResponse
    {
        // Simple implementation without using Contract model to avoid fatal errors
        return response()->json([
            'success' => true,
            'data' => []
        ], 200);
    }

    /**
     * Get contract audit log
     */
    public function auditLog($id): JsonResponse
    {
        // Simple implementation without using Contract model to avoid fatal errors
        return response()->json([
            'success' => true,
            'data' => []
        ], 200);
    }

    /**
     * Get contract payment plan (cheque details)
     */
    /**
     * Get payment plan for a contract
     * 
     * 🛡️ STABILITY: This method handles payment type matching between contract creation and view
     * 
     * Key Features:
     * - Uses allRows data for accurate payment types (primary)
     * - Falls back to cheque_details for legacy contracts
     * - Validates payment types and provides safe defaults
     * - Comprehensive logging for debugging
     * 
     * @param int $id Contract ID
     * @return JsonResponse Payment plan data
     */
    public function getPaymentPlan($id): JsonResponse
    {
        try {
            // Get contract data using Eloquent model
            $contract = Contract::find($id);
            
            if (!$contract) {
                return response()->json([
                    'success' => false,
                    'message' => 'Contract not found'
                ], 404);
            }

            // Get cheque details (already arrays from Eloquent model)
            $chequeDetails = $contract->cheque_details ?? [];
            $installmentSchedule = $contract->installment_schedule ?? [];
            $manualInstallments = $contract->manual_installments ?? [];

            // Combine all payment entries
            $paymentPlan = [];

            // Get the unified receipt number for this contract
            // Prefer "Contract Fees" receipt over "Tenancy Contract" receipt to get sequential number
            $receipt = $contract->receipts()
                ->where('voucher_type', 'Contract Fees')
                ->whereNotNull('receipt_number')
                ->where('receipt_number', '!=', '')
                ->first();
            
            // Fallback to any receipt if Contract Fees not found
            if (!$receipt) {
                $receipt = $contract->receipts()
                    ->whereNotNull('receipt_number')
                    ->where('receipt_number', '!=', '')
                    ->where('receipt_number', 'not like', 'CNT-%') // Exclude old CNT- format
                    ->latest()
                    ->first();
            }
            
            $unifiedReceiptNumber = $receipt ? $receipt->receipt_number : str_pad($contract->id, 5, '0', STR_PAD_LEFT);

            // Add installment schedule entries
            foreach ($installmentSchedule as $index => $installment) {
                $chequeDetail = $chequeDetails[$index] ?? [];
                $paymentPlan[] = [
                    'serialNo' => $index + 1,
                    'receipt' => $unifiedReceiptNumber, // All items use the same unified receipt number
                    'feeItem' => $this->getOrdinalNumber($index + 1) . ' Installment',
                    'chequeNumber' => $chequeDetail['cheque_number'] ?? '',
                    'accountNumber' => $chequeDetail['account_number'] ?? '',
                    'bankName' => $chequeDetail['bank_name'] ?? '',
                    'typeOfPayment' => $chequeDetail['payment_type'] ?? 'Cheque', // Use actual payment type from contract creation
                    'amount' => (float)$installment['amount'],
                    'dueDate' => $installment['dueDate'],
                    'paid' => $chequeDetail['paid'] ?? (in_array($chequeDetail['payment_type'] ?? '', ['Cash', 'Bank Transfer']))
                ];
            }

            // Add manual installments
            foreach ($manualInstallments as $index => $manual) {
                // Find corresponding cheque detail for manual installments
                $chequeIndex = count($installmentSchedule) + $index;
                $chequeDetail = $chequeDetails[$chequeIndex] ?? [];
                
                $paymentPlan[] = [
                    'serialNo' => count($paymentPlan) + 1,
                    'receipt' => $unifiedReceiptNumber, // All items use the same unified receipt number
                    'feeItem' => $manual['feeItem'] ?? 'Additional Fee',
                    'chequeNumber' => $chequeDetail['cheque_number'] ?? '',
                    'accountNumber' => $chequeDetail['account_number'] ?? '',
                    'bankName' => $chequeDetail['bank_name'] ?? '',
                    'typeOfPayment' => $chequeDetail['payment_type'] ?? 'Cheque', // Use actual payment type from contract creation
                    'amount' => (float)$manual['amount'],
                    'dueDate' => $manual['dueDate'],
                    'paid' => $chequeDetail['paid'] ?? (in_array($chequeDetail['payment_type'] ?? '', ['Cash', 'Bank Transfer']))
                ];
            }
            
            // 🛡️ STABILITY: Add VAT installments (if applicable)
            $vatPercent = (float)($contract->vat_percent ?? 0);
            if ($vatPercent > 0 && in_array($contract->property_type ?? '', ['Commercial', 'Industrial'])) {
                foreach ($installmentSchedule as $index => $installment) {
                    // Find corresponding cheque detail for VAT installments
                    $chequeIndex = count($installmentSchedule) + count($manualInstallments) + $index;
                    $chequeDetail = $chequeDetails[$chequeIndex] ?? [];
                    
                    $vatAmount = floor(($installment['amount'] ?? 0) * ($vatPercent / 100));
                    
                    $paymentPlan[] = [
                        'serialNo' => count($paymentPlan) + 1,
                        'receipt' => $unifiedReceiptNumber, // All items use the same unified receipt number
                        'feeItem' => $this->getOrdinalNumber($index + 1) . ' VAT',
                        'chequeNumber' => $chequeDetail['cheque_number'] ?? '',
                        'accountNumber' => $chequeDetail['account_number'] ?? '',
                        'bankName' => $chequeDetail['bank_name'] ?? '',
                        'typeOfPayment' => $chequeDetail['payment_type'] ?? 'Cheque', // Use actual payment type from contract creation
                        'amount' => (float)$vatAmount,
                        'dueDate' => $installment['dueDate'],
                        'paid' => $chequeDetail['paid'] ?? (in_array($chequeDetail['payment_type'] ?? '', ['Cash', 'Bank Transfer']))
                    ];
                }
            }
            
            // Add individual fees (Administration Fees, Security Deposit, etc.)
            // 🛡️ STABILITY: Get allRows data to determine correct payment types
            $allRows = $contract->all_rows ?? [];
            if (is_string($allRows)) {
                $allRows = json_decode($allRows, true) ?? [];
            }
            
            // 🛡️ VALIDATION: Log allRows status for debugging
            \Log::info("🔍 getPaymentPlan - allRows count: " . count($allRows));
            if (empty($allRows)) {
                \Log::warning("⚠️ getPaymentPlan - allRows is empty, will use fallback logic");
            }
            
            $individualFees = [
                ['field' => 'administration_fees', 'label' => 'Administration Fees'],
                ['field' => 'security_deposit', 'label' => 'Security Deposit'],
                ['field' => 'parking_fees', 'label' => 'Parking Fees'],
                ['field' => 'attestation_fees', 'label' => 'Attestation Fees'],
                ['field' => 'booking_fees', 'label' => 'Booking Fees'],
                ['field' => 'guarantee_cheque', 'label' => 'Guarantee Cheque'],
                ['field' => 'commission_fees', 'label' => 'Commission Fees'],
                ['field' => 'sewerage_fees', 'label' => 'Sewerage Fees'],
                ['field' => 'agent_commission', 'label' => 'Agent Commission'],
                ['field' => 'ejari_registration_fees', 'label' => 'Ejari Registration Fees']
            ];
            
            foreach ($individualFees as $fee) {
                $amount = (float)($contract->{$fee['field']} ?? 0);
                if ($amount > 0) {
                    // Find the corresponding allRows entry for this fee
                    $allRowsEntry = null;
                    foreach ($allRows as $row) {
                        if ($row['feeItem'] === $fee['label']) {
                            $allRowsEntry = $row;
                            break;
                        }
                    }
                    
                    // 🛡️ STABILITY: Get the correct payment type from allRows or default to Cheque
                    $paymentType = 'Cheque'; // Default to Cheque (most common)
                    $accountNumber = '';
                    $bankName = '';
                    $chequeNumber = '';
                    $isPaid = false; // Default to not paid unless explicitly set
                    
                    // 🛡️ VALIDATION: Log fee processing for debugging
                    \Log::info("🔍 Processing individual fee: {$fee['label']} (Amount: {$amount})");
                    
                    if ($allRowsEntry) {
                        // Find the corresponding cheque detail for this fee
                        $chequeIndex = array_search($fee['label'], array_column($allRows, 'feeItem'));
                        if ($chequeIndex !== false && isset($chequeDetails[$chequeIndex])) {
                            $chequeDetail = $chequeDetails[$chequeIndex];
                            $paymentType = $chequeDetail['payment_type'] ?? 'Cash';
                            $accountNumber = $chequeDetail['account_number'] ?? '';
                            $bankName = $chequeDetail['bank_name'] ?? '';
                            $chequeNumber = $chequeDetail['cheque_number'] ?? '';
                            $isPaid = $chequeDetail['paid'] ?? (in_array($paymentType, ['Cash', 'Bank Transfer']));
                            
                            // 🛡️ VALIDATION: Log successful data retrieval
                            \Log::info("✅ Found payment data for {$fee['label']}: {$paymentType}");
                        } else {
                            // If no cheque detail found, try to get payment type from paid_items
                            $paidItems = json_decode($contract->paid_items ?? '[]', true);
                            $paidItem = null;
                            foreach ($paidItems as $item) {
                                if ($item['fee_item'] === $fee['label']) {
                                    $paidItem = $item;
                                    break;
                                }
                            }
                            
                            if ($paidItem) {
                                $paymentType = $paidItem['payment_type'] ?? 'Cash';
                                $isPaid = true; // Paid items are considered paid
                            } else {
                                // Default to Cash for individual fees if no data found
                                $paymentType = 'Cash';
                                $isPaid = true;
                            }
                        }
                    }
                    
                    // If no allRows data, try to find the fee in cheque_details by fee name
                    if (empty($accountNumber)) {
                        // Look for this fee in cheque_details by matching fee names
                        foreach ($chequeDetails as $detail) {
                            if (isset($detail['fee_item']) && $detail['fee_item'] === $fee['label']) {
                                $accountNumber = $detail['account_number'] ?? '';
                                $bankName = $detail['bank_name'] ?? '';
                                $chequeNumber = $detail['cheque_number'] ?? '';
                                $paymentType = $detail['payment_type'] ?? 'Cheque';
                                $isPaid = $detail['paid'] ?? (in_array($paymentType, ['Cash', 'Bank Transfer']));
                                break;
                            }
                        }
                        
                        // If still no data found, get real estate bank account as fallback
                        if (empty($accountNumber)) {
                            $realEstateAccount = $this->getRealEstateBankAccount($contract);
                            $accountNumber = $realEstateAccount['account_number'] ?? '';
                            $bankName = $realEstateAccount['bank_name'] ?? '';
                        }
                    }
                    
                    // 🛡️ VALIDATION: Final validation before adding to payment plan
                    if (empty($fee['label'])) {
                        \Log::error("🚨 CRITICAL: Empty fee label detected");
                        continue; // Skip invalid entries
                    }
                    
                    if ($amount <= 0) {
                        \Log::warning("⚠️ WARNING: Zero or negative amount for {$fee['label']}: {$amount}");
                    }
                    
                    // 🛡️ STABILITY: Ensure payment type is valid
                    $validPaymentTypes = ['Cheque', 'Cash', 'Bank Transfer'];
                    if (!in_array($paymentType, $validPaymentTypes)) {
                        \Log::warning("⚠️ WARNING: Invalid payment type '{$paymentType}' for {$fee['label']}, defaulting to 'Cheque'");
                        $paymentType = 'Cheque';
                    }
                    
                    $paymentPlan[] = [
                        'serialNo' => count($paymentPlan) + 1,
                        'receipt' => $unifiedReceiptNumber,
                        'feeItem' => $fee['label'],
                        'chequeNumber' => $chequeNumber,
                        'accountNumber' => $accountNumber,
                        'bankName' => $bankName,
                        'typeOfPayment' => $paymentType, // Use actual payment type from contract creation
                        'amount' => $amount,
                        'dueDate' => $contract->start_date,
                        'paid' => $isPaid
                    ];
                    
                    // 🛡️ VALIDATION: Log final result
                    \Log::info("✅ Added {$fee['label']} to payment plan: {$paymentType} - " . ($isPaid ? 'Paid' : 'Unpaid'));
                }
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'installments' => $paymentPlan
                ]
            ], 200);

        } catch (\Exception $e) {
            \Log::error('Payment plan error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch payment plan',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Generate a unique contract ID
     */
    private function generateContractId(): string
    {
        $now = now();
        $year = $now->format('y'); // YY format
        $month = $now->format('m');
        $day = $now->format('d');
        
        $datePrefix = "{$year}{$month}{$day}"; // YYMMDD format
        
        \Log::info('Generating contract_id with date prefix: ' . $datePrefix);
        
        // Use a loop to ensure we get a unique ID
        $attempts = 0;
        $maxAttempts = 100;
        
        do {
            $attempts++;
        
        // Get the last contract ID for today
        $lastContract = \DB::table('contracts')
            ->where('contract_id', 'like', $datePrefix . '-%')
            ->orderBy('contract_id', 'desc')
            ->first();
        
        if ($lastContract) {
            // Extract the count from the last contract ID
            $lastCount = (int) substr($lastContract->contract_id, strlen($datePrefix) + 1);
                $newCount = $lastCount + $attempts;
            \Log::info('Found last contract: ' . $lastContract->contract_id . ', new count: ' . $newCount);
        } else {
                $newCount = $attempts;
                \Log::info('No contracts found for today, starting with ' . $attempts);
        }
        
            $contractId = $datePrefix . '-' . $newCount; // YYMMDD-X format
        
            // Check if this ID already exists
            $exists = \DB::table('contracts')->where('contract_id', $contractId)->exists();
            
            if (!$exists) {
                \Log::info('Final contract_id: ' . $contractId);
        return $contractId;
    }

            \Log::warning('Contract ID ' . $contractId . ' already exists, trying again...');
            
        } while ($attempts < $maxAttempts);
        
        // If we still can't find a unique ID, use timestamp
        $contractId = $datePrefix . '-' . time();
        \Log::warning('Using timestamp-based contract_id: ' . $contractId);
        
        return $contractId;
    }




    /**
     * Create audit log entry
     */
    public function createAuditLog(Request $request, $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'log_date' => 'required|date',
                'log_time' => 'required',
                'user_role' => 'required|string|max:100',
                'user_name' => 'required|string|max:100',
                'action' => 'required|string|max:100',
                'details' => 'required|string',
                'category' => 'required|string|in:CONTRACT,PAYMENT,CHEQUE,PENALTY,DEPOSIT,MAINTENANCE,LEGAL',
                'references' => 'nullable|string',
                'accounting_impact' => 'nullable|string',
                'is_system_generated' => 'boolean'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Verify contract exists
            $contract = Contract::findOrFail($id);

            $auditLogId = DB::table('contract_audit_logs')->insertGetId([
                'contract_id' => $id,
                'log_date' => $request->log_date,
                'log_time' => $request->log_time,
                'user_role' => $request->user_role,
                'user_name' => $request->user_name,
                'action' => $request->action,
                'details' => $request->details,
                'references' => $request->references ? json_decode($request->references, true) : null,
                'accounting_impact' => $request->accounting_impact,
                'category' => $request->category,
                'is_system_generated' => $request->is_system_generated ?? false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Audit log entry created successfully',
                'data' => [
                    'id' => $auditLogId,
                    'contract_id' => $id,
                    'action' => $request->action,
                    'created_at' => now()
                ]
            ], 201);

        } catch (\Exception $e) {
            \Log::error('Audit log creation error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create audit log entry',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get the next sequential receipt number
     * Returns a globally unique sequential number (e.g., 00012, 00013, 00014)
     */
    private function getNextReceiptNumber(): string
    {
        // Get the highest numeric receipt number from contract_receipts table
        // Exclude non-numeric receipt numbers (like "CNT-251124-5")
        $lastReceipt = \DB::table('contract_receipts')
            ->whereNotNull('receipt_number')
            ->where('receipt_number', 'not like', 'CNT-%') // Exclude old CNT- format
            ->whereRaw('receipt_number REGEXP ?', ['^[0-9]+$']) // Only numeric receipt numbers (5 digits)
            ->orderByRaw('CAST(receipt_number AS UNSIGNED) DESC') // Sort numerically, not alphabetically
            ->first();

        if ($lastReceipt && $lastReceipt->receipt_number) {
            // Increment the last receipt number
            $nextNumber = (int)$lastReceipt->receipt_number + 1;
        } else {
            // Start with 1 if no numeric receipts exist
            $nextNumber = 1;
        }

        return str_pad($nextNumber, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Store a multi-unit contract (aggregate finance on primary unit)
     */
    public function storeMulti(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'tenant_id' => 'required',
            'property_id' => 'required',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'rent_amount' => 'required|numeric|min:0',
            'payment_frequency' => 'required|string|in:MONTHLY,QUARTERLY,SEMI_ANNUAL,ANNUAL',
            'number_of_installments' => 'required|integer|min:1',
            'units' => 'required|array|min:1',
            'units.*.unit_id' => 'required|distinct',
            'primary_unit_id' => 'required',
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

            $unitIds = collect($request->input('units', []))->pluck('unit_id')->filter()->unique()->values();
            $primaryUnitId = $request->input('primary_unit_id');

            if (!$unitIds->contains($primaryUnitId)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Primary unit must be included in units list'
                ], 422);
            }

            $units = Unit::whereIn('id', $unitIds)->get()->keyBy('id');
            if ($units->count() !== $unitIds->count()) {
                return response()->json([
                    'success' => false,
                    'message' => 'One or more units not found'
                ], 404);
            }

            $primaryUnit = $units->get($primaryUnitId);
            if (!$primaryUnit) {
                return response()->json([
                    'success' => false,
                    'message' => 'Primary unit not found'
                ], 404);
            }

            $propertyId = $primaryUnit->property_id ?? $request->property_id;
            $propertyMismatch = $units->first(function ($unit) use ($propertyId) {
                return ($unit->property_id ?? null) !== $propertyId;
            });
            if ($propertyMismatch) {
                return response()->json([
                    'success' => false,
                    'message' => 'All units must belong to the same property/owner'
                ], 422);
            }

            $isRenewal = ($request->has('contract_type') && $request->contract_type === 'renew')
                || ($request->has('renewal_type') && $request->renewal_type === 'RENEWAL')
                || ($request->has('original_contract_id') && $request->original_contract_id);

            if (!$isRenewal) {
                foreach ($units as $unit) {
                    if (!$unit->isAvailableForContract()) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Unit is not available for contract creation. Only vacant or reserved units can be used.',
                            'error' => 'UNIT_NOT_AVAILABLE',
                            'unit_status' => $unit->status,
                            'unit_id' => $unit->id,
                        ], 422);
                    }
                }
            }

            $contractData = $request->all();
            $contractData['unit_id'] = null; // Multi-unit contracts don't use this field; units are in contract_units table
            $contractData['unit_number'] = $primaryUnit->unit_number ?? $primaryUnit->number ?? null;
            $contractData['property_id'] = $propertyId;
            $contractData['unit_mode'] = 'multi';
            $contractData['contract_type'] = $contractData['contract_type'] ?? 'new';

            if (empty($contractData['contract_id'])) {
                $contractData['contract_id'] = $this->generateContractId();
            }
            if (empty($contractData['reference'])) {
                $contractData['reference'] = $contractData['contract_id'];
            }
            if (!isset($contractData['status'])) {
                $contractData['status'] = 'draft';
            }

            // Decode JSON fields if needed
            foreach (['installment_schedule', 'manual_installments', 'cheque_details', 'paid_items'] as $jsonField) {
                if (isset($contractData[$jsonField]) && is_string($contractData[$jsonField])) {
                    $decoded = json_decode($contractData[$jsonField], true);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        $contractData[$jsonField] = $decoded;
                    }
                }
            }

            $contract = Contract::create($contractData);

            // Create contract_units (primary + secondary)
            foreach ($units as $unit) {
                ContractUnit::create([
                    'contract_id' => $contract->id,
                    'unit_id' => $unit->id,
                    'unit_number' => $unit->unit_number ?? $unit->number ?? null,
                    'is_primary' => $unit->id === $primaryUnitId,
                ]);

                // Mark ALL units (including primary) as occupied
                try {
                    if ($unit->isAvailableForContract()) {
                        $isPrimary = $unit->id === $primaryUnitId;
                        $statusMessage = $isPrimary 
                            ? "Primary unit occupied due to multi-unit contract: {$contract->contract_id}"
                            : "Secondary unit occupied due to multi-unit contract: {$contract->contract_id}";
                        
                        $unit->changeStatus(
                            'occupied',
                            'contract_created',
                            $contract->id,
                            auth()->id(),
                            $statusMessage
                        );
                        
                        \Log::info('✅ Unit status changed to occupied', [
                            'unit_id' => $unit->id,
                            'unit_number' => $unit->unit_number ?? $unit->number,
                            'is_primary' => $isPrimary,
                            'contract_id' => $contract->id,
                        ]);
                    }
                } catch (\Exception $e) {
                    \Log::warning('Failed to change unit status for multi-unit contract: ' . $e->getMessage(), [
                        'unit_id' => $unit->id,
                        'contract_id' => $contract->id,
                    ]);
                }
            }

            \Log::info('📍 Before fresh(): Contract units created', [
                'contract_id' => $contract->id,
                'unit_count' => $units->count()
            ]);

            // Refresh contract to load the newly created contractUnits relationship
            $contract = $contract->fresh(['contractUnits']);

            \Log::info('📍 After fresh(): Contract refreshed', [
                'contract_id' => $contract->id,
                'contractUnits_loaded' => $contract->contractUnits !== null,
                'contractUnits_count' => $contract->contractUnits ? $contract->contractUnits->count() : 0
            ]);

            // Reuse existing cheque + receipt creation (aggregate schedule)
            if (isset($contractData['installment_schedule']) && is_array($contractData['installment_schedule'])) {
                $this->createChequesFromSchedule($contract, $contractData);
            }

            $this->processPaidItems($contract, $contractData);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Multi-unit contract created successfully',
                'data' => $contract->fresh()
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Multi-unit contract creation failed: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create multi-unit contract',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Renew a multi-unit contract (aggregate finance on primary unit)
     */
    public function renewMulti(int $id, Request $request): JsonResponse
    {
        $original = Contract::with('contractUnits')->findOrFail($id);
        if (($original->unit_mode ?? 'single') !== 'multi') {
            return response()->json([
                'success' => false,
                'message' => 'Contract is not multi-unit'
            ], 422);
        }

        // Default units from original if not provided
        $unitsPayload = $request->input('units');
        if (!$unitsPayload) {
            $unitsPayload = $original->contractUnits->map(function ($cu) {
                return ['unit_id' => $cu->unit_id, 'is_primary' => $cu->is_primary];
            })->values()->toArray();
            $request->merge(['units' => $unitsPayload]);
        }

        $primaryUnitId = $request->input('primary_unit_id');
        if (!$primaryUnitId) {
            $primaryFromOriginal = $original->contractUnits->firstWhere('is_primary', true);
            if ($primaryFromOriginal) {
                $request->merge(['primary_unit_id' => $primaryFromOriginal->unit_id]);
            }
        }

        $request->merge([
            'contract_type' => 'renew',
            'renewal_type' => 'RENEWAL',
            'original_contract_id' => $original->id,
            'property_id' => $request->input('property_id', $original->property_id),
            'tenant_id' => $request->input('tenant_id', $original->tenant_id),
        ]);

        return $this->storeMulti($request);
    }

    /**
     * Helper: get primary contract_unit id for a contract
     */
    private function getPrimaryContractUnitId(Contract $contract): ?int
    {
        \Log::info('📍 getPrimaryContractUnitId called', [
            'contract_id' => $contract->id,
            'unit_mode' => $contract->unit_mode ?? 'not set'
        ]);

        if (($contract->unit_mode ?? 'single') !== 'multi') {
            \Log::info('📍 Not a multi-unit contract, returning null');
            return null;
        }

        $primaryId = $contract->contractUnits()
            ->where('is_primary', true)
            ->value('id');

        \Log::info('📍 Primary contract unit ID retrieved', [
            'primary_unit_id' => $primaryId
        ]);

        return $primaryId;
    }

    /**
     * Handle paid items voucher creation (shared logic)
     */
    private function processPaidItems(Contract $contract, array $contractData): void
    {
        $paidItems = $contractData['paid_items'] ?? [];
        if (is_string($paidItems)) {
            $paidItems = json_decode($paidItems, true) ?? [];
        }

        $primaryContractUnitId = $this->getPrimaryContractUnitId($contract);

        if (!is_array($paidItems) || empty($paidItems)) {
            \Log::info('🔍 No paid_items found or not an array (multi-unit)');
            return;
        }

        try {
            $chartOfAccountsExists = \App\Models\ChartOfAccount::count() > 0;

            if (!$chartOfAccountsExists) {
                \Log::warning('🔍 Chart of Accounts not found - creating receipt vouchers without accounting integration (multi-unit)');
                foreach ($paidItems as $paidItem) {
                    if (in_array($paidItem['payment_type'], ['CASH', 'BANK_TRANSFER'])) {
                        $isCashPayment = strtoupper($paidItem['payment_type']) === 'CASH';
                        $voucherStatus = $isCashPayment ? 'PENDING' : 'POSTED';
                        $approvalStatus = $isCashPayment ? 'PENDING' : 'DRAFT';

                        \App\Models\FinancialVoucher::create([
                            'voucher_number' => $this->generateVoucherNumber(),
                            'voucher_type' => 'RECEIPT',
                            'voucher_date' => now()->toDateString(),
                            'contract_id' => $contract->id,
                            'contract_unit_id' => $primaryContractUnitId,
                            'tenant_id' => $contract->tenant_id,
                            'amount' => $paidItem['amount'],
                            'payment_method' => $paidItem['payment_type'],
                            'payment_reference' => $paidItem['payment_reference'] ?? null,
                            'fee_item' => $paidItem['fee_item'],
                            'receipt_from' => $contract->tenant_name ?? 'Unknown',
                            'property_name' => $contract->property_name ?? 'Unknown',
                            'unit_number' => $contract->unit_number ?? 'Unknown',
                            'bank_account' => $this->getBankAccountDetailsForPaidItem($paidItem, $contract)['account_number'] . ' - ' . $this->getBankAccountDetailsForPaidItem($paidItem, $contract)['bank_name'],
                            'status' => $voucherStatus,
                            'approval_status' => $approvalStatus,
                            'created_by' => auth()->id() ?? 1
                        ]);
                    }
                }
            } else {
                foreach ($paidItems as $paidItem) {
                    if (in_array($paidItem['payment_type'], ['CASH', 'BANK_TRANSFER'])) {
                        $bankAccountDetails = $this->getBankAccountDetailsForPaidItem($paidItem, $contract);
                        $this->accountingService->createReceiptVoucher(
                            $contract,
                            $paidItem['fee_item'],
                            $paidItem['amount'],
                            $paidItem['payment_type'],
                            $paidItem['payment_reference'] ?? null,
                            $bankAccountDetails
                        );
                    }
                }
            }
        } catch (\Exception $accountingError) {
            \Log::error('Accounting integration error (multi-unit): ' . $accountingError->getMessage());
        }
    }

    /**
     * Check if a contract is currently active based on dates
     */
    private function isContractCurrentlyActive($contract): bool
    {
        // Contract is terminated
        if ($contract->terminated_at) {
            return false;
        }

        $now = now();
        $startDate = \Carbon\Carbon::parse($contract->start_date);
        $endDate = \Carbon\Carbon::parse($contract->end_date);

        // Contract is active if current date is between start and end date
        return $now->between($startDate, $endDate);
    }
}
