<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Migrates old COA records (without branch_id) to use the new branch-specific COA.
     */
    public function up(): void
    {
        // Check if we have any chart of accounts without branch_id
        $hasOldAccounts = DB::table('chart_of_accounts')
            ->whereNull('branch_id')
            ->exists();
            
        if (!$hasOldAccounts) {
            // No old accounts to migrate
            return;
        }
        
        // Get or create the default branch
        $defaultBranch = DB::table('branches')->first();
        
        if (!$defaultBranch) {
            // Create a default branch if none exists
            $branchId = DB::table('branches')->insertGetId([
                'name' => 'Main Branch',
                'code' => 'MAIN',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $branchId = $defaultBranch->id;
        }
        
        // Assign all old accounts (without branch_id) to the default branch
        DB::table('chart_of_accounts')
            ->whereNull('branch_id')
            ->update(['branch_id' => $branchId]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Cannot reverse this migration as data has been merged
    }
};
