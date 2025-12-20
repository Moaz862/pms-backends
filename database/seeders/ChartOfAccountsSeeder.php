<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\ChartOfAccount;

class ChartOfAccountsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $accounts = [
            // Assets
            ['code' => '1000', 'name' => 'Assets', 'type' => 'asset', 'level' => 0],
            ['code' => '1010', 'name' => 'Bank Account', 'type' => 'asset', 'parent_code' => '1000', 'level' => 1],
            ['code' => '1015', 'name' => 'Cash in Hand', 'type' => 'asset', 'parent_code' => '1000', 'level' => 1],
            ['code' => '1020', 'name' => 'Accounts Receivable', 'type' => 'asset', 'parent_code' => '1000', 'level' => 1],
            ['code' => '1025', 'name' => 'PDC Receivable', 'type' => 'asset', 'parent_code' => '1000', 'level' => 1],
            ['code' => '1030', 'name' => 'Security Deposits', 'type' => 'asset', 'parent_code' => '1000', 'level' => 1],
            ['code' => '1035', 'name' => 'Prepaid Expenses', 'type' => 'asset', 'parent_code' => '1000', 'level' => 1],
            ['code' => '1040', 'name' => 'Advances to Vendors', 'type' => 'asset', 'parent_code' => '1000', 'level' => 1],
            
            // Liabilities
            ['code' => '2000', 'name' => 'Liabilities', 'type' => 'liability', 'level' => 0],
            ['code' => '2010', 'name' => 'Accounts Payable', 'type' => 'liability', 'parent_code' => '2000', 'level' => 1],
            ['code' => '2015', 'name' => 'Security Deposits Payable', 'type' => 'liability', 'parent_code' => '2000', 'level' => 1],
            ['code' => '2020', 'name' => 'PDC Payable', 'type' => 'liability', 'parent_code' => '2000', 'level' => 1],
            ['code' => '2025', 'name' => 'VAT Payable', 'type' => 'liability', 'parent_code' => '2000', 'level' => 1],
            ['code' => '2030', 'name' => 'Owner Payables', 'type' => 'liability', 'parent_code' => '2000', 'level' => 1],
            ['code' => '2035', 'name' => 'Accrued Expenses', 'type' => 'liability', 'parent_code' => '2000', 'level' => 1],
            
            // Equity
            ['code' => '3000', 'name' => 'Equity', 'type' => 'equity', 'level' => 1],
            ['code' => '3010', 'name' => 'Share Capital', 'type' => 'equity', 'parent_code' => '3000', 'level' => 2],
            ['code' => '3020', 'name' => 'Statutory Reserve', 'type' => 'equity', 'parent_code' => '3000', 'level' => 2],
            ['code' => '3030', 'name' => 'Retained Earnings', 'type' => 'equity', 'parent_code' => '3000', 'level' => 2],
            ['code' => '3040', 'name' => 'Current Account', 'type' => 'equity', 'parent_code' => '3000', 'level' => 2],
            ['code' => '3041', 'name' => 'Mr. Ali Saif (Current Account) Shj Br', 'type' => 'equity', 'parent_code' => '3040', 'level' => 3],
            ['code' => '3042', 'name' => 'Mr. Saeed Saif (Current Account) Shj Br', 'type' => 'equity', 'parent_code' => '3040', 'level' => 3],
            ['code' => '3043', 'name' => 'Director\'s Current A/c (Zaher Saif) Shj Br', 'type' => 'equity', 'parent_code' => '3040', 'level' => 3],
            ['code' => '3044', 'name' => 'Director\'s Current A/c (Saif Mubarak) Shj Br', 'type' => 'equity', 'parent_code' => '3040', 'level' => 3],
            ['code' => '3045', 'name' => 'AL AIN-SAIF MUBARAK CURRENT ACCOUNT', 'type' => 'equity', 'parent_code' => '3040', 'level' => 3],
            ['code' => '3046', 'name' => 'Ibrahim Saif Al Reyami Current Account - Abu Dhabi', 'type' => 'equity', 'parent_code' => '3040', 'level' => 3],
            ['code' => '3047', 'name' => 'Mr Ali Saif (Current Account) Abu Dhabi', 'type' => 'equity', 'parent_code' => '3040', 'level' => 3],
            
            // Revenue
            ['code' => '4000', 'name' => 'Revenues', 'type' => 'revenue', 'level' => 1],
            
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
            
            // Management Income (New - for landlord accounting)
            ['code' => '4400', 'name' => 'Management Income', 'type' => 'revenue', 'parent_code' => '4000', 'level' => 2],
            ['code' => '4410', 'name' => 'Administration Fees Income', 'type' => 'revenue', 'parent_code' => '4400', 'level' => 3],
            ['code' => '4420', 'name' => 'Booking Fees Income', 'type' => 'revenue', 'parent_code' => '4400', 'level' => 3],
            ['code' => '4430', 'name' => 'Ejari Registration Fees Income', 'type' => 'revenue', 'parent_code' => '4400', 'level' => 3],
            ['code' => '4440', 'name' => 'Commission Income', 'type' => 'revenue', 'parent_code' => '4400', 'level' => 3],
            ['code' => '4450', 'name' => 'Attestation Fees Income', 'type' => 'revenue', 'parent_code' => '4400', 'level' => 3],
            
            // Indirect Income
            ['code' => '4300', 'name' => 'Indirect Income', 'type' => 'revenue', 'parent_code' => '4000', 'level' => 2],
            ['code' => '4301', 'name' => 'Discount Received', 'type' => 'revenue', 'parent_code' => '4300', 'level' => 3],
            ['code' => '4302', 'name' => 'LABOR CAMP WASHING MACHINE INCOME', 'type' => 'revenue', 'parent_code' => '4300', 'level' => 3],
            ['code' => '4303', 'name' => 'Miscellaneous Income', 'type' => 'revenue', 'parent_code' => '4300', 'level' => 3],
            ['code' => '4304', 'name' => 'Interest Received', 'type' => 'revenue', 'parent_code' => '4300', 'level' => 3],
            ['code' => '4305', 'name' => 'Round Off', 'type' => 'revenue', 'parent_code' => '4300', 'level' => 3],
            ['code' => '4306', 'name' => 'Income From Scrap Sales', 'type' => 'revenue', 'parent_code' => '4300', 'level' => 3],
            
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

        foreach ($accounts as $accountData) {
            $parentId = null;
            if (isset($accountData['parent_code'])) {
                $parent = ChartOfAccount::where('account_code', $accountData['parent_code'])->first();
                $parentId = $parent ? $parent->id : null;
            }

            // Use updateOrCreate to prevent duplicates
            ChartOfAccount::updateOrCreate(
                ['account_code' => $accountData['code']],
                [
                    'account_name' => $accountData['name'],
                    'account_type' => $accountData['type'],
                    'parent_account_id' => $parentId,
                    'level' => $accountData['level'] ?? 1,
                    'is_active' => true
                ]
            );
        }
    }
}
