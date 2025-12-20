<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Only run if bookings table exists
        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                // Drop existing foreign keys if they exist
                try {
                    $table->dropForeign(['tenant_id']);
                } catch (\Exception $e) {
                    // Foreign key might not exist
                }
                
                try {
                    $table->dropForeign(['owner_id']);
                } catch (\Exception $e) {
                    // Foreign key might not exist
                }
            });

            // Alter column types to string (UUID)
            Schema::table('bookings', function (Blueprint $table) {
                // Change tenant_id from unsignedBigInteger to string (UUID)
                $table->string('tenant_id', 36)->nullable()->change();
                
                // Change owner_id from unsignedBigInteger to string (UUID)
                $table->string('owner_id', 36)->nullable()->change();
            });

            // Re-add foreign keys (contacts table uses UUID as primary key)
            Schema::table('bookings', function (Blueprint $table) {
                $table->foreign('tenant_id')->references('id')->on('contacts')->onDelete('set null');
                $table->foreign('owner_id')->references('id')->on('contacts')->onDelete('set null');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                // Drop foreign keys
                try {
                    $table->dropForeign(['tenant_id']);
                } catch (\Exception $e) {
                    // Foreign key might not exist
                }
                
                try {
                    $table->dropForeign(['owner_id']);
                } catch (\Exception $e) {
                    // Foreign key might not exist
                }
            });

            // Revert to unsignedBigInteger types
            Schema::table('bookings', function (Blueprint $table) {
                $table->unsignedBigInteger('tenant_id')->nullable()->change();
                $table->unsignedBigInteger('owner_id')->nullable()->change();
            });
        }
    }
};
