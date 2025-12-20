<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Add belongs_to field to fee_items table for landlord accounting integration.
     */
    public function up(): void
    {
        Schema::table('fee_items', function (Blueprint $table) {
            // Add belongs_to field: LANDLORD or MANAGEMENT
            $table->enum('belongs_to', ['LANDLORD', 'MANAGEMENT'])
                ->default('LANDLORD')
                ->after('account_name')
                ->comment('Indicates if fee goes to landlord account or management income');
            
            // Add default_account_role for better account mapping
            $table->string('default_account_role', 50)
                ->nullable()
                ->after('belongs_to')
                ->comment('Default account role for mapping to COA');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('fee_items', function (Blueprint $table) {
            $table->dropColumn(['belongs_to', 'default_account_role']);
        });
    }
};

