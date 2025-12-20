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
        Schema::create('account_role_mappings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('account_role_id');
            $table->unsignedBigInteger('chart_of_account_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            
            $table->foreign('account_role_id')->references('id')->on('account_roles')->onDelete('cascade');
            $table->foreign('chart_of_account_id')->references('id')->on('chart_of_accounts')->onDelete('cascade');
            $table->foreign('branch_id')->references('id')->on('branches')->onDelete('cascade');
            
            // Unique constraint: one role can only map to one account per branch
            $table->unique(['account_role_id', 'branch_id'], 'unique_role_branch');
            
            $table->index(['account_role_id', 'is_active']);
            $table->index('chart_of_account_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('account_role_mappings');
    }
};
