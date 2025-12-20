<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Models\Property;
use App\Models\Contract;
use App\Models\FinancialVoucher;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\Payable;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OwnerSettlementController extends Controller
{
    /**
     * Get all owner payables (properties with outstanding balances owed to owners).
     */
    public function getOwnerPayables(Request $request): JsonResponse
    {
        try {
            // Get all owner payable accounts under 2030
            $ownerPayablesParent = ChartOfAccount::where('account_code', '2030')->first();
            
            if (!$ownerPayablesParent) {
                return response()->json([
                    'success' => false,
                    'message' => 'Owner Payables parent account not found. Please run seeders.'
                ], 404);
            }

            // Get all child accounts (individual owner accounts)
            $ownerAccounts = ChartOfAccount::where('parent_account_id', $ownerPayablesParent->id)
                ->where('is_active', true)
                ->get();

            $payables = [];

            foreach ($ownerAccounts as $account) {
                // Extract property name and owner name from account name
                // Format: "Property Name - Owner Name"
                $accountNameParts = explode(' - ', $account->account_name);
                $propertyName = isset($accountNameParts[0]) ? $accountNameParts[0] : $account->account_name;
                $ownerName = isset($accountNameParts[1]) ? $accountNameParts[1] : 'Unknown';

                // Try to find the actual property by name
                $property = Property::where('name', $propertyName)
                    ->with('owner')
                    ->first();

                // If property not found by exact name, try to find by contract
                if (!$property) {
                    $contract = Contract::where('owner_payable_account_id', $account->id)
                        ->with('property.owner')
                        ->first();
                    
                    if ($contract && $contract->property) {
                        $property = $contract->property;
                    }
                }

                // Skip if we still can't find the property
                if (!$property) {
                    // Log for debugging but still show the account
                    Log::info("Property not found for account: {$account->account_name}");
                    
                    // Create a minimal entry from account name
                    $payables[] = [
                        'id' => $account->id,
                        'property_id' => null,
                        'property_name' => $propertyName,
                        'owner_id' => null,
                        'owner_name' => $ownerName,
                        'owner_account_id' => $account->id,
                        'owner_account_code' => $account->account_code,
                        'owner_account_name' => $account->account_name,
                        'balance_owed' => abs($account->balance),
                        'last_payment_date' => null,
                        'receipts_count' => 0,
                        'total_receipts' => 0,
                    ];
                    continue;
                }

                // Get total receipts for this property/owner
                // This includes receipts that posted to owner account OR to Rental Income (fallback)
                try {
                    // First, get receipts that posted directly to this owner account
                    $directReceipts = DB::table('journal_entry_lines')
                        ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
                        ->where('journal_entry_lines.account_id', $account->id)
                        ->where('journal_entry_lines.credit_amount', '>', 0)
                        ->where('journal_entries.is_posted', true)
                        ->where('journal_entries.source_type', 'RECEIPT_VOUCHER')
                        ->selectRaw('COUNT(DISTINCT journal_entries.source_id) as receipts_count, 
                                     SUM(journal_entry_lines.credit_amount) as total_receipts')
                        ->first();
                    
                    // Also get receipts for this property that posted to Rental Income (4010) 
                    // when contract doesn't have owner_payable_account_id set
                    $rentalIncomeAccount = ChartOfAccount::where('account_code', '4010')->first();
                    $linkedReceipts = (object)['receipts_count' => 0, 'total_receipts' => 0];
                    
                    if ($rentalIncomeAccount) {
                        $linkedReceipts = DB::table('journal_entries')
                            ->join('financial_vouchers', function($join) {
                                $join->on('journal_entries.source_id', '=', 'financial_vouchers.id')
                                     ->where('journal_entries.source_type', '=', 'RECEIPT_VOUCHER');
                            })
                            ->leftJoin('contracts', 'financial_vouchers.contract_id', '=', 'contracts.id')
                            ->join('journal_entry_lines', function($join) use ($rentalIncomeAccount) {
                                $join->on('journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
                                     ->where('journal_entry_lines.account_id', '=', $rentalIncomeAccount->id)
                                     ->where('journal_entry_lines.credit_amount', '>', 0);
                            })
                            ->where('journal_entries.is_posted', true)
                            ->where(function($query) use ($property, $account) {
                                // Receipts for this property
                                $query->where(function($q) use ($property) {
                                    $q->where('contracts.property_id', $property->id)
                                      ->orWhere('financial_vouchers.property_name', $property->name);
                                })
                                // AND contract should be linked to this owner account (or has no owner account - fallback)
                                ->where(function($q) use ($account) {
                                    $q->where('contracts.owner_payable_account_id', $account->id)
                                      ->orWhereNull('contracts.owner_payable_account_id');
                                });
                            })
                            ->selectRaw('COUNT(DISTINCT journal_entries.source_id) as receipts_count, 
                                         SUM(journal_entry_lines.credit_amount) as total_receipts')
                            ->first();
                    }
                    
                    // Combine both results (sum them since receipts post to either owner account OR Rental Income, not both)
                    $receiptsData = (object)[
                        'receipts_count' => ($directReceipts->receipts_count ?? 0) + ($linkedReceipts->receipts_count ?? 0),
                        'total_receipts' => ($directReceipts->total_receipts ?? 0) + ($linkedReceipts->total_receipts ?? 0)
                    ];
                } catch (\Exception $e) {
                    Log::warning('Error counting receipts for owner account', [
                        'account_id' => $account->id,
                        'property_id' => $property->id ?? null,
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString()
                    ]);
                    $receiptsData = (object)[
                        'receipts_count' => 0,
                        'total_receipts' => 0
                    ];
                }

                // Get last payment date
                $lastPayment = Payable::where('payment_for', 'OWNER_PAYMENTS')
                    ->where('credit_account_id', $account->id)
                    ->orderBy('payment_date', 'desc')
                    ->first();

                $payables[] = [
                    'id' => $account->id,
                    'property_id' => $property->id,
                    'property_name' => $property->name,
                    'owner_id' => $property->owner_id,
                    'owner_name' => $property->owner ? $property->owner->name : $ownerName,
                    'owner_account_id' => $account->id,
                    'owner_account_code' => $account->account_code,
                    'owner_account_name' => $account->account_name,
                    'balance_owed' => abs($account->balance ?? 0), // Credit balance is owed to owner
                    'last_payment_date' => $lastPayment ? $lastPayment->payment_date : null,
                    'receipts_count' => $receiptsData ? ($receiptsData->receipts_count ? $receiptsData->receipts_count : 0) : 0,
                    'total_receipts' => $receiptsData ? ($receiptsData->total_receipts ? $receiptsData->total_receipts : 0) : 0,
                ];
            }

            // Filter by search term if provided
            if ($request->has('search')) {
                $searchTerm = strtolower($request->search);
                $payables = array_filter($payables, function($payable) use ($searchTerm) {
                    return str_contains(strtolower($payable['property_name']), $searchTerm) ||
                           str_contains(strtolower($payable['owner_name']), $searchTerm) ||
                           str_contains(strtolower($payable['owner_account_code']), $searchTerm);
                });
            }

            // Sort by balance owed (descending)
            usort($payables, function($a, $b) {
                return $b['balance_owed'] <=> $a['balance_owed'];
            });

            return response()->json([
                'success' => true,
                'data' => array_values($payables)
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to get owner payables', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve owner payables',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while retrieving owner payables. Please check the logs.',
                'debug' => config('app.debug') ? [
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'trace' => $e->getTraceAsString()
                ] : null
            ], 500);
        }
    }

    /**
     * Create a new owner settlement (payment to owner).
     */
    public function createSettlement(Request $request): JsonResponse
    {
        $request->validate([
            'property_id' => 'required|exists:properties,id',
            'owner_account_id' => 'required|exists:chart_of_accounts,id',
            'settlement_date' => 'required|date',
            'receipts_amount' => 'required|numeric|min:0',
            'commission_percent' => 'required|numeric|min:0|max:100',
            'commission_amount' => 'required|numeric|min:0',
            'other_deductions' => 'nullable|numeric|min:0',
            'net_payment' => 'required|numeric|min:0',
            'payment_method' => 'required|in:BANK_TRANSFER,CHEQUE,CASH',
            'payment_reference' => 'required|string',
            'bank_account' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        try {
            DB::beginTransaction();

            // Get property and owner account
            $property = Property::with('owner')->find($request->property_id);
            $ownerAccount = ChartOfAccount::find($request->owner_account_id);

            if (!$property || !$ownerAccount) {
                throw new \Exception('Property or owner account not found');
            }

            // Get the bank account to debit from (management bank account)
            $bankAccount = ChartOfAccount::where('account_code', 'LIKE', '1010%')
                ->where('is_active', true)
                ->first();

            if (!$bankAccount) {
                throw new \Exception('Bank account not found');
            }

            // Get Commission Income account (4440)
            $commissionAccount = ChartOfAccount::where('account_code', '4440')->first();
            if (!$commissionAccount) {
                throw new \Exception('Commission Income account (4440) not found');
            }

            // Generate settlement number
            $settlementNumber = 'SET-' . date('Ymd') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);

            // Map payment_method to payment_type (CHEQUE or CASH)
            $paymentType = 'CASH';
            if ($request->payment_method === 'CHEQUE') {
                $paymentType = 'CHEQUE';
            } elseif ($request->payment_method === 'BANK_TRANSFER') {
                $paymentType = 'CASH'; // Bank transfer is treated as CASH in payment_type
            }

            // Calculate journal entry totals
            $totalDebit = $request->receipts_amount; // Owner Payable debit
            $totalCredit = $request->commission_amount + $request->other_deductions + $request->net_payment; // Commission + Deductions + Bank credit

            // Create payment voucher
            $payable = Payable::create([
                'voucher_number' => Payable::generateVoucherNumber(),
                'receipt_number' => Payable::generateReceiptNumber(),
                'payment_for' => 'OWNER_PAYMENTS',
                'payment_date' => $request->settlement_date,
                'property_id' => $property->id,
                'contractor_id' => $property->owner_id, // Owner as contractor
                'amount' => $request->net_payment,
                'payment_type' => $paymentType,
                'cheque_number' => $request->payment_method === 'CHEQUE' ? $request->payment_reference : null,
                'bank_account' => $request->bank_account,
                'debit_account_id' => $ownerAccount->id, // Debit Owner Payable (reduce liability)
                'credit_account_id' => $bankAccount->id, // Credit Bank (reduce asset)
                'remarks' => "Owner settlement for {$property->name} - {$settlementNumber}. Payment Reference: {$request->payment_reference}. " . ($request->notes ? "Notes: {$request->notes}" : ""),
                'status' => 'PENDING', // Status enum only allows PENDING or PAID
                'approval_status' => 'PENDING_APPROVAL', // Use PENDING_APPROVAL instead of PENDING
                'created_by' => auth()->id() ? auth()->id() : 1,
                'branch_id' => $request->branch_id ? $request->branch_id : 1,
                'debit_amount' => $request->net_payment,
                'credit_amount' => $request->net_payment,
            ]);

            // Create journal entry with totals
            $journalEntry = JournalEntry::create([
                'entry_number' => 'JE-' . date('Ymd') . '-' . str_pad($payable->id, 6, '0', STR_PAD_LEFT),
                'entry_date' => $request->settlement_date,
                'source_type' => 'PAYMENT_VOUCHER',
                'source_id' => $payable->id,
                'description' => "Owner settlement - {$property->name}",
                'notes' => $request->notes,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'is_posted' => true,
                'posted_by' => auth()->id() ? auth()->id() : 1,
                'posted_date' => now(),
                'created_by' => auth()->id() ? auth()->id() : 1,
                'branch_id' => $request->branch_id ? $request->branch_id : 1,
            ]);

            // Journal entry lines:
            // 1. Debit Owner Payable (reduce liability owed to owner)
            $ownerName = ($property->owner && $property->owner->name) ? $property->owner->name : 'Owner';
            JournalEntryLine::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $ownerAccount->id,
                'account_code' => $ownerAccount->account_code,
                'account_name' => $ownerAccount->account_name,
                'debit_amount' => floatval($request->receipts_amount),
                'credit_amount' => 0,
                'description' => "Owner payment - {$ownerName}",
            ]);

            // 2. Credit Commission Income (record management commission)
            if ($request->commission_amount > 0) {
                JournalEntryLine::create([
                    'journal_entry_id' => $journalEntry->id,
                    'account_id' => $commissionAccount->id,
                    'account_code' => $commissionAccount->account_code,
                    'account_name' => $commissionAccount->account_name,
                    'debit_amount' => 0,
                    'credit_amount' => floatval($request->commission_amount),
                    'description' => "Management commission ({$request->commission_percent}%)",
                ]);
            }

            // 3. Credit Other Deductions (if any) - record as management income
            if ($request->other_deductions > 0) {
                // Use Admin Fees Income account for other deductions
                $adminFeesAccount = ChartOfAccount::where('account_code', '4410')->first();
                if ($adminFeesAccount) {
                    JournalEntryLine::create([
                        'journal_entry_id' => $journalEntry->id,
                        'account_id' => $adminFeesAccount->id,
                        'account_code' => $adminFeesAccount->account_code,
                        'account_name' => $adminFeesAccount->account_name,
                        'debit_amount' => 0,
                        'credit_amount' => floatval($request->other_deductions),
                        'description' => "Deductions: {$request->deduction_notes}",
                    ]);
                }
            }

            // 4. Credit Bank (reduce bank balance by net payment)
            $ownerName = ($property->owner && $property->owner->name) ? $property->owner->name : 'Owner';
            JournalEntryLine::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $bankAccount->id,
                'account_code' => $bankAccount->account_code,
                'account_name' => $bankAccount->account_name,
                'debit_amount' => 0,
                'credit_amount' => floatval($request->net_payment),
                'description' => "Payment to {$ownerName} - {$request->payment_method}",
            ]);

            // Update account balances
            $journalEntry->post();

            // Update payable with journal entry
            $payable->update([
                'journal_entry_id' => $journalEntry->id,
                'status' => 'PAID', // Status enum only allows PENDING or PAID
                'approval_status' => 'APPROVED',
                'approved_by' => auth()->id() ? auth()->id() : 1,
                'approved_at' => now(),
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Owner settlement created successfully',
                'data' => [
                    'payable' => $payable,
                    'journal_entry' => $journalEntry->load('lines'),
                ]
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create owner settlement', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create owner settlement',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get all owner settlements.
     */
    public function getSettlements(Request $request): JsonResponse
    {
        try {
            $settlements = Payable::where('payment_for', 'OWNER_PAYMENTS')
                ->with(['property', 'contractor', 'approver'])
                ->orderBy('payment_date', 'desc')
                ->paginate(50);

            return response()->json([
                'success' => true,
                'data' => $settlements
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to get settlements', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve settlements',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while retrieving settlements. Please check the logs.'
            ], 500);
        }
    }
}

