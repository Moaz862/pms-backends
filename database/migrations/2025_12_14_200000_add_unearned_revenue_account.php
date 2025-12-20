<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use App\Models\ChartOfAccount;
use App\Models\Branch;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Adds Unearned Revenue account (2040) for tracking PDC not yet cleared.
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
            
            // Create Unearned Revenue account if it doesn't exist
            ChartOfAccount::firstOrCreate(
                [
                    'account_code' => '2040',
                    'branch_id' => $branch->id,
                ],
                [
                    'account_name' => 'Unearned Revenue',
                    'account_type' => 'liability',
                    'parent_account_id' => $parentAccount?->id,
                    'level' => $parentAccount ? $parentAccount->level + 1 : 2,
                    'is_header' => false,
                    'is_active' => true,
                    'description' => 'Revenue from PDC not yet cleared - represents unearned income',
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
                    'account_code' => '2040',
                    'branch_id' => null,
                ],
                [
                    'account_name' => 'Unearned Revenue',
                    'account_type' => 'liability',
                    'parent_account_id' => $parentAccount?->id,
                    'level' => $parentAccount ? $parentAccount->level + 1 : 2,
                    'is_header' => false,
                    'is_active' => true,
                    'description' => 'Revenue from PDC not yet cleared - represents unearned income',
                ]
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        ChartOfAccount::where('account_code', '2040')->delete();
    }
};
