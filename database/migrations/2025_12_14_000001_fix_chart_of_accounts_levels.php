<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Update all accounts with level 0 to level 1
        DB::table('chart_of_accounts')
            ->where('level', 0)
            ->update(['level' => 1]);
        
        // Recalculate levels for all child accounts recursively
        $this->recalculateLevels();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revert level 1 accounts back to 0 if they have no parent
        DB::table('chart_of_accounts')
            ->where('level', 1)
            ->whereNull('parent_account_id')
            ->update(['level' => 0]);
    }

    /**
     * Recalculate levels for all accounts based on parent relationships
     */
    private function recalculateLevels(): void
    {
        // Get all accounts
        $accounts = DB::table('chart_of_accounts')->get();
        
        // Build a map of account IDs to their children
        $childrenMap = [];
        foreach ($accounts as $account) {
            if ($account->parent_account_id) {
                if (!isset($childrenMap[$account->parent_account_id])) {
                    $childrenMap[$account->parent_account_id] = [];
                }
                $childrenMap[$account->parent_account_id][] = $account->id;
            }
        }
        
        // Update children levels recursively
        foreach ($accounts as $account) {
            if (!$account->parent_account_id) {
                // This is a root account, ensure it's level 1
                DB::table('chart_of_accounts')
                    ->where('id', $account->id)
                    ->update(['level' => 1]);
                
                // Update its children
                $this->updateChildrenLevels($account->id, 1, $childrenMap);
            }
        }
    }

    /**
     * Recursively update children levels
     */
    private function updateChildrenLevels(int $parentId, int $parentLevel, array $childrenMap): void
    {
        if (!isset($childrenMap[$parentId])) {
            return;
        }
        
        $childLevel = $parentLevel + 1;
        
        foreach ($childrenMap[$parentId] as $childId) {
            DB::table('chart_of_accounts')
                ->where('id', $childId)
                ->update(['level' => $childLevel]);
            
            // Recursively update this child's children
            $this->updateChildrenLevels($childId, $childLevel, $childrenMap);
        }
    }
};
