<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\FinalSettlement;
use App\Models\Cheque;
use App\Models\ChartOfAccount;
use App\Services\SettlementCalculationService;
use App\Services\AccountingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Dompdf\Dompdf;
use Dompdf\Options;

class FinalSettlementController extends Controller
{
    protected $settlementService;
    protected $accountingService;

    public function __construct(SettlementCalculationService $settlementService, AccountingService $accountingService)
    {
        $this->settlementService = $settlementService;
        $this->accountingService = $accountingService;
    }

    /**
     * Get all final settlements with filters
     */
    public function index(Request $request)
    {
        try {
            $query = FinalSettlement::with([
                'contract.property.city.branch',
                'tenant',
                'property.city',
                'unit',
                'creator',
                'approver'
            ]);

            // Apply city-based access control
            $user = auth()->user();
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                $accessibleCityIds = $user->getAccessibleCityIds();
                
                if (empty($accessibleCityIds)) {
                    // User has no cities assigned, return empty result
                    return response()->json([
                        'data' => [],
                        'current_page' => 1,
                        'last_page' => 1,
                        'per_page' => 15,
                        'total' => 0
                    ]);
                }
                
                // Filter settlements by property's city_id
                $query->whereHas('property', function($q) use ($accessibleCityIds) {
                    $q->whereIn('city_id', $accessibleCityIds);
                });
            }

            // Apply filters
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            if ($request->has('settlement_type')) {
                $query->where('settlement_type', $request->settlement_type);
            }

            if ($request->has('payment_status')) {
                $query->where('payment_status', $request->payment_status);
            }

            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('settlement_number', 'LIKE', "%{$search}%")
                        ->orWhere('contract_reference', 'LIKE', "%{$search}%")
                        ->orWhere('tenant_name', 'LIKE', "%{$search}%");
                });
            }

            // Pagination
            $perPage = $request->get('per_page', 15);
            $settlements = $query->orderBy('created_at', 'desc')->paginate($perPage);

            return response()->json($settlements);
        } catch (\Exception $e) {
            Log::error('Error fetching final settlements: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Get single settlement by ID
     */
    public function show($id)
    {
        try {
            $settlement = FinalSettlement::with([
                'contract',
                'tenant',
                'property',
                'unit',
                'creator',
                'approver',
                'sender'
            ])->findOrFail($id);

            return response()->json($settlement);
        } catch (\Exception $e) {
            Log::error('Error fetching settlement: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 404);
        }
    }

    /**
     * Calculate settlement for a contract (doesn't save yet)
     */
    public function calculate(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'contract_id' => 'required|exists:contracts,id',
                'actual_move_out_date' => 'required|date',
                'early_termination_penalty' => 'nullable|numeric|min:0',
                'overstay_daily_rate' => 'nullable|numeric|min:0',
                'damage_deductions' => 'nullable|numeric|min:0',
                'cleaning_charges' => 'nullable|numeric|min:0',
                'inspection_deductions' => 'nullable|numeric|min:0',
                'other_deductions' => 'nullable|numeric|min:0',
                'utility_charges' => 'nullable|numeric|min:0',
                'maintenance_charges' => 'nullable|numeric|min:0',
                'bounced_cheque_penalties' => 'nullable|numeric|min:0',
                'late_payment_penalties' => 'nullable|numeric|min:0',
                'other_charges' => 'nullable|numeric|min:0',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $contract = Contract::with(['tenant', 'property', 'unit'])->findOrFail($request->contract_id);
            $actualMoveOutDate = Carbon::parse($request->actual_move_out_date);

            // Prepare additional data
            $additionalData = [
                'early_termination_penalty' => $request->early_termination_penalty ?? 0,
                'overstay_daily_rate' => $request->overstay_daily_rate,
                'damage_deductions' => $request->damage_deductions ?? 0,
                'cleaning_charges' => $request->cleaning_charges ?? 0,
                'inspection_deductions' => $request->inspection_deductions ?? 0,
                'other_deductions' => $request->other_deductions ?? 0,
                'utility_charges' => $request->utility_charges ?? 0,
                'maintenance_charges' => $request->maintenance_charges ?? 0,
                'bounced_cheque_penalties' => $request->bounced_cheque_penalties ?? 0,
                'late_payment_penalties' => $request->late_payment_penalties ?? 0,
                'other_charges' => $request->other_charges ?? 0,
                'deduction_notes' => $request->deduction_notes ?? '',
                'other_charges_notes' => $request->other_charges_notes ?? '',
                'calculation_notes' => $request->calculation_notes ?? '',
                'internal_notes' => $request->internal_notes ?? '',
            ];

            // Calculate settlement
            $calculationResult = $this->settlementService->calculateSettlement(
                $contract,
                $actualMoveOutDate,
                $additionalData
            );

            // Add contract details to response
            $calculationResult['contract'] = [
                'id' => $contract->id,
                'contract_reference' => $contract->contract_id,
                'tenant_name' => $contract->tenant->name ?? 'Unknown',
                'property_name' => $contract->property->name ?? null,
                'unit_number' => $contract->unit->unit_number ?? null,
                'start_date' => $contract->start_date,
                'end_date' => $contract->end_date,
            ];

            return response()->json([
                'success' => true,
                'calculation' => $calculationResult,
                'actual_move_out_date' => $actualMoveOutDate->format('Y-m-d'),
            ]);
        } catch (\Exception $e) {
            Log::error('Error calculating settlement: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Create and save a new settlement
     */
    public function store(Request $request)
    {
        DB::beginTransaction();
        try {
            $validator = Validator::make($request->all(), [
                'contract_id' => 'required|exists:contracts,id',
                'actual_move_out_date' => 'required|date',
                'early_termination_penalty' => 'nullable|numeric|min:0',
                'overstay_daily_rate' => 'nullable|numeric|min:0',
                'damage_deductions' => 'nullable|numeric|min:0',
                'cleaning_charges' => 'nullable|numeric|min:0',
                'inspection_deductions' => 'nullable|numeric|min:0',
                'other_deductions' => 'nullable|numeric|min:0',
                'utility_charges' => 'nullable|numeric|min:0',
                'maintenance_charges' => 'nullable|numeric|min:0',
                'bounced_cheque_penalties' => 'nullable|numeric|min:0',
                'late_payment_penalties' => 'nullable|numeric|min:0',
                'other_charges' => 'nullable|numeric|min:0',
                'deduction_notes' => 'nullable|string',
                'other_charges_notes' => 'nullable|string',
                'calculation_notes' => 'nullable|string',
                'internal_notes' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $contract = Contract::with(['tenant', 'property', 'unit'])->findOrFail($request->contract_id);
            $actualMoveOutDate = Carbon::parse($request->actual_move_out_date);

            // CRITICAL: Check if settlement already exists for this contract FIRST (before calculation)
            // Check ALL statuses and ALL records to prevent duplicates
            // Use lockForUpdate to prevent race conditions
            // Check by contract_id first (most reliable)
            $existingSettlement = FinalSettlement::where('contract_id', $contract->id)
                ->lockForUpdate()
                ->orderBy('created_at', 'desc')
                ->first();
            
            // If not found, also check by contract_id + move_out_date combination
            if (!$existingSettlement) {
                $existingSettlement = FinalSettlement::where('contract_id', $contract->id)
                    ->where('actual_move_out_date', $actualMoveOutDate->format('Y-m-d'))
                    ->lockForUpdate()
                    ->orderBy('created_at', 'desc')
                    ->first();
            }
            
            Log::info('Settlement check before calculation', [
                'contract_id' => $contract->id,
                'move_out_date' => $actualMoveOutDate->format('Y-m-d'),
                'found_settlement' => $existingSettlement ? $existingSettlement->id : null,
                'settlement_number' => $existingSettlement ? $existingSettlement->settlement_number : null,
                'status' => $existingSettlement ? $existingSettlement->status : null,
            ]);

            // Prepare additional data
            $additionalData = [
                'early_termination_penalty' => $request->early_termination_penalty ?? 0,
                'overstay_daily_rate' => $request->overstay_daily_rate,
                'damage_deductions' => $request->damage_deductions ?? 0,
                'cleaning_charges' => $request->cleaning_charges ?? 0,
                'inspection_deductions' => $request->inspection_deductions ?? 0,
                'other_deductions' => $request->other_deductions ?? 0,
                'utility_charges' => $request->utility_charges ?? 0,
                'maintenance_charges' => $request->maintenance_charges ?? 0,
                'bounced_cheque_penalties' => $request->bounced_cheque_penalties ?? 0,
                'late_payment_penalties' => $request->late_payment_penalties ?? 0,
                'other_charges' => $request->other_charges ?? 0,
                'deduction_notes' => $request->deduction_notes ?? '',
                'other_charges_notes' => $request->other_charges_notes ?? '',
                'calculation_notes' => $request->calculation_notes ?? '',
                'internal_notes' => $request->internal_notes ?? '',
            ];

            // Add actual move out date to calculation data
            $additionalData['actual_move_out_date'] = $actualMoveOutDate->format('Y-m-d');

            // Calculate settlement
            $calculationResult = $this->settlementService->calculateSettlement(
                $contract,
                $actualMoveOutDate,
                $additionalData
            );

            // Always remove settlement_number from calculation result - it will be handled by model
            unset($calculationResult['settlement_number']);

            if ($existingSettlement) {
                // Update existing settlement - preserve settlement_number and status if approved
                $preserveFields = ['settlement_number'];
                if ($existingSettlement->status === 'APPROVED' || $existingSettlement->status === 'PAID') {
                    $preserveFields[] = 'status';
                    $preserveFields[] = 'approved_by';
                    $preserveFields[] = 'approved_at';
                }
                
                foreach ($preserveFields as $field) {
                    if (isset($existingSettlement->$field)) {
                        unset($calculationResult[$field]);
                    }
                }
                
                // Make absolutely sure settlement_number is not in update data
                unset($calculationResult['settlement_number']);
                
                $existingSettlement->update($calculationResult);
                $settlement = $existingSettlement->fresh();
            } else {
                // Double-check one more time before creating (race condition protection)
                $doubleCheck = FinalSettlement::where('contract_id', $contract->id)
                    ->lockForUpdate()
                    ->first();
                
                if ($doubleCheck) {
                    // Found it on second check, update instead
                    unset($calculationResult['settlement_number']);
                    $doubleCheck->update($calculationResult);
                    $settlement = $doubleCheck->fresh();
                } else {
                    // Create new settlement directly (don't use saveSettlement to avoid double-checking)
                    // Prepare settlement data
                    $settlementData = [
                        'contract_id' => $contract->id,
                        'contract_reference' => $contract->contract_id,
                        'tenant_contact_id' => $contract->tenant_id,
                        'tenant_name' => $contract->tenant->name ?? $contract->tenant_name ?? 'Unknown',
                        'property_id' => $contract->property_id,
                        'property_name' => $contract->property->name ?? null,
                        'unit_id' => $contract->unit_id,
                        'unit_number' => $contract->unit->unit_number ?? null,
                        'lease_start_date' => $contract->start_date,
                        'lease_end_date' => $contract->end_date,
                        'created_by' => Auth::id(),
                        'status' => 'CALCULATED',
                    ];
                    
                    $settlementData = array_merge($settlementData, $calculationResult);
                    
                    // Remove settlement_number - will be auto-generated by model boot
                    unset($settlementData['settlement_number']);
                    
                    // Wrap in try-catch to handle duplicate key errors
                    try {
                        $settlement = FinalSettlement::create($settlementData);
                    } catch (\Illuminate\Database\QueryException $e) {
                        // If duplicate key error, find and update the existing settlement
                        if ($e->getCode() == 23000 && strpos($e->getMessage(), 'Duplicate entry') !== false) {
                            Log::warning('Duplicate settlement number during create, finding and updating existing', [
                                'contract_id' => $contract->id,
                                'error' => $e->getMessage()
                            ]);
                            
                            // Extract settlement number from error message
                            preg_match("/Duplicate entry '([^']+)'/", $e->getMessage(), $matches);
                            if (!empty($matches[1])) {
                                $duplicateNumber = $matches[1];
                                $existingSettlement = FinalSettlement::where('settlement_number', $duplicateNumber)
                                    ->lockForUpdate()
                                    ->first();
                                
                                if ($existingSettlement) {
                                    // Update the existing settlement
                                    unset($settlementData['settlement_number']);
                                    unset($settlementData['created_by']); // Don't override creator
                                    $existingSettlement->update($settlementData);
                                    $settlement = $existingSettlement->fresh();
                                } else {
                                    // Try finding by contract_id as last resort
                                    $existingSettlement = FinalSettlement::where('contract_id', $contract->id)
                                        ->lockForUpdate()
                                        ->first();
                                    
                                    if ($existingSettlement) {
                                        unset($settlementData['settlement_number']);
                                        unset($settlementData['created_by']);
                                        $existingSettlement->update($settlementData);
                                        $settlement = $existingSettlement->fresh();
                                    } else {
                                        throw $e; // Re-throw if we can't find any settlement
                                    }
                                }
                            } else {
                                throw $e; // Re-throw if we can't extract the number
                            }
                        } else {
                            throw $e; // Re-throw if it's not a duplicate key error
                        }
                    }
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Final settlement created successfully',
                'settlement' => $settlement->load(['contract', 'tenant', 'property', 'unit']),
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error creating settlement: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Update an existing settlement
     */
    public function update(Request $request, $id)
    {
        DB::beginTransaction();
        try {
            $settlement = FinalSettlement::findOrFail($id);

            // Don't allow updates to approved/finalized settlements
            if ($settlement->isApproved()) {
                return response()->json([
                    'error' => 'Cannot update approved settlement'
                ], 403);
            }

            $validator = Validator::make($request->all(), [
                'actual_move_out_date' => 'sometimes|date',
                'early_termination_penalty' => 'nullable|numeric|min:0',
                'damage_deductions' => 'nullable|numeric|min:0',
                'cleaning_charges' => 'nullable|numeric|min:0',
                'inspection_deductions' => 'nullable|numeric|min:0',
                'other_deductions' => 'nullable|numeric|min:0',
                'utility_charges' => 'nullable|numeric|min:0',
                'maintenance_charges' => 'nullable|numeric|min:0',
                'bounced_cheque_penalties' => 'nullable|numeric|min:0',
                'late_payment_penalties' => 'nullable|numeric|min:0',
                'other_charges' => 'nullable|numeric|min:0',
                'deduction_notes' => 'nullable|string',
                'other_charges_notes' => 'nullable|string',
                'internal_notes' => 'nullable|string',
                'status' => 'sometimes|in:DRAFT,CALCULATED,APPROVED,SENT,ACKNOWLEDGED,PAID',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // If dates changed, recalculate
            if ($request->has('actual_move_out_date')) {
                $contract = Contract::with(['tenant', 'property', 'unit'])->findOrFail($settlement->contract_id);
                $actualMoveOutDate = Carbon::parse($request->actual_move_out_date);

                $additionalData = [
                    'early_termination_penalty' => $request->early_termination_penalty ?? $settlement->early_termination_penalty ?? 0,
                    'overstay_daily_rate' => $request->overstay_daily_rate,
                    'damage_deductions' => $request->damage_deductions ?? $settlement->damage_deductions,
                    'cleaning_charges' => $request->cleaning_charges ?? $settlement->cleaning_charges,
                    'inspection_deductions' => $request->inspection_deductions ?? $settlement->inspection_deductions,
                    'other_deductions' => $request->other_deductions ?? $settlement->other_deductions,
                    'utility_charges' => $request->utility_charges ?? $settlement->utility_charges,
                    'maintenance_charges' => $request->maintenance_charges ?? $settlement->maintenance_charges,
                    'bounced_cheque_penalties' => $request->bounced_cheque_penalties ?? $settlement->bounced_cheque_penalties,
                    'late_payment_penalties' => $request->late_payment_penalties ?? $settlement->late_payment_penalties,
                    'other_charges' => $request->other_charges ?? $settlement->other_charges,
                    'deduction_notes' => $request->deduction_notes ?? $settlement->deduction_notes,
                    'other_charges_notes' => $request->other_charges_notes ?? $settlement->other_charges_notes,
                    'internal_notes' => $request->internal_notes ?? $settlement->internal_notes,
                    'actual_move_out_date' => $actualMoveOutDate->format('Y-m-d'),
                ];

                $calculationResult = $this->settlementService->calculateSettlement(
                    $contract,
                    $actualMoveOutDate,
                    $additionalData
                );

                $settlement->update($calculationResult);
            } else {
                // Just update the provided fields without recalculation
                $updateData = $request->only([
                    'damage_deductions',
                    'cleaning_charges',
                    'inspection_deductions',
                    'other_deductions',
                    'utility_charges',
                    'maintenance_charges',
                    'bounced_cheque_penalties',
                    'late_payment_penalties',
                    'other_charges',
                    'early_termination_penalty',
                    'deduction_notes',
                    'other_charges_notes',
                    'internal_notes',
                    'status',
                ]);

                // Recalculate totals if charges/deductions changed
                if (array_intersect_key($updateData, array_flip([
                    'damage_deductions', 'cleaning_charges', 'inspection_deductions', 'other_deductions',
                    'utility_charges', 'maintenance_charges', 'bounced_cheque_penalties', 
                    'late_payment_penalties', 'other_charges', 'early_termination_penalty'
                ]))) {
                    $contract = Contract::with(['tenant', 'property', 'unit'])->findOrFail($settlement->contract_id);
                    $actualMoveOutDate = Carbon::parse($settlement->actual_move_out_date);
                    
                    $additionalData = [
                        'early_termination_penalty' => $updateData['early_termination_penalty'] ?? $settlement->early_termination_penalty ?? 0,
                        'overstay_daily_rate' => $settlement->overstay_daily_rate,
                        'damage_deductions' => $updateData['damage_deductions'] ?? $settlement->damage_deductions,
                        'cleaning_charges' => $updateData['cleaning_charges'] ?? $settlement->cleaning_charges,
                        'inspection_deductions' => $updateData['inspection_deductions'] ?? $settlement->inspection_deductions,
                        'other_deductions' => $updateData['other_deductions'] ?? $settlement->other_deductions,
                        'utility_charges' => $updateData['utility_charges'] ?? $settlement->utility_charges,
                        'maintenance_charges' => $updateData['maintenance_charges'] ?? $settlement->maintenance_charges,
                        'bounced_cheque_penalties' => $updateData['bounced_cheque_penalties'] ?? $settlement->bounced_cheque_penalties,
                        'late_payment_penalties' => $updateData['late_payment_penalties'] ?? $settlement->late_payment_penalties,
                        'other_charges' => $updateData['other_charges'] ?? $settlement->other_charges,
                        'deduction_notes' => $updateData['deduction_notes'] ?? $settlement->deduction_notes,
                        'other_charges_notes' => $updateData['other_charges_notes'] ?? $settlement->other_charges_notes,
                        'internal_notes' => $updateData['internal_notes'] ?? $settlement->internal_notes,
                        'actual_move_out_date' => $settlement->actual_move_out_date,
                    ];

                    $calculationResult = $this->settlementService->calculateSettlement(
                        $contract,
                        $actualMoveOutDate,
                        $additionalData
                    );

                    $settlement->update($calculationResult);
                } else {
                    $settlement->update($updateData);
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Settlement updated successfully',
                'settlement' => $settlement->load(['contract', 'tenant', 'property', 'unit']),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error updating settlement: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Get accounting preview for a settlement (before approval)
     */
    public function accountingPreview($id)
    {
        try {
            $settlement = FinalSettlement::with(['contract.property', 'contract.tenant'])->findOrFail($id);
            $contract = $settlement->contract;
            
            if (!$contract) {
                return response()->json(['error' => 'Contract not found'], 404);
            }

            $branchId = $this->accountingService->getBranchIdFromContract($contract);
            $moveOutDate = Carbon::parse($settlement->actual_move_out_date);

            // Get affected accounts
            $affectedAccounts = [];

            // 1. Security Deposit Refund
            if ($settlement->security_deposit_refund > 0) {
                $securityDepositAccount = $this->accountingService->getAccountByRole('SECURITY_DEPOSITS_PAYABLE', $branchId);
                $bankAccount = $this->accountingService->getAccountByRole('BANK', $branchId);
                
                if ($securityDepositAccount) {
                    $affectedAccounts[] = [
                        'account_id' => $securityDepositAccount->id,
                        'account_code' => $securityDepositAccount->account_code,
                        'account_name' => $securityDepositAccount->account_name,
                        'account_type' => 'liability',
                        'role' => 'SECURITY_DEPOSITS_PAYABLE',
                        'change_type' => 'decrease',
                        'amount' => $settlement->security_deposit_refund,
                        'description' => 'Security deposit refund to tenant'
                    ];
                }
                
                if ($bankAccount) {
                    $affectedAccounts[] = [
                        'account_id' => $bankAccount->id,
                        'account_code' => $bankAccount->account_code,
                        'account_name' => $bankAccount->account_name,
                        'account_type' => 'asset',
                        'role' => 'BANK',
                        'change_type' => 'decrease',
                        'amount' => $settlement->security_deposit_refund,
                        'description' => 'Payment to tenant'
                    ];
                }
            }

            // 2. Security Deposit Deductions
            if ($settlement->total_deductions > 0) {
                $securityDepositAccount = $this->accountingService->getAccountByRole('SECURITY_DEPOSITS_PAYABLE', $branchId);
                
                if ($securityDepositAccount) {
                    $affectedAccounts[] = [
                        'account_id' => $securityDepositAccount->id,
                        'account_code' => $securityDepositAccount->account_code,
                        'account_name' => $securityDepositAccount->account_name,
                        'account_type' => 'liability',
                        'role' => 'SECURITY_DEPOSITS_PAYABLE',
                        'change_type' => 'decrease',
                        'amount' => $settlement->total_deductions,
                        'description' => 'Security deposit deductions (damage, cleaning, etc.)'
                    ];
                }
            }

            // 3. Outstanding Rent & Charges
            if ($settlement->net_amount > 0) {
                $arAccount = $this->accountingService->getAccountByRole('ACCOUNTS_RECEIVABLE', $branchId);
                $rentalIncomeAccount = $this->accountingService->getAccountByRole('RENTAL_INCOME', $branchId);
                
                if ($arAccount) {
                    $affectedAccounts[] = [
                        'account_id' => $arAccount->id,
                        'account_code' => $arAccount->account_code,
                        'account_name' => $arAccount->account_name,
                        'account_type' => 'asset',
                        'role' => 'ACCOUNTS_RECEIVABLE',
                        'change_type' => 'increase',
                        'amount' => $settlement->net_amount,
                        'description' => 'Outstanding amount tenant owes'
                    ];
                }
                
                if ($rentalIncomeAccount && $settlement->rent_due > 0) {
                    $affectedAccounts[] = [
                        'account_id' => $rentalIncomeAccount->id,
                        'account_code' => $rentalIncomeAccount->account_code,
                        'account_name' => $rentalIncomeAccount->account_name,
                        'account_type' => 'revenue',
                        'role' => 'RENTAL_INCOME',
                        'change_type' => 'increase',
                        'amount' => $settlement->rent_due,
                        'description' => 'Outstanding rent due'
                    ];
                }
            }

            // 4. Penalties
            $totalPenalties = $settlement->early_termination_penalty + 
                            $settlement->overstay_charges + 
                            $settlement->late_payment_penalties + 
                            $settlement->bounced_cheque_penalties;
            
            if ($totalPenalties > 0) {
                $penaltyAccount = $this->accountingService->getAccountByRole('PENALTY_INCOME', $branchId);
                
                if ($penaltyAccount) {
                    $affectedAccounts[] = [
                        'account_id' => $penaltyAccount->id,
                        'account_code' => $penaltyAccount->account_code,
                        'account_name' => $penaltyAccount->account_name,
                        'account_type' => 'revenue',
                        'role' => 'PENALTY_INCOME',
                        'change_type' => 'increase',
                        'amount' => $totalPenalties,
                        'description' => 'Penalties and charges'
                    ];
                }
            }

            // 5. PDC Receivable - Future cheques that will be cancelled
            $futureCheques = Cheque::where('contract_id', $contract->id)
                ->where('due_date', '>', $moveOutDate->format('Y-m-d'))
                ->whereIn('status', ['new', 'submitted'])
                ->where('cheque_type', '!=', 'issued')
                ->get();
            
            $totalPDCAmount = $futureCheques->sum('amount');
            
            if ($totalPDCAmount > 0) {
                $pdcReceivableAccount = $this->accountingService->getAccountByRole('PDC_RECEIVABLE', $branchId);
                $unearnedRevenueAccount = $this->accountingService->getAccountByRole('UNEARNED_REVENUE', $branchId);
                
                if ($pdcReceivableAccount) {
                    $affectedAccounts[] = [
                        'account_id' => $pdcReceivableAccount->id,
                        'account_code' => $pdcReceivableAccount->account_code,
                        'account_name' => $pdcReceivableAccount->account_name,
                        'account_type' => 'asset',
                        'role' => 'PDC_RECEIVABLE',
                        'change_type' => 'decrease',
                        'amount' => $totalPDCAmount,
                        'description' => "PDC Receivable - {$futureCheques->count()} future cheque(s) will be cancelled"
                    ];
                }
                
                if ($unearnedRevenueAccount) {
                    $affectedAccounts[] = [
                        'account_id' => $unearnedRevenueAccount->id,
                        'account_code' => $unearnedRevenueAccount->account_code,
                        'account_name' => $unearnedRevenueAccount->account_name,
                        'account_type' => 'liability',
                        'role' => 'UNEARNED_REVENUE',
                        'change_type' => 'decrease',
                        'amount' => $totalPDCAmount,
                        'description' => 'Unearned Revenue - Reversal for cancelled PDCs'
                    ];
                }
            }

            // 6. VAT Refund - For commercial contracts with unpaid VAT
            if ($settlement->is_commercial && $settlement->vat_refund > 0) {
                $vatPayableAccount = $this->accountingService->getAccountByRole('VAT_PAYABLE', $branchId);
                $bankAccount = $this->accountingService->getAccountByRole('BANK', $branchId);
                
                if ($vatPayableAccount) {
                    $affectedAccounts[] = [
                        'account_id' => $vatPayableAccount->id,
                        'account_code' => $vatPayableAccount->account_code,
                        'account_name' => $vatPayableAccount->account_name,
                        'account_type' => 'liability',
                        'role' => 'VAT_PAYABLE',
                        'change_type' => 'decrease',
                        'amount' => $settlement->vat_refund,
                        'description' => 'VAT Payable - Refund for unpaid VAT on cancelled rent payments'
                    ];
                }
                
                if ($bankAccount) {
                    $affectedAccounts[] = [
                        'account_id' => $bankAccount->id,
                        'account_code' => $bankAccount->account_code,
                        'account_name' => $bankAccount->account_name,
                        'account_type' => 'asset',
                        'role' => 'BANK',
                        'change_type' => 'decrease',
                        'amount' => $settlement->vat_refund,
                        'description' => 'Bank - VAT refund payment to tenant'
                    ];
                }
            }
            // Show VAT note for commercial contracts even if no VAT refund yet
            elseif ($settlement->is_commercial) {
                // Add informational entry to show this is a commercial contract
                $vatPayableAccount = $this->accountingService->getAccountByRole('VAT_PAYABLE', $branchId);
                if ($vatPayableAccount) {
                    $affectedAccounts[] = [
                        'account_id' => $vatPayableAccount->id,
                        'account_code' => $vatPayableAccount->account_code,
                        'account_name' => $vatPayableAccount->account_name,
                        'account_type' => 'liability',
                        'role' => 'VAT_PAYABLE',
                        'change_type' => 'none',
                        'amount' => 0,
                        'description' => 'Commercial Contract - No VAT refund (no VAT cheques found)'
                    ];
                }
            }

            // 7. Owner Payable Impact (if contract has owner)
            $ownerImpact = null;
            if ($contract->owner_payable_account_id) {
                $ownerAccount = ChartOfAccount::find($contract->owner_payable_account_id);
                if ($ownerAccount) {
                    // Calculate owner's lost revenue from cancelled PDCs
                    $ownerLostRevenue = 0;
                    foreach ($futureCheques as $cheque) {
                        // Check if this cheque was for LANDLORD fees
                        $feeItem = \App\Models\FeeItem::where('name', $cheque->fee_item)->first();
                        if ($feeItem && $feeItem->belongs_to === 'LANDLORD') {
                            $ownerLostRevenue += $cheque->amount;
                        }
                    }
                    
                    if ($ownerLostRevenue > 0) {
                        $ownerImpact = [
                            'account_code' => $ownerAccount->account_code,
                            'account_name' => $ownerAccount->account_name,
                            'account_type' => 'liability',
                            'change_type' => 'decrease',
                            'amount' => $ownerLostRevenue,
                            'description' => "Owner's projected revenue reduced due to cancelled PDCs"
                        ];
                        $affectedAccounts[] = $ownerImpact;
                    }
                }
            }

            return response()->json([
                'success' => true,
                'settlement' => [
                    'id' => $settlement->id,
                    'settlement_number' => $settlement->settlement_number,
                    'contract_reference' => $settlement->contract_reference,
                    'tenant_name' => $settlement->tenant_name,
                    'net_amount' => $settlement->net_amount,
                    'payment_status' => $settlement->payment_status,
                    'is_commercial' => $settlement->is_commercial,
                    'vat_refund' => $settlement->vat_refund ?? 0,
                ],
                'affected_accounts' => $affectedAccounts,
                'pdc_details' => [
                    'future_cheques_count' => $futureCheques->count(),
                    'total_pdc_amount' => $totalPDCAmount,
                    'cheques' => $futureCheques->map(function($cheque) {
                        return [
                            'id' => $cheque->id,
                            'cheque_number' => $cheque->cheque_number,
                            'amount' => $cheque->amount,
                            'due_date' => $cheque->due_date,
                            'fee_item' => $cheque->fee_item,
                        ];
                    })
                ],
                'vat_details' => [
                    'is_commercial' => $settlement->is_commercial,
                    'total_vat_paid' => $settlement->total_vat_paid ?? 0,
                    'total_vat_unpaid' => $settlement->total_vat_unpaid ?? 0,
                    'vat_refund' => $settlement->vat_refund ?? 0,
                    'vat_breakdown' => $settlement->vat_breakdown ?? [],
                ],
                'owner_impact' => $ownerImpact,
            ]);
        } catch (\Exception $e) {
            Log::error('Error generating accounting preview: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Approve a settlement and create accounting entries
     */
    public function approve(Request $request, $id)
    {
        DB::beginTransaction();
        try {
            $settlement = FinalSettlement::with(['contract.property', 'contract.tenant'])->findOrFail($id);

            if ($settlement->status === 'APPROVED') {
                return response()->json(['error' => 'Settlement already approved'], 400);
            }

            $contract = $settlement->contract;
            if (!$contract) {
                throw new \Exception('Contract not found for settlement');
            }

            $branchId = $this->accountingService->getBranchIdFromContract($contract);
            $moveOutDate = Carbon::parse($settlement->actual_move_out_date);
            $settlementNumber = $settlement->settlement_number;
            $journalEntryIds = [];
            
            // Get manual account mappings from request (if provided)
            $accountMappings = $request->input('account_mappings', []);

            // Helper function to get account (manual override or default)
            $getAccount = function($role) use ($accountMappings, $branchId) {
                // Check if user manually selected an account for this role
                if (isset($accountMappings[$role]) && $accountMappings[$role]) {
                    $account = ChartOfAccount::find($accountMappings[$role]);
                    if ($account) {
                        return $account;
                    }
                }
                // Fall back to default account by role
                return $this->accountingService->getAccountByRole($role, $branchId);
            };

            // 1. Create journal entry for security deposit refund (if any)
            if ($settlement->security_deposit_refund > 0) {
                $securityDepositAccount = $getAccount('SECURITY_DEPOSITS_PAYABLE');
                $bankAccount = $getAccount('BANK');
                
                if ($securityDepositAccount && $bankAccount) {
                    $journalEntry = $this->accountingService->createJournalEntry(
                        'FINAL_SETTLEMENT',
                        (string) $settlement->id,
                        "Final Settlement {$settlementNumber} - Security Deposit Refund",
                        $moveOutDate->format('Y-m-d'),
                        $branchId
                    );
                    
                    $this->accountingService->addJournalEntryLine(
                        $journalEntry,
                        $securityDepositAccount,
                        $settlement->security_deposit_refund,
                        0,
                        "Security deposit refund - {$settlement->tenant_name}"
                    );
                    
                    $this->accountingService->addJournalEntryLine(
                        $journalEntry,
                        $bankAccount,
                        0,
                        $settlement->security_deposit_refund,
                        "Payment to tenant - {$settlement->tenant_name}"
                    );
                    
                    $journalEntry->post();
                    $journalEntryIds[] = $journalEntry->id;
                }
            }

            // 2. Create journal entry for security deposit deductions
            if ($settlement->total_deductions > 0) {
                $securityDepositAccount = $getAccount('SECURITY_DEPOSITS_PAYABLE');
                $expenseAccount = $getAccount('GENERAL_EXPENSES')
                    ?? ChartOfAccount::where('account_code', '5040')->first(); // Maintenance/Repair expense
                
                if ($securityDepositAccount && $expenseAccount) {
                    $journalEntry = $this->accountingService->createJournalEntry(
                        'FINAL_SETTLEMENT',
                        (string) $settlement->id,
                        "Final Settlement {$settlementNumber} - Security Deposit Deductions",
                        $moveOutDate->format('Y-m-d'),
                        $branchId
                    );
                    
                    $this->accountingService->addJournalEntryLine(
                        $journalEntry,
                        $expenseAccount,
                        $settlement->total_deductions,
                        0,
                        "Deductions from security deposit - {$settlement->tenant_name}"
                    );
                    
                    $this->accountingService->addJournalEntryLine(
                        $journalEntry,
                        $securityDepositAccount,
                        0,
                        $settlement->total_deductions,
                        "Security deposit deductions applied"
                    );
                    
                    $journalEntry->post();
                    $journalEntryIds[] = $journalEntry->id;
                }
            }

            // 3. Create journal entry for outstanding rent and charges
            // Only create if there are actual charges (not just net amount after credits)
            $totalCharges = $settlement->rent_due + 
                          $settlement->early_termination_penalty + 
                          $settlement->overstay_charges + 
                          $settlement->late_payment_penalties + 
                          $settlement->bounced_cheque_penalties +
                          $settlement->utility_charges + 
                          $settlement->maintenance_charges + 
                          $settlement->other_charges;
            
            if ($totalCharges > 0) {
                $arAccount = $getAccount('ACCOUNTS_RECEIVABLE');
                $rentalIncomeAccount = $getAccount('RENTAL_INCOME');
                $penaltyAccount = $getAccount('PENALTY_INCOME');
                
                if (!$arAccount) {
                    throw new \Exception("Accounts Receivable account not found for branch {$branchId}");
                }
                
                // Calculate credit amounts
                $rentalAndOtherCharges = $settlement->rent_due + 
                                        $settlement->utility_charges + 
                                        $settlement->maintenance_charges + 
                                        $settlement->other_charges;
                
                $totalPenalties = $settlement->early_termination_penalty + 
                                $settlement->overstay_charges + 
                                $settlement->late_payment_penalties + 
                                $settlement->bounced_cheque_penalties;
                
                // Ensure we have accounts for all credits - try fallback if branch-specific not found
                if ($rentalAndOtherCharges > 0 && !$rentalIncomeAccount) {
                    // Try to find account without branch restriction
                    $rentalIncomeAccount = ChartOfAccount::where('account_code', '4010')
                        ->where('is_active', true)
                        ->first();
                    
                    if (!$rentalIncomeAccount) {
                        Log::error("Rental Income account (4010) not found in chart of accounts", [
                            'branch_id' => $branchId,
                            'settlement_id' => $settlement->id
                        ]);
                        throw new \Exception("Rental Income account (4010) not found. Please ensure the account exists in Chart of Accounts.");
                    }
                    
                    Log::warning("Using Rental Income account without branch restriction", [
                        'account_id' => $rentalIncomeAccount->id,
                        'branch_id' => $branchId
                    ]);
                }
                
                if ($totalPenalties > 0 && !$penaltyAccount) {
                    // Try to find account without branch restriction
                    $penaltyAccount = ChartOfAccount::where('account_code', '4060')
                        ->where('is_active', true)
                        ->first();
                    
                    if (!$penaltyAccount) {
                        Log::error("Penalty Income account (4060) not found in chart of accounts", [
                            'branch_id' => $branchId,
                            'settlement_id' => $settlement->id
                        ]);
                        throw new \Exception("Penalty Income account (4060) not found. Please ensure the account exists in Chart of Accounts.");
                    }
                    
                    Log::warning("Using Penalty Income account without branch restriction", [
                        'account_id' => $penaltyAccount->id,
                        'branch_id' => $branchId
                    ]);
                }
                
                // Verify credits add up to total charges
                $totalCredits = $rentalAndOtherCharges + $totalPenalties;
                if (abs($totalCredits - $totalCharges) > 0.01) {
                    throw new \Exception("Charges don't balance: Total Charges = {$totalCharges}, Credits = {$totalCredits}");
                }
                
                $journalEntry = $this->accountingService->createJournalEntry(
                    'FINAL_SETTLEMENT',
                    (string) $settlement->id,
                    "Final Settlement {$settlementNumber} - Outstanding Amount",
                    $moveOutDate->format('Y-m-d'),
                    $branchId
                );
                
                // Debit Accounts Receivable for total charges
                $this->accountingService->addJournalEntryLine(
                    $journalEntry,
                    $arAccount,
                    $totalCharges,
                    0,
                    "Outstanding amount - {$settlement->tenant_name}"
                );
                
                // Credit Rental Income (for rent due and other charges)
                if ($rentalAndOtherCharges > 0) {
                    $this->accountingService->addJournalEntryLine(
                        $journalEntry,
                        $rentalIncomeAccount,
                        0,
                        $rentalAndOtherCharges,
                        "Outstanding rent and charges - {$settlement->tenant_name}"
                    );
                }
                
                // Credit Penalty Income (for penalties)
                if ($totalPenalties > 0) {
                    $this->accountingService->addJournalEntryLine(
                        $journalEntry,
                        $penaltyAccount,
                        0,
                        $totalPenalties,
                        "Penalties and charges - {$settlement->tenant_name}"
                    );
                }
                
                // Verify balance before posting
                $journalEntry->refresh();
                if (!$journalEntry->isBalanced()) {
                    throw new \Exception("Journal entry is not balanced. Debit: {$journalEntry->total_debit}, Credit: {$journalEntry->total_credit}");
                }
                
                $journalEntry->post();
                $journalEntryIds[] = $journalEntry->id;
            }

            // 4. Cancel future PDCs and reverse accounting entries
            $futureCheques = Cheque::where('contract_id', $contract->id)
                ->where('due_date', '>', $moveOutDate->format('Y-m-d'))
                ->whereIn('status', ['new', 'submitted'])
                ->where('cheque_type', '!=', 'issued')
                ->get();
            
            $cancelledPDCIds = [];
            foreach ($futureCheques as $cheque) {
                try {
                    // Cancel the cheque
                    $cheque->update([
                        'status' => 'cancelled',
                        'cancel_reason' => "Contract terminated early - Final Settlement {$settlementNumber}",
                        'cancel_notes' => "Automatically cancelled due to final settlement on {$moveOutDate->format('Y-m-d')}",
                        'status_updated_by' => Auth::id(),
                        'status_updated_at' => now(),
                    ]);
                    
                    // Reverse PDC accounting entry if it exists
                    $pdcEntry = \App\Models\JournalEntry::where('source_type', 'PDC_RECEIVED')
                        ->where('source_id', $cheque->id)
                        ->where('is_posted', true)
                        ->first();
                    
                    if ($pdcEntry) {
                        $reversalEntry = $this->accountingService->reversePDCReceived(
                            $cheque,
                            "Contract terminated early - Final Settlement {$settlementNumber}"
                        );
                        if ($reversalEntry) {
                            $journalEntryIds[] = $reversalEntry->id;
                        }
                    }
                    
                    $cancelledPDCIds[] = $cheque->id;
                } catch (\Exception $e) {
                    Log::error("Failed to cancel PDC {$cheque->id} during settlement approval", [
                        'cheque_id' => $cheque->id,
                        'error' => $e->getMessage()
                    ]);
                    // Continue with other cheques even if one fails
                }
            }

            // 5. Create journal entry for VAT refund (commercial contracts only)
            if ($settlement->is_commercial && $settlement->vat_refund > 0) {
                $vatPayableAccount = $getAccount('VAT_PAYABLE');
                $bankAccount = $getAccount('BANK');
                
                if ($vatPayableAccount && $bankAccount) {
                    Log::info("Creating VAT refund journal entry", [
                        'settlement_id' => $settlement->id,
                        'vat_refund' => $settlement->vat_refund,
                        'vat_payable_account' => $vatPayableAccount->account_code,
                        'bank_account' => $bankAccount->account_code,
                    ]);
                    
                    $journalEntry = $this->accountingService->createJournalEntry(
                        'FINAL_SETTLEMENT',
                        (string) $settlement->id,
                        "Final Settlement {$settlementNumber} - VAT Refund",
                        $moveOutDate->format('Y-m-d'),
                        $branchId
                    );
                    
                    // Debit: VAT Payable (decrease liability)
                    $this->accountingService->addJournalEntryLine(
                        $journalEntry,
                        $vatPayableAccount,
                        $settlement->vat_refund,
                        0,
                        "VAT refund on unpaid future VAT payments - {$settlement->tenant_name}"
                    );
                    
                    // Credit: Bank (cash out)
                    $this->accountingService->addJournalEntryLine(
                        $journalEntry,
                        $bankAccount,
                        0,
                        $settlement->vat_refund,
                        "VAT refund payment to tenant - {$settlement->tenant_name}"
                    );
                    
                    // Check if balanced
                    $totalDebits = $journalEntry->lines()->sum('debit_amount');
                    $totalCredits = $journalEntry->lines()->sum('credit_amount');
                    
                    if (abs($totalDebits - $totalCredits) < 0.01) {
                        $journalEntry->post();
                        $journalEntryIds[] = $journalEntry->id;
                        
                        Log::info("VAT refund journal entry posted successfully", [
                            'journal_entry_id' => $journalEntry->id,
                            'total_debits' => $totalDebits,
                            'total_credits' => $totalCredits,
                        ]);
                    } else {
                        throw new \Exception("VAT refund journal entry is not balanced. Debits: {$totalDebits}, Credits: {$totalCredits}");
                    }
                } else {
                    $missingAccounts = [];
                    if (!$vatPayableAccount) $missingAccounts[] = 'VAT_PAYABLE';
                    if (!$bankAccount) $missingAccounts[] = 'BANK';
                    
                    Log::warning("Cannot create VAT refund entry - missing accounts", [
                        'settlement_id' => $settlement->id,
                        'missing_accounts' => $missingAccounts,
                    ]);
                }
            }

            // 6. Update settlement status
            $settlement->update([
                'status' => 'APPROVED',
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);

            // 7. Automatically terminate the contract and change unit status to vacant
            if ($contract && !$contract->isTerminated()) {
                try {
                    $terminated = $contract->terminate(
                        "Automatically terminated due to final settlement approval: {$settlementNumber}",
                        Auth::id()
                    );
                    
                    if ($terminated) {
                        Log::info("Contract automatically terminated after settlement approval", [
                            'contract_id' => $contract->id,
                            'contract_reference' => $contract->reference,
                            'settlement_number' => $settlementNumber,
                            'unit_mode' => $contract->unit_mode,
                        ]);

                        // Create audit log entry for automatic contract termination
                        try {
                            DB::table('contract_audit_logs')->insert([
                                'contract_id' => $contract->id,
                                'log_date' => now()->toDateString(),
                                'log_time' => now()->toTimeString(),
                                'user_role' => 'System',
                                'user_name' => auth()->user()->name ?? 'System',
                                'action' => 'CONTRACT_AUTO_TERMINATED',
                                'details' => "Contract automatically terminated due to final settlement approval: {$settlementNumber}",
                                'references' => json_encode([$contract->reference, $contract->contract_id, $settlementNumber]),
                                'accounting_impact' => "Contract terminated, unit status changed to Vacant",
                                'category' => 'CONTRACT',
                                'is_system_generated' => true,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        } catch (\Exception $auditError) {
                            Log::error('Audit log creation error for auto-termination: ' . $auditError->getMessage());
                        }
                    }
                } catch (\Exception $terminationError) {
                    Log::error('Failed to auto-terminate contract after settlement approval: ' . $terminationError->getMessage(), [
                        'contract_id' => $contract->id,
                        'settlement_id' => $settlement->id,
                    ]);
                    // Don't fail the approval if termination fails - log it for manual intervention
                }
            }

            // Store journal entry IDs in settlement metadata (if you add a metadata/json field)
            // For now, we'll log them
            Log::info("Final settlement approved with journal entries", [
                'settlement_id' => $settlement->id,
                'settlement_number' => $settlementNumber,
                'journal_entry_ids' => $journalEntryIds,
                'cancelled_pdc_ids' => $cancelledPDCIds,
                'contract_terminated' => $contract && $contract->isTerminated(),
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Settlement approved and accounting entries created successfully',
                'settlement' => $settlement->load(['contract', 'tenant', 'property', 'unit', 'approver']),
                'accounting' => [
                    'journal_entries_created' => count($journalEntryIds),
                    'journal_entry_ids' => $journalEntryIds,
                    'pdcs_cancelled' => count($cancelledPDCIds),
                    'cancelled_pdc_ids' => $cancelledPDCIds,
                ],
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error approving settlement: ' . $e->getMessage(), [
                'settlement_id' => $id,
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Delete a settlement
     */
    public function destroy($id)
    {
        DB::beginTransaction();
        try {
            $settlement = FinalSettlement::findOrFail($id);

            // Don't allow deletion of approved settlements
            if ($settlement->isApproved()) {
                return response()->json([
                    'error' => 'Cannot delete approved settlement'
                ], 403);
            }

            $settlement->delete();
            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Settlement deleted successfully',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error deleting settlement: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Get contract details for settlement calculation
     */
    public function getContractDetails($contractId)
    {
        try {
            $contract = Contract::with([
                'tenant',
                'property',
                'unit',
                'financialVouchers' => function ($query) {
                    $query->where('voucher_type', 'RECEIPT')
                        ->whereIn('approval_status', ['APPROVED'])
                        ->whereIn('status', ['POSTED', 'PAID']);
                }
            ])->findOrFail($contractId);

            // Calculate total rent paid (from vouchers and cleared cheques)
            $rentPaid = $contract->financialVouchers->sum('amount');
            
            // Also include cleared cheques
            $clearedCheques = \App\Models\Cheque::where('contract_id', $contract->id)
                ->where('status', 'cleared')
                ->where('cheque_type', '!=', 'issued')
                ->sum('amount');
            
            $rentPaid += $clearedCheques;
            
            // Fallback to contract's total_rent_paid if no vouchers/cheques found
            if ($rentPaid <= 0 && !empty($contract->total_rent_paid)) {
                $rentPaid = (float) $contract->total_rent_paid;
            }

            return response()->json([
                'success' => true,
                'contract' => [
                    'id' => $contract->id,
                    'contract_reference' => $contract->contract_id,
                    'tenant' => $contract->tenant,
                    'property' => $contract->property,
                    'unit' => $contract->unit,
                    'start_date' => $contract->start_date,
                    'end_date' => $contract->end_date,
                    'rent_amount' => $contract->rent_amount,
                    'security_deposit' => $contract->security_deposit,
                    'total_rent_paid' => $rentPaid,
                    'rent_paid' => $rentPaid,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching contract details: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 404);
        }
    }

    /**
     * Get settlement HTML for PDF generation
     */
    public function downloadHtml($id)
    {
        try {
            $settlement = FinalSettlement::with([
                'contract.tenant',
                'contract.property',
                'contract.unit',
                'tenant',
                'property',
                'unit',
                'creator',
                'approver'
            ])->findOrFail($id);

            // Render the HTML view
            $html = view('pdfs.final-settlement', [
                'settlement' => $settlement
            ])->render();

            return response($html, 200)
                ->header('Content-Type', 'text/html; charset=UTF-8');
        } catch (\Exception $e) {
            Log::error('Error generating settlement HTML: ' . $e->getMessage(), [
                'settlement_id' => $id,
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json(['error' => 'Failed to generate HTML: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Download settlement as PDF
     */
    public function download($id)
    {
        try {
            $settlement = FinalSettlement::with([
                'contract.tenant',
                'contract.property',
                'tenant',
                'property',
                'unit',
                'creator',
                'approver'
            ])->findOrFail($id);

            // Generate PDF using DomPDF
            $options = new Options();
            $options->set('isRemoteEnabled', true);
            $options->set('isHtml5ParserEnabled', true);
            $options->set('defaultFont', 'DejaVu Sans'); // Supports Arabic
            
            $dompdf = new Dompdf($options);
            
            // Render the view
            $html = view('pdfs.final-settlement', [
                'settlement' => $settlement
            ])->render();
            
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();

            $filename = $settlement->settlement_number . '_Final_Settlement.pdf';

            return response($dompdf->output(), 200)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
        } catch (\Exception $e) {
            Log::error('Error generating settlement PDF: ' . $e->getMessage(), [
                'settlement_id' => $id,
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json(['error' => 'Failed to generate PDF: ' . $e->getMessage()], 500);
        }
    }
}

