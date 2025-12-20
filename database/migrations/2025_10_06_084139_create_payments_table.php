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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contract_id');
            $table->string('contract_reference');
            $table->string('receipt_number')->nullable();
            $table->string('fee_item');
            $table->unsignedBigInteger('tenant_id');
            $table->string('tenant_name');
            $table->unsignedBigInteger('property_id')->nullable();
            $table->string('property_name')->nullable();
            $table->string('unit_id')->nullable();
            $table->string('unit_number')->nullable();
            $table->date('due_date');
            $table->date('payment_date')->nullable();
            $table->decimal('amount', 15, 2);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->decimal('balance_amount', 15, 2)->default(0);
            $table->enum('payment_method', ['CASH', 'CHEQUE', 'BANK_TRANSFER', 'ONLINE'])->default('CASH');
            $table->enum('status', ['PAID', 'PARTIAL', 'OVERDUE', 'PENDING'])->default('PAID');
            $table->text('notes')->nullable();
            $table->timestamps();
            
            $table->foreign('contract_id')->references('id')->on('contracts')->onDelete('cascade');
            $table->foreign('tenant_id')->references('id')->on('contacts')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
