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
        if (!Schema::hasTable('contract_units')) {
            Schema::create('contract_units', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('contract_id');
                $table->uuid('unit_id')->nullable(); // Changed from unsignedBigInteger to uuid
                $table->string('unit_number')->nullable();
                $table->boolean('is_primary')->default(false);
                $table->timestamps();

                $table->foreign('contract_id')->references('id')->on('contracts')->onDelete('cascade');
            });
        }

        Schema::table('contracts', function (Blueprint $table) {
            if (!Schema::hasColumn('contracts', 'unit_mode')) {
                $table->string('unit_mode')->default('single')->after('contract_type');
            }
        });

        Schema::table('cheques', function (Blueprint $table) {
            if (!Schema::hasColumn('cheques', 'contract_unit_id')) {
                $table->unsignedBigInteger('contract_unit_id')->nullable()->after('contract_id');
            }
        });

        Schema::table('financial_vouchers', function (Blueprint $table) {
            if (!Schema::hasColumn('financial_vouchers', 'contract_unit_id')) {
                $table->unsignedBigInteger('contract_unit_id')->nullable()->after('contract_id');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('financial_vouchers', function (Blueprint $table) {
            if (Schema::hasColumn('financial_vouchers', 'contract_unit_id')) {
                $table->dropColumn('contract_unit_id');
            }
        });

        Schema::table('cheques', function (Blueprint $table) {
            if (Schema::hasColumn('cheques', 'contract_unit_id')) {
                $table->dropColumn('contract_unit_id');
            }
        });

        Schema::table('contracts', function (Blueprint $table) {
            if (Schema::hasColumn('contracts', 'unit_mode')) {
                $table->dropColumn('unit_mode');
            }
        });

        Schema::dropIfExists('contract_units');
    }
};

