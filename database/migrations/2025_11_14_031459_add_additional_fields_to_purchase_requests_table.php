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
            // Item description with part number, model, specs
            $table->text('item_description')->nullable()->after('items');
            
            // Reason for request
            $table->text('reason')->nullable()->after('item_description');
            
            // Urgency level (Routine / Emergency) - maps to priority but keeping separate for clarity
            $table->enum('urgency_level', ['routine', 'emergency'])->default('routine')->after('reason');
            
            // Cost center / WBS code
            $table->string('cost_center')->nullable()->after('urgency_level');
            $table->string('wbs_code')->nullable()->after('cost_center');
            
            // Preferred vendor
            $table->foreignId('preferred_vendor_id')->nullable()->constrained('maintenance_vendors')->onDelete('set null')->after('wbs_code');
            
            // Supporting docs (JSON array for multiple files/docs)
            $table->json('supporting_docs')->nullable()->after('preferred_vendor_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->dropForeign(['preferred_vendor_id']);
            $table->dropColumn([
                'item_description',
                'reason',
                'urgency_level',
                'cost_center',
                'wbs_code',
                'preferred_vendor_id',
                'supporting_docs'
            ]);
        });
    }
};
