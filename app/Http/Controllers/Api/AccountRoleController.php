<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccountRole;
use App\Models\AccountRoleMapping;
use App\Models\ChartOfAccount;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AccountRoleController extends Controller
{
    /**
     * Get all account roles
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = AccountRole::query();

            // Filter by category
            if ($request->has('category')) {
                $query->where('role_category', $request->category);
            }

            // Filter by active status
            if ($request->has('active')) {
                $query->where('is_active', $request->boolean('active'));
            }

            // Include mappings
            if ($request->boolean('with_mappings')) {
                $query->with(['mappings.chartOfAccount', 'mappings.branch']);
            }

            $roles = $query->orderBy('role_category')
                ->orderBy('display_order')
                ->orderBy('role_name')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $roles
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to fetch account roles', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch account roles',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get single account role
     */
    public function show($id): JsonResponse
    {
        try {
            $role = AccountRole::with(['mappings.chartOfAccount', 'mappings.branch'])->find($id);

            if (!$role) {
                return response()->json([
                    'success' => false,
                    'message' => 'Account role not found'
                ], 404);
            }

            return response()->json([
                'success' => true,
                'data' => $role
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch account role',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create new account role
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'role_code' => 'required|string|max:50|unique:account_roles,role_code',
            'role_name' => 'required|string|max:255',
            'role_category' => 'required|in:ASSET,LIABILITY,EQUITY,REVENUE,EXPENSE',
            'normal_balance' => 'required|in:DEBIT,CREDIT',
            'description' => 'nullable|string',
            'is_system_role' => 'boolean',
            'is_active' => 'boolean',
            'display_order' => 'integer|min:0'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $role = AccountRole::create($request->all());

            return response()->json([
                'success' => true,
                'message' => 'Account role created successfully',
                'data' => $role
            ], 201);

        } catch (\Exception $e) {
            Log::error('Failed to create account role', [
                'error' => $e->getMessage(),
                'data' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create account role',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update account role
     */
    public function update(Request $request, $id): JsonResponse
    {
        $role = AccountRole::find($id);

        if (!$role) {
            return response()->json([
                'success' => false,
                'message' => 'Account role not found'
            ], 404);
        }

        // Prevent modification of system roles' critical fields
        if ($role->is_system_role && $request->has(['role_code', 'role_category', 'normal_balance'])) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot modify critical fields of system roles'
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'role_code' => 'sometimes|string|max:50|unique:account_roles,role_code,' . $id,
            'role_name' => 'sometimes|string|max:255',
            'role_category' => 'sometimes|in:ASSET,LIABILITY,EQUITY,REVENUE,EXPENSE',
            'normal_balance' => 'sometimes|in:DEBIT,CREDIT',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
            'display_order' => 'integer|min:0'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $role->update($request->all());

            return response()->json([
                'success' => true,
                'message' => 'Account role updated successfully',
                'data' => $role
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to update account role', [
                'role_id' => $id,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update account role',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete account role
     */
    public function destroy($id): JsonResponse
    {
        $role = AccountRole::find($id);

        if (!$role) {
            return response()->json([
                'success' => false,
                'message' => 'Account role not found'
            ], 404);
        }

        // Prevent deletion of system roles
        if ($role->is_system_role) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete system roles'
            ], 422);
        }

        try {
            $role->delete();

            return response()->json([
                'success' => true,
                'message' => 'Account role deleted successfully'
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to delete account role', [
                'role_id' => $id,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete account role',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Map account role to chart of account
     */
    public function mapToAccount(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'account_role_id' => 'required|exists:account_roles,id',
            'chart_of_account_id' => 'required|exists:chart_of_accounts,id',
            'branch_id' => 'nullable|exists:branches,id',
            'notes' => 'nullable|string'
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

            // Check if mapping already exists
            $existingMapping = AccountRoleMapping::where('account_role_id', $request->account_role_id)
                ->where('branch_id', $request->branch_id)
                ->first();

            if ($existingMapping) {
                // Update existing mapping
                $existingMapping->update([
                    'chart_of_account_id' => $request->chart_of_account_id,
                    'is_active' => true,
                    'notes' => $request->notes
                ]);
                $mapping = $existingMapping;
            } else {
                // Create new mapping
                $mapping = AccountRoleMapping::create([
                    'account_role_id' => $request->account_role_id,
                    'chart_of_account_id' => $request->chart_of_account_id,
                    'branch_id' => $request->branch_id,
                    'is_active' => true,
                    'notes' => $request->notes
                ]);
            }

            DB::commit();

            $mapping->load(['accountRole', 'chartOfAccount', 'branch']);

            return response()->json([
                'success' => true,
                'message' => 'Account role mapped successfully',
                'data' => $mapping
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to map account role', [
                'error' => $e->getMessage(),
                'data' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to map account role',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove account role mapping
     */
    public function unmapFromAccount($mappingId): JsonResponse
    {
        try {
            $mapping = AccountRoleMapping::find($mappingId);

            if (!$mapping) {
                return response()->json([
                    'success' => false,
                    'message' => 'Mapping not found'
                ], 404);
            }

            $mapping->delete();

            return response()->json([
                'success' => true,
                'message' => 'Account role unmapped successfully'
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to unmap account role', [
                'mapping_id' => $mappingId,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to unmap account role',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get mappings for a specific branch
     */
    public function getMappingsForBranch($branchId): JsonResponse
    {
        try {
            $mappings = AccountRoleMapping::with(['accountRole', 'chartOfAccount'])
                ->where('branch_id', $branchId)
                ->where('is_active', true)
                ->get()
                ->groupBy('accountRole.role_category');

            return response()->json([
                'success' => true,
                'data' => $mappings
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch mappings',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Seed default system roles
     */
    public function seedSystemRoles(): JsonResponse
    {
        try {
            DB::beginTransaction();

            $systemRoles = [
                // Asset Roles
                ['role_code' => 'CASH', 'role_name' => 'Cash Account', 'role_category' => 'ASSET', 'normal_balance' => 'DEBIT', 'description' => 'Cash in hand account', 'display_order' => 1],
                ['role_code' => 'BANK', 'role_name' => 'Bank Account', 'role_category' => 'ASSET', 'normal_balance' => 'DEBIT', 'description' => 'Bank account for transactions', 'display_order' => 2],
                ['role_code' => 'ACCOUNTS_RECEIVABLE', 'role_name' => 'Accounts Receivable', 'role_category' => 'ASSET', 'normal_balance' => 'DEBIT', 'description' => 'Amounts owed by customers', 'display_order' => 3],
                ['role_code' => 'PDC_RECEIVABLE', 'role_name' => 'PDC Receivable', 'role_category' => 'ASSET', 'normal_balance' => 'DEBIT', 'description' => 'Post-dated cheques receivable', 'display_order' => 4],
                
                // Liability Roles
                ['role_code' => 'ACCOUNTS_PAYABLE', 'role_name' => 'Accounts Payable', 'role_category' => 'LIABILITY', 'normal_balance' => 'CREDIT', 'description' => 'Amounts owed to vendors', 'display_order' => 1],
                ['role_code' => 'SECURITY_DEPOSITS_PAYABLE', 'role_name' => 'Security Deposits Payable', 'role_category' => 'LIABILITY', 'normal_balance' => 'CREDIT', 'description' => 'Tenant security deposits held', 'display_order' => 2],
                ['role_code' => 'VAT_PAYABLE', 'role_name' => 'VAT Payable', 'role_category' => 'LIABILITY', 'normal_balance' => 'CREDIT', 'description' => 'VAT collected from customers', 'display_order' => 3],
                ['role_code' => 'OWNER_PAYABLES', 'role_name' => 'Owner Payables', 'role_category' => 'LIABILITY', 'normal_balance' => 'CREDIT', 'description' => 'Amounts payable to property owners', 'display_order' => 4],
                
                // Revenue Roles
                ['role_code' => 'RENTAL_INCOME', 'role_name' => 'Rental Income', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Income from property rentals', 'display_order' => 1],
                ['role_code' => 'ADMIN_FEES', 'role_name' => 'Administration Fees', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Administrative service fees', 'display_order' => 2],
                ['role_code' => 'COMMISSION_INCOME', 'role_name' => 'Commission Income', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Commission earned', 'display_order' => 3],
                ['role_code' => 'VAT_INCOME', 'role_name' => 'VAT Income', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'VAT collected', 'display_order' => 4],
                ['role_code' => 'PENALTY_INCOME', 'role_name' => 'Penalty Income', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Late fees and penalties', 'display_order' => 5],
                
                // Expense Roles
                ['role_code' => 'BUILDING_MAINTENANCE', 'role_name' => 'Building Maintenance', 'role_category' => 'EXPENSE', 'normal_balance' => 'DEBIT', 'description' => 'Building maintenance costs', 'display_order' => 1],
                ['role_code' => 'UTILITIES', 'role_name' => 'Utilities', 'role_category' => 'EXPENSE', 'normal_balance' => 'DEBIT', 'description' => 'Utility expenses', 'display_order' => 2],
                ['role_code' => 'SALARIES', 'role_name' => 'Salaries', 'role_category' => 'EXPENSE', 'normal_balance' => 'DEBIT', 'description' => 'Staff salaries', 'display_order' => 3],
                ['role_code' => 'OFFICE_EXPENSES', 'role_name' => 'Office Expenses', 'role_category' => 'EXPENSE', 'normal_balance' => 'DEBIT', 'description' => 'General office expenses', 'display_order' => 4],
                ['role_code' => 'AGENT_COMMISSION', 'role_name' => 'Agent Commission', 'role_category' => 'EXPENSE', 'normal_balance' => 'DEBIT', 'description' => 'Commission paid to agents', 'display_order' => 5],
            ];

            foreach ($systemRoles as $roleData) {
                AccountRole::updateOrCreate(
                    ['role_code' => $roleData['role_code']],
                    array_merge($roleData, ['is_system_role' => true, 'is_active' => true])
                );
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'System roles seeded successfully',
                'count' => count($systemRoles)
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to seed system roles', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to seed system roles',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
