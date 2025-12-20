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
        Schema::create('cheque_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->nullable()->constrained()->onDelete('cascade');
            $table->integer('upcoming_cheques_count')->default(0);
            $table->decimal('upcoming_cheques_amount', 15, 2)->default(0);
            $table->date('next_cheque_date')->nullable();
            $table->decimal('next_cheque_amount', 15, 2)->nullable();
            $table->timestamps();

            $table->index('property_id');
            $table->index('next_cheque_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cheque_stats');
    }
};
