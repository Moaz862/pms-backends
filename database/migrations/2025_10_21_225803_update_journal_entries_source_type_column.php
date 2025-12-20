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
        if (Schema::hasColumn('journal_entries', 'source_type')) {
            Schema::table('journal_entries', function (Blueprint $table) {
                // Increase source_type column size to accommodate longer values
                $table->string('source_type', 50)->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            // Revert to smaller size if needed
            $table->string('source_type', 20)->change();
        });
    }
};