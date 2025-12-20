<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\AccountRole;
use App\Models\AccountRoleMapping;
use App\Models\ChartOfAccount;
use App\Models\Branch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AccountRoleMappingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     * Creates account role mappings for all branches.
     * 
     * Usage: php artisan db:seed --class=AccountRoleMappingSeeder
     */
    public function run(): void
    {
        $branches = Branch::all();
        
        if ($branches->isEmpty()) {
            $this->command->warn('No branches found. Please run BranchSeeder first.');
            return;
        }

        $roles = AccountRole::all();
        
        if ($roles->isEmpty()) {
            $this->command->warn('No account roles found. Please run AccountRoleSeeder first.');
            return;
        }

        DB::beginTransaction();
        
        try {
            foreach ($branches as $branch) {
                $this->command->info("Creating role mappings for branch: {$branch->name} ({$branch->code})");
                $this->createMappingsForBranch($branch, $roles);
            }
            
            DB::commit();
            $this->command->info('Account role mappings seeded successfully!');
            
        } catch (\Exception $e) {
            DB::rollBack();
            $this->command->error('Failed to seed role mappings: ' . $e->getMessage());
            Log::error('AccountRoleMappingSeeder failed', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Create role mappings for a specific branch.
     */
    private function createMappingsForBranch(Branch $branch, $roles): void
    {
        // Define role to account code mapping
        // These are the default mappings - can be customized per branch
        $roleAccountMappings = $this->getRoleAccountMappings($branch);

        foreach ($roles as $role) {
            $accountCode = $roleAccountMappings[$role->role_code] ?? null;
            
            if (!$accountCode) {
                $this->command->warn("  No mapping defined for role: {$role->role_code}");
                continue;
            }

            // Find the account - first try branch-specific, then global
            $account = ChartOfAccount::where('account_code', $accountCode)
                ->where(function($q) use ($branch) {
                    $q->where('branch_id', $branch->id)
                      ->orWhereNull('branch_id');
                })
                ->orderByRaw('branch_id IS NULL') // Prefer branch-specific
                ->first();

            if (!$account) {
                $this->command->warn("  Account {$accountCode} not found for role {$role->role_code}");
                continue;
            }

            // Create or update the mapping
            AccountRoleMapping::updateOrCreate(
                [
                    'account_role_id' => $role->id,
                    'branch_id' => $branch->id,
                ],
                [
                    'chart_of_account_id' => $account->id,
                    'is_active' => true,
                    'notes' => "Auto-created by seeder"
                ]
            );

            $this->command->line("  Mapped {$role->role_code} -> {$account->account_code} ({$account->account_name})");
        }
    }

    /**
     * Get role to account code mappings for a branch.
     * Override specific mappings per branch if needed.
     */
    private function getRoleAccountMappings(Branch $branch): array
    {
        // Base mappings (apply to all branches)
        $baseMappings = [
            // Asset Roles
            'CASH' => '1015',
            'BANK' => '1010',
            'ACCOUNTS_RECEIVABLE' => '1020',
            'PDC_RECEIVABLE' => '1025',
            
            // Liability Roles
            'ACCOUNTS_PAYABLE' => '2010',
            'SECURITY_DEPOSITS_PAYABLE' => '2015',
            'VAT_PAYABLE' => '2025',
            'OWNER_PAYABLES' => '2030',
            'UNEARNED_REVENUE' => '2040',
            
            // Revenue Roles - Properties Revenue
            'PROPERTIES_REVENUE' => '4100',
            
            // Revenue Roles - Fees Collections
            'COMMISSION_FEES' => '4201',
            'ADMIN_CHARGES' => '4202',
            'TERMINATION_FEES' => '4203',
            'CHEQUE_FINE' => '4204',
            'OTHER_REVENUE' => '4205',
            'MAINTENANCE_FEES' => '4206',
            'PARKING_FEES' => '4207',
            'SEWERAGE_FEES' => '4208',
            'CASE_CHARGES' => '4209',
            'TENANCY_ATTESTATION' => '4210',
            'EJARI_FEES' => '4211',
            
            // Revenue Roles - Indirect Income
            'DISCOUNT_RECEIVED' => '4301',
            'MISC_INCOME' => '4303',
            'INTEREST_RECEIVED' => '4304',
            'ROUND_OFF' => '4305',
            
            // Equity Roles
            'SHARE_CAPITAL' => '3010',
            'STATUTORY_RESERVE' => '3020',
            'RETAINED_EARNINGS' => '3030',
            'CURRENT_ACCOUNT' => '3040',
            
            // Expense Roles
            'BUILDING_MAINTENANCE' => '5040',
            'UTILITIES' => '5050',
            'SALARIES' => '5010',
            'OFFICE_EXPENSES' => '5020',
            'AGENT_COMMISSION' => '5060',
            'GENERAL_EXPENSES' => '5130',
        ];

        // Branch-specific overrides (if needed)
        // Example: Different bank accounts per branch
        switch ($branch->code) {
            case 'AA': // Al Ain
                // Can override specific mappings here
                // $baseMappings['BANK'] = '1010-AA';
                break;
            case 'AUH': // Abu Dhabi
                // $baseMappings['BANK'] = '1010-AUH';
                break;
            case 'SHJ': // Sharjah
                // $baseMappings['BANK'] = '1010-SHJ';
                break;
        }

        return $baseMappings;
    }
}
