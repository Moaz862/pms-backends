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
        Schema::table('properties', function (Blueprint $table) {
            if (!Schema::hasColumn('properties', 'real_estate_id')) {
                $table->unsignedBigInteger('real_estate_id')->nullable()->after('owner_id');
            }
            if (!Schema::hasColumn('properties', 'service_provider_id')) {
                $table->unsignedBigInteger('service_provider_id')->nullable()->after('real_estate_id');
            }
        });
        
        // Add foreign keys separately
        if (Schema::hasColumn('properties', 'real_estate_id')) {
            try {
                Schema::table('properties', function (Blueprint $table) {
                    $table->foreign('real_estate_id')->references('id')->on('contacts')->onDelete('set null');
                });
            } catch (\Exception $e) {
                // Foreign key might already exist
            }
        }
        
        if (Schema::hasColumn('properties', 'service_provider_id')) {
            try {
                Schema::table('properties', function (Blueprint $table) {
                    $table->foreign('service_provider_id')->references('id')->on('contacts')->onDelete('set null');
                });
            } catch (\Exception $e) {
                // Foreign key might already exist
            }
        }
        
        // Add indexes
        Schema::table('properties', function (Blueprint $table) {
            if (Schema::hasColumn('properties', 'real_estate_id')) {
                try {
                    $table->index('real_estate_id');
                } catch (\Exception $e) {
                    // Index might already exist
                }
            }
            if (Schema::hasColumn('properties', 'service_provider_id')) {
                try {
                    $table->index('service_provider_id');
                } catch (\Exception $e) {
                    // Index might already exist
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropForeign(['real_estate_id']);
            $table->dropForeign(['service_provider_id']);
            $table->dropIndex(['real_estate_id']);
            $table->dropIndex(['service_provider_id']);
            $table->dropColumn(['real_estate_id', 'service_provider_id']);
        });
    }
};