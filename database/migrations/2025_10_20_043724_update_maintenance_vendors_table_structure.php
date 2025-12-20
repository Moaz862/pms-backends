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
        Schema::table('maintenance_vendors', function (Blueprint $table) {
            // Add new columns if they don't exist
            if (!Schema::hasColumn('maintenance_vendors', 'name')) {
                $table->string('name')->after('id');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'category')) {
                $table->string('category')->after('name');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'contact_person')) {
                $table->string('contact_person')->after('category');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'phone')) {
                $table->string('phone')->after('contact_person');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'email')) {
                $table->string('email')->after('phone');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'address')) {
                $table->text('address')->after('email');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'rating')) {
                $table->decimal('rating', 3, 2)->default(0.00)->after('address');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'total_orders')) {
                $table->integer('total_orders')->default(0)->after('rating');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'total_value')) {
                $table->decimal('total_value', 15, 2)->default(0.00)->after('total_orders');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'status')) {
                $table->enum('status', ['Active', 'Inactive'])->default('Active')->after('total_value');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'contract_start_date')) {
                $table->date('contract_start_date')->nullable()->after('status');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'contract_expiry_date')) {
                $table->date('contract_expiry_date')->nullable()->after('contract_start_date');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'payment_terms')) {
                $table->string('payment_terms')->nullable()->after('contract_expiry_date');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'last_order_date')) {
                $table->date('last_order_date')->nullable()->after('payment_terms');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'notes')) {
                $table->text('notes')->nullable()->after('last_order_date');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'license_number')) {
                $table->string('license_number')->nullable()->after('notes');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'trade_license')) {
                $table->string('trade_license')->nullable()->after('license_number');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'insurance_policy')) {
                $table->string('insurance_policy')->nullable()->after('trade_license');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'insurance_expiry')) {
                $table->date('insurance_expiry')->nullable()->after('insurance_policy');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'created_by')) {
                $table->unsignedBigInteger('created_by')->after('insurance_expiry');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'updated_by')) {
                $table->unsignedBigInteger('updated_by')->nullable()->after('created_by');
            }
        });

        // Add foreign key constraints if they don't exist
        Schema::table('maintenance_vendors', function (Blueprint $table) {
            if (!Schema::hasColumn('maintenance_vendors', 'created_by')) {
                $table->foreign('created_by')->references('id')->on('users')->onDelete('cascade');
            }
            if (!Schema::hasColumn('maintenance_vendors', 'updated_by')) {
                $table->foreign('updated_by')->references('id')->on('users')->onDelete('set null');
            }
        });

        // Add indexes if they don't exist
        Schema::table('maintenance_vendors', function (Blueprint $table) {
            $table->index(['status', 'category']);
            $table->index('rating');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('maintenance_vendors', function (Blueprint $table) {
            // Drop foreign keys
            $table->dropForeign(['created_by']);
            $table->dropForeign(['updated_by']);
            
            // Drop indexes
            $table->dropIndex(['status', 'category']);
            $table->dropIndex(['rating']);
            
            // Drop columns
            $table->dropColumn([
                'name', 'category', 'contact_person', 'phone', 'email', 'address',
                'rating', 'total_orders', 'total_value', 'status', 'contract_start_date',
                'contract_expiry_date', 'payment_terms', 'last_order_date', 'notes',
                'license_number', 'trade_license', 'insurance_policy', 'insurance_expiry',
                'created_by', 'updated_by'
            ]);
        });
    }
};
