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
        Schema::table('contracts', function (Blueprint $table) {
            // Add composite indexes for better query performance
            $table->index(['status', 'created_at'], 'contracts_status_created_idx');
            $table->index(['property_id', 'status'], 'contracts_property_status_idx');
            $table->index(['tenant_id', 'status'], 'contracts_tenant_status_idx');
            $table->index(['start_date', 'end_date'], 'contracts_dates_idx');
            $table->index(['tenant_name', 'status'], 'contracts_tenant_name_status_idx');
            $table->index(['property_name', 'status'], 'contracts_property_name_status_idx');
            
            // Index for search functionality
            $table->index(['contract_id', 'reference'], 'contracts_search_idx');
            
            // Index for revenue calculations
            $table->index(['status', 'rent_amount'], 'contracts_status_revenue_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropIndex('contracts_status_created_idx');
            $table->dropIndex('contracts_property_status_idx');
            $table->dropIndex('contracts_tenant_status_idx');
            $table->dropIndex('contracts_dates_idx');
            $table->dropIndex('contracts_tenant_name_status_idx');
            $table->dropIndex('contracts_property_name_status_idx');
            $table->dropIndex('contracts_search_idx');
            $table->dropIndex('contracts_status_revenue_idx');
        });
    }
};