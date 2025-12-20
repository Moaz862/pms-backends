<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Branch;
use App\Models\ChartOfAccount;

class BranchRevenueAccountsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     * Creates Revenue accounts for AUH and SHJ branches.
     * 
     * Usage: php artisan db:seed --class=BranchRevenueAccountsSeeder
     */
    public function run(): void
    {
        $branches = Branch::whereIn('code', ['AUH', 'SHJ'])->get();

        if ($branches->isEmpty()) {
            $this->command->warn('No AUH or SHJ branches found.');
            return;
        }

        foreach ($branches as $branch) {
            $this->command->info("Creating Revenue accounts for branch: {$branch->name} ({$branch->code})");
            $this->createRevenueAccounts($branch);
        }

        $this->command->info('Branch Revenue accounts seeded successfully!');
    }

    /**
     * Create Revenue accounts for a specific branch.
     */
    private function createRevenueAccounts(Branch $branch): void
    {
        $accounts = [
            // Revenue Parent
            ['code' => '4000', 'name' => 'Revenues', 'type' => 'revenue', 'level' => 1, 'parent_code' => null],
            
            // Properties Revenue
            ['code' => '4100', 'name' => 'Properties Revenue', 'type' => 'revenue', 'parent_code' => '4000', 'level' => 2],
            ['code' => '4101', 'name' => 'Properties Revenue- Alsarouj Real Estate-Saif', 'type' => 'revenue', 'parent_code' => '4100', 'level' => 3],
            ['code' => '4102', 'name' => 'Properties Revenue- Ali Saif Mubarak', 'type' => 'revenue', 'parent_code' => '4100', 'level' => 3],
            ['code' => '4103', 'name' => 'Properties Revenue- Saeed Saif Mubarak', 'type' => 'revenue', 'parent_code' => '4100', 'level' => 3],
            ['code' => '4104', 'name' => 'Properties Revenue- Heirs Of Mubarak', 'type' => 'revenue', 'parent_code' => '4100', 'level' => 3],
            ['code' => '4105', 'name' => 'Properties Revenue- Heirs Of Ferqa Rashed', 'type' => 'revenue', 'parent_code' => '4100', 'level' => 3],
            ['code' => '4106', 'name' => 'Properties Revenue- Naser Saif', 'type' => 'revenue', 'parent_code' => '4100', 'level' => 3],
            ['code' => '4107', 'name' => 'Properties Revenue- Abdullah Helal', 'type' => 'revenue', 'parent_code' => '4100', 'level' => 3],
            
            // Fees Collections
            ['code' => '4200', 'name' => 'Fees Collections', 'type' => 'revenue', 'parent_code' => '4000', 'level' => 2],
            ['code' => '4201', 'name' => 'Commission Fees', 'type' => 'revenue', 'parent_code' => '4200', 'level' => 3],
            ['code' => '4202', 'name' => 'Administration Charges', 'type' => 'revenue', 'parent_code' => '4200', 'level' => 3],
            ['code' => '4203', 'name' => 'Termination Fees', 'type' => 'revenue', 'parent_code' => '4200', 'level' => 3],
            ['code' => '4204', 'name' => 'Cheque Return or hold Fine', 'type' => 'revenue', 'parent_code' => '4200', 'level' => 3],
            ['code' => '4205', 'name' => 'Other Revenue', 'type' => 'revenue', 'parent_code' => '4200', 'level' => 3],
            ['code' => '4206', 'name' => 'Maintenance Fees', 'type' => 'revenue', 'parent_code' => '4200', 'level' => 3],
            ['code' => '4207', 'name' => 'Parking Fees', 'type' => 'revenue', 'parent_code' => '4200', 'level' => 3],
            ['code' => '4208', 'name' => 'Sewerage Fees', 'type' => 'revenue', 'parent_code' => '4200', 'level' => 3],
            ['code' => '4209', 'name' => 'Case Charges Fees', 'type' => 'revenue', 'parent_code' => '4200', 'level' => 3],
            ['code' => '4210', 'name' => 'Tenancy Attestation Fees', 'type' => 'revenue', 'parent_code' => '4200', 'level' => 3],
            ['code' => '4211', 'name' => 'Ejari Fees collected', 'type' => 'revenue', 'parent_code' => '4200', 'level' => 3],
            
            // Indirect Income
            ['code' => '4300', 'name' => 'Indirect Income', 'type' => 'revenue', 'parent_code' => '4000', 'level' => 2],
            ['code' => '4301', 'name' => 'Discount Received', 'type' => 'revenue', 'parent_code' => '4300', 'level' => 3],
            ['code' => '4302', 'name' => 'LABOR CAMP WASHING MACHINE INCOME', 'type' => 'revenue', 'parent_code' => '4300', 'level' => 3],
            ['code' => '4303', 'name' => 'Miscellaneous Income', 'type' => 'revenue', 'parent_code' => '4300', 'level' => 3],
            ['code' => '4304', 'name' => 'Interest Received', 'type' => 'revenue', 'parent_code' => '4300', 'level' => 3],
            ['code' => '4305', 'name' => 'Round Off', 'type' => 'revenue', 'parent_code' => '4300', 'level' => 3],
            ['code' => '4306', 'name' => 'Income From Scrap Sales', 'type' => 'revenue', 'parent_code' => '4300', 'level' => 3],
        ];

        foreach ($accounts as $accountData) {
            $parentId = null;
            if (isset($accountData['parent_code']) && $accountData['parent_code']) {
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
                    'level' => $accountData['level'],
                    'is_active' => true,
                ]
            );
            $this->command->line("  Created: {$accountData['code']} - {$accountData['name']}");
        }
    }
}
