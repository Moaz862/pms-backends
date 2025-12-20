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
        Schema::create('finance_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_type'); // PAYABLE, RECEIPT
            $table->string('transaction_id'); // Allow string IDs for versatility
            $table->string('action'); // CREATE, UPDATE, DELETE, STATUS_CHANGE
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('user_role')->nullable();
            $table->json('details')->nullable(); // Stores changed fields, old/new values
            $table->decimal('amount', 15, 2)->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();

            $table->index(['transaction_type', 'transaction_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('finance_audit_logs');
    }
};
