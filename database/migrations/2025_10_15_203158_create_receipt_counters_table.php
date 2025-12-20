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
        Schema::create('receipt_counters', function (Blueprint $table) {
            $table->id();
            $table->integer('counter')->default(0);
            $table->timestamps();
        });
        
        // Insert initial counter
        DB::table('receipt_counters')->insert([
            'id' => 1,
            'counter' => 0,
            'created_at' => now(),
            'updated_at' => now()
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('receipt_counters');
    }
};