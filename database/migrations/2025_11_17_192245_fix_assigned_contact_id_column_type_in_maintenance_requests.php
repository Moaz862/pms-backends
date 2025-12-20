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
        if (Schema::hasTable('maintenance_requests') && Schema::hasColumn('maintenance_requests', 'assigned_contact_id')) {
            // Check if contacts.id is UUID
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
            
            if ($isUuid) {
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
                
                // If current type is not UUID, convert it
                if (!$currentIsUuid) {
                    // Drop foreign key if exists
                    try {
                        DB::statement('ALTER TABLE maintenance_requests DROP FOREIGN KEY maintenance_requests_assigned_contact_id_foreign');
                    } catch (\Exception $e) {
                        // Foreign key might not exist or have different name
                    }
                    
                    // Drop index if exists
                    try {
                        DB::statement('ALTER TABLE maintenance_requests DROP INDEX maintenance_requests_assigned_contact_id_index');
                    } catch (\Exception $e) {
                        // Index might not exist or have different name
                    }
                    
                    // Change column type to CHAR(36)
                    DB::statement('ALTER TABLE maintenance_requests MODIFY assigned_contact_id CHAR(36) NULL');
                    
                    // Re-add foreign key
                    DB::statement('ALTER TABLE maintenance_requests ADD CONSTRAINT maintenance_requests_assigned_contact_id_foreign FOREIGN KEY (assigned_contact_id) REFERENCES contacts(id) ON DELETE SET NULL');
                    
                    // Re-add index
                    DB::statement('ALTER TABLE maintenance_requests ADD INDEX maintenance_requests_assigned_contact_id_index (assigned_contact_id)');
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // This migration is not reversible as we don't know the original type
        // If needed, manually convert back to bigint
    }
};
