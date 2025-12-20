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
        Schema::create('contract_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('contracts')->onDelete('cascade');
            $table->integer('serial_no');
            $table->string('fee_item');
            $table->date('due_date');
            $table->decimal('amount', 12, 2);
            $table->decimal('vat_amount', 12, 2)->default(0);
            $table->date('period_from');
            $table->date('period_to');
            $table->enum('status', ['PENDING', 'PAID', 'OVERDUE', 'PARTIAL'])->default('PENDING');
            $table->date('last_updated')->nullable();
            $table->string('updated_by')->nullable();
            $table->timestamps();
            
            $table->index('contract_id');
            $table->index('status');
            $table->index('due_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contract_installments');
    }
};
