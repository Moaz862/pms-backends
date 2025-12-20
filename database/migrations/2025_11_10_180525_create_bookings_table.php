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
        if (!Schema::hasTable('bookings')) {
            Schema::create('bookings', function (Blueprint $table) {
                $table->id();
                $table->string('booking_number')->unique();
                $table->unsignedBigInteger('property_id')->nullable();
                $table->string('property_name')->nullable();
                $table->string('unit_id', 36)->nullable(); // UUID
                $table->string('unit_number')->nullable();
                $table->string('tenant_id', 36)->nullable(); // UUID (Contact uses UUID)
                $table->string('tenant_name')->nullable();
                $table->string('owner_id', 36)->nullable(); // UUID (Contact uses UUID)
                $table->string('owner_name')->nullable();
                $table->date('booking_date');
                $table->date('expected_move_in_date')->nullable();
                $table->decimal('booking_amount', 10, 2)->default(0);
                $table->decimal('paid_amount', 10, 2)->default(0);
                $table->decimal('balance_amount', 10, 2)->default(0);
                $table->string('payment_method')->nullable();
                $table->string('receipt_number')->nullable();
                $table->date('payment_date')->nullable();
                $table->string('status')->default('pending'); // pending, confirmed, expired, cancelled, converted
                $table->date('expiry_date')->nullable();
                $table->unsignedBigInteger('converted_to_contract_id')->nullable();
                $table->timestamp('converted_at')->nullable();
                $table->text('notes')->nullable();
                $table->text('terms_and_conditions')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                // Foreign keys
                $table->foreign('property_id')->references('id')->on('properties')->onDelete('set null');
                $table->foreign('unit_id')->references('id')->on('units')->onDelete('set null');
                $table->foreign('tenant_id')->references('id')->on('contacts')->onDelete('set null');
                $table->foreign('owner_id')->references('id')->on('contacts')->onDelete('set null');
                $table->foreign('converted_to_contract_id')->references('id')->on('contracts')->onDelete('set null');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
