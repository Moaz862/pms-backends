<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Branch;
use App\Models\City;
use App\Models\ChartOfAccount;
use Illuminate\Support\Facades\DB;

class BranchSeeder extends Seeder
{
    /**
     * Run the database seeds.
     * Creates sample branches with branch-specific Chart of Accounts.
     */
    public function run(): void
    {
        // Create sample branches
        $branches = [
            [
                'name' => 'Dubai Branch',
                'code' => 'DXB',
                'description' => 'Main branch covering Dubai operations',
                'address' => 'Dubai, UAE',
                'phone' => '+971 4 XXX XXXX',
                'email' => 'dubai@company.com',
                'is_active' => true,
            ],
            [
                'name' => 'Abu Dhabi Branch',
                'code' => 'AUH',
                'description' => 'Branch covering Abu Dhabi operations',
                'address' => 'Abu Dhabi, UAE',
                'phone' => '+971 2 XXX XXXX',
                'email' => 'abudhabi@company.com',
                'is_active' => true,
            ],
            [
                'name' => 'Sharjah Branch',
                'code' => 'SHJ',
                'description' => 'Branch covering Sharjah and Northern Emirates',
                'address' => 'Sharjah, UAE',
                'phone' => '+971 6 XXX XXXX',
                'email' => 'sharjah@company.com',
                'is_active' => true,
            ],
        ];

        foreach ($branches as $branchData) {
            $branch = Branch::firstOrCreate(
                ['code' => $branchData['code']],
                $branchData
            );

            // Create branch-specific COA
            $this->createBranchCOA($branch);
        }

        // Update existing cities to link to branches
        $this->linkCitiesToBranches();

        $this->command->info('Branches and branch-specific COA seeded successfully!');
    }

    /**
     * Create Chart of Accounts for a specific branch.
     */
    private function createBranchCOA(Branch $branch): void
    {
        // Define COA structure - can be customized per branch
        $accounts = $this->getCOATemplate($branch);

        foreach ($accounts as $accountData) {
            $parentId = null;
            if (isset($accountData['parent_code'])) {
                $parent = ChartOfAccount::where('branch_id', $branch->id)
                    ->where('account_code', $accountData['parent_code'])
                    ->first();
                $parentId = $parent ? $parent->id : null;
            }

            ChartOfAccount::firstOrCreate(
                [
                    'branch_id' => $branch->id,
                    'account_code' => $accountData['code'],
                ],
                [
                    'account_name' => $accountData['name'],
                    'account_type' => $accountData['type'],
                    'parent_account_id' => $parentId,
                    'level' => $accountData['level'] ?? 0,
                    'is_active' => true,
                ]
            );
        }
    }

    /**
     * Get COA template - can be customized per branch.
     */
    private function getCOATemplate(Branch $branch): array
    {
        // Base COA structure - same for all branches but with branch-specific names where needed
        $branchName = $branch->name;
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
            
            // Management Income (New - for landlord accounting)
            ['code' => '4400', 'name' => 'Management Income', 'type' => 'revenue', 'parent_code' => '4000', 'level' => 1],
            ['code' => '4410', 'name' => 'Administration Fees Income', 'type' => 'revenue', 'parent_code' => '4400', 'level' => 2],
            ['code' => '4420', 'name' => 'Booking Fees Income', 'type' => 'revenue', 'parent_code' => '4400', 'level' => 2],
            ['code' => '4430', 'name' => 'Ejari Registration Fees Income', 'type' => 'revenue', 'parent_code' => '4400', 'level' => 2],
            ['code' => '4440', 'name' => 'Commission Income', 'type' => 'revenue', 'parent_code' => '4400', 'level' => 2],
            ['code' => '4450', 'name' => 'Attestation Fees Income', 'type' => 'revenue', 'parent_code' => '4400', 'level' => 2],
            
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

    /**
     * Link existing cities to branches based on city code.
     */
    private function linkCitiesToBranches(): void
    {
        // Map city codes to branch codes
        $cityToBranchMap = [
            'DXB' => 'DXB',  // Dubai city -> Dubai branch
            'AUH' => 'AUH',  // Abu Dhabi city -> Abu Dhabi branch
            'SHJ' => 'SHJ',  // Sharjah city -> Sharjah branch
            'AJM' => 'SHJ',  // Ajman -> Sharjah branch (Northern Emirates)
            'RAK' => 'SHJ',  // Ras Al Khaimah -> Sharjah branch
            'FUJ' => 'SHJ',  // Fujairah -> Sharjah branch
            'UAQ' => 'SHJ',  // Umm Al Quwain -> Sharjah branch
        ];

        foreach ($cityToBranchMap as $cityCode => $branchCode) {
            $branch = Branch::where('code', $branchCode)->first();
            if ($branch) {
                City::where('code', $cityCode)->update(['branch_id' => $branch->id]);
            }
        }
    }
}
