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
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->string('requester_name')->nullable()->after('requested_by');
            // Make requested_by nullable since we're using requester_name
            $table->foreignId('requested_by')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->dropColumn('requester_name');
            // Revert requested_by to required if needed
            $table->foreignId('requested_by')->nullable(false)->change();
        });
    }
};
