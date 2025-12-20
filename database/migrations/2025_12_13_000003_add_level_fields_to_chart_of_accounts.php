<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            // Add fields to support 4-level hierarchy
            if (!Schema::hasColumn('chart_of_accounts', 'level_1_code')) {
                $table->string('level_1_code', 10)->nullable()->after('account_code');
                $table->string('level_1_name')->nullable()->after('level_1_code');
            }
            
            if (!Schema::hasColumn('chart_of_accounts', 'level_2_code')) {
                $table->string('level_2_code', 10)->nullable()->after('level_1_name');
                $table->string('level_2_name')->nullable()->after('level_2_code');
            }
            
            if (!Schema::hasColumn('chart_of_accounts', 'level_3_code')) {
                $table->string('level_3_code', 10)->nullable()->after('level_2_name');
                $table->string('level_3_name')->nullable()->after('level_3_code');
            }
            
            if (!Schema::hasColumn('chart_of_accounts', 'level_4_code')) {
                $table->string('level_4_code', 10)->nullable()->after('level_3_name');
                $table->string('level_4_name')->nullable()->after('level_4_code');
            }
            
            // Add flag to indicate if this is a header account (non-posting)
            if (!Schema::hasColumn('chart_of_accounts', 'is_header')) {
                $table->boolean('is_header')->default(false)->after('is_active');
            }
            
            // Add full path for easier querying
            if (!Schema::hasColumn('chart_of_accounts', 'full_path')) {
                $table->string('full_path', 500)->nullable()->after('account_name');
            }
            
            // Index for performance
            $table->index(['level_1_code', 'level_2_code', 'level_3_code', 'level_4_code'], 'idx_hierarchy');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->dropIndex('idx_hierarchy');
            $table->dropColumn([
                'level_1_code', 'level_1_name',
                'level_2_code', 'level_2_name',
                'level_3_code', 'level_3_name',
                'level_4_code', 'level_4_name',
                'is_header', 'full_path'
            ]);
        });
    }
};
