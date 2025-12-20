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
        // Remove Expenses and Invoices permissions from the database
        $expensesPermissions = [
            'expenses.view',
            'expenses.create', 
            'expenses.edit',
            'expenses.delete'
        ];
        
        $invoicesPermissions = [
            'invoices.view',
            'invoices.create',
            'invoices.edit', 
            'invoices.delete'
        ];
        
        $permissionsToRemove = array_merge($expensesPermissions, $invoicesPermissions);
        
        // Get permission IDs to remove
        $permissionIds = DB::table('permissions')
            ->whereIn('name', $permissionsToRemove)
            ->pluck('id')
            ->toArray();
        
        if (!empty($permissionIds)) {
            // Remove role-permission associations first
            DB::table('role_permission')
                ->whereIn('permission_id', $permissionIds)
                ->delete();
            
            // Remove the permissions
            DB::table('permissions')
                ->whereIn('id', $permissionIds)
                ->delete();
                
            echo "Removed " . count($permissionIds) . " permissions: " . implode(', ', $permissionsToRemove) . "\n";
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Re-add Expenses and Invoices permissions
        $now = now();
        
        $expensesPermissions = [
            ['name' => 'expenses.view', 'display_name' => 'View Expenses', 'module' => 'expenses'],
            ['name' => 'expenses.create', 'display_name' => 'Create Expenses', 'module' => 'expenses'],
            ['name' => 'expenses.edit', 'display_name' => 'Edit Expenses', 'module' => 'expenses'],
            ['name' => 'expenses.delete', 'display_name' => 'Delete Expenses', 'module' => 'expenses'],
        ];
        
        $invoicesPermissions = [
            ['name' => 'invoices.view', 'display_name' => 'View Invoices', 'module' => 'invoices'],
            ['name' => 'invoices.create', 'display_name' => 'Create Invoices', 'module' => 'invoices'],
            ['name' => 'invoices.edit', 'display_name' => 'Edit Invoices', 'module' => 'invoices'],
            ['name' => 'invoices.delete', 'display_name' => 'Delete Invoices', 'module' => 'invoices'],
        ];
        
        $permissionsToAdd = array_merge($expensesPermissions, $invoicesPermissions);
        
        foreach ($permissionsToAdd as $permission) {
            $permission['created_at'] = $now;
            $permission['updated_at'] = $now;
            DB::table('permissions')->insert($permission);
        }
        
        echo "Re-added " . count($permissionsToAdd) . " permissions\n";
    }
};
