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
        if (Schema::hasTable('legal_cases')) {
            return; // Table already exists
        }
        
        Schema::create('legal_cases', function (Blueprint $table) {
            $table->id();
            $table->string('case_number')->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->enum('type', ['bounced_cheque', 'eviction', 'rent_dispute', 'property_damage', 'contract_breach', 'other']);
            $table->enum('status', ['open', 'in_progress', 'under_review', 'settled', 'closed', 'dismissed'])->default('open');
            $table->enum('priority', ['low', 'medium', 'high', 'urgent'])->default('medium');
            
            // Related entities - using unsignedBigInteger for flexibility
            $table->unsignedBigInteger('cheque_id')->nullable();
            $table->string('cheque_number')->nullable();
            $table->unsignedBigInteger('contract_id')->nullable();
            $table->string('contract_reference')->nullable();
            $table->unsignedBigInteger('property_id')->nullable();
            $table->string('property_name')->nullable();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->string('unit_name')->nullable();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->string('tenant_name')->nullable();
            
            // Legal details
            $table->string('lawyer_name')->nullable();
            $table->string('lawyer_contact')->nullable();
            $table->string('court_name')->nullable();
            $table->string('case_reference')->nullable();
            
            // Financial
            $table->decimal('claim_amount', 15, 2)->nullable();
            $table->decimal('total_expenses', 15, 2)->default(0);
            
            // Dates
            $table->date('expected_resolution')->nullable();
            
            // Audit
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->unsignedBigInteger('city_id')->nullable();
            
            $table->timestamps();
            $table->softDeletes();
            
            // Indexes
            $table->index('status');
            $table->index('type');
            $table->index('priority');
            $table->index('case_number');
            $table->index('created_by');
            $table->index('assigned_to');
            $table->index('city_id');
            $table->index('cheque_id');
            $table->index('contract_id');
            $table->index('property_id');
        });

        // Legal Case Comments
        Schema::create('legal_case_comments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('legal_case_id');
            $table->text('comment');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            
            $table->index('legal_case_id');
            $table->foreign('legal_case_id')->references('id')->on('legal_cases')->onDelete('cascade');
        });

        // Legal Case Expenses
        Schema::create('legal_case_expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('legal_case_id');
            $table->string('description');
            $table->decimal('amount', 15, 2);
            $table->string('category')->nullable();
            $table->date('expense_date');
            $table->string('receipt')->nullable(); // file path
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamps();
            
            $table->index('legal_case_id');
            $table->foreign('legal_case_id')->references('id')->on('legal_cases')->onDelete('cascade');
        });

        // Legal Case Documents
        Schema::create('legal_case_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('legal_case_id');
            $table->string('name');
            $table->string('type'); // file type
            $table->string('file_path');
            $table->bigInteger('size')->default(0); // file size in bytes
            $table->unsignedBigInteger('uploaded_by');
            $table->timestamps();
            
            $table->index('legal_case_id');
            $table->foreign('legal_case_id')->references('id')->on('legal_cases')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('legal_case_documents');
        Schema::dropIfExists('legal_case_expenses');
        Schema::dropIfExists('legal_case_comments');
        Schema::dropIfExists('legal_cases');
    }
};
