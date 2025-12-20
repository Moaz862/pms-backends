<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Fee Item Account Mappings - Map specific fee items to GL accounts per branch
     */
    public function up(): void
    {
        Schema::create('fee_item_account_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('fee_item', 100);
            $table->string('account_code', 20);
            $table->foreignId('chart_of_account_id')->nullable()->constrained('chart_of_accounts')->onDelete('set null');
            $table->foreignId('branch_id')->nullable()->constrained('branches')->onDelete('cascade');
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('updated_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();

            // Unique constraint: one mapping per fee item per branch
            $table->unique(['fee_item', 'branch_id'], 'fee_item_branch_unique');
            $table->index(['fee_item', 'is_active']);
            $table->index(['branch_id', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fee_item_account_mappings');
    }
};
