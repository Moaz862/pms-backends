<?php

namespace Database\Seeders;

use App\Models\PaymentCategory;
use Illuminate\Database\Seeder;

class PaymentCategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $paymentCategories = [
            ['name' => 'General', 'account_code' => '5130', 'account_name' => 'General Expenses'],
            ['name' => 'Building Expenses', 'account_code' => '5040', 'account_name' => 'Building Maintenance'],
            ['name' => 'Office Expenses', 'account_code' => '5020', 'account_name' => 'Office Expenses'],
            ['name' => 'Advance Payment', 'account_code' => '1040', 'account_name' => 'Advances to Vendors'],
            ['name' => 'Bank Deposit', 'account_code' => '1010', 'account_name' => 'Bank Account'],
            ['name' => 'Owner Payments', 'account_code' => '2030', 'account_name' => 'Owner Payables'],
            ['name' => 'Petty Cash Feeding', 'account_code' => '1015', 'account_name' => 'Cash in Hand'],
            ['name' => 'Refund to Customer', 'account_code' => '2015', 'account_name' => 'Security Deposits Payable'],
            ['name' => 'Debt Note Adjustment', 'account_code' => '1020', 'account_name' => 'Accounts Receivable'],
            ['name' => 'Adjustment', 'account_code' => '5130', 'account_name' => 'General Expenses'],
            ['name' => 'Supplier Payments', 'account_code' => '2010', 'account_name' => 'Accounts Payable'],
            ['name' => 'Cash Feeding', 'account_code' => '1015', 'account_name' => 'Cash in Hand'],
            ['name' => 'Cash Transfer', 'account_code' => '1010', 'account_name' => 'Bank Account'],
        ];

        foreach ($paymentCategories as $category) {
            PaymentCategory::firstOrCreate(
                ['name' => $category['name']],
                [
                    'account_code' => $category['account_code'],
                    'account_name' => $category['account_name'],
                    'is_active' => true,
                ]
            );
        }
    }
}
