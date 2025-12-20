<?php

namespace Database\Seeders;

use App\Models\FeeItem;
use Illuminate\Database\Seeder;

class FeeItemSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $feeItems = [
            ['name' => '1st Installment', 'account_code' => '4010', 'account_name' => 'Rental Income'],
            ['name' => '2nd Installment', 'account_code' => '4010', 'account_name' => 'Rental Income'],
            ['name' => '3rd Installment', 'account_code' => '4010', 'account_name' => 'Rental Income'],
            ['name' => '4th Installment', 'account_code' => '4010', 'account_name' => 'Rental Income'],
            ['name' => '5th Installment', 'account_code' => '4010', 'account_name' => 'Rental Income'],
            ['name' => '6th Installment', 'account_code' => '4010', 'account_name' => 'Rental Income'],
            ['name' => '1st VAT', 'account_code' => '4050', 'account_name' => 'VAT Income'],
            ['name' => '2nd VAT', 'account_code' => '4050', 'account_name' => 'VAT Income'],
            ['name' => '3rd VAT', 'account_code' => '4050', 'account_name' => 'VAT Income'],
            ['name' => '4th VAT', 'account_code' => '4050', 'account_name' => 'VAT Income'],
            ['name' => '5th VAT', 'account_code' => '4050', 'account_name' => 'VAT Income'],
            ['name' => '6th VAT', 'account_code' => '4050', 'account_name' => 'VAT Income'],
            ['name' => 'Administration Fees', 'account_code' => '4020', 'account_name' => 'Admin Fees'],
            ['name' => 'Security Deposit', 'account_code' => '2015', 'account_name' => 'Security Deposits Payable'],
            ['name' => 'Parking Fees', 'account_code' => '4040', 'account_name' => 'Parking Fees'],
            ['name' => 'Apply VAT %', 'account_code' => '4050', 'account_name' => 'VAT Income'],
            ['name' => 'Attestation Fees', 'account_code' => '4020', 'account_name' => 'Admin Fees'],
            ['name' => 'Booking Fees', 'account_code' => '4020', 'account_name' => 'Admin Fees'],
            ['name' => 'Ejari Registration Fees', 'account_code' => '4020', 'account_name' => 'Admin Fees'],
            ['name' => 'Guarantee Cheque', 'account_code' => '2015', 'account_name' => 'Security Deposits Payable'],
            ['name' => 'Commission Fees', 'account_code' => '4030', 'account_name' => 'Commission Fees'],
            ['name' => 'Sewerage Fees', 'account_code' => '5050', 'account_name' => 'Utilities'],
            ['name' => 'Agent Commission', 'account_code' => '5060', 'account_name' => 'Agent Commission'],
            ['name' => 'Overstay Fees', 'account_code' => '4060', 'account_name' => 'Overstay Fees'],
            ['name' => 'Late Payment Fees', 'account_code' => '4070', 'account_name' => 'Late Payment Fees'],
            ['name' => 'Early Termination Fees', 'account_code' => '4020', 'account_name' => 'Admin Fees'],
            ['name' => 'Maintenance Charges', 'account_code' => '4080', 'account_name' => 'Maintenance Income'],
            ['name' => 'Utility Recharge', 'account_code' => '4090', 'account_name' => 'Other Income'],
        ];

        foreach ($feeItems as $item) {
            FeeItem::firstOrCreate(
                ['name' => $item['name']],
                [
                    'account_code' => $item['account_code'],
                    'account_name' => $item['account_name'],
                    'is_active' => true,
                ]
            );
        }
    }
}
