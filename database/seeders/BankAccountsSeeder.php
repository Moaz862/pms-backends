<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Branch;
use App\Models\ChartOfAccount;

class BankAccountsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     * Creates bank accounts under each branch's Bank Account parent.
     * 
     * Usage: php artisan db:seed --class=BankAccountsSeeder
     */
    public function run(): void
    {
        $branches = Branch::all()->keyBy('code');

        if ($branches->isEmpty()) {
            $this->command->warn('No branches found. Please run BranchSeeder first.');
            return;
        }

        // Sharjah Banks (SHJ)
        $shjBanks = [
            ['code' => '1011', 'name' => 'Shj- ADCB - Al Sarouj Real Estate -1920001'],
            ['code' => '1012', 'name' => 'Shj- ADCB - Saif Mubarak Saif Al Riyami -3208001'],
            ['code' => '1013', 'name' => 'Shj - DIB - Saif Mubarak Saif Al Riyami - 1351201'],
            ['code' => '1014', 'name' => 'Shj - DIB(LBR CAMP) - Saif Mubarak Saif Al Riyami -1351202'],
            ['code' => '1015-SHJ', 'name' => 'ADIB- Ali Saif Mubarak'],
            ['code' => '1016', 'name' => 'Shj- ADIB - Ali Saif Mubarak Saif Al Riyami-20058294'],
            ['code' => '1017', 'name' => 'Shj - ADIB - Saeed Mubarak Saif-28569324'],
            ['code' => '1018', 'name' => 'Shj-ADIB- Saeed Mubarak Saif 13327822'],
        ];

        // Al Ain Banks (AA)
        $aaBanks = [
            ['code' => '1011', 'name' => 'Al Ain - ADCB - Saif Mubarak Al Reyami-0004'],
            ['code' => '1012', 'name' => 'Al Ain - ADIB - Saif Mubarak Al Reyami'],
            ['code' => '1013', 'name' => 'Al Ain - ADCB - Heirs Of Mubarak'],
            ['code' => '1014', 'name' => 'Al Ain - FAB - Heirs Of Ferqa Rashed'],
            ['code' => '1015-AA', 'name' => 'Al Ain - DIB - Mr Saif'],
            ['code' => '1016', 'name' => 'Al Ain-FAB-Mr Saif'],
            ['code' => '1017', 'name' => 'Al Ain-ADCB-Al Sarouj Real Estate-738259220001'],
            ['code' => '1018', 'name' => 'Al Ain-ADCB-Saif Mubarak Al Reyami-0001'],
            ['code' => '1019', 'name' => 'AL AIN-AL SAROUJ -CARD -ADCB-0226'],
        ];

        // Abu Dhabi Banks (AUH)
        $auhBanks = [
            ['code' => '1011', 'name' => 'Abu Dhabi - ADIB - Heirs Of Omar Al Reyami'],
            ['code' => '1012', 'name' => 'Abu Dhabi - ADCB - Saif Mubarak Al Reyami'],
            ['code' => '1013', 'name' => 'Abu Dhabi - FAB - Saif Mubarak Al Reyami'],
            ['code' => '1014', 'name' => 'Abu Dhabi - ADIB - Naser Saif Al Reyami'],
            ['code' => '1015-AUH', 'name' => 'Abu Dhabi - ADIB - Mouza Saif Al Reyami'],
            ['code' => '1016', 'name' => 'ABU DHABI - ADCB - SAIF MUBARAK - 10001'],
            ['code' => '1017', 'name' => 'Abu Dhabi - ADIB - SAIF MUBARAK SAIF AL REYAMI - 10404418'],
        ];

        // Create banks for each branch
        $this->createBanksForBranch($branches->get('SHJ'), $shjBanks);
        $this->createBanksForBranch($branches->get('AA'), $aaBanks);
        $this->createBanksForBranch($branches->get('AUH'), $auhBanks);

        $this->command->info('Bank accounts seeded successfully!');
    }

    /**
     * Create bank accounts for a specific branch under the Bank Account parent.
     */
    private function createBanksForBranch(?Branch $branch, array $banks): void
    {
        if (!$branch) {
            $this->command->warn('Branch not found, skipping...');
            return;
        }

        $this->command->info("Creating bank accounts for branch: {$branch->name} ({$branch->code})");

        // Find the parent Bank Account for this branch
        $parentBankAccount = ChartOfAccount::where('branch_id', $branch->id)
            ->where('account_code', '1010')
            ->first();

        if (!$parentBankAccount) {
            // Try to find global Bank Account
            $parentBankAccount = ChartOfAccount::whereNull('branch_id')
                ->where('account_code', '1010')
                ->first();
        }

        $parentId = $parentBankAccount ? $parentBankAccount->id : null;

        foreach ($banks as $bank) {
            ChartOfAccount::updateOrCreate(
                [
                    'branch_id' => $branch->id,
                    'account_code' => $bank['code'],
                ],
                [
                    'account_name' => $bank['name'],
                    'account_type' => 'asset',
                    'parent_account_id' => $parentId,
                    'level' => 2,
                    'is_active' => true,
                ]
            );
            $this->command->line("  Created: {$bank['code']} - {$bank['name']}");
        }
    }
}
