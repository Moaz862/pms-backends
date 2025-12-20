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
        if (Schema::hasTable('maintenance_requests')) {
            // Check if contacts.id is UUID or bigint
            $contactsIdType = DB::select(
                "SELECT COLUMN_TYPE 
                 FROM INFORMATION_SCHEMA.COLUMNS 
                 WHERE TABLE_SCHEMA = DATABASE() 
                 AND TABLE_NAME = 'contacts' 
                 AND COLUMN_NAME = 'id'"
            );
            
            $isUuid = !empty($contactsIdType) && 
                     (strpos($contactsIdType[0]->COLUMN_TYPE, 'char(36)') !== false || 
                      strpos($contactsIdType[0]->COLUMN_TYPE, 'varchar(36)') !== false);
            
            // Check if column already exists
            $columnExists = Schema::hasColumn('maintenance_requests', 'assigned_contact_id');
            
            if ($columnExists) {
                // Check current column type
                $currentColumn = DB::select(
                    "SELECT COLUMN_TYPE 
                     FROM INFORMATION_SCHEMA.COLUMNS 
                     WHERE TABLE_SCHEMA = DATABASE() 
                     AND TABLE_NAME = 'maintenance_requests' 
                     AND COLUMN_NAME = 'assigned_contact_id'"
                );
                
                $currentIsUuid = !empty($currentColumn) && 
                                (strpos($currentColumn[0]->COLUMN_TYPE, 'char(36)') !== false || 
                                 strpos($currentColumn[0]->COLUMN_TYPE, 'varchar(36)') !== false);
                
                // If types don't match, drop and recreate
                if (($isUuid && !$currentIsUuid) || (!$isUuid && $currentIsUuid)) {
                    // Drop foreign key if exists
                    try {
                        DB::statement('ALTER TABLE maintenance_requests DROP FOREIGN KEY maintenance_requests_assigned_contact_id_foreign');
                    } catch (\Exception $e) {
                        // Foreign key might not exist
                    }
                    
                    // Drop index if exists
                    try {
                        DB::statement('ALTER TABLE maintenance_requests DROP INDEX maintenance_requests_assigned_contact_id_index');
                    } catch (\Exception $e) {
                        // Index might not exist
                    }
                    
                    // Drop column
                    Schema::table('maintenance_requests', function (Blueprint $table) {
                        $table->dropColumn('assigned_contact_id');
                    });
                    
                    $columnExists = false; // Mark as not existing so we recreate it
                }
            }
            
            if (!$columnExists) {
                Schema::table('maintenance_requests', function (Blueprint $table) use ($isUuid) {
                    if ($isUuid) {
                        // Contacts use UUID, so use char(36)
                        $table->char('assigned_contact_id', 36)->nullable()->after('tenant_id');
                    } else {
                        // Contacts use bigint
                        $table->unsignedBigInteger('assigned_contact_id')
                            ->nullable()
                            ->after('tenant_id');
                    }
                });
                
                // Add foreign key and index
                Schema::table('maintenance_requests', function (Blueprint $table) {
                    $table->foreign('assigned_contact_id')
                        ->references('id')
                        ->on('contacts')
                        ->onDelete('set null');
                    $table->index('assigned_contact_id');
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('maintenance_requests')) {
            Schema::table('maintenance_requests', function (Blueprint $table) {
                if (Schema::hasColumn('maintenance_requests', 'assigned_contact_id')) {
                    $table->dropForeign(['assigned_contact_id']);
                    $table->dropIndex(['assigned_contact_id']);
                    $table->dropColumn('assigned_contact_id');
                }
            });
        }
    }
};

