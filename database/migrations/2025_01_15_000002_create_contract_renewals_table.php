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
        if (Schema::hasTable('contract_renewals')) {
            return; // Table already exists
        }
        
        Schema::create('contract_renewals', function (Blueprint $table) {
            $table->id();
            $table->string('original_contract_id');
            $table->string('renewal_contract_id');
            $table->date('renewal_date');
            $table->text('renewal_reason')->nullable();
            $table->string('created_by')->nullable();
            $table->timestamps();
            
            // Add indexes for better performance (no foreign keys for now)
            $table->index('original_contract_id');
            $table->index('renewal_contract_id');
            $table->index('renewal_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contract_renewals');
    }
};
