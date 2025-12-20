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
        // Note: MySQL doesn't support custom ENUM types like PostgreSQL
        // We'll use VARCHAR with CHECK constraints or just VARCHAR

        // Tenant notification preferences
        Schema::create('tenant_notification_preferences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->boolean('email_enabled')->default(true);
            $table->boolean('sms_enabled')->default(false);
            $table->boolean('whatsapp_enabled')->default(false);
            $table->boolean('in_app_enabled')->default(true);
            $table->string('language', 10)->default('en');
            $table->timestamps();
            
            $table->unique('tenant_id');
            // Note: Foreign key to tenants table if it exists
            // $table->foreign('tenant_id')->references('id')->on('contacts')->onDelete('cascade');
        });

        // Notification templates
        Schema::create('notification_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->enum('template_type', [
                'CHEQUE_DUE_REMINDER',
                'CHEQUE_BOUNCE',
                'CONTRACT_EXPIRY',
                'PAYMENT_OVERDUE',
                'DEPOSIT_DEDUCTION',
                'GENERAL_NOTICE'
            ]);
            $table->string('name', 255);
            $table->string('subject', 255);
            $table->text('content');
            $table->json('variables')->nullable(); // Store as JSON instead of array
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Communication logs
        Schema::create('communication_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('template_id')->nullable();
            $table->enum('notification_type', [
                'CHEQUE_DUE_REMINDER',
                'CHEQUE_BOUNCE',
                'CONTRACT_EXPIRY',
                'PAYMENT_OVERDUE',
                'DEPOSIT_DEDUCTION',
                'GENERAL_NOTICE'
            ]);
            $table->enum('channel', ['EMAIL', 'SMS', 'WHATSAPP', 'IN_APP']);
            $table->uuid('recipient_id')->nullable();
            $table->string('recipient_type', 50);
            $table->string('recipient_address', 255);
            $table->string('subject', 255)->nullable();
            $table->text('content');
            $table->enum('status', ['PENDING', 'SENT', 'DELIVERED', 'FAILED', 'READ'])->default('PENDING');
            $table->text('status_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->json('metadata')->nullable();
            $table->integer('retry_count')->default(0);
            $table->integer('max_retries')->default(3);
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamps();
            
            $table->index(['recipient_id', 'recipient_type']);
            $table->index('status');
        });

        // Scheduled notifications
        Schema::create('scheduled_notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('template_id')->nullable();
            $table->enum('notification_type', [
                'CHEQUE_DUE_REMINDER',
                'CHEQUE_BOUNCE',
                'CONTRACT_EXPIRY',
                'PAYMENT_OVERDUE',
                'DEPOSIT_DEDUCTION',
                'GENERAL_NOTICE'
            ]);
            $table->timestamp('scheduled_for');
            $table->string('status', 20)->default('PENDING');
            $table->integer('priority')->default(0);
            $table->json('context')->nullable();
            $table->uuid('created_by')->nullable();
            $table->text('status_message')->nullable();
            $table->timestamps();
            
            $table->index('status');
            $table->index('scheduled_for');
        });

        // Update alerts table if it exists
        if (Schema::hasTable('alerts')) {
            Schema::table('alerts', function (Blueprint $table) {
                if (!Schema::hasColumn('alerts', 'notification_sent')) {
                    $table->boolean('notification_sent')->default(false);
                }
                if (!Schema::hasColumn('alerts', 'notification_sent_at')) {
                    $table->timestamp('notification_sent_at')->nullable();
                }
                if (!Schema::hasColumn('alerts', 'notification_retry_count')) {
                    $table->integer('notification_retry_count')->default(0);
                }
            });
        }

        // Insert default templates
        DB::table('notification_templates')->insert([
            [
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'template_type' => 'CHEQUE_DUE_REMINDER',
                'name' => 'Cheque Due Reminder',
                'subject' => 'Upcoming Cheque Due: {cheque_number}',
                'content' => "Dear {tenant_name},\n\nThis is a reminder that your cheque #{cheque_number} for {amount} is due on {due_date}.\n\nCheque Details:\n- Number: {cheque_number}\n- Amount: {amount}\n- Due Date: {due_date}\n- Bank: {bank_name}\n\nPlease ensure sufficient funds are available.\n\nThank you,\n{company_name}",
                'variables' => json_encode(['tenant_name', 'cheque_number', 'amount', 'due_date', 'bank_name', 'company_name']),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'template_type' => 'CONTRACT_EXPIRY',
                'name' => 'Contract Expiry Notice',
                'subject' => 'Contract Expiring Soon: {contract_number}',
                'content' => "Dear {tenant_name},\n\nYour contract {contract_number} for {unit_number} is expiring on {end_date}.\n\nPlease contact us to discuss renewal options.\n\nThank you,\n{company_name}",
                'variables' => json_encode(['tenant_name', 'contract_number', 'unit_number', 'end_date', 'company_name']),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scheduled_notifications');
        Schema::dropIfExists('communication_logs');
        Schema::dropIfExists('notification_templates');
        Schema::dropIfExists('tenant_notification_preferences');
        
        // Remove columns from alerts table if they exist
        if (Schema::hasTable('alerts')) {
            Schema::table('alerts', function (Blueprint $table) {
                $columns = ['notification_sent', 'notification_sent_at', 'notification_retry_count'];
                foreach ($columns as $column) {
                    if (Schema::hasColumn('alerts', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};

