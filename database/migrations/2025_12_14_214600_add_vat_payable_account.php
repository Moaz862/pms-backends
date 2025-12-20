<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Models\ChartOfAccount;
use App\Models\Branch;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Adds VAT Payable account (2025) for tracking VAT collected and payable.
     */
    public function up(): void
    {
        // Get all branches
        $branches = Branch::all();
        
        foreach ($branches as $branch) {
            // Find the Liabilities parent account (2000)
            $parentAccount = ChartOfAccount::where('account_code', '2000')
                ->where(function($q) use ($branch) {
                    $q->where('branch_id', $branch->id)
                      ->orWhereNull('branch_id');
                })
                ->first();
            
            // Create VAT Payable account if it doesn't exist
            ChartOfAccount::firstOrCreate(
                [
                    'account_code' => '2025',
                    'branch_id' => $branch->id,
                ],
                [
                    'account_name' => 'VAT Payable',
                    'account_type' => 'liability',
                    'parent_account_id' => $parentAccount?->id,
                    'level' => $parentAccount ? $parentAccount->level + 1 : 2,
                    'is_header' => false,
                    'is_active' => true,
                    'description' => 'VAT collected from customers, payable to government',
                ]
            );
        }
        
        // Also create a global one if no branches exist
        if ($branches->isEmpty()) {
            $parentAccount = ChartOfAccount::where('account_code', '2000')
                ->whereNull('branch_id')
                ->first();
                
            ChartOfAccount::firstOrCreate(
                [
                    'account_code' => '2025',
                    'branch_id' => null,
                ],
                [
                    'account_name' => 'VAT Payable',
                    'account_type' => 'liability',
                    'parent_account_id' => $parentAccount?->id,
                    'level' => $parentAccount ? $parentAccount->level + 1 : 2,
                    'is_header' => false,
                    'is_active' => true,
                    'description' => 'VAT collected from customers, payable to government',
                ]
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        ChartOfAccount::where('account_code', '2025')->delete();
    }
};
