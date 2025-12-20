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
        Schema::table('cheques', function (Blueprint $table) {
            // Check if receipt doesn't exist before adding
            if (!Schema::hasColumn('cheques', 'receipt')) {
                $table->string('receipt')->nullable()->after('invoice');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cheques', function (Blueprint $table) {
            if (Schema::hasColumn('cheques', 'receipt')) {
                $table->dropColumn('receipt');
            }
        });
    }
};
