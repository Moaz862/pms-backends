<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\FinalSettlement;
use App\Services\SettlementCalculationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class FinalSettlementController extends Controller
{
    protected $settlementService;

    public function __construct(SettlementCalculationService $settlementService)
    {
        $this->settlementService = $settlementService;
    }

    /**
     * Get all final settlements with filters
     */
    public function index(Request $request)
    {
        try {
            $query = FinalSettlement::with([
                'contract',
                'tenant',
                'property',
                'unit',
                'creator',
                'approver'
            ]);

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

            // Save settlement
            $settlement = $this->settlementService->saveSettlement(
                $contract,
                $calculationResult,
                Auth::id()
            );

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
     * Approve a settlement
     */
    public function approve(Request $request, $id)
    {
        DB::beginTransaction();
        try {
            $settlement = FinalSettlement::findOrFail($id);

            if ($settlement->status === 'APPROVED') {
                return response()->json(['error' => 'Settlement already approved'], 400);
            }

            $settlement->update([
                'status' => 'APPROVED',
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Settlement approved successfully',
                'settlement' => $settlement->load(['contract', 'tenant', 'property', 'unit', 'approver']),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error approving settlement: ' . $e->getMessage());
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

            // Calculate total rent paid
            $rentPaid = $contract->financialVouchers->sum('amount');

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
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching contract details: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 404);
        }
    }

    /**
     * Download settlement as PDF
     */
    public function download($id)
    {
        try {
            $settlement = FinalSettlement::with([
                'contract',
                'tenant',
                'property',
                'unit',
                'creator',
                'approver'
            ])->findOrFail($id);

            // Generate PDF using DomPDF or similar
            $pdf = \PDF::loadView('pdfs.final-settlement', [
                'settlement' => $settlement
            ]);

            $filename = $settlement->settlement_number . '_Final_Settlement.pdf';

            return $pdf->download($filename);
        } catch (\Exception $e) {
            Log::error('Error generating settlement PDF: ' . $e->getMessage());
            return response()->json(['error' => 'Failed to generate PDF: ' . $e->getMessage()], 500);
        }
    }
}

