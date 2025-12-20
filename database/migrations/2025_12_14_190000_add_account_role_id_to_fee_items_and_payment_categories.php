<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Adds account_role_id to fee_items and payment_categories tables
     * to enable dynamic account mapping via Role Mappings instead of hardcoded config.
     */
    public function up(): void
    {
        // Add account_role_id to fee_items
        if (Schema::hasTable('fee_items') && !Schema::hasColumn('fee_items', 'account_role_id')) {
            Schema::table('fee_items', function (Blueprint $table) {
                $table->foreignId('account_role_id')
                    ->nullable()
                    ->after('account_name')
                    ->constrained('account_roles')
                    ->nullOnDelete();
            });
        }

        // Add account_role_id to payment_categories
        if (Schema::hasTable('payment_categories') && !Schema::hasColumn('payment_categories', 'account_role_id')) {
            Schema::table('payment_categories', function (Blueprint $table) {
                $table->foreignId('account_role_id')
                    ->nullable()
                    ->after('account_name')
                    ->constrained('account_roles')
                    ->nullOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('fee_items') && Schema::hasColumn('fee_items', 'account_role_id')) {
            Schema::table('fee_items', function (Blueprint $table) {
                $table->dropForeign(['account_role_id']);
                $table->dropColumn('account_role_id');
            });
        }

        if (Schema::hasTable('payment_categories') && Schema::hasColumn('payment_categories', 'account_role_id')) {
            Schema::table('payment_categories', function (Blueprint $table) {
                $table->dropForeign(['account_role_id']);
                $table->dropColumn('account_role_id');
            });
        }
    }
};
