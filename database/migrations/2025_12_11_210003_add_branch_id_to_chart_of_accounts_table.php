<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Adds branch_id to chart_of_accounts for branch-specific COA.
     * Each branch can have its own account structure.
     */
    public function up(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            if (!Schema::hasColumn('chart_of_accounts', 'branch_id')) {
                $table->foreignId('branch_id')->nullable()->after('id')->constrained('branches')->onDelete('cascade');
                $table->index('branch_id');
            }
        });

        // Drop old unique constraints using raw SQL to avoid Doctrine DBAL dependency
        try {
            DB::statement('ALTER TABLE chart_of_accounts DROP INDEX chart_of_accounts_account_code_unique');
        } catch (\Exception $e) {
            // Index might not exist, ignore
        }
        
        try {
            DB::statement('ALTER TABLE chart_of_accounts DROP INDEX chart_of_accounts_code_unique');
        } catch (\Exception $e) {
            // Index might not exist, ignore
        }

        // Add new unique constraint per branch
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            // Account code should be unique within a branch
            // Using a raw index name to avoid conflicts
            $table->unique(['branch_id', 'account_code'], 'coa_branch_account_code_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            // Drop the branch-specific unique constraint
            $table->dropUnique('coa_branch_account_code_unique');
            
            // Restore global unique constraint
            $table->unique('account_code');
            
            if (Schema::hasColumn('chart_of_accounts', 'branch_id')) {
                $table->dropForeign(['branch_id']);
                $table->dropColumn('branch_id');
            }
        });
    }
};
