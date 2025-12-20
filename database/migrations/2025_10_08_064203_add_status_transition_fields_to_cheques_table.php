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
            // Status transition fields
            $table->string('submitted_to_bank')->nullable()->after('status');
            $table->string('handed_over_to')->nullable()->after('submitted_to_bank');
            $table->date('hold_date')->nullable()->after('handed_over_to');
            $table->text('hold_notes')->nullable()->after('hold_date');
            $table->text('cancel_notes')->nullable()->after('cancel_reason');
            
            // Track who made status changes
            $table->unsignedBigInteger('status_updated_by')->nullable()->after('cancel_notes');
            $table->timestamp('status_updated_at')->nullable()->after('status_updated_by');
            
            // Add index for status queries
            $table->index('status_updated_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cheques', function (Blueprint $table) {
            $table->dropColumn([
                'submitted_to_bank',
                'handed_over_to',
                'hold_date',
                'hold_notes',
                'cancel_notes',
                'status_updated_by',
                'status_updated_at'
            ]);
        });
    }
};
