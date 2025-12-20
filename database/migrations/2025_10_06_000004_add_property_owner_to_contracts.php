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
            // Check if property_owner doesn't exist before adding
            if (!Schema::hasColumn('contracts', 'property_owner')) {
                $table->string('property_owner')->nullable()->after('property_name');
            }
            
            // Check if contract_type doesn't exist before adding
            if (!Schema::hasColumn('contracts', 'contract_type')) {
                $table->string('contract_type')->default('new')->after('status');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropColumn(['property_owner', 'contract_type']);
        });
    }
};
