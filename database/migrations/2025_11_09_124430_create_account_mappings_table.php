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
        Schema::create('account_mappings', function (Blueprint $table) {
            $table->id();
            $table->enum('mapping_type', ['FEE_ITEM', 'PAYMENT_CATEGORY']);
            $table->string('source_value');
            $table->unsignedBigInteger('debit_account_id')->nullable();
            $table->unsignedBigInteger('credit_account_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            
            $table->foreign('debit_account_id')->references('id')->on('chart_of_accounts')->onDelete('set null');
            $table->foreign('credit_account_id')->references('id')->on('chart_of_accounts')->onDelete('set null');
            $table->unique(['mapping_type', 'source_value']);
            $table->index(['mapping_type', 'is_active']);
            $table->index('debit_account_id');
            $table->index('credit_account_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('account_mappings');
    }
};
