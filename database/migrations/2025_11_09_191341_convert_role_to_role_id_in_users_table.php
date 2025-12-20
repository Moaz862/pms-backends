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
        // First, ensure role_id column exists
        if (!Schema::hasColumn('users', 'role_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->foreignId('role_id')->nullable()->after('email')->constrained()->onDelete('set null');
            });
        }

        // Check if roles table exists and has data
        if (Schema::hasTable('roles')) {
            // Map role names to role IDs
            $roleMapping = [];
            $roles = DB::table('roles')->get();
            foreach ($roles as $role) {
                $roleMapping[$role->name] = $role->id;
            }

            // Convert role column to role_id
            if (Schema::hasColumn('users', 'role')) {
                $users = DB::table('users')->whereNotNull('role')->get();
                
                foreach ($users as $user) {
                    $roleName = $user->role;
                    if (isset($roleMapping[$roleName])) {
                        DB::table('users')
                            ->where('id', $user->id)
                            ->update(['role_id' => $roleMapping[$roleName]]);
                    }
                }

                // Drop the old role column
                Schema::table('users', function (Blueprint $table) {
                    $table->dropColumn('role');
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Add back the role column
        if (!Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('role')->nullable()->after('email');
            });
        }

        // Convert role_id back to role
        if (Schema::hasTable('roles') && Schema::hasColumn('users', 'role_id')) {
            $users = DB::table('users')->whereNotNull('role_id')->get();
            
            foreach ($users as $user) {
                $role = DB::table('roles')->where('id', $user->role_id)->first();
                if ($role) {
                    DB::table('users')
                        ->where('id', $user->id)
                        ->update(['role' => $role->name]);
                }
            }
        }

        // Drop role_id column if it exists
        if (Schema::hasColumn('users', 'role_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropForeign(['role_id']);
                $table->dropColumn('role_id');
            });
        }
    }
};
