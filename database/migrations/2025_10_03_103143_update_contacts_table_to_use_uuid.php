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
        // Check if contacts.id is already UUID
        $idColumn = DB::select(
            "SELECT COLUMN_TYPE 
             FROM INFORMATION_SCHEMA.COLUMNS 
             WHERE TABLE_SCHEMA = DATABASE() 
             AND TABLE_NAME = 'contacts' 
             AND COLUMN_NAME = 'id'"
        );
        
        if (!empty($idColumn) && (strpos($idColumn[0]->COLUMN_TYPE, 'char(36)') !== false || strpos($idColumn[0]->COLUMN_TYPE, 'varchar(36)') !== false)) {
            // Already converted to UUID, skip migration
            return;
        }

        // Check if the migration has already been partially applied
        $newIdColumnExists = DB::select(
            "SELECT COLUMN_NAME 
             FROM INFORMATION_SCHEMA.COLUMNS 
             WHERE TABLE_SCHEMA = DATABASE() 
             AND TABLE_NAME = 'contacts' 
             AND COLUMN_NAME = 'new_id'"
        );

        // If new_id column doesn't exist, add it
        if (empty($newIdColumnExists)) {
            Schema::table('contacts', function (Blueprint $table) {
                // Add new UUID column
                $table->char('new_id', 36)->nullable();
                $table->index('new_id');
            });

            // Generate UUIDs for existing contacts
            DB::statement('UPDATE contacts SET new_id = UUID() WHERE new_id IS NULL');
        }

        // Check if foreign key exists before dropping
        $foreignKeyExists = DB::select(
            "SELECT CONSTRAINT_NAME 
             FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
             WHERE TABLE_SCHEMA = DATABASE() 
             AND TABLE_NAME = 'bank_accounts' 
             AND CONSTRAINT_NAME = 'bank_accounts_contact_id_foreign'"
        );

        // Drop existing foreign key constraints from bank_accounts table if they exist
        if (!empty($foreignKeyExists)) {
            try {
                Schema::table('bank_accounts', function (Blueprint $table) {
                    $table->dropForeign(['contact_id']);
                });
            } catch (\Exception $e) {
                // Foreign key might not exist, continue
            }
        }

        // Change bank_accounts.contact_id to VARCHAR first to hold UUIDs temporarily
        if (Schema::hasTable('bank_accounts')) {
            $bankAccountIdColumn = DB::select(
                "SELECT COLUMN_TYPE 
                 FROM INFORMATION_SCHEMA.COLUMNS 
                 WHERE TABLE_SCHEMA = DATABASE() 
                 AND TABLE_NAME = 'bank_accounts' 
                 AND COLUMN_NAME = 'contact_id'"
            );
            
            if (!empty($bankAccountIdColumn) && strpos($bankAccountIdColumn[0]->COLUMN_TYPE, 'char(36)') === false) {
                DB::statement('ALTER TABLE bank_accounts MODIFY contact_id VARCHAR(36)');
                
                // Update bank_accounts to use the new UUID
                DB::statement('
                    UPDATE bank_accounts ba 
                    JOIN contacts c ON CAST(ba.contact_id AS UNSIGNED) = c.id 
                    SET ba.contact_id = c.new_id
                    WHERE c.new_id IS NOT NULL
                ');
            }
        }

        // Check if id is already UUID
        $idColumn = DB::select(
            "SELECT COLUMN_TYPE 
             FROM INFORMATION_SCHEMA.COLUMNS 
             WHERE TABLE_SCHEMA = DATABASE() 
             AND TABLE_NAME = 'contacts' 
             AND COLUMN_NAME = 'id'"
        );
        
        $isIdUuid = !empty($idColumn) && (strpos($idColumn[0]->COLUMN_TYPE, 'char(36)') !== false || strpos($idColumn[0]->COLUMN_TYPE, 'varchar(36)') !== false);
        
        // Only proceed if id is not already UUID
        if (!$isIdUuid && Schema::hasColumn('contacts', 'new_id')) {
            // Drop old primary key
            try {
                DB::statement('ALTER TABLE contacts DROP PRIMARY KEY');
            } catch (\Exception $e) {
                // Primary key might not exist or might be on different column
            }
            
            // Drop old id column
            try {
                Schema::table('contacts', function (Blueprint $table) {
                    $table->dropColumn('id');
                });
            } catch (\Exception $e) {
                // Column might not exist
            }

            // Rename new_id to id
            try {
                DB::statement('ALTER TABLE contacts CHANGE new_id id CHAR(36) NOT NULL');
            } catch (\Exception $e) {
                // Column might already be renamed
            }

            // Make the new UUID column primary
            try {
                DB::statement('ALTER TABLE contacts ADD PRIMARY KEY (id)');
            } catch (\Exception $e) {
                // Primary key might already exist
            }
        } elseif ($isIdUuid && Schema::hasColumn('contacts', 'new_id')) {
            // If id is already UUID, just drop the new_id column
            try {
                Schema::table('contacts', function (Blueprint $table) {
                    $table->dropColumn('new_id');
                });
            } catch (\Exception $e) {
                // Column might not exist
            }
        }

        // Update bank_accounts table to use UUID foreign key
        if (Schema::hasTable('bank_accounts')) {
            // Check if contacts.id is UUID
            $contactsIdColumn = DB::select(
                "SELECT COLUMN_TYPE 
                 FROM INFORMATION_SCHEMA.COLUMNS 
                 WHERE TABLE_SCHEMA = DATABASE() 
                 AND TABLE_NAME = 'contacts' 
                 AND COLUMN_NAME = 'id'"
            );
            
            $contactsIsUuid = !empty($contactsIdColumn) && (strpos($contactsIdColumn[0]->COLUMN_TYPE, 'char(36)') !== false || strpos($contactsIdColumn[0]->COLUMN_TYPE, 'varchar(36)') !== false);
            
            if ($contactsIsUuid) {
                // Change contact_id to UUID if needed
                $bankAccountIdColumn = DB::select(
                    "SELECT COLUMN_TYPE 
                     FROM INFORMATION_SCHEMA.COLUMNS 
                     WHERE TABLE_SCHEMA = DATABASE() 
                     AND TABLE_NAME = 'bank_accounts' 
                     AND COLUMN_NAME = 'contact_id'"
                );
                
                $bankAccountIsUuid = !empty($bankAccountIdColumn) && (strpos($bankAccountIdColumn[0]->COLUMN_TYPE, 'char(36)') !== false || strpos($bankAccountIdColumn[0]->COLUMN_TYPE, 'varchar(36)') !== false);
                
                if (!$bankAccountIsUuid) {
                    try {
                        DB::statement('ALTER TABLE bank_accounts MODIFY contact_id CHAR(36)');
                    } catch (\Exception $e) {
                        // Might already be CHAR(36)
                    }
                }
                
                // Add back the foreign key constraint
                try {
                    Schema::table('bank_accounts', function (Blueprint $table) {
                        $table->foreign('contact_id')->references('id')->on('contacts')->onDelete('cascade');
                    });
                } catch (\Exception $e) {
                    // Foreign key might already exist
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // This is complex to reverse, so we'll provide a basic rollback
        // In production, you'd want a more sophisticated approach
        
        // Drop foreign key constraint
        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->dropForeign(['contact_id']);
        });

        // Update contacts back to incremental ID
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropPrimary(['id']);
            $table->bigIncrements('new_id');
        });

        // This would require careful data migration back to incremental IDs
        // For simplicity, we'll leave this as a placeholder
        throw new \Exception('This migration cannot be easily reversed. Please restore from backup if needed.');
    }
};
