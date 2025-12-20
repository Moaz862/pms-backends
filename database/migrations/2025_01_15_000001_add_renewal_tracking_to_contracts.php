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
            // Add renewal tracking columns
            $table->string('original_contract_id')->nullable()->after('id');
            $table->enum('renewal_type', ['NEW', 'RENEWAL'])->default('NEW')->after('contract_type');
            
            // Add indexes for better performance
            $table->index('original_contract_id');
            $table->index('renewal_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropIndex(['original_contract_id']);
            $table->dropIndex(['renewal_type']);
            $table->dropColumn(['original_contract_id', 'renewal_type']);
        });
    }
};
