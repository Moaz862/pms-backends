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
        // MySQL doesn't support ALTER ENUM directly, so we need to use raw SQL
        DB::statement("ALTER TABLE contacts MODIFY COLUMN type ENUM('owner', 'tenant', 'service_provider', 'contractor') NOT NULL");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revert back to previous ENUM values
        DB::statement("ALTER TABLE contacts MODIFY COLUMN type ENUM('owner', 'tenant', 'service_provider') NOT NULL");
    }
};