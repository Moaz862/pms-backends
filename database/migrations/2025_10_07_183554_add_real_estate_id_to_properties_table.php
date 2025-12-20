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
        if (!Schema::hasColumn('properties', 'real_estate_id')) {
            Schema::table('properties', function (Blueprint $table) {
                $table->unsignedBigInteger('real_estate_id')->nullable()->after('owner_id');
            });
            
            // Add foreign key separately to avoid issues
            try {
                Schema::table('properties', function (Blueprint $table) {
                    $table->foreign('real_estate_id')->references('id')->on('contacts')->onDelete('set null');
                });
            } catch (\Exception $e) {
                // Foreign key might already exist or contacts.id might be UUID
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropForeign(['real_estate_id']);
            $table->dropColumn('real_estate_id');
        });
    }
};
