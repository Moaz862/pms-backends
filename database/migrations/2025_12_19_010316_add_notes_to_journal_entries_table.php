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
        // Check if column already exists before adding
        if (!Schema::hasColumn('journal_entries', 'notes')) {
            Schema::table('journal_entries', function (Blueprint $table) {
                $table->text('notes')->nullable()->after('updated_by');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('journal_entries', 'notes')) {
            Schema::table('journal_entries', function (Blueprint $table) {
                $table->dropColumn('notes');
            });
        }
    }
};
