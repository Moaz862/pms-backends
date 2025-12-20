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
        Schema::create('contract_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('contracts')->onDelete('cascade');
            $table->enum('type', ['INVOICE', 'COMMENT', 'NOTE', 'PAYMENT', 'ADJUSTMENT']);
            $table->string('reference_number')->nullable(); // e.g., RCP-2024-001
            $table->string('cheque_number')->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->date('transaction_date')->nullable();
            $table->text('note')->nullable();
            $table->string('user_name')->nullable();
            $table->string('url')->nullable(); // URL to download invoice/receipt
            $table->timestamps();
            
            $table->index('contract_id');
            $table->index('type');
            $table->index('transaction_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contract_history');
    }
};
