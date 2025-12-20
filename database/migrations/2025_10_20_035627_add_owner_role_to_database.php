<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Check if Owner role already exists
        $existingRole = DB::table('roles')->where('name', 'owner')->first();
        if ($existingRole) {
            $ownerRoleId = $existingRole->id;
        } else {
            // Add Owner role to the roles table
            $now = Carbon::now();
            
            $ownerRoleId = DB::table('roles')->insertGetId([
                'name' => 'owner',
                'display_name' => 'Owner',
                'description' => 'Property owners can view their properties, units, contracts, and financial reports for their assets.',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        
        $now = Carbon::now();

        // Get permission IDs for Owner role
        $permissionNames = [
            'properties.view', 'units.view',
            'contracts.view',
            'payments.view', 'cheques.view', 'reports.view',
            'maintenance.view',
        ];

        $permissionIds = DB::table('permissions')
            ->whereIn('name', $permissionNames)
            ->pluck('id')
            ->toArray();

        // Assign permissions to Owner role (skip duplicates)
        $rolePermissions = [];
        foreach ($permissionIds as $permissionId) {
            // Check if permission is already assigned
            $existing = DB::table('role_permission')
                ->where('role_id', $ownerRoleId)
                ->where('permission_id', $permissionId)
                ->first();
            
            if (!$existing) {
                $rolePermissions[] = [
                    'role_id' => $ownerRoleId,
                    'permission_id' => $permissionId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if (!empty($rolePermissions)) {
            DB::table('role_permission')->insert($rolePermissions);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Remove Owner role and its permissions
        $ownerRole = DB::table('roles')->where('name', 'owner')->first();
        
        if ($ownerRole) {
            // Remove role permissions
            DB::table('role_permission')->where('role_id', $ownerRole->id)->delete();
            
            // Remove the role
            DB::table('roles')->where('id', $ownerRole->id)->delete();
        }
    }
};
