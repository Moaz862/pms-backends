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
        try {
            Schema::table('payables', function (Blueprint $table) {
                // Drop foreign key first
                $table->dropForeign(['contractor_id']);
            });
        } catch (\Illuminate\Database\QueryException $e) {
            // Check if error is because FK doesn't exist (MySQL error 1091)
            // If so, continue. If not, rethrow.
            if (!str_contains($e->getMessage(), "Can't DROP FOREIGN KEY") && !str_contains($e->getMessage(), "check that it exists")) {
                throw $e;
            }
        }

        Schema::table('payables', function (Blueprint $table) {
            // Make contractor_id nullable and ensure it handles UUIDs
            $table->char('contractor_id', 36)->nullable()->change();
            
            // Add new columns
            $table->string('pay_to')->nullable()->after('contractor_id');
            $table->unsignedBigInteger('cheque_id')->nullable()->after('pay_to');
            
            // Re-add foreign key for contractor_id
            $table->foreign('contractor_id')->references('id')->on('contacts')->onDelete('cascade');
            
            // Add foreign key for cheque_id
            $table->foreign('cheque_id')->references('id')->on('cheques')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payables', function (Blueprint $table) {
            // Revert columns
            $table->dropForeign(['cheque_id']);
            $table->dropColumn('cheque_id');
            $table->dropColumn('pay_to');
            
            // Revert contractor_id to not null (CAUTION: This might fail if there are null values)
            // We'll leave it nullable in down() to avoid data loss crash, or we would need to delete invalid rows.
            // For safety in dev environment, we just try to make it nullable->change if needed, but usually down() tries to strict reverse.
            // Here we will skip enforcing not-null on down to prevent migration rollback errors if data was created.
        });
    }
};
