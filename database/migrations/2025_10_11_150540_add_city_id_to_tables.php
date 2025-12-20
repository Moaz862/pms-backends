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
        // Add city_id to properties table
        Schema::table('properties', function (Blueprint $table) {
            $table->foreignId('city_id')->nullable()->after('id')->constrained('cities');
            $table->index('city_id');
        });

        // Add city_id to maintenance_requests table if it exists
        if (Schema::hasTable('maintenance_requests')) {
            Schema::table('maintenance_requests', function (Blueprint $table) {
                $table->foreignId('city_id')->nullable()->after('id')->constrained('cities');
                $table->index('city_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Remove city_id from properties
        Schema::table('properties', function (Blueprint $table) {
            $table->dropForeign(['city_id']);
            $table->dropColumn('city_id');
        });

        // Remove city_id from maintenance_requests if exists
        if (Schema::hasTable('maintenance_requests')) {
            Schema::table('maintenance_requests', function (Blueprint $table) {
                $table->dropForeign(['city_id']);
                $table->dropColumn('city_id');
            });
        }
    }
};
