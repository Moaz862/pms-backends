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
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            // Add entity_type to track what type of entity this account belongs to
            $table->string('entity_type', 50)->nullable()->after('account_type');
            
            // Add entity_id to link to the specific entity (contact, user, etc.)
            $table->unsignedBigInteger('entity_id')->nullable()->after('entity_type');
            
            // Add index for faster lookups
            $table->index(['entity_type', 'entity_id'], 'idx_entity');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->dropIndex('idx_entity');
            $table->dropColumn(['entity_type', 'entity_id']);
        });
    }
};

