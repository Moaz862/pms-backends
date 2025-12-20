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
        // Create cities table (if not exists)
        if (!Schema::hasTable('cities')) {
            Schema::create('cities', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('country')->default('UAE');
                $table->string('code')->unique(); // DXB, AUH, SHJ, etc.
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        // Create user_cities pivot table (users can access multiple cities) (if not exists)
        if (!Schema::hasTable('user_cities')) {
            Schema::create('user_cities', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->onDelete('cascade');
                $table->foreignId('city_id')->constrained()->onDelete('cascade');
                $table->timestamps();
                
                $table->unique(['user_id', 'city_id']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_cities');
        Schema::dropIfExists('cities');
    }
};
