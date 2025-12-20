<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ContractViewController extends Controller
{
    /**
     * Get contract overview with tenant and contract details
     */
    public function show($id): JsonResponse
    {
        try {
            // Use direct database query to avoid model relationship issues
            $contract = \DB::table('contracts')->where('id', $id)->first();
            
            if (!$contract) {
                return response()->json([
                    'success' => false,
                    'message' => 'Contract not found'
                ], 404);
            }

            // Get all contracts for the same tenant
            $tenantContracts = \DB::table('contracts')
                ->where('tenant_id', $contract->tenant_id)
                ->select('id', 'reference', 'property_name', 'unit_number', 'rent_amount', 
                        'security_deposit', 'administration_fees', 'start_date', 'end_date', 
                        'payment_frequency', 'number_of_installments', 'property_type', 
                        'vat_percent', 'status')
                ->orderBy('created_at', 'desc')
                ->get();

            // Format tenant data
            $tenantData = [
                'id' => $contract->tenant_id,
                'name' => $contract->tenant_name,
                'email' => $contract->tenant_email ?? '',
                'phone' => $contract->tenant_contact ?? '',
                'whatsapp' => $contract->tenant_contact ?? '',
            ];

            // Format contracts to camelCase for frontend
            $formattedContracts = $tenantContracts->map(function ($item) {
                return [
                    'id' => $item->id,
                    'reference' => $item->reference,
                    'propertyName' => $item->property_name,
                    'unitNumber' => $item->unit_number,
                    'rentAmount' => (float)$item->rent_amount,
                    'securityDeposit' => (float)$item->security_deposit,
                    'administrationFees' => (float)$item->administration_fees,
                    'startDate' => $item->start_date,
                    'endDate' => $item->end_date,
                    'paymentFrequency' => $item->payment_frequency,
                    'numberOfInstallments' => $item->number_of_installments,
                    'propertyType' => $item->property_type,
                    'vatPercent' => $item->vat_percent,
                    'status' => $item->status,
                ];
            });

            // Calculate contract summary
            $activeContracts = $tenantContracts->where('status', 'ACTIVE')->count();
            $totalAnnualRent = $tenantContracts->sum('rent_amount');

            return response()->json([
                'success' => true,
                'data' => [
                    'tenant' => $tenantData,
                    'contracts' => $formattedContracts,
                    'summary' => [
                        'totalContracts' => $tenantContracts->count(),
                        'activeContracts' => $activeContracts,
                        'totalAnnualRent' => $totalAnnualRent,
                    ],
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch contract details',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get payment plan with installments merged with cheque details, plus other fees
     */
    public function getPaymentPlan($id): JsonResponse
    {
        try {
            $contract = Contract::findOrFail($id);

            // Parse installment schedule and cheque details from JSON
            $installmentSchedule = is_string($contract->installment_schedule) 
                ? json_decode($contract->installment_schedule, true) 
                : $contract->installment_schedule;
                
            $chequeDetails = is_string($contract->cheque_details) 
                ? json_decode($contract->cheque_details, true) 
                : $contract->cheque_details;

            // Merge installment schedule with cheque details
            $installments = [];
            $serialNo = 1;
            
            if (is_array($installmentSchedule)) {
                foreach ($installmentSchedule as $index => $schedule) {
                    $cheque = isset($chequeDetails[$index]) ? $chequeDetails[$index] : null;
                    
                    $installments[] = [
                        'serialNo' => $serialNo++,
                        'receipt' => $contract->reference, // Receipt number is contract reference
                        'feeItem' => $this->getOrdinalNumber($index + 1) . ' Installment',
                        'chequeNumber' => $cheque['cheque_number'] ?? null,
                        'accountNumber' => $cheque['account_number'] ?? null,
                        'bankName' => $cheque['bank_name'] ?? null,
                        'typeOfPayment' => $cheque['payment_type'] ?? 'Cheque',
                        'amount' => $schedule['amount'] ?? 0,
                        'dueDate' => $schedule['dueDate'] ?? $schedule['due_date'] ?? null,
                        'paid' => $cheque['paid'] ?? false,
                        'periodFrom' => $schedule['periodFrom'] ?? $schedule['period_from'] ?? null,
                        'periodTo' => $schedule['periodTo'] ?? $schedule['period_to'] ?? null,
                    ];
                }
            }

            // Add other fees if they exist
            if ($contract->security_deposit > 0) {
                $installments[] = [
                    'serialNo' => $serialNo++,
                    'receipt' => $contract->reference,
                    'feeItem' => 'Security Deposit',
                    'chequeNumber' => null,
                    'accountNumber' => null,
                    'bankName' => null,
                    'typeOfPayment' => 'Cheque',
                    'amount' => $contract->security_deposit,
                    'dueDate' => $contract->start_date,
                    'paid' => false,
                    'periodFrom' => null,
                    'periodTo' => null,
                ];
            }

            if ($contract->administration_fees > 0) {
                $installments[] = [
                    'serialNo' => $serialNo++,
                    'receipt' => $contract->reference,
                    'feeItem' => 'Administration Fees',
                    'chequeNumber' => null,
                    'accountNumber' => null,
                    'bankName' => null,
                    'typeOfPayment' => 'Cheque',
                    'amount' => $contract->administration_fees,
                    'dueDate' => $contract->start_date,
                    'paid' => false,
                    'periodFrom' => null,
                    'periodTo' => null,
                ];
            }

            if ($contract->parking_fees > 0) {
                $installments[] = [
                    'serialNo' => $serialNo++,
                    'receipt' => $contract->reference,
                    'feeItem' => 'Parking Fees',
                    'chequeNumber' => null,
                    'accountNumber' => null,
                    'bankName' => null,
                    'typeOfPayment' => 'Cheque',
                    'amount' => $contract->parking_fees,
                    'dueDate' => $contract->start_date,
                    'paid' => false,
                    'periodFrom' => null,
                    'periodTo' => null,
                ];
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'contract' => [
                        'id' => $contract->id,
                        'reference' => $contract->reference,
                        'property_name' => $contract->property_name,
                        'unit_number' => $contract->unit_number,
                        'rent_amount' => $contract->rent_amount,
                        'security_deposit' => $contract->security_deposit,
                        'administration_fees' => $contract->administration_fees,
                        'start_date' => $contract->start_date,
                        'end_date' => $contract->end_date,
                        'payment_frequency' => $contract->payment_frequency,
                        'number_of_installments' => $contract->number_of_installments,
                        'property_type' => $contract->property_type,
                        'vat_percent' => $contract->vat_percent,
                        'status' => $contract->status,
                    ],
                    'installments' => $installments,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch payment plan',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get contract history (invoices and comments)
     */
    public function getHistory($id): JsonResponse
    {
        try {
            // Use direct database query to avoid model issues
            $history = DB::table('contract_history')
                ->where('contract_id', $id)
                ->orderBy('transaction_date', 'desc')
                ->orderBy('created_at', 'desc')
                ->get();

            // Separate into invoices and comments
            $invoices = $history->where('type', 'INVOICE');
            $comments = $history->whereIn('type', ['COMMENT', 'NOTE']);

            // Prepare invoices array 
            $invoicesList = [];
            
            // Add invoices from history
            foreach ($invoices as $item) {
                $invoicesList[] = [
                    'id' => $item->reference_number,
                    'date' => $item->transaction_date ? $item->transaction_date : null,
                    'cheque' => $item->cheque_number,
                    'amount' => (float)($item->amount ?? 0),
                    'url' => $item->url ?? '#',
                    'type' => 'Invoice',
                ];
            }

            // Prepare comments array
            $commentsList = [];
            foreach ($comments as $item) {
                $commentsList[] = [
                    'date' => $item->created_at ? $item->created_at : date('Y-m-d'),
                    'user' => $item->user_name ?? 'System',
                    'note' => $item->note,
                ];
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'invoices' => $invoicesList,
                    'comments' => $commentsList,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch contract history',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get audit log
     */
    public function getAuditLog($id): JsonResponse
    {
        try {
            // Use direct database query to avoid model issues
            $auditLogs = DB::table('contract_audit_logs')
                ->where('contract_id', $id)
                ->orderBy('log_date', 'desc')
                ->orderBy('log_time', 'desc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $auditLogs->map(function ($log) {
                    return [
                        'id' => 'AL-' . str_pad($log->id, 3, '0', STR_PAD_LEFT),
                        'date' => $log->log_date,
                        'time' => $log->log_time,
                        'userRole' => $log->user_role,
                        'userName' => $log->user_name,
                        'action' => $log->action,
                        'details' => $log->details,
                        'references' => $log->references ?? [],
                        'accountingImpact' => $log->accounting_impact,
                        'category' => $log->category,
                        'isSystemGenerated' => $log->is_system_generated,
                    ];
                }),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch audit log',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Add comment to contract history
     */
    public function addComment(Request $request, $id): JsonResponse
    {
        try {
            $request->validate([
                'note' => 'required|string',
            ]);

            // Use direct database insert to avoid model issues
            $commentId = DB::table('contract_history')->insertGetId([
                'contract_id' => $id,
                'type' => 'COMMENT',
                'note' => $request->note,
                'user_name' => auth()->user()->name ?? 'Current User',
                'transaction_date' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Comment added successfully',
                'data' => [
                    'id' => $commentId,
                    'date' => now(),
                    'user' => auth()->user()->name ?? 'Current User',
                    'note' => $request->note,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to add comment',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Generate installments from contract data
     */
    private function generateInstallmentsFromContract(Contract $contract): array
    {
        $installments = [];
        $schedule = is_string($contract->installment_schedule) 
            ? json_decode($contract->installment_schedule, true) 
            : $contract->installment_schedule;

        if (is_array($schedule)) {
            foreach ($schedule as $index => $item) {
                $installments[] = [
                    'id' => 'temp-' . ($index + 1),
                    'serialNo' => $index + 1,
                    'feeItem' => $this->getOrdinalNumber($index + 1) . ' Installment',
                    'dueDate' => $item['dueDate'] ?? $item['due_date'] ?? date('Y-m-d'),
                    'amount' => $item['amount'] ?? 0,
                    'vatAmount' => 0,
                    'periodFrom' => $item['periodFrom'] ?? $item['period_from'] ?? date('Y-m-d'),
                    'periodTo' => $item['periodTo'] ?? $item['period_to'] ?? date('Y-m-d'),
                    'status' => 'PENDING',
                    'lastUpdated' => null,
                    'updatedBy' => null,
                ];
            }
        }

        return $installments;
    }

    /**
     * Get ordinal number (1st, 2nd, 3rd, etc.)
     */
    private function getOrdinalNumber(int $number): string
    {
        if ($number === 1) return '1st';
        if ($number === 2) return '2nd';
        if ($number === 3) return '3rd';
        return $number . 'th';
    }
}

