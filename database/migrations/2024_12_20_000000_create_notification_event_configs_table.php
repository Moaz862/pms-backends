<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('notification_event_configs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->enum('event_type', [
                'CHEQUE_DUE_REMINDER',
                'CHEQUE_BOUNCE',
                'CONTRACT_EXPIRY_REMINDER',
                'PAYMENT_OVERDUE',
                'DEPOSIT_DEDUCTION',
                'GENERAL_NOTICE'
            ])->unique();
            $table->boolean('enabled')->default(true);
            $table->integer('days_before')->default(0)->comment('Days before event to send reminder (0 = immediate)');
            $table->enum('channel', ['EMAIL', 'SMS', 'WHATSAPP', 'IN_APP'])->default('EMAIL');
            $table->uuid('template_id')->nullable();
            $table->json('additional_settings')->nullable();
            $table->timestamps();

            $table->foreign('template_id')->references('id')->on('notification_templates')->onDelete('set null');
        });

        // Insert default configurations
        $defaultConfigs = [
            [
                'id' => (string) Str::uuid(),
                'event_type' => 'CHEQUE_DUE_REMINDER',
                'enabled' => true,
                'days_before' => 3,
                'channel' => 'EMAIL',
                'template_id' => null,
                'additional_settings' => json_encode([]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => (string) Str::uuid(),
                'event_type' => 'CONTRACT_EXPIRY_REMINDER',
                'enabled' => true,
                'days_before' => 30,
                'channel' => 'EMAIL',
                'template_id' => null,
                'additional_settings' => json_encode([]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => (string) Str::uuid(),
                'event_type' => 'CHEQUE_BOUNCE',
                'enabled' => true,
                'days_before' => 0,
                'channel' => 'EMAIL',
                'template_id' => null,
                'additional_settings' => json_encode([]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => (string) Str::uuid(),
                'event_type' => 'PAYMENT_OVERDUE',
                'enabled' => true,
                'days_before' => 0,
                'channel' => 'EMAIL',
                'template_id' => null,
                'additional_settings' => json_encode([]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => (string) Str::uuid(),
                'event_type' => 'DEPOSIT_DEDUCTION',
                'enabled' => true,
                'days_before' => 0,
                'channel' => 'EMAIL',
                'template_id' => null,
                'additional_settings' => json_encode([]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => (string) Str::uuid(),
                'event_type' => 'GENERAL_NOTICE',
                'enabled' => true,
                'days_before' => 0,
                'channel' => 'EMAIL',
                'template_id' => null,
                'additional_settings' => json_encode([]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ];

        DB::table('notification_event_configs')->insert($defaultConfigs);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_event_configs');
    }
};

