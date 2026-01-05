<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Models\Property;
use App\Models\Contract;
use App\Models\OwnerSettlement;
use App\Models\FinancialVoucher;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\Payable;
use App\Services\OwnerSettlementService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class OwnerSettlementController extends Controller
{
    protected OwnerSettlementService $settlementService;

    public function __construct(OwnerSettlementService $settlementService)
    {
        $this->settlementService = $settlementService;
    }

    /**
     * Get all owner settlements with filters
     */
    public function index(Request $request): JsonResponse
    {
        try {
            // Get user's accessible city IDs for filtering
            $user = auth()->user();
            $accessibleCityIds = null;
            
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                $accessibleCityIds = $user->getAccessibleCityIds();
                
                if (empty($accessibleCityIds)) {
                    return response()->json([
                        'success' => true,
                        'data' => [
                            'data' => [],
                            'total' => 0,
                            'current_page' => 1,
                            'last_page' => 1,
                            'per_page' => $request->get('per_page', 20)
                        ]
                    ]);
                }
            }
            
            $filters = [
                'owner' => $request->get('owner'),
                'property' => $request->get('property'),
                'status' => $request->get('status'),
                'period_start' => $request->get('period_start'),
                'period_end' => $request->get('period_end'),
                'branch_id' => $request->get('branch_id'),
                'per_page' => $request->get('per_page', 20),
                'accessible_city_ids' => $accessibleCityIds,
            ];

            $settlements = $this->settlementService->getSettlements($filters);

            // Transform settlements to include location data
            $settlements->getCollection()->transform(function ($settlement) {
                $property = $settlement->contract?->property;
                
                // Get city from relationship (not the string attribute)
                $cityModel = $property?->getRelation('city');
                $cityName = $property?->city; // String attribute
                $branchName = null;
                
                if ($cityModel && is_object($cityModel)) {
                    $cityName = $cityModel->name ?? $property?->city;
                    $branchName = $cityModel->branch?->name ?? null;
                }
                
                $settlement->country = $property?->country ?? null;
                $settlement->city = $cityName;
                $settlement->branch = $branchName;
                $settlement->property_name = $property?->name ?? $settlement->property_name ?? 'Unknown Property';
                $settlement->owner_name = $property?->owner?->name ?? $settlement->owner_name ?? 'Unknown Owner';
                
                return $settlement;
            });

            return response()->json([
                'success' => true,
                'data' => $settlements
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to get owner settlements', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve owner settlements',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    /**
     * Get a single settlement by ID
     */
    public function show(int $id): JsonResponse
    {
        try {
            $settlement = OwnerSettlement::with([
                'contract', 
                'ownerPayableAccount', 
                'creator', 
                'approver', 
                'journalEntry.lines'
            ])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $settlement
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to get owner settlement', [
                'id' => $id,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Settlement not found',
                'error' => config('app.debug') ? $e->getMessage() : 'Settlement not found'
            ], 404);
        }
    }

    /**
     * Create a new draft settlement
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'contract_id' => 'required|exists:contracts,id',
            'period_start' => 'required|date',
            'period_end' => 'required|date|after_or_equal:period_start',
            'management_fees_deducted' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        try {
            $settlement = $this->settlementService->createSettlement($request->all());

            return response()->json([
                'success' => true,
                'message' => 'Owner settlement created successfully',
                'data' => $settlement
            ], 201);

        } catch (\Exception $e) {
            Log::error('Failed to create owner settlement', [
                'error' => $e->getMessage(),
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
     * Approve a settlement
     */
    public function approve(int $id): JsonResponse
    {
        try {
            $settlement = OwnerSettlement::findOrFail($id);
            $settlement = $this->settlementService->approveSettlement($settlement);

            return response()->json([
                'success' => true,
                'message' => 'Settlement approved successfully',
                'data' => $settlement
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to approve owner settlement', [
                'id' => $id,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to approve settlement',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Mark settlement as paid and generate PDF
     */
    public function pay(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|in:bank_transfer,cheque,cash',
            'bank_reference' => 'nullable|string|max:100',
        ]);

        try {
            $settlement = OwnerSettlement::findOrFail($id);
            
            $settlement = $this->settlementService->markAsPaid(
                $settlement,
                (float) $request->amount,
                $request->payment_method,
                $request->bank_reference
            );

            return response()->json([
                'success' => true,
                'message' => 'Settlement marked as paid successfully',
                'data' => $settlement,
                'pdf_url' => $settlement->full_pdf_url
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to mark owner settlement as paid', [
                'id' => $id,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to process payment',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Download settlement PDF - generates on-the-fly using DomPDF
     */
    public function downloadPdf(int $id)
    {
        try {
            // First try to find in new OwnerSettlement model
            $settlement = OwnerSettlement::with(['contract.property.owner', 'ownerPayableAccount', 'bankAccount', 'creator', 'approver'])
                ->find($id);

            if ($settlement) {
                // Generate PDF for new settlement model
                return $this->generateSettlementPdf($settlement);
            }

            // Try legacy Payable model
            $payable = Payable::where('payment_for', 'OWNER_PAYMENTS')
                ->with(['property.owner', 'debitAccount', 'creditAccount', 'contractor'])
                ->find($id);

            if ($payable) {
                return $this->generateLegacySettlementPdf($payable);
            }

            return response()->json([
                'success' => false,
                'message' => 'Settlement not found'
            ], 404);

        } catch (\Exception $e) {
            Log::error('Failed to download settlement PDF', [
                'id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to generate PDF',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    /**
     * Generate PDF for new OwnerSettlement model
     */
    private function generateSettlementPdf(OwnerSettlement $settlement)
    {
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', true);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');
        
        $dompdf = new \Dompdf\Dompdf($options);
        
        $html = view('pdf.owner-settlement-receipt', [
            'settlement' => $settlement
        ])->render();
        
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $filename = "OS-{$settlement->settlement_number}.pdf";

        return response($dompdf->output(), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    /**
     * Generate PDF for legacy Payable-based settlement
     */
    private function generateLegacySettlementPdf(Payable $payable)
    {
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', true);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');
        
        $dompdf = new \Dompdf\Dompdf($options);
        
        // Build settlement data from payable
        $settlementData = (object)[
            'settlement_number' => $payable->voucher_number ?? 'SET-' . $payable->id,
            'owner_name' => $payable->contractor?->name ?? 'Unknown Owner',
            'property_name' => $payable->property?->name ?? 'Unknown Property',
            'property_address' => $payable->property?->address ?? '',
            'contract_reference' => '',
            'period_start' => null,
            'period_end' => null,
            'total_rent_collected' => $payable->debit_amount ?? $payable->amount,
            'management_fees_deducted' => 0,
            'net_amount_due' => $payable->amount,
            'amount_paid' => $payable->amount,
            'payment_method' => $payable->payment_type ?? 'BANK_TRANSFER',
            'bank_reference' => $payable->cheque_number ?? $payable->remarks ?? '',
            'paid_at' => $payable->payment_date ?? $payable->created_at,
            'ownerPayableAccount' => $payable->debitAccount,
            'bankAccount' => $payable->creditAccount,
        ];
        
        $html = view('pdf.owner-settlement-receipt', [
            'settlement' => $settlementData
        ])->render();
        
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $filename = "OS-{$payable->voucher_number}.pdf";

        return response($dompdf->output(), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    /**
     * Get contracts available for settlement
     */
    public function getContractsForSettlement(Request $request): JsonResponse
    {
        try {
            // Get user's accessible city IDs for filtering
            $user = auth()->user();
            $accessibleCityIds = null;
            
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                $accessibleCityIds = $user->getAccessibleCityIds();
                
                if (empty($accessibleCityIds)) {
                    return response()->json([
                        'success' => true,
                        'data' => []
                    ]);
                }
            }
            
            $filters = [
                'owner' => $request->get('owner'),
                'property' => $request->get('property'),
                'accessible_city_ids' => $accessibleCityIds,
            ];

            $contracts = $this->settlementService->getContractsForSettlement($filters);

            return response()->json([
                'success' => true,
                'data' => $contracts
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to get contracts for settlement', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve contracts',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    // ==================== LEGACY METHODS (kept for backward compatibility) ====================

    /**
     * Get all owner payables (properties with outstanding balances owed to owners).
     * @deprecated Use getContractsForSettlement instead
     */
    public function getOwnerPayables(Request $request): JsonResponse
    {
        try {
            // Get user's accessible city IDs for filtering
            $user = auth()->user();
            $accessibleCityIds = [];
            $filterByCity = false;
            
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                $accessibleCityIds = $user->getAccessibleCityIds();
                $filterByCity = true;
                
                if (empty($accessibleCityIds)) {
                    return response()->json([
                        'success' => true,
                        'data' => []
                    ]);
                }
            }
            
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
                $accountNameParts = explode(' - ', $account->account_name);
                $propertyName = isset($accountNameParts[0]) ? $accountNameParts[0] : $account->account_name;
                $ownerName = isset($accountNameParts[1]) ? $accountNameParts[1] : 'Unknown';

                $propertyQuery = Property::where('name', $propertyName)->with(['owner', 'city.branch']);
                
                if ($filterByCity) {
                    $propertyQuery->whereIn('city_id', $accessibleCityIds);
                }
                
                $property = $propertyQuery->first();

                if (!$property) {
                    $contractQuery = Contract::where('owner_payable_account_id', $account->id)
                        ->with(['property.owner', 'property.city.branch']);
                    
                    if ($filterByCity) {
                        $contractQuery->whereHas('property', function($q) use ($accessibleCityIds) {
                            $q->whereIn('city_id', $accessibleCityIds);
                        });
                    }
                    
                    $contract = $contractQuery->first();
                    
                    if ($contract && $contract->property) {
                        $property = $contract->property;
                    }
                }

                if (!$property) {
                    Log::info("Property not found for account: {$account->account_name}");
                    
                    $payables[] = [
                        'id' => $account->id,
                        'property_id' => null,
                        'property_name' => $propertyName,
                        'country' => null,
                        'city' => null,
                        'branch' => null,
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

                try {
                    $directReceipts = DB::table('journal_entry_lines')
                        ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
                        ->where('journal_entry_lines.account_id', $account->id)
                        ->where('journal_entry_lines.credit_amount', '>', 0)
                        ->where('journal_entries.is_posted', true)
                        ->where('journal_entries.source_type', 'RECEIPT_VOUCHER')
                        ->selectRaw('COUNT(DISTINCT journal_entries.source_id) as receipts_count, 
                                     SUM(journal_entry_lines.credit_amount) as total_receipts')
                        ->first();
                    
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
                                $query->where(function($q) use ($property) {
                                    $q->where('contracts.property_id', $property->id)
                                      ->orWhere('financial_vouchers.property_name', $property->name);
                                })
                                ->where(function($q) use ($account) {
                                    $q->where('contracts.owner_payable_account_id', $account->id)
                                      ->orWhereNull('contracts.owner_payable_account_id');
                                });
                            })
                            ->selectRaw('COUNT(DISTINCT journal_entries.source_id) as receipts_count, 
                                         SUM(journal_entry_lines.credit_amount) as total_receipts')
                            ->first();
                    }
                    
                    $receiptsData = (object)[
                        'receipts_count' => ($directReceipts->receipts_count ?? 0) + ($linkedReceipts->receipts_count ?? 0),
                        'total_receipts' => ($directReceipts->total_receipts ?? 0) + ($linkedReceipts->total_receipts ?? 0)
                    ];
                } catch (\Exception $e) {
                    Log::warning('Error counting receipts for owner account', [
                        'account_id' => $account->id,
                        'property_id' => $property->id ?? null,
                        'error' => $e->getMessage()
                    ]);
                    $receiptsData = (object)[
                        'receipts_count' => 0,
                        'total_receipts' => 0
                    ];
                }

                $lastPayment = OwnerSettlement::where('owner_payable_account_id', $account->id)
                    ->where('status', 'paid')
                    ->orderBy('paid_at', 'desc')
                    ->first();

                // Also check legacy Payable records by account_id or property_id
                if (!$lastPayment) {
                    $lastPayment = Payable::where('payment_for', 'OWNER_PAYMENTS')
                        ->where(function($q) use ($account, $property) {
                            $q->where('credit_account_id', $account->id)
                              ->orWhere('property_id', $property->id);
                        })
                        ->where('status', 'PAID')
                        ->orderBy('payment_date', 'desc')
                        ->first();
                }

                // Get location data - use city_id relationship for branch, fallback to city string
                $cityModel = $property->getRelation('city'); // Get the loaded relationship
                $cityName = $property->city; // This is the string attribute
                $branchName = null;
                
                if ($cityModel && is_object($cityModel)) {
                    $cityName = $cityModel->name ?? $property->city;
                    $branchName = $cityModel->branch?->name ?? null;
                }

                $payables[] = [
                    'id' => $account->id,
                    'property_id' => $property->id,
                    'property_name' => $property->name,
                    'country' => $property->country ?? null,
                    'city' => $cityName,
                    'branch' => $branchName,
                    'owner_id' => $property->owner_id,
                    'owner_name' => $property->owner ? $property->owner->name : $ownerName,
                    'owner_account_id' => $account->id,
                    'owner_account_code' => $account->account_code,
                    'owner_account_name' => $account->account_name,
                    'balance_owed' => abs($account->balance ?? 0),
                    'last_payment_date' => $lastPayment ? ($lastPayment->paid_at ?? $lastPayment->payment_date) : null,
                    'last_payment_reference' => $lastPayment ? ($lastPayment->settlement_number ?? $lastPayment->voucher_number ?? $lastPayment->reference ?? null) : null,
                    'receipts_count' => $receiptsData->receipts_count ?? 0,
                    'total_receipts' => $receiptsData->total_receipts ?? 0,
                ];
            }

            if ($request->has('search')) {
                $searchTerm = strtolower($request->search);
                $payables = array_filter($payables, function($payable) use ($searchTerm) {
                    return str_contains(strtolower($payable['property_name']), $searchTerm) ||
                           str_contains(strtolower($payable['owner_name']), $searchTerm) ||
                           str_contains(strtolower($payable['owner_account_code']), $searchTerm);
                });
            }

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
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve owner payables',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    /**
     * Legacy: Get all owner settlements (using Payable model)
     * @deprecated Use index() instead
     */
    public function getSettlements(Request $request): JsonResponse
    {
        try {
            // Get user's accessible city IDs for filtering
            $user = auth()->user();
            $accessibleCityIds = null;
            $filterByCity = false;
            
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                $accessibleCityIds = $user->getAccessibleCityIds();
                $filterByCity = true;
                
                if (empty($accessibleCityIds)) {
                    return response()->json([
                        'success' => true,
                        'data' => [
                            'data' => [],
                            'total' => 0
                        ]
                    ]);
                }
            }
            
            // First try new OwnerSettlement model
            $newSettlementsQuery = OwnerSettlement::with(['contract.property.city.branch', 'ownerPayableAccount', 'creator', 'approver']);
            
            if ($filterByCity) {
                $newSettlementsQuery->whereHas('contract.property', function ($q) use ($accessibleCityIds) {
                    $q->whereIn('city_id', $accessibleCityIds);
                });
            }
            
            $newSettlements = $newSettlementsQuery->orderBy('created_at', 'desc')->get();

            // Also get legacy Payable settlements
            $legacySettlementsQuery = Payable::where('payment_for', 'OWNER_PAYMENTS')
                ->with(['property.city.branch', 'contractor', 'approver']);
            
            if ($filterByCity) {
                $legacySettlementsQuery->whereHas('property', function ($q) use ($accessibleCityIds) {
                    $q->whereIn('city_id', $accessibleCityIds);
                });
            }
            
            $legacySettlements = $legacySettlementsQuery->orderBy('payment_date', 'desc')->get();

            // Combine and format
            $allSettlements = collect();

            foreach ($newSettlements as $settlement) {
                $allSettlements->push([
                    'id' => $settlement->id,
                    'settlement_number' => $settlement->settlement_number,
                    'type' => 'new',
                    'property_id' => $settlement->contract?->property_id,
                    'property_name' => $settlement->property_name,
                    'owner_id' => $settlement->contract?->property?->owner_id,
                    'owner_name' => $settlement->owner_name,
                    'settlement_date' => $settlement->paid_at ?? $settlement->created_at,
                    'period_start' => $settlement->period_start,
                    'period_end' => $settlement->period_end,
                    'total_rent_collected' => $settlement->total_rent_collected,
                    'management_fees_deducted' => $settlement->management_fees_deducted,
                    'net_amount_due' => $settlement->net_amount_due,
                    'amount_paid' => $settlement->amount_paid,
                    'payment_method' => $settlement->payment_method,
                    'bank_reference' => $settlement->bank_reference,
                    'status' => $settlement->status,
                    'pdf_path' => $settlement->pdf_path,
                    'pdf_url' => $settlement->full_pdf_url,
                    'created_at' => $settlement->created_at,
                ]);
            }

            foreach ($legacySettlements as $payable) {
                // Get location data from property
                $property = $payable->property;
                $cityModel = $property?->getRelation('city');
                $cityName = $property?->city;
                $branchName = null;
                
                if ($cityModel && is_object($cityModel)) {
                    $cityName = $cityModel->name ?? $property?->city;
                    $branchName = $cityModel->branch?->name ?? null;
                }
                
                $allSettlements->push([
                    'id' => $payable->id,
                    'settlement_number' => $payable->voucher_number,
                    'type' => 'legacy',
                    'property_id' => $payable->property_id,
                    'property_name' => $property?->name ?? 'Unknown',
                    'country' => $property?->country ?? null,
                    'city' => $cityName,
                    'branch' => $branchName,
                    'owner_id' => $payable->contractor_id,
                    'owner_name' => $payable->contractor?->name ?? 'Unknown',
                    'settlement_date' => $payable->payment_date,
                    'period_start' => null,
                    'period_end' => null,
                    'total_rent_collected' => $payable->amount,
                    'management_fees_deducted' => 0,
                    'net_amount_due' => $payable->amount,
                    'amount_paid' => $payable->amount,
                    'payment_method' => $payable->payment_type,
                    'bank_reference' => $payable->cheque_number,
                    'status' => $payable->status === 'PAID' ? 'paid' : 'draft',
                    'pdf_path' => null,
                    'pdf_url' => null,
                    'created_at' => $payable->created_at,
                ]);
            }

            // Sort by date
            $sorted = $allSettlements->sortByDesc('settlement_date')->values();

            return response()->json([
                'success' => true,
                'data' => [
                    'data' => $sorted,
                    'total' => $sorted->count()
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to get settlements', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve settlements',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    /**
     * Legacy: Create settlement using old Payable-based approach
     * @deprecated Use store() instead
     */
    public function createSettlement(Request $request): JsonResponse
    {
        $request->validate([
            'property_id' => 'nullable|exists:properties,id',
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

            $ownerAccount = ChartOfAccount::find($request->owner_account_id);
            if (!$ownerAccount) {
                throw new \Exception('Owner account not found');
            }

            // Try to find property from request or from contract linked to owner account
            $property = null;
            if ($request->property_id) {
                $property = Property::with('owner')->find($request->property_id);
            }
            
            // If no property, try to find from contract with this owner payable account
            if (!$property) {
                $contract = \App\Models\Contract::where('owner_payable_account_id', $ownerAccount->id)
                    ->with('property.owner')
                    ->first();
                if ($contract && $contract->property) {
                    $property = $contract->property;
                }
            }

            // Extract owner name from account name if no property
            $ownerName = 'Unknown Owner';
            $propertyName = 'Unknown Property';
            if ($property) {
                $ownerName = $property->owner ? $property->owner->name : 'Unknown Owner';
                $propertyName = $property->name;
            } else {
                // Parse from account name (format: "Owner Payable - Owner Name - Property Name")
                $parts = explode(' - ', $ownerAccount->account_name);
                if (count($parts) >= 3) {
                    $ownerName = $parts[1];
                    $propertyName = $parts[2];
                } elseif (count($parts) >= 2) {
                    $ownerName = $parts[1];
                }
            }

            $bankAccount = ChartOfAccount::where('account_code', 'LIKE', '1010%')
                ->where('is_active', true)
                ->first();

            if (!$bankAccount) {
                throw new \Exception('Bank account not found');
            }

            $commissionAccount = ChartOfAccount::where('account_code', '4440')->first();
            if (!$commissionAccount) {
                throw new \Exception('Commission Income account (4440) not found');
            }

            $settlementNumber = 'SET-' . date('Ymd') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);

            $paymentType = 'CASH';
            if ($request->payment_method === 'CHEQUE') {
                $paymentType = 'CHEQUE';
            }

            $totalDebit = $request->receipts_amount;
            $totalCredit = $request->commission_amount + ($request->other_deductions ?? 0) + $request->net_payment;

            $branchId = $request->branch_id ?? 1;
            $payable = Payable::create([
                'voucher_number' => Payable::generateVoucherNumber(),
                'receipt_number' => Payable::generateReceiptNumber($branchId),
                'payment_for' => 'OWNER_PAYMENTS',
                'payment_date' => $request->settlement_date,
                'property_id' => $property?->id,
                'contractor_id' => $property?->owner_id,
                'amount' => $request->net_payment,
                'payment_type' => $paymentType,
                'cheque_number' => $request->payment_method === 'CHEQUE' ? $request->payment_reference : null,
                'bank_account' => $request->bank_account,
                'debit_account_id' => $ownerAccount->id,
                'credit_account_id' => $bankAccount->id,
                'remarks' => "Owner settlement for {$propertyName} - {$settlementNumber}. Payment Reference: {$request->payment_reference}. " . ($request->notes ? "Notes: {$request->notes}" : ""),
                'status' => 'PENDING',
                'approval_status' => 'PENDING_APPROVAL',
                'created_by' => auth()->id() ?? 1,
                'branch_id' => $branchId,
                'debit_amount' => $request->net_payment,
                'credit_amount' => $request->net_payment,
            ]);

            $journalEntry = JournalEntry::create([
                'entry_number' => 'JE-' . date('Ymd') . '-' . str_pad($payable->id, 6, '0', STR_PAD_LEFT),
                'entry_date' => $request->settlement_date,
                'source_type' => 'PAYMENT_VOUCHER',
                'source_id' => $payable->id,
                'description' => "Owner settlement - {$propertyName}",
                'notes' => $request->notes,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'is_posted' => true,
                'posted_by' => auth()->id() ?? 1,
                'posted_date' => now(),
                'created_by' => auth()->id() ?? 1,
                'branch_id' => $branchId,
            ]);
            
            JournalEntryLine::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $ownerAccount->id,
                'account_code' => $ownerAccount->account_code,
                'account_name' => $ownerAccount->account_name,
                'debit_amount' => floatval($request->receipts_amount),
                'credit_amount' => 0,
                'description' => "Owner payment - {$ownerName}",
            ]);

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

            if (($request->other_deductions ?? 0) > 0) {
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

            JournalEntryLine::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $bankAccount->id,
                'account_code' => $bankAccount->account_code,
                'account_name' => $bankAccount->account_name,
                'debit_amount' => 0,
                'credit_amount' => floatval($request->net_payment),
                'description' => "Payment to {$ownerName} - {$request->payment_method}",
            ]);

            $journalEntry->post();

            $payable->update([
                'journal_entry_id' => $journalEntry->id,
                'status' => 'PAID',
                'approval_status' => 'APPROVED',
                'approved_by' => auth()->id() ?? 1,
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
}

