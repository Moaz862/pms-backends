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
        Schema::create('finance_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('monthly_income', 18, 2)->default(0);
            $table->decimal('monthly_expenses', 18, 2)->default(0);
            $table->decimal('yearly_income', 18, 2)->default(0);
            $table->decimal('yearly_expenses', 18, 2)->default(0);
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->unique(['property_id']);
            $table->index('generated_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('finance_stats');
    }
};
