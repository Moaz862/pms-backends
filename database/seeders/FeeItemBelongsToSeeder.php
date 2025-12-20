<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FeeItemBelongsToSeeder extends Seeder
{
    /**
     * Run the database seeds.
     * Sets the belongs_to flag for existing fee items based on business logic.
     */
    public function run(): void
    {
        // Fee items that belong to LANDLORD (rental income)
        $landlordFees = [
            '1st Installment',
            '2nd Installment',
            '3rd Installment',
            '4th Installment',
            '5th Installment',
            '6th Installment',
            '7th Installment',
            '8th Installment',
            '9th Installment',
            '10th Installment',
            '11th Installment',
            '12th Installment',
            'Rent',
            'Parking Fees',
            'Security Deposit', // Held in trust, but associated with rental
        ];

        // Fee items that belong to MANAGEMENT (management income)
        $managementFees = [
            'Administration Fees',
            'Commission Fees',
            'Ejari Fees',
            'Tenancy Attestation Fees',
            'Termination Fees',
            'Cheque Return Fine',
            'Late Payment Penalty',
            'Overstay Fees',
            'Early Termination Fees',
            'Extension Fees',
            'Booking Fees',
        ];

        // VAT items - typically belong to management (collected and remitted)
        $vatFees = [
            '1st VAT',
            '2nd VAT',
            '3rd VAT',
            '4th VAT',
            '5th VAT',
            '6th VAT',
        ];

        // Update landlord fees
        DB::table('fee_items')
            ->whereIn('name', $landlordFees)
            ->update([
                'belongs_to' => 'LANDLORD',
                'updated_at' => now()
            ]);

        // Update management fees
        DB::table('fee_items')
            ->whereIn('name', $managementFees)
            ->update([
                'belongs_to' => 'MANAGEMENT',
                'updated_at' => now()
            ]);

        // Update VAT fees - typically management handles VAT
        DB::table('fee_items')
            ->whereIn('name', $vatFees)
            ->update([
                'belongs_to' => 'MANAGEMENT',
                'updated_at' => now()
            ]);

        $this->command->info('Fee item belongs_to flags updated successfully!');
        $this->command->info('Landlord fees: ' . count($landlordFees));
        $this->command->info('Management fees: ' . count($managementFees));
        $this->command->info('VAT fees: ' . count($vatFees));
    }
}

