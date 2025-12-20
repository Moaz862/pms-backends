<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Branch;
use App\Models\ChartOfAccount;

class BranchChartOfAccountsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     * Creates branch-specific Chart of Accounts with customizable templates.
     * 
     * Usage: php artisan db:seed --class=BranchChartOfAccountsSeeder
     */
    public function run(): void
    {
        $branches = Branch::all();

        if ($branches->isEmpty()) {
            $this->command->warn('No branches found. Please run BranchSeeder first.');
            return;
        }

        foreach ($branches as $branch) {
            $this->command->info("Creating COA for branch: {$branch->name}");
            $this->createBranchCOA($branch);
        }

        $this->command->info('Branch-specific Chart of Accounts seeded successfully!');
    }

    /**
     * Create Chart of Accounts for a specific branch.
     */
    private function createBranchCOA(Branch $branch): void
    {
        $accounts = $this->getCOAForBranch($branch);

        foreach ($accounts as $accountData) {
            $parentId = null;
            if (isset($accountData['parent_code'])) {
                $parent = ChartOfAccount::where('branch_id', $branch->id)
                    ->where('account_code', $accountData['parent_code'])
                    ->first();
                $parentId = $parent ? $parent->id : null;
            }

            ChartOfAccount::updateOrCreate(
                [
                    'branch_id' => $branch->id,
                    'account_code' => $accountData['code'],
                ],
                [
                    'account_name' => $accountData['name'],
                    'account_type' => $accountData['type'],
                    'parent_account_id' => $parentId,
                    'level' => $accountData['level'] ?? 0,
                    'description' => $accountData['description'] ?? null,
                    'is_active' => true,
                ]
            );
        }
    }

    /**
     * Get COA template for a specific branch.
     * Override this method or add branch-specific logic for different COA structures.
     */
    private function getCOAForBranch(Branch $branch): array
    {
        // You can customize COA per branch by checking $branch->code
        switch ($branch->code) {
            case 'DXB':
                return $this->getDubaiCOA($branch);
            case 'AUH':
                return $this->getAbuDhabiCOA($branch);
            default:
                return $this->getDefaultCOA($branch);
        }
    }

    /**
     * Dubai-specific COA with DLD fees and Dubai-specific accounts.
     */
    private function getDubaiCOA(Branch $branch): array
    {
        $base = $this->getDefaultCOA($branch);
        
        // Add Dubai-specific accounts
        $dubaiSpecific = [
            ['code' => '4025', 'name' => 'DLD Registration Fees', 'type' => 'revenue', 'parent_code' => '4000', 'level' => 1, 'description' => 'Dubai Land Department registration fees'],
            ['code' => '4026', 'name' => 'Ejari Fees', 'type' => 'revenue', 'parent_code' => '4000', 'level' => 1, 'description' => 'Ejari registration fees'],
            ['code' => '5045', 'name' => 'DEWA Charges', 'type' => 'expense', 'parent_code' => '5000', 'level' => 1, 'description' => 'Dubai Electricity and Water Authority'],
        ];

        return array_merge($base, $dubaiSpecific);
    }

    /**
     * Abu Dhabi-specific COA with ADM fees and Abu Dhabi-specific accounts.
     */
    private function getAbuDhabiCOA(Branch $branch): array
    {
        $base = $this->getDefaultCOA($branch);
        
        // Add Abu Dhabi-specific accounts
        $abuDhabiSpecific = [
            ['code' => '4025', 'name' => 'ADM Registration Fees', 'type' => 'revenue', 'parent_code' => '4000', 'level' => 1, 'description' => 'Abu Dhabi Municipality registration fees'],
            ['code' => '4026', 'name' => 'Tawtheeq Fees', 'type' => 'revenue', 'parent_code' => '4000', 'level' => 1, 'description' => 'Tawtheeq registration fees'],
            ['code' => '5045', 'name' => 'ADDC Charges', 'type' => 'expense', 'parent_code' => '5000', 'level' => 1, 'description' => 'Abu Dhabi Distribution Company'],
        ];

        return array_merge($base, $abuDhabiSpecific);
    }

    /**
     * Default COA template for all branches.
     */
    private function getDefaultCOA(Branch $branch): array
    {
        $branchCode = $branch->code;

        return [
            // Assets
            ['code' => '1000', 'name' => 'Assets', 'type' => 'asset', 'level' => 0],
            ['code' => '1010', 'name' => "Bank Account - {$branchCode}", 'type' => 'asset', 'parent_code' => '1000', 'level' => 1],
            ['code' => '1015', 'name' => "Cash in Hand - {$branchCode}", 'type' => 'asset', 'parent_code' => '1000', 'level' => 1],
            ['code' => '1020', 'name' => 'Accounts Receivable', 'type' => 'asset', 'parent_code' => '1000', 'level' => 1],
            ['code' => '1025', 'name' => 'PDC Receivable', 'type' => 'asset', 'parent_code' => '1000', 'level' => 1],
            ['code' => '1030', 'name' => 'Security Deposits', 'type' => 'asset', 'parent_code' => '1000', 'level' => 1],
            ['code' => '1040', 'name' => 'Advances to Vendors', 'type' => 'asset', 'parent_code' => '1000', 'level' => 1],
            
            // Liabilities
            ['code' => '2000', 'name' => 'Liabilities', 'type' => 'liability', 'level' => 0],
            ['code' => '2010', 'name' => 'Accounts Payable', 'type' => 'liability', 'parent_code' => '2000', 'level' => 1],
            ['code' => '2015', 'name' => 'Security Deposits Payable', 'type' => 'liability', 'parent_code' => '2000', 'level' => 1],
            ['code' => '2020', 'name' => 'PDC Payable', 'type' => 'liability', 'parent_code' => '2000', 'level' => 1],
            ['code' => '2030', 'name' => 'Owner Payables', 'type' => 'liability', 'parent_code' => '2000', 'level' => 1],
            
            // Equity
            ['code' => '3000', 'name' => 'Equity', 'type' => 'equity', 'level' => 0],
            ['code' => '3010', 'name' => 'Owner Equity', 'type' => 'equity', 'parent_code' => '3000', 'level' => 1],
            ['code' => '3020', 'name' => 'Retained Earnings', 'type' => 'equity', 'parent_code' => '3000', 'level' => 1],
            
            // Revenue
            ['code' => '4000', 'name' => 'Revenue', 'type' => 'revenue', 'level' => 0],
            ['code' => '4010', 'name' => 'Rental Income', 'type' => 'revenue', 'parent_code' => '4000', 'level' => 1],
            ['code' => '4020', 'name' => 'Admin Fees', 'type' => 'revenue', 'parent_code' => '4000', 'level' => 1],
            ['code' => '4030', 'name' => 'Commission Fees', 'type' => 'revenue', 'parent_code' => '4000', 'level' => 1],
            ['code' => '4040', 'name' => 'Parking Fees', 'type' => 'revenue', 'parent_code' => '4000', 'level' => 1],
            ['code' => '4050', 'name' => 'VAT Income', 'type' => 'revenue', 'parent_code' => '4000', 'level' => 1],
            ['code' => '4060', 'name' => 'Penalty Income', 'type' => 'revenue', 'parent_code' => '4000', 'level' => 1],
            
            // Expenses
            ['code' => '5000', 'name' => 'Expenses', 'type' => 'expense', 'level' => 0],
            ['code' => '5010', 'name' => 'Salaries', 'type' => 'expense', 'parent_code' => '5000', 'level' => 1],
            ['code' => '5020', 'name' => 'Office Expenses', 'type' => 'expense', 'parent_code' => '5000', 'level' => 1],
            ['code' => '5030', 'name' => 'Maintenance', 'type' => 'expense', 'parent_code' => '5000', 'level' => 1],
            ['code' => '5040', 'name' => 'Building Maintenance', 'type' => 'expense', 'parent_code' => '5000', 'level' => 1],
            ['code' => '5050', 'name' => 'Utilities', 'type' => 'expense', 'parent_code' => '5000', 'level' => 1],
            ['code' => '5060', 'name' => 'Agent Commission', 'type' => 'expense', 'parent_code' => '5000', 'level' => 1],
            ['code' => '5070', 'name' => 'Professional Fees', 'type' => 'expense', 'parent_code' => '5000', 'level' => 1],
            ['code' => '5080', 'name' => 'Insurance', 'type' => 'expense', 'parent_code' => '5000', 'level' => 1],
            ['code' => '5090', 'name' => 'Marketing', 'type' => 'expense', 'parent_code' => '5000', 'level' => 1],
            ['code' => '5100', 'name' => 'Travel', 'type' => 'expense', 'parent_code' => '5000', 'level' => 1],
            ['code' => '5110', 'name' => 'Communication', 'type' => 'expense', 'parent_code' => '5000', 'level' => 1],
            ['code' => '5120', 'name' => 'Depreciation', 'type' => 'expense', 'parent_code' => '5000', 'level' => 1],
            ['code' => '5130', 'name' => 'General Expenses', 'type' => 'expense', 'parent_code' => '5000', 'level' => 1],
        ];
    }
}
