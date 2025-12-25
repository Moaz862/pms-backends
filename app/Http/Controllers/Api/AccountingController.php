<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\FinancialVoucher;
use App\Models\Contract;
use App\Models\Contact;
use App\Services\AccountingService;
use App\Services\ReceiptService;
use App\Services\ContractService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use App\Models\FinanceAuditLog;

class AccountingController extends Controller
{
    protected $accountingService;
    protected $receiptService;
    protected $contractService;

    public function __construct(AccountingService $accountingService, ReceiptService $receiptService, ContractService $contractService)
    {
        $this->accountingService = $accountingService;
        $this->receiptService = $receiptService;
        $this->contractService = $contractService;
    }

    /**
     * Helper method to apply owner filtering for Owner users
     */
    private function applyOwnerFilter($query, $user = null)
    {
        if (!$user) {
            $user = auth()->user();
        }
        
        if ($user && $user instanceof \App\Models\User) {
            // Load userRole if not already loaded
            if (!$user->relationLoaded('userRole')) {
                $user->load('userRole');
            }
            
            // If user is Owner and has contact_id, filter by owner_id
            if ($user->hasRole('owner') && $user->contact_id) {
                // For queries that have property relationship
                if (method_exists($query, 'whereHas')) {
                    $query->whereHas('contract.property', function($q) use ($user) {
                        $q->where('owner_id', $user->contact_id);
                    });
                }
            }
        }
        
        return $query;
    }

    /**
     * Helper method to apply city/branch filtering for financial records
     * Supports both direct branch_id and property-based city filtering for consistency
     */
    private function applyCityOrBranchFilter($query, $request, $user = null, $table = 'financial_vouchers')
    {
        if (!$user) {
            $user = auth()->user();
        }
        
        if (!$user) {
            return $query;
        }
        
        // Super admins see all records
        if ($user->isSuperAdmin()) {
            return $query;
        }
        
        // Get user's accessible city IDs for property-based filtering
        $accessibleCityIds = $user->getAccessibleCityIds();
        
        if (empty($accessibleCityIds)) {
            // User has no city access - show only records without property/contract assignment
            $query->whereNull($table === 'financial_vouchers' ? 'contract_id' : 'property_id');
            return $query;
        }
        
        // Filter by:
        // 1. Contract's property's city (for vouchers with contracts)
        // 2. OR records without contract assignment
        $query->where(function($q) use ($accessibleCityIds, $table) {
            if ($table === 'financial_vouchers') {
                // For financial vouchers - check through contract → property → city
                $q->whereHas('contract.property', function($pq) use ($accessibleCityIds) {
                    $pq->whereIn('city_id', $accessibleCityIds);
                })
                ->orWhereNull('contract_id');
            } else {
                // For other tables with direct property relationship
                $q->whereHas('property', function($pq) use ($accessibleCityIds) {
                    $pq->whereIn('city_id', $accessibleCityIds);
                })
                ->orWhereNull('property_id');
            }
        });
        
        return $query;
    }

    /**
     * Helper method to apply branch filtering (for branch-specific entities like ChartOfAccounts)
     * Only use this for entities that ONLY have branch_id without property relationships
     */
    private function applyBranchFilter($query, $request, $user = null)
    {
        if (!$user) {
            $user = auth()->user();
        }
        
        // If specific branch_id is requested, use it (if user has access)
        if ($request->has('branch_id')) {
            $branchId = $request->branch_id;
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                // Check if user has access to requested branch through their cities
                $accessibleCityIds = $user->getAccessibleCityIds();
                if (!empty($accessibleCityIds)) {
                    // Get branches for user's cities
                    $cityBranches = \App\Models\City::whereIn('id', $accessibleCityIds)
                        ->pluck('branch_id')
                        ->unique()
                        ->toArray();
                    
                    if (!in_array($branchId, $cityBranches)) {
                        // User doesn't have access to this branch, return empty
                        $query->whereRaw('1 = 0');
                        return $query;
                    }
                }
            }
            $query->where('branch_id', $branchId);
            return $query;
        }
        
        // Otherwise, filter by branches of user's accessible cities
        if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
            $accessibleCityIds = $user->getAccessibleCityIds();
            if (empty($accessibleCityIds)) {
                $query->whereRaw('1 = 0');
            } else {
                // Get branches for user's cities
                $cityBranches = \App\Models\City::whereIn('id', $accessibleCityIds)
                    ->pluck('branch_id')
                    ->unique()
                    ->filter()
                    ->toArray();
                
                if (empty($cityBranches)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereIn('branch_id', $cityBranches);
                }
            }
        }
        
        return $query;
    }

    /**
     * Get chart of accounts
     */
    public function getChartOfAccounts(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            
            Log::info('ChartOfAccounts API called', [
                'user_id' => $user ? $user->id : null,
                'user_email' => $user ? $user->email : null,
                'is_super_admin' => $user ? $user->isSuperAdmin() : false,
                'accessible_branches' => $user ? $user->getAccessibleBranchIds() : []
            ]);
            
            $query = ChartOfAccount::with(['parent', 'children', 'branch']);

            // Apply branch filtering
            $this->applyBranchFilter($query, $request, $user);

            // Filter by type if provided
            if ($request->has('type')) {
                $query->where('account_type', $request->type);
            }

            // Filter by active status
            if ($request->has('active')) {
                $query->where('is_active', $request->boolean('active'));
            }

            // Search by name or code
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('account_name', 'like', "%{$search}%")
                      ->orWhere('account_code', 'like', "%{$search}%");
                });
            }

            $accounts = $query->orderBy('account_code')->get();
            
            Log::info('ChartOfAccounts API returning', [
                'total_accounts' => $accounts->count(),
                'branch_distribution' => $accounts->groupBy('branch_id')->map(fn($g) => $g->count())->toArray()
            ]);

            // OPTIMIZED: Calculate all balances in a single query
            try {
                // Check if journal entries table exists
                if (DB::getSchemaBuilder()->hasTable('journal_entry_lines') && 
                    DB::getSchemaBuilder()->hasTable('journal_entries')) {
                    
                    // Single query to get all account balances at once
                    $balances = DB::table('journal_entry_lines')
                        ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
                        ->where('journal_entries.is_posted', true)
                        ->select('journal_entry_lines.account_id')
                        ->selectRaw('COALESCE(SUM(journal_entry_lines.debit_amount) - SUM(journal_entry_lines.credit_amount), 0) as balance')
                        ->groupBy('journal_entry_lines.account_id')
                        ->pluck('balance', 'account_id');
                    
                    // Build a map of account_id => all children IDs (recursive)
                    $accountHierarchy = $this->buildAccountHierarchy($accounts);
                    
                    // Apply balances to accounts
                    $accounts = $accounts->map(function($account) use ($balances, $accountHierarchy) {
                        // Get account's own balance
                        $ownBalance = floatval($balances->get($account->id, 0));
                        
                        // Get all descendant balances
                        $descendantBalance = 0;
                        if (isset($accountHierarchy[$account->id])) {
                            foreach ($accountHierarchy[$account->id] as $descendantId) {
                                $descendantBalance += floatval($balances->get($descendantId, 0));
                            }
                        }
                        
                        $account->balance = $ownBalance + $descendantBalance;
                        return $account;
                    });
                    
                    Log::info('ChartOfAccounts balances calculated', [
                        'accounts_with_balance' => $balances->count(),
                        'total_accounts' => $accounts->count()
                    ]);
                }
            } catch (\Exception $e) {
                // If balance calculation fails, use existing balances
                Log::warning('Failed to calculate balances: ' . $e->getMessage());
            }

            return response()->json([
                'success' => true,
                'data' => $accounts
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch chart of accounts',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create new account
     */
    public function createAccount(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string|max:10',
            'name' => 'required|string|max:255',
            'type' => 'required|in:asset,liability,equity,revenue,expense',
            'parent_id' => 'nullable|exists:chart_of_accounts,id',
            'description' => 'nullable|string',
            'branch_id' => 'required|exists:branches,id'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        // Check if user has access to the branch
        $user = auth()->user();
        if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
            if (!$user->hasAccessToBranch($request->branch_id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have access to this branch'
                ], 403);
            }
        }

        // Check if account code is unique within the branch
        $existingAccount = ChartOfAccount::where('branch_id', $request->branch_id)
            ->where('account_code', $request->code)
            ->first();
        
        if ($existingAccount) {
            return response()->json([
                'success' => false,
                'message' => 'Account code already exists in this branch',
                'errors' => ['code' => ['Account code must be unique within the branch']]
            ], 422);
        }

        try {
            $account = ChartOfAccount::create([
                'account_code' => $request->code,
                'account_name' => $request->name,
                'branch_id' => $request->branch_id,
                'account_type' => $request->type,
                'parent_account_id' => $request->parent_id,
                'description' => $request->description,
                'level' => $request->parent_id ? ChartOfAccount::find($request->parent_id)->level + 1 : 1
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Account created successfully',
                'data' => $account
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create account',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update account
     */
    public function updateAccount(Request $request, $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string|max:10',
            'name' => 'required|string|max:255',
            'type' => 'required|in:asset,liability,equity,revenue,expense',
            'parent_id' => 'nullable|exists:chart_of_accounts,id',
            'description' => 'nullable|string',
            'level' => 'required|integer|min:1|max:4',
            'is_header' => 'boolean',
            'is_active' => 'boolean'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $account = ChartOfAccount::findOrFail($id);

            // Check if user has access to the branch
            $user = auth()->user();
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                if (!$user->hasAccessToBranch($account->branch_id)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'You do not have access to this branch'
                    ], 403);
                }
            }

            // Check if account code is unique within the branch (excluding current account)
            $existingAccount = ChartOfAccount::where('branch_id', $account->branch_id)
                ->where('account_code', $request->code)
                ->where('id', '!=', $id)
                ->first();
            
            if ($existingAccount) {
                return response()->json([
                    'success' => false,
                    'message' => 'Account code already exists in this branch',
                    'errors' => ['code' => ['Account code must be unique within the branch']]
                ], 422);
            }

            $account->update([
                'account_code' => $request->code,
                'account_name' => $request->name,
                'account_type' => $request->type,
                'parent_account_id' => $request->parent_id,
                'description' => $request->description,
                'level' => $request->level,
                'is_header' => $request->boolean('is_header', false),
                'is_active' => $request->boolean('is_active', true)
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Account updated successfully',
                'data' => $account->fresh()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update account',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete account
     */
    public function deleteAccount($id): JsonResponse
    {
        try {
            $account = ChartOfAccount::findOrFail($id);

            // Check if user has access to the branch
            $user = auth()->user();
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                if (!$user->hasAccessToBranch($account->branch_id)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'You do not have access to this branch'
                    ], 403);
                }
            }

            // Check if account has children
            $hasChildren = ChartOfAccount::where('parent_account_id', $id)->exists();
            if ($hasChildren) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete account with child accounts'
                ], 422);
            }

            // Check if account has transactions
            if (DB::getSchemaBuilder()->hasTable('journal_entry_lines')) {
                $hasTransactions = DB::table('journal_entry_lines')
                    ->where('account_id', $id)
                    ->exists();
                
                if ($hasTransactions) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Cannot delete account with existing transactions'
                    ], 422);
                }
            }

            $account->delete();

            return response()->json([
                'success' => true,
                'message' => 'Account deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete account',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get journal entries
     */
    public function getJournalEntries(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            $query = JournalEntry::with(['lines.account', 'postedBy', 'branch']);

            // Apply branch filtering
            $this->applyBranchFilter($query, $request, $user);

            // OPTIMIZED: Apply owner filtering for Owner users
            if ($user && $user instanceof \App\Models\User) {
                if (!$user->relationLoaded('userRole')) {
                    $user->load('userRole');
                }
                if ($user->hasRole('owner') && $user->contact_id) {
                    // OPTIMIZATION: Pre-fetch owner's contract IDs (cacheable, indexed query)
                    $cacheKey = "owner_contracts:{$user->contact_id}";
                    $ownerContractIds = Cache::remember($cacheKey, 3600, function() use ($user) {
                        return DB::table('contracts')
                            ->join('properties', 'contracts.property_id', '=', 'properties.id')
                            ->where('properties.owner_id', $user->contact_id)
                            ->pluck('contracts.id')
                            ->toArray();
                    });
                    
                    Log::info('JournalEntries - Owner filter applied', [
                        'user_id' => $user->id,
                        'contact_id' => $user->contact_id,
                        'contract_count' => count($ownerContractIds)
                    ]);
                    
                    // OPTIMIZATION: Use simple WHERE IN instead of LEFT JOINs
                    if (!empty($ownerContractIds)) {
                        $query->where(function($q) use ($ownerContractIds) {
                            // Include entries linked to owner's contracts via financial vouchers
                            $q->whereIn('source_id', function($subQuery) use ($ownerContractIds) {
                                $subQuery->select('id')
                                    ->from('financial_vouchers')
                                    ->whereIn('contract_id', $ownerContractIds);
                            })
                            // Or manual entries (no source_id)
                            ->orWhereNull('source_id')
                            // Or entries not linked to contracts
                            ->orWhere('source_type', '!=', 'VOUCHER');
                        });
                    } else {
                        // Owner has no contracts, show only manual entries
                        $query->where(function($q) {
                            $q->whereNull('source_id')
                              ->orWhere('source_type', '!=', 'VOUCHER');
                        });
                    }
                }
            }

            // Filter by date range
            if ($request->has('start_date') && $request->has('end_date')) {
                $query->whereBetween('entry_date', [$request->start_date, $request->end_date]);
            }

            // Filter by status (is_posted)
            if ($request->has('status')) {
                if ($request->status === 'POSTED') {
                    $query->where('is_posted', true);
                } elseif ($request->status === 'DRAFT') {
                    $query->where('is_posted', false);
                }
            }

            // Filter by source type
            if ($request->has('source_type')) {
                $query->where('source_type', $request->source_type);
            }

            $entries = $query->orderBy('entry_date', 'desc')
                            ->paginate($request->get('per_page', 20));

            return response()->json([
                'success' => true,
                'data' => $entries
            ]);

        } catch (\Exception $e) {
            Log::error('JournalEntries - Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch journal entries',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get receipt vouchers
     */
    public function getReceiptVouchers(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            $query = FinancialVoucher::receipts()->with([
                'journalEntry', 
                'branch',
                'contact',
                'contract' => function($q) {
                    $q->select('id', 'contract_id', 'reference', 'status', 'start_date', 'end_date', 'rent_amount', 'tenant_contact', 'tenant_email', 'terminated_at', 'property_owner', 'property_id')
                      ->with(['property' => function($propertyQuery) {
                          $propertyQuery->select('id', 'name', 'owner_id');
                      }]);
                },
                'cheque',
                'createdBy'
            ]);

            // Apply city/branch filtering (consistent with other modules)
            $this->applyCityOrBranchFilter($query, $request, $user, 'financial_vouchers');

            // OPTIMIZED: Apply owner filtering for Owner users
            if ($user && $user instanceof \App\Models\User) {
                if (!$user->relationLoaded('userRole')) {
                    $user->load('userRole');
                }
                if ($user->hasRole('owner') && $user->contact_id) {
                    // OPTIMIZATION: Pre-fetch owner's property IDs (cacheable)
                    $cacheKey = "owner_properties:{$user->contact_id}";
                    $ownerPropertyIds = Cache::remember($cacheKey, 3600, function() use ($user) {
                        return DB::table('properties')
                            ->where('owner_id', $user->contact_id)
                            ->pluck('id')
                            ->toArray();
                    });
                    
                    Log::info('ReceiptVouchers - Owner filter applied', [
                        'user_id' => $user->id,
                        'contact_id' => $user->contact_id,
                        'property_count' => count($ownerPropertyIds)
                    ]);
                    
                    // OPTIMIZATION: Use LEFT JOIN to include receipts without contracts (edge case)
                    if (!empty($ownerPropertyIds)) {
                        $query->leftJoin('contracts', 'financial_vouchers.contract_id', '=', 'contracts.id')
                              ->where(function($q) use ($ownerPropertyIds) {
                                  $q->whereIn('contracts.property_id', $ownerPropertyIds)
                                    ->orWhereNull('financial_vouchers.contract_id');  // Include non-contract receipts
                              })
                              ->select('financial_vouchers.*');  // Avoid duplicate columns
                    } else {
                        // Owner has no properties, but still show non-contract receipts
                        $query->whereNull('contract_id');
                    }
                } else {
                    Log::info('ReceiptVouchers - No owner filter', [
                        'user_id' => $user->id,
                        'is_owner' => $user->hasRole('owner'),
                        'has_contact_id' => !empty($user->contact_id)
                    ]);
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

            // Filter by contract_id
            if ($request->has('contract_id')) {
                $query->where('contract_id', $request->contract_id);
            }

            // Filter by contact_id
            if ($request->has('contact_id')) {
                $query->where('contact_id', $request->contact_id);
            }

            // Filter by receipt_source_type
            if ($request->has('receipt_source_type')) {
                $query->where('receipt_source_type', $request->receipt_source_type);
            }

            // Search by tenant or property
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('receipt_from', 'like', "%{$search}%")
                      ->orWhere('property_name', 'like', "%{$search}%")
                      ->orWhere('voucher_number', 'like', "%{$search}%");
                });
            }

            $vouchers = $query->orderBy('voucher_date', 'desc')
                             ->paginate($request->get('per_page', 20));
            
            Log::info('ReceiptVouchers - Results', [
                'total_count' => $vouchers->total(),
                'current_page_count' => $vouchers->count(),
                'user_id' => $user->id ?? 'anonymous'
            ]);

            return response()->json([
                'success' => true,
                'data' => $vouchers
            ]);

        } catch (\Exception $e) {
            Log::error('ReceiptVouchers - Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch receipt vouchers',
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
            $user = auth()->user();
            $query = FinancialVoucher::payments()->with([
                'journalEntry',
                'branch',
                'contract' => function($q) {
                    $q->select('id', 'contract_id', 'reference', 'status', 'start_date', 'end_date', 'terminated_at', 'property_owner', 'property_id')
                      ->with(['property' => function($propertyQuery) {
                          $propertyQuery->select('id', 'name', 'owner_id');
                      }]);
                }
            ]);

            // Apply branch filtering
            $this->applyBranchFilter($query, $request, $user);

            // OPTIMIZED: Apply owner filtering for Owner users
            if ($user && $user instanceof \App\Models\User) {
                if (!$user->relationLoaded('userRole')) {
                    $user->load('userRole');
                }
                if ($user->hasRole('owner') && $user->contact_id) {
                    // OPTIMIZATION: Pre-fetch owner's property IDs (cacheable, reuses cache from receipts)
                    $cacheKey = "owner_properties:{$user->contact_id}";
                    $ownerPropertyIds = Cache::remember($cacheKey, 3600, function() use ($user) {
                        return DB::table('properties')
                            ->where('owner_id', $user->contact_id)
                            ->pluck('id')
                            ->toArray();
                    });
                    
                    Log::info('PaymentVouchers - Owner filter applied', [
                        'user_id' => $user->id,
                        'contact_id' => $user->contact_id,
                        'property_count' => count($ownerPropertyIds)
                    ]);
                    
                    // OPTIMIZATION: Use LEFT JOIN to include vouchers without contracts
                    if (!empty($ownerPropertyIds)) {
                        $query->leftJoin('contracts', 'financial_vouchers.contract_id', '=', 'contracts.id')
                              ->where(function($q) use ($ownerPropertyIds) {
                                  $q->whereIn('contracts.property_id', $ownerPropertyIds)
                                    ->orWhereNull('financial_vouchers.contract_id');  // Include non-contract payments
                              })
                              ->select('financial_vouchers.*');  // Avoid duplicate columns
                    } else {
                        // Owner has no properties, but still show non-contract payments
                        $query->whereNull('contract_id');
                    }
                } else {
                    Log::info('PaymentVouchers - No owner filter', [
                        'user_id' => $user->id,
                        'is_owner' => $user->hasRole('owner'),
                        'has_contact_id' => !empty($user->contact_id)
                    ]);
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

            $vouchers = $query->orderBy('voucher_date', 'desc')
                             ->paginate($request->get('per_page', 20));
            
            Log::info('PaymentVouchers - Results', [
                'total_count' => $vouchers->total(),
                'current_page_count' => $vouchers->count(),
                'user_id' => $user->id ?? 'anonymous'
            ]);

            return response()->json([
                'success' => true,
                'data' => $vouchers
            ]);

        } catch (\Exception $e) {
            Log::error('PaymentVouchers - Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch payment vouchers',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get general ledger
     */
    public function getGeneralLedger(Request $request): JsonResponse
    {
        try {
            $startDate = $request->get('start_date', now()->startOfMonth());
            $endDate = $request->get('end_date', now()->endOfMonth());
            $user = auth()->user();

            // Use join instead of whereHas to allow ordering by journal_entries columns
            // Relationship: JournalEntryLine -> JournalEntry -> FinancialVoucher (via journal_entry_id) -> Contract -> Property
            $query = JournalEntryLine::query()
                ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
                ->leftJoin('financial_vouchers', 'journal_entries.id', '=', 'financial_vouchers.journal_entry_id')
                ->leftJoin('contracts', 'financial_vouchers.contract_id', '=', 'contracts.id')
                ->leftJoin('properties', 'contracts.property_id', '=', 'properties.id')
                ->whereBetween('journal_entries.entry_date', [$startDate, $endDate])
                ->where('journal_entries.is_posted', true);

            // Apply branch filtering
            if ($request->has('branch_id')) {
                $branchId = $request->branch_id;
                if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                    if (!$user->hasAccessToBranch($branchId)) {
                        $query->whereRaw('1 = 0');
                    } else {
                        $query->where('journal_entries.branch_id', $branchId);
                    }
                } else {
                    $query->where('journal_entries.branch_id', $branchId);
                }
            } elseif ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                $accessibleBranchIds = $user->getAccessibleBranchIds();
                if (empty($accessibleBranchIds)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereIn('journal_entries.branch_id', $accessibleBranchIds);
                }
            }

            // Apply owner filtering for Owner users (works with optional auth)
            if ($user && $user instanceof \App\Models\User) {
                if (!$user->relationLoaded('userRole')) {
                    $user->load('userRole');
                }
                if ($user->hasRole('owner') && $user->contact_id) {
                    // For owners, only show entries linked to their properties
                    // Only include entries that have a property and that property belongs to the owner
                    $query->whereNotNull('properties.id')
                          ->where('properties.owner_id', $user->contact_id);
                    
                    Log::info('General Ledger - Owner filtering applied', [
                        'user_id' => $user->id,
                        'contact_id' => $user->contact_id,
                        'start_date' => $startDate,
                        'end_date' => $endDate
                    ]);
                } else {
                    Log::info('General Ledger - No owner filtering (user is not owner or no contact_id)', [
                        'user_id' => $user->id,
                        'is_owner' => $user->hasRole('owner'),
                        'has_contact_id' => !empty($user->contact_id)
                    ]);
                }
            } else {
                Log::info('General Ledger - No user authenticated, returning all data');
            }

            // Filter by account if provided
            if ($request->has('account_id')) {
                $query->where('journal_entry_lines.account_id', $request->account_id);
            }

            // Select all columns from journal_entry_lines and needed columns from journal_entries
            // Eager load relationships for frontend filtering
            $entries = $query->select('journal_entry_lines.*')
                           ->with([
                               'account',
                               'journalEntry.financialVouchers.contract.property'
                           ])
                           ->orderBy('journal_entries.entry_date')
                           ->orderBy('journal_entries.entry_number')
                           ->orderBy('journal_entry_lines.id')
                           ->distinct()
                           ->get();

            Log::info('General Ledger - Query executed', [
                'entries_count' => $entries->count(),
                'user_id' => $user->id ?? 'anonymous',
                'is_owner' => $user && $user->hasRole('owner') ? 'yes' : 'no'
            ]);

            return response()->json([
                'success' => true,
                'data' => $entries
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to fetch general ledger', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'start_date' => $request->get('start_date'),
                'end_date' => $request->get('end_date')
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch general ledger',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while fetching general ledger'
            ], 500);
        }
    }

    /**
     * Get trial balance
     */
    public function getTrialBalance(Request $request): JsonResponse
    {
        try {
            $asOfDate = $request->get('as_of_date', now()->toDateString());

            $accounts = ChartOfAccount::active()
                ->where('balance', '!=', 0)
                ->orderBy('type')
                ->orderBy('code')
                ->get();

            $trialBalance = $accounts->map(function($account) {
                return [
                    'account_code' => $account->code,
                    'account_name' => $account->name,
                    'account_type' => $account->type,
                    'debit_balance' => $account->balance > 0 ? $account->balance : 0,
                    'credit_balance' => $account->balance < 0 ? abs($account->balance) : 0
                ];
            });

            $totalDebits = $trialBalance->sum('debit_balance');
            $totalCredits = $trialBalance->sum('credit_balance');

            return response()->json([
                'success' => true,
                'data' => [
                    'accounts' => $trialBalance,
                    'total_debits' => $totalDebits,
                    'total_credits' => $totalCredits,
                    'is_balanced' => $totalDebits == $totalCredits,
                    'as_of_date' => $asOfDate
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate trial balance',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Recursively calculate child account balances
     */
    /**
     * Build account hierarchy map (optimized - non-recursive)
     * Returns array: [parent_id => [child_id, grandchild_id, ...]]
     */
    private function buildAccountHierarchy($accounts): array
    {
        $hierarchy = [];
        $directChildren = [];
        
        // First, build direct parent-child relationships
        foreach ($accounts as $account) {
            if ($account->parent_account_id) {
                if (!isset($directChildren[$account->parent_account_id])) {
                    $directChildren[$account->parent_account_id] = [];
                }
                $directChildren[$account->parent_account_id][] = $account->id;
            }
        }
        
        // Now build complete descendant lists (includes children, grandchildren, etc.)
        foreach ($accounts as $account) {
            $hierarchy[$account->id] = $this->getAllDescendants($account->id, $directChildren);
        }
        
        return $hierarchy;
    }
    
    /**
     * Get all descendants of an account (recursive helper)
     */
    private function getAllDescendants(int $accountId, array $directChildren): array
    {
        $descendants = [];
        
        if (isset($directChildren[$accountId])) {
            foreach ($directChildren[$accountId] as $childId) {
                $descendants[] = $childId;
                // Add grandchildren recursively
                $grandchildren = $this->getAllDescendants($childId, $directChildren);
                $descendants = array_merge($descendants, $grandchildren);
            }
        }
        
        return $descendants;
    }

    private function calculateChildBalance(int $parentId): float
    {
        try {
            // Check if tables exist
            if (!DB::getSchemaBuilder()->hasTable('journal_entry_lines') || 
                !DB::getSchemaBuilder()->hasTable('journal_entries')) {
                return 0;
            }
            
            $children = ChartOfAccount::where('parent_account_id', $parentId)->get();
            $totalBalance = 0;
            
            foreach ($children as $child) {
                // Calculate child's own balance from journal entries
                $query = DB::table('journal_entry_lines')
                    ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
                    ->where('journal_entry_lines.account_id', $child->id)
                    ->where('journal_entries.is_posted', true);
                
                $childBalance = $query->selectRaw('COALESCE(SUM(journal_entry_lines.debit_amount) - SUM(journal_entry_lines.credit_amount), 0) as balance')
                    ->value('balance') ?? 0;
                
                // Recursively add grandchildren balances
                $grandchildrenBalance = $this->calculateChildBalance($child->id);
                
                $totalBalance += floatval($childBalance) + floatval($grandchildrenBalance);
            }
            
            return $totalBalance;
        } catch (\Exception $e) {
            Log::warning('Failed to calculate child balance for parent ' . $parentId . ': ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Create receipt voucher manually
     */
    public function createReceiptVoucher(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'receipt_source_type' => 'nullable|in:CONTRACT_RENTAL,CONTRACT_FEE,VENDOR_SERVICE,OWNER_PAYMENT,PARKING_FEE,LATE_FEE,PENALTY,INDIRECT_INCOME,OTHER',
            'contact_id' => 'nullable|exists:contacts,id',
            'contract_id' => 'nullable|exists:contracts,id',
            'link_to_contract' => 'nullable|boolean',
            'contract_fee_item_id' => 'nullable|integer',
            'tenant_id' => 'nullable|exists:contacts,id', // Keep for backward compatibility
            'voucher_date' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|in:CASH,CHEQUE,BANK_TRANSFER',
            'fee_item' => 'required|string|max:255',
            'payment_reference' => 'nullable|string|max:255',
            'receipt_from' => 'nullable|string|max:255',
            'property_name' => 'nullable|string|max:255',
            'unit_number' => 'nullable|string|max:255',
            'bank_account' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'branch_id' => 'nullable|integer|exists:branches,id'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            // Use ReceiptService to create receipt
            $receiptData = [
                'receipt_source_type' => $request->receipt_source_type ?? 'OTHER',
                'contact_id' => $request->contact_id ?? $request->tenant_id, // Support both
                'contract_id' => $request->contract_id,
                'link_to_contract' => $request->boolean('link_to_contract', false),
                'contract_fee_item_id' => $request->contract_fee_item_id,
                'voucher_date' => $request->voucher_date,
                'amount' => $request->amount,
                'payment_method' => $request->payment_method,
                'payment_reference' => $request->payment_reference,
                'fee_item' => $request->fee_item,
                'receipt_from' => $request->receipt_from,
                'property_name' => $request->property_name,
                'unit_number' => $request->unit_number,
                'bank_account' => $request->bank_account,
                'notes' => $request->notes,
                'branch_id' => $request->branch_id
            ];

            $voucher = $this->receiptService->createReceipt($receiptData);

            // Create journal entry if needed (for cheques, auto-post)
            if ($request->payment_method === 'CHEQUE' && !$voucher->journalEntry) {
                // Use AccountingService to create journal entry
                $contract = $voucher->contract;
                if ($contract) {
                    $branchId = $this->accountingService->getBranchIdFromContract($contract);
                    $account = $this->accountingService->getAccountForFeeItemDynamic($request->fee_item, $branchId);
                    
                    $journalEntry = $this->accountingService->createJournalEntry(
                        'RECEIPT_VOUCHER',
                        $voucher->id,
                        "Receipt voucher for {$request->fee_item}",
                        $voucher->voucher_date
                    );
                    
                    $paymentAccount = $this->accountingService->getAccountForPaymentMethod($request->payment_method, $branchId);
                    
                    $this->accountingService->addJournalEntryLine(
                        $journalEntry,
                        $paymentAccount,
                        $voucher->amount,
                        0,
                        "Receipt from {$voucher->receipt_from}"
                    );
                    
                    $this->accountingService->addJournalEntryLine(
                        $journalEntry,
                        $account,
                        0,
                        $voucher->amount,
                        "Income from {$request->fee_item}"
                    );
                    
                    $journalEntry->post();
                    
                    $voucher->update([
                        'journal_entry_id' => $journalEntry->id,
                        'status' => 'POSTED'
                    ]);
                }
            }

            // Audit Log
            FinanceAuditLog::create([
                'transaction_type' => 'RECEIPT',
                'transaction_id' => $voucher->id,
                'action' => 'CREATE',
                'user_id' => auth()->id(),
                'user_name' => auth()->user() ? auth()->user()->name : 'System',
                'user_role' => auth()->user() ? auth()->user()->role : 'User',
                'details' => $voucher->toArray(),
                'amount' => $voucher->amount,
                'ip_address' => $request->ip()
            ]);

            $voucher->load(['journalEntry', 'contract', 'cheque', 'contact']);

            return response()->json([
                'success' => true,
                'message' => 'Receipt voucher created successfully',
                'data' => $voucher
            ], 201);

        } catch (\Exception $e) {
            Log::error('Failed to create receipt voucher', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'data' => $request->all()
            ]);

            // Check if it's a duplicate entry error
            if (strpos($e->getMessage(), 'Duplicate entry') !== false && 
                strpos($e->getMessage(), 'unique_contract_fee_voucher') !== false) {
                return response()->json([
                    'success' => false,
                    'message' => 'This receipt already exists for the selected contract and fee item.',
                    'error_type' => 'duplicate_entry',
                    'error' => $e->getMessage()
                ], 422); // 422 Unprocessable Entity for validation/duplicate errors
            }

            return response()->json([
                'success' => false,
                'message' => 'Failed to create receipt voucher',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create journal entry manually
     */
    public function createJournalEntry(Request $request): JsonResponse
    {
        // Log the incoming request for debugging
        Log::info('Creating journal entry', [
            'request_data' => $request->all(),
            'user_id' => auth()->id()
        ]);

        $validator = Validator::make($request->all(), [
            'entry_date' => 'required|date',
            'description' => 'required|string|max:255',
            'source_type' => 'nullable|in:MANUAL,ADJUSTMENT,CORRECTION,OTHER',
            'notes' => 'nullable|string',
            'lines' => 'required|array|min:2',
            'lines.*.account_id' => 'required|integer|exists:chart_of_accounts,id',
            'lines.*.debit_amount' => 'required_without:lines.*.credit_amount|numeric|min:0',
            'lines.*.credit_amount' => 'required_without:lines.*.debit_amount|numeric|min:0',
            'lines.*.description' => 'nullable|string|max:255'
        ]);

        if ($validator->fails()) {
            Log::warning('Journal entry validation failed', [
                'errors' => $validator->errors()->toArray(),
                'request_data' => $request->all()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            DB::beginTransaction();

            // Validate that lines balance
            $totalDebit = 0;
            $totalCredit = 0;
            foreach ($request->lines as $line) {
                $totalDebit += floatval($line['debit_amount'] ?? 0);
                $totalCredit += floatval($line['credit_amount'] ?? 0);
            }

            if (abs($totalDebit - $totalCredit) > 0.01) {
                return response()->json([
                    'success' => false,
                    'message' => 'Journal entry lines must balance',
                    'errors' => [
                        'lines' => ['Total debit (' . $totalDebit . ') must equal total credit (' . $totalCredit . ')']
                    ]
                ], 422);
            }

            // Determine branch_id from the first account in the lines
            $branchId = null;
            if (!empty($request->lines)) {
                $firstAccountId = $request->lines[0]['account_id'] ?? null;
                if ($firstAccountId) {
                    $firstAccount = ChartOfAccount::find($firstAccountId);
                    if ($firstAccount && $firstAccount->branch_id) {
                        $branchId = $firstAccount->branch_id;
                    }
                }
            }

            // If branch_id still not determined, try to get from user's accessible branches
            if (!$branchId) {
                $user = auth()->user();
                if ($user && $user instanceof \App\Models\User) {
                    $accessibleBranchIds = $user->getAccessibleBranchIds();
                    if (!empty($accessibleBranchIds)) {
                        // Use the first accessible branch as default
                        $branchId = $accessibleBranchIds[0];
                    }
                }
            }

            // If still no branch_id, this is an error
            if (!$branchId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unable to determine branch. Please ensure accounts have branch_id set or user has branch access.',
                    'errors' => [
                        'branch_id' => ['Branch ID is required but could not be determined']
                    ]
                ], 422);
            }

            // Generate entry number
            $entryNumber = $this->accountingService->generateJournalEntryNumber();

            // Create journal entry
            $journalEntry = JournalEntry::create([
                'entry_number' => $entryNumber,
                'entry_date' => $request->entry_date,
                'description' => $request->description,
                'source_type' => $request->source_type ?? 'MANUAL',
                'source_id' => null,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'is_posted' => false,
                'posted_by' => null,
                'posted_date' => null,
                'created_by' => auth()->id() ?? 1,
                'updated_by' => null,
                'notes' => $request->notes,
                'branch_id' => $branchId
            ]);

            // Create journal entry lines
            foreach ($request->lines as $index => $lineData) {
                $account = ChartOfAccount::find($lineData['account_id']);
                if (!$account) {
                    throw new \Exception("Account not found: {$lineData['account_id']}");
                }

                JournalEntryLine::create([
                    'journal_entry_id' => $journalEntry->id,
                    'account_id' => $account->id,
                    'account_code' => $account->account_code,
                    'account_name' => $account->account_name,
                    'debit_amount' => floatval($lineData['debit_amount'] ?? 0),
                    'credit_amount' => floatval($lineData['credit_amount'] ?? 0),
                    'description' => $lineData['description'] ?? ''
                ]);
            }

            DB::commit();

            $journalEntry->load(['lines.account', 'postedBy']);

            return response()->json([
                'success' => true,
                'message' => 'Journal entry created successfully',
                'data' => $journalEntry
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create journal entry', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'data' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create journal entry: ' . $e->getMessage(),
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while creating the journal entry',
                'trace' => config('app.debug') ? $e->getTraceAsString() : null
            ], 500);
        }
    }

    /**
     * Get single journal entry
     */
    public function getJournalEntry($id): JsonResponse
    {
        try {
            $entry = JournalEntry::with(['lines.account', 'postedBy'])->find($id);

            if (!$entry) {
                return response()->json([
                    'success' => false,
                    'message' => 'Journal entry not found'
                ], 404);
            }

            return response()->json([
                'success' => true,
                'data' => $entry
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch journal entry',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update journal entry
     */
    public function updateJournalEntry(Request $request, $id): JsonResponse
    {
        $entry = JournalEntry::find($id);

        if (!$entry) {
            return response()->json([
                'success' => false,
                'message' => 'Journal entry not found'
            ], 404);
        }

        if ($entry->is_posted) {
            return response()->json([
                'success' => false,
                'message' => 'Only DRAFT journal entries can be updated'
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'entry_date' => 'sometimes|required|date',
            'description' => 'sometimes|required|string|max:255',
            'notes' => 'nullable|string',
            'lines' => 'sometimes|required|array|min:2',
            'lines.*.account_id' => 'required|exists:chart_of_accounts,id',
            'lines.*.debit_amount' => 'required_without:lines.*.credit_amount|numeric|min:0',
            'lines.*.credit_amount' => 'required_without:lines.*.debit_amount|numeric|min:0',
            'lines.*.description' => 'nullable|string|max:255'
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

            // Update entry fields
            if ($request->has('entry_date')) {
                $entry->entry_date = $request->entry_date;
            }
            if ($request->has('description')) {
                $entry->description = $request->description;
            }
            if ($request->has('notes')) {
                $entry->notes = $request->notes;
            }

            // Update lines if provided
            if ($request->has('lines')) {
                // Validate that lines balance
                $totalDebit = 0;
                $totalCredit = 0;
                foreach ($request->lines as $line) {
                    $totalDebit += floatval($line['debit_amount'] ?? 0);
                    $totalCredit += floatval($line['credit_amount'] ?? 0);
                }

                if (abs($totalDebit - $totalCredit) > 0.01) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Journal entry lines must balance',
                        'errors' => [
                            'lines' => ['Total debit (' . $totalDebit . ') must equal total credit (' . $totalCredit . ')']
                        ]
                    ], 422);
                }

                // Delete existing lines
                $entry->lines()->delete();

                // Create new lines
                foreach ($request->lines as $lineData) {
                    $account = ChartOfAccount::find($lineData['account_id']);
                    if (!$account) {
                        throw new \Exception("Account not found: {$lineData['account_id']}");
                    }

                    JournalEntryLine::create([
                        'journal_entry_id' => $entry->id,
                        'account_id' => $account->id,
                        'account_code' => $account->account_code,
                        'account_name' => $account->account_name,
                        'debit_amount' => floatval($lineData['debit_amount'] ?? 0),
                        'credit_amount' => floatval($lineData['credit_amount'] ?? 0),
                        'description' => $lineData['description'] ?? ''
                    ]);
                }

                $entry->total_debit = $totalDebit;
                $entry->total_credit = $totalCredit;
            }

            $entry->save();

            DB::commit();

            $entry->load(['lines.account', 'postedBy']);

            return response()->json([
                'success' => true,
                'message' => 'Journal entry updated successfully',
                'data' => $entry
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to update journal entry', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'entry_id' => $id,
                'data' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update journal entry',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Post journal entry
     */
    public function postJournalEntry(Request $request, $id): JsonResponse
    {
        try {
            $entry = JournalEntry::with('lines')->find($id);

            if (!$entry) {
                return response()->json([
                    'success' => false,
                    'message' => 'Journal entry not found'
                ], 404);
            }

            if ($entry->is_posted) {
                return response()->json([
                    'success' => false,
                    'message' => 'Journal entry is already posted'
                ], 422);
            }

            if (!$entry->isBalanced()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Journal entry is not balanced. Total debit must equal total credit.'
                ], 422);
            }

            if ($entry->lines->count() < 2) {
                return response()->json([
                    'success' => false,
                    'message' => 'Journal entry must have at least 2 lines'
                ], 422);
            }

            $entry->post();

            $entry->load(['lines.account', 'postedBy']);

            return response()->json([
                'success' => true,
                'message' => 'Journal entry posted successfully',
                'data' => $entry
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to post journal entry', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'entry_id' => $id
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to post journal entry',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Approve a receipt voucher (for Cash payments)
     * Creates journal entry and posts to GL
     */
    public function approveReceipt(Request $request, $id): JsonResponse
    {
        try {
            $voucher = FinancialVoucher::find($id);
            if (!$voucher) {
                return response()->json([
                    'success' => false,
                    'message' => 'Receipt voucher not found'
                ], 404);
            }

            // Only allow approval of Cash and Bank Transfer payments with PENDING status
            if (!in_array(strtoupper($voucher->payment_method), ['CASH', 'BANK_TRANSFER'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only Cash and Bank Transfer receipts require approval. Cheque receipts are auto-posted.'
                ], 400);
            }

            if ($voucher->approval_status === 'APPROVED') {
                return response()->json([
                    'success' => false,
                    'message' => 'Receipt is already approved'
                ], 400);
            }

            if ($voucher->approval_status !== 'PENDING') {
                return response()->json([
                    'success' => false,
                    'message' => 'Only PENDING receipts can be approved'
                ], 400);
            }

            DB::beginTransaction();

            // Get contract for account mapping
            $contract = $voucher->contract;
            if (!$contract) {
                // Create minimal contract object
                $contract = (object) [
                    'id' => $voucher->contract_id,
                    'contract_reference' => 'MANUAL',
                    'tenant_id' => $voucher->tenant_id,
                    'tenant_name' => $voucher->receipt_from,
                    'property_name' => $voucher->property_name,
                    'unit_number' => $voucher->unit_number
                ];
            }

            // Get branch_id
            $branchId = $voucher->branch_id ?? $this->accountingService->getBranchIdFromContract($contract);

            // NEW LANDLORD ACCOUNTING LOGIC: Check fee item belongs_to flag
            $feeItem = \App\Models\FeeItem::where('name', $voucher->fee_item)->first();
            $belongsTo = $feeItem ? $feeItem->belongs_to : 'LANDLORD'; // Default to LANDLORD if not found
            
            // Determine credit account based on belongs_to flag
            if ($belongsTo === 'MANAGEMENT') {
                // MANAGEMENT fee: Post to Management Income account
                $account = $this->accountingService->getAccountForFeeItemDynamic($voucher->fee_item, $branchId);
                if (!$account) {
                    throw new \Exception("Management income account not found for fee item: {$voucher->fee_item}");
                }
                $creditDescription = "Management income from {$voucher->fee_item}";
                
            } else {
                // LANDLORD fee: Post to Owner Payable account
                if (!$contract || !isset($contract->owner_payable_account_id)) {
                    // Fallback to old logic if no owner payable account
                    Log::warning('No owner payable account found for contract, using default account', [
                        'voucher_id' => $voucher->id,
                        'contract_id' => $voucher->contract_id
                    ]);
                    $account = $this->accountingService->getAccountForFeeItemDynamic($voucher->fee_item, $branchId);
                    if (!$account) {
                        throw new \Exception("Account not found for fee item: {$voucher->fee_item}");
                    }
                    $creditDescription = "Income from {$voucher->fee_item}";
                } else {
                    // Use owner payable account
                    $account = \App\Models\ChartOfAccount::find($contract->owner_payable_account_id);
                    if (!$account) {
                        throw new \Exception("Owner payable account not found for contract");
                    }
                    $creditDescription = "Owner rental income - {$voucher->fee_item}";
                }
            }

            // Create journal entry
            $journalEntry = $this->accountingService->createJournalEntry(
                'RECEIPT_VOUCHER',
                $voucher->id,
                "Receipt voucher for {$voucher->fee_item} - {$voucher->voucher_number}",
                $voucher->voucher_date,
                $branchId
            );

            // Get payment method account (Cash or Bank Transfer)
            $paymentAccount = $this->accountingService->getAccountForPaymentMethod($voucher->payment_method, $branchId);
            
            if (!$paymentAccount) {
                throw new \Exception("Payment account not found for payment method: {$voucher->payment_method}");
            }
            
            if (!$account) {
                throw new \Exception("Credit account not found for fee item: {$voucher->fee_item}");
            }

            // Add journal entry lines
            $this->accountingService->addJournalEntryLine(
                $journalEntry, 
                $paymentAccount, 
                $voucher->amount, 
                0, 
                "Receipt from {$voucher->receipt_from}"
            );
            
            $this->accountingService->addJournalEntryLine(
                $journalEntry, 
                $account, 
                0, 
                $voucher->amount, 
                $creditDescription
            );

            // Post journal entry
            $journalEntry->post();

            // Update voucher
            $voucher->update([
                'journal_entry_id' => $journalEntry->id,
                'status' => 'POSTED',
                'approval_status' => 'APPROVED',
                'approved_by' => auth()->id(),
                'approved_at' => now(),
                'approval_remarks' => $request->remarks ?? 'Approved via mark as paid'
            ]);

            // Audit Log
            FinanceAuditLog::create([
                'transaction_type' => 'RECEIPT',
                'transaction_id' => $voucher->id,
                'action' => 'APPROVE',
                'user_id' => auth()->id(),
                'user_name' => auth()->user() ? auth()->user()->name : 'System',
                'user_role' => auth()->user() ? auth()->user()->role : 'User',
                'details' => [
                    'approval_status' => 'APPROVED',
                    'remarks' => $request->remarks ?? 'Approved via mark as paid',
                    'belongs_to' => $belongsTo,
                    'credit_account' => $account->account_name
                ],
                'amount' => $voucher->amount,
                'branch_id' => $branchId,
                'ip_address' => $request->ip()
            ]);

            DB::commit();

            $voucher->load(['journalEntry', 'contract', 'cheque', 'approver']);

            return response()->json([
                'success' => true,
                'message' => 'Receipt approved successfully. Financial impact has been applied to Chart of Accounts.',
                'data' => $voucher
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to approve receipt', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'voucher_id' => $id,
                'voucher' => $voucher ? [
                    'id' => $voucher->id,
                    'voucher_number' => $voucher->voucher_number,
                    'payment_method' => $voucher->payment_method,
                    'fee_item' => $voucher->fee_item,
                    'approval_status' => $voucher->approval_status
                ] : null
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to approve receipt',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while approving the receipt. Please check the logs.',
                'debug' => config('app.debug') ? [
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'trace' => $e->getTraceAsString()
                ] : null
            ], 500);
        }
    }

    /**
     * Get contracts for a contact
     */
    public function getContactContracts(Request $request, $id): JsonResponse
    {
        try {
            $contact = Contact::findOrFail($id);
            
            // Get contracts where contact is tenant - include active and expired contracts
            // Note: Contacts use UUID strings, but contracts.tenant_id is integer
            // So we match by contact name (property_owner field) which is more reliable
            $contracts = Contract::where('property_owner', $contact->name)
                ->whereIn('status', ['active', 'expired']) // Include both active and expired
                ->orderBy('created_at', 'desc')
                ->get();
            
            // Also try direct tenant_id match in case it's stored differently
            if ($contracts->isEmpty()) {
                $contracts = Contract::where(function($query) use ($id) {
                        $query->where('tenant_id', $id)
                              ->orWhere('tenant_id', (string)$id);
                    })
                    ->whereIn('status', ['active', 'expired'])
                    ->orderBy('created_at', 'desc')
                    ->get();
            }
            
            Log::info('Fetched contracts for contact', [
                'contact_id' => $id,
                'contact_name' => $contact->name,
                'contracts_count' => $contracts->count()
            ]);
            
            return response()->json([
                'success' => true,
                'data' => $contracts
            ]);
            
        } catch (\Exception $e) {
            Log::error('Failed to get contact contracts', [
                'contact_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to get contact contracts',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get properties/units for a contact
     */
    public function getContactProperties(Request $request, $id): JsonResponse
    {
        try {
            $properties = $this->receiptService->getContactProperties($id);
            
            return response()->json([
                'success' => true,
                'data' => $properties
            ]);
            
        } catch (\Exception $e) {
            Log::error('Failed to get contact properties', [
                'contact_id' => $id,
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to get contact properties',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get unpaid fee items for a contract
     */
    public function getContractFeeItems(Request $request, $id): JsonResponse
    {
        try {
            $unpaidItems = $this->contractService->getUnpaidFeeItems($id);
            
            return response()->json([
                'success' => true,
                'data' => $unpaidItems
            ]);
            
        } catch (\Exception $e) {
            Log::error('Failed to get contract fee items', [
                'contract_id' => $id,
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to get contract fee items',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Link receipt to contract
     */
    public function linkReceiptToContract(Request $request, $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'contract_id' => 'required|exists:contracts,id',
            'fee_item' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $voucher = FinancialVoucher::findOrFail($id);
            $contract = Contract::findOrFail($request->contract_id);
            
            $this->receiptService->linkToContract(
                $voucher,
                $contract,
                $request->fee_item,
                $request->amount
            );
            
            $voucher->load(['contract', 'contact']);
            
            return response()->json([
                'success' => true,
                'message' => 'Receipt linked to contract successfully',
                'data' => $voucher
            ]);
            
        } catch (\Exception $e) {
            Log::error('Failed to link receipt to contract', [
                'receipt_id' => $id,
                'contract_id' => $request->contract_id,
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to link receipt to contract',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete receipt voucher
     * Note: Only deletes DRAFT or PENDING vouchers. POSTED vouchers should be reversed instead.
     */
    public function deleteReceiptVoucher($id): JsonResponse
    {
        try {
            DB::beginTransaction();
            
            $voucher = FinancialVoucher::findOrFail($id);
            
            // Security check: only allow deleting DRAFT, PENDING, or REVERSED vouchers
            if ($voucher->status === 'POSTED') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete posted vouchers. Please reverse the voucher first or contact administrator.'
                ], 422);
            }
            
            // Log the deletion for audit purposes
            FinanceAuditLog::create([
                'transaction_type' => 'RECEIPT',
                'transaction_id' => $voucher->id,
                'action' => 'DELETE',
                'user_id' => auth()->id(),
                'user_name' => auth()->user() ? auth()->user()->name : 'System',
                'user_role' => auth()->user() ? auth()->user()->role : 'User',
                'details' => $voucher->toArray(),
                'amount' => $voucher->amount,
                'ip_address' => request()->ip()
            ]);
            
            // Delete the voucher
            $voucher->delete();
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Receipt voucher deleted successfully'
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to delete receipt voucher', [
                'voucher_id' => $id,
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete receipt voucher',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reverse posted receipt voucher
     * Creates a reversal journal entry and marks voucher as REVERSED
     */
    public function reverseReceiptVoucher($id): JsonResponse
    {
        try {
            DB::beginTransaction();
            
            $voucher = FinancialVoucher::findOrFail($id);
            
            // Can only reverse POSTED vouchers
            if ($voucher->status !== 'POSTED') {
                return response()->json([
                    'success' => false,
                    'message' => 'Only posted vouchers can be reversed'
                ], 422);
            }
            
            // Reverse the voucher and its journal entry
            if ($voucher->journalEntry) {
                $voucher->journalEntry->reverse();
            }
            $voucher->reverse();
            
            // Log the reversal for audit purposes
            FinanceAuditLog::create([
                'transaction_type' => 'RECEIPT',
                'transaction_id' => $voucher->id,
                'action' => 'REVERSE',
                'user_id' => auth()->id(),
                'user_name' => auth()->user() ? auth()->user()->name : 'System',
                'user_role' => auth()->user() ? auth()->user()->role : 'User',
                'details' => $voucher->toArray(),
                'amount' => $voucher->amount,
                'ip_address' => request()->ip()
            ]);
            
            DB::commit();
            
            $voucher->load('journalEntry');
            
            return response()->json([
                'success' => true,
                'message' => 'Receipt voucher reversed successfully',
                'data' => $voucher
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to reverse receipt voucher', [
                'voucher_id' => $id,
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to reverse receipt voucher',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
