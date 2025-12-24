<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $now = Carbon::now();

        // Define permissions by module
        $permissions = [
            // Dashboard
            ['name' => 'dashboard.view', 'display_name' => 'View Dashboard', 'module' => 'dashboard'],
            
            // Properties
            ['name' => 'properties.view', 'display_name' => 'View Properties', 'module' => 'properties'],
            ['name' => 'properties.create', 'display_name' => 'Create Properties', 'module' => 'properties'],
            ['name' => 'properties.edit', 'display_name' => 'Edit Properties', 'module' => 'properties'],
            ['name' => 'properties.delete', 'display_name' => 'Delete Properties', 'module' => 'properties'],
            ['name' => 'properties.export', 'display_name' => 'Export Properties', 'module' => 'properties'],
            ['name' => 'properties.import', 'display_name' => 'Import Properties', 'module' => 'properties'],
            
            // Units
            ['name' => 'units.view', 'display_name' => 'View Units', 'module' => 'units'],
            ['name' => 'units.create', 'display_name' => 'Create Units', 'module' => 'units'],
            ['name' => 'units.edit', 'display_name' => 'Edit Units', 'module' => 'units'],
            ['name' => 'units.delete', 'display_name' => 'Delete Units', 'module' => 'units'],
            
            // Tenants/Contacts
            ['name' => 'tenants.view', 'display_name' => 'View Tenants', 'module' => 'tenants'],
            ['name' => 'tenants.create', 'display_name' => 'Create Tenants', 'module' => 'tenants'],
            ['name' => 'tenants.edit', 'display_name' => 'Edit Tenants', 'module' => 'tenants'],
            ['name' => 'tenants.delete', 'display_name' => 'Delete Tenants', 'module' => 'tenants'],
            
            // Contracts
            ['name' => 'contracts.view', 'display_name' => 'View Contracts', 'module' => 'contracts'],
            ['name' => 'contracts.create', 'display_name' => 'Create Contracts', 'module' => 'contracts'],
            ['name' => 'contracts.edit', 'display_name' => 'Edit Contracts', 'module' => 'contracts'],
            ['name' => 'contracts.delete', 'display_name' => 'Delete Contracts', 'module' => 'contracts'],
            ['name' => 'contracts.renew', 'display_name' => 'Renew Contracts', 'module' => 'contracts'],
            ['name' => 'contracts.terminate', 'display_name' => 'Terminate Contracts', 'module' => 'contracts'],
            ['name' => 'contracts.approve', 'display_name' => 'Approve Contracts', 'module' => 'contracts'],
            ['name' => 'contracts.export', 'display_name' => 'Export Contracts', 'module' => 'contracts'],
            ['name' => 'contracts.import', 'display_name' => 'Import Contracts', 'module' => 'contracts'],
            
            // Financial - Payments
            ['name' => 'payments.view', 'display_name' => 'View Payments', 'module' => 'financial'],
            ['name' => 'payments.create', 'display_name' => 'Create Payments', 'module' => 'financial'],
            ['name' => 'payments.edit', 'display_name' => 'Edit Payments', 'module' => 'financial'],
            ['name' => 'payments.delete', 'display_name' => 'Delete Payments', 'module' => 'financial'],
            
            // Financial - Cheques
            ['name' => 'cheques.view', 'display_name' => 'View Cheques', 'module' => 'financial'],
            ['name' => 'cheques.create', 'display_name' => 'Create Cheques', 'module' => 'financial'],
            ['name' => 'cheques.edit', 'display_name' => 'Edit Cheques', 'module' => 'financial'],
            ['name' => 'cheques.delete', 'display_name' => 'Delete Cheques', 'module' => 'financial'],
            ['name' => 'cheques.submit', 'display_name' => 'Submit Cheques to Bank', 'module' => 'financial'],
            ['name' => 'cheques.bounce', 'display_name' => 'Mark Cheques as Bounced', 'module' => 'financial'],
            ['name' => 'cheques.clear', 'display_name' => 'Clear Cheques', 'module' => 'financial'],
            ['name' => 'cheques.hold', 'display_name' => 'Put Cheques on Hold', 'module' => 'financial'],
            ['name' => 'cheques.cancel', 'display_name' => 'Cancel Cheques', 'module' => 'financial'],
            ['name' => 'cheques.replace', 'display_name' => 'Replace Cheques', 'module' => 'financial'],
            ['name' => 'cheques.partial_payment', 'display_name' => 'Process Partial Payments', 'module' => 'financial'],
            ['name' => 'cheques.reports', 'display_name' => 'View Cheque Reports', 'module' => 'financial'],
            
            // Reports Module
            ['name' => 'reports.view', 'display_name' => 'View Reports', 'module' => 'reports'],
            ['name' => 'reports.export', 'display_name' => 'Export Reports', 'module' => 'reports'],
            
            // Stats Module
            ['name' => 'stats.view', 'display_name' => 'View Statistics', 'module' => 'stats'],
            
            // Financial - General
            ['name' => 'financial.view', 'display_name' => 'View Financial Accounts', 'module' => 'financial'],
            ['name' => 'financial.manage_cheques', 'display_name' => 'Manage Cheques', 'module' => 'financial'],
            ['name' => 'financial.chart_of_accounts', 'display_name' => 'Manage Chart of Accounts', 'module' => 'financial'],
            ['name' => 'financial.journal_entries', 'display_name' => 'Manage Journal Entries', 'module' => 'financial'],
            ['name' => 'financial.payables', 'display_name' => 'Manage Payables', 'module' => 'financial'],
            ['name' => 'financial.receivables', 'display_name' => 'Manage Receivables', 'module' => 'financial'],
            ['name' => 'financial.bank_reconciliation', 'display_name' => 'Bank Reconciliation', 'module' => 'financial'],
            ['name' => 'financial.issued_cheques', 'display_name' => 'Manage Issued Cheques', 'module' => 'financial'],
            
            // Maintenance
            ['name' => 'maintenance.view', 'display_name' => 'View Maintenance Requests', 'module' => 'maintenance'],
            ['name' => 'maintenance.create', 'display_name' => 'Create Maintenance Requests', 'module' => 'maintenance'],
            ['name' => 'maintenance.edit', 'display_name' => 'Edit Maintenance Requests', 'module' => 'maintenance'],
            ['name' => 'maintenance.delete', 'display_name' => 'Delete Maintenance Requests', 'module' => 'maintenance'],
            ['name' => 'maintenance.assign', 'display_name' => 'Assign Maintenance Tasks', 'module' => 'maintenance'],
            
            // Inventory
            ['name' => 'inventory.view', 'display_name' => 'View Inventory', 'module' => 'inventory'],
            ['name' => 'inventory.manage', 'display_name' => 'Manage Inventory', 'module' => 'inventory'],
            
            // Vendors
            ['name' => 'vendors.view', 'display_name' => 'View Vendors', 'module' => 'vendors'],
            ['name' => 'vendors.manage', 'display_name' => 'Manage Vendors', 'module' => 'vendors'],
            
            // Legal Cases
            ['name' => 'legal.view', 'display_name' => 'View Legal Cases', 'module' => 'legal'],
            ['name' => 'legal.create', 'display_name' => 'Create Legal Cases', 'module' => 'legal'],
            ['name' => 'legal.edit', 'display_name' => 'Edit Legal Cases', 'module' => 'legal'],
            ['name' => 'legal.delete', 'display_name' => 'Delete Legal Cases', 'module' => 'legal'],
            
            // Human Resources
            ['name' => 'hr.view', 'display_name' => 'View HR Records', 'module' => 'human_resources'],
            ['name' => 'hr.create', 'display_name' => 'Create HR Records', 'module' => 'human_resources'],
            ['name' => 'hr.edit', 'display_name' => 'Edit HR Records', 'module' => 'human_resources'],
            ['name' => 'hr.delete', 'display_name' => 'Delete HR Records', 'module' => 'human_resources'],
            
            // Leads Management
            ['name' => 'leads.view', 'display_name' => 'View Leads', 'module' => 'leads'],
            ['name' => 'leads.create', 'display_name' => 'Create Leads', 'module' => 'leads'],
            ['name' => 'leads.edit', 'display_name' => 'Edit Leads', 'module' => 'leads'],
            ['name' => 'leads.delete', 'display_name' => 'Delete Leads', 'module' => 'leads'],
            
            
            // Alerts & Notifications
            ['name' => 'alerts.view', 'display_name' => 'View Alerts', 'module' => 'alerts'],
            ['name' => 'alerts.manage', 'display_name' => 'Manage Alerts', 'module' => 'alerts'],
            
            // Assets Management
            ['name' => 'assets.view', 'display_name' => 'View Assets', 'module' => 'assets'],
            ['name' => 'assets.create', 'display_name' => 'Create Assets', 'module' => 'assets'],
            ['name' => 'assets.edit', 'display_name' => 'Edit Assets', 'module' => 'assets'],
            ['name' => 'assets.delete', 'display_name' => 'Delete Assets', 'module' => 'assets'],
            
            // Sales
            ['name' => 'sales.view', 'display_name' => 'View Sales', 'module' => 'sales'],
            ['name' => 'sales.create', 'display_name' => 'Create Sales', 'module' => 'sales'],
            ['name' => 'sales.edit', 'display_name' => 'Edit Sales', 'module' => 'sales'],
            ['name' => 'sales.delete', 'display_name' => 'Delete Sales', 'module' => 'sales'],
            
            
            // Users & Settings
            ['name' => 'users.view', 'display_name' => 'View Users', 'module' => 'settings'],
            ['name' => 'users.create', 'display_name' => 'Create Users', 'module' => 'settings'],
            ['name' => 'users.edit', 'display_name' => 'Edit Users', 'module' => 'settings'],
            ['name' => 'users.delete', 'display_name' => 'Delete Users', 'module' => 'settings'],
            ['name' => 'roles.manage', 'display_name' => 'Manage Roles', 'module' => 'settings'],
            ['name' => 'settings.manage', 'display_name' => 'Manage Settings', 'module' => 'settings'],
            
            // Administration
            ['name' => 'administration.view', 'display_name' => 'View Administration', 'module' => 'administration'],
            ['name' => 'administration.manage', 'display_name' => 'Manage Administration', 'module' => 'administration'],
        ];

        // Insert permissions (update if exists, create if not)
        $permissionIds = [];
        foreach ($permissions as $permission) {
            $existing = DB::table('permissions')->where('name', $permission['name'])->first();
            
            if ($existing) {
                // Update if module or display_name changed
                if ($existing->module !== $permission['module'] || $existing->display_name !== $permission['display_name']) {
                    DB::table('permissions')
                        ->where('id', $existing->id)
                        ->update([
                            'module' => $permission['module'],
                            'display_name' => $permission['display_name'],
                            'updated_at' => $now,
                        ]);
                }
                $permissionIds[$permission['name']] = $existing->id;
            } else {
                $permission['created_at'] = $now;
                $permission['updated_at'] = $now;
                $id = DB::table('permissions')->insertGetId($permission);
                $permissionIds[$permission['name']] = $id;
            }
        }

        // Define roles
        $roles = [
            [
                'name' => 'super_admin',
                'display_name' => 'Super Admin',
                'description' => 'Full access to all system features and settings. Can manage all users and assign roles.',
                'permissions' => array_keys($permissionIds), // All permissions
            ],
            [
                'name' => 'manager',
                'display_name' => 'Manager',
                'description' => 'Can manage properties, tenants, contracts, and view financial data. Limited user management.',
                'permissions' => [
                    'dashboard.view',
                    'properties.view', 'properties.create', 'properties.edit', 'properties.delete',
                    'units.view', 'units.create', 'units.edit', 'units.delete',
                    'tenants.view', 'tenants.create', 'tenants.edit', 'tenants.delete',
                    'contracts.view', 'contracts.create', 'contracts.edit', 'contracts.delete',
                    'payments.view', 'cheques.view', 'reports.view', 'reports.export',
                    'maintenance.view', 'maintenance.create', 'maintenance.edit', 'maintenance.assign',
                    'vendors.view', 'users.view',
                    'stats.view',
                ],
            ],
            [
                'name' => 'property_executive',
                'display_name' => 'Property Executive',
                'description' => 'Can manage properties, tenants, and contracts. Limited access to financial data.',
                'permissions' => [
                    'dashboard.view',
                    'properties.view', 'properties.create', 'properties.edit',
                    'units.view', 'units.create', 'units.edit',
                    'tenants.view', 'tenants.create', 'tenants.edit',
                    'contracts.view', 'contracts.create', 'contracts.edit',
                    'payments.view', 'cheques.view',
                    'maintenance.view', 'maintenance.create',
                ],
            ],
            [
                'name' => 'accountant',
                'display_name' => 'Accountant',
                'description' => 'Access to financial data and reports. Cannot manage properties or tenants.',
                'permissions' => [
                    'dashboard.view',
                    'properties.view', 'units.view', 'tenants.view', 'contracts.view',
                    'payments.view', 'payments.create', 'payments.edit',
                    'cheques.view', 'cheques.create', 'cheques.edit',
                    'reports.view', 'reports.export',
                ],
            ],
            [
                'name' => 'maintenance',
                'display_name' => 'Maintenance',
                'description' => 'Access to maintenance operations, inventory management, and vendor coordination.',
                'permissions' => [
                    'dashboard.view',
                    'properties.view', 'units.view',
                    'maintenance.view', 'maintenance.create', 'maintenance.edit', 'maintenance.assign',
                    'inventory.view', 'inventory.manage',
                    'vendors.view', 'vendors.manage',
                ],
            ],
            [
                'name' => 'technician',
                'display_name' => 'Technician',
                'description' => 'Access to maintenance operations.',
                'permissions' => [
                    'dashboard.view',
                    'properties.view', 'units.view',
                    'maintenance.view', 'maintenance.edit',
                    'inventory.view',
                ],
            ],
            [
                'name' => 'owner',
                'display_name' => 'Owner',
                'description' => 'Property owners can view their properties, units, contracts, and financial reports for their assets.',
                'permissions' => [
                    'dashboard.view',
                    'properties.view', 'units.view',
                    'contracts.view',
                    'payments.view', 'cheques.view', 'reports.view',
                    'maintenance.view',
                    'stats.view',
                ],
            ],
        ];

        // Insert roles and assign permissions (skip duplicates)
        foreach ($roles as $roleData) {
            $permissions = $roleData['permissions'];
            unset($roleData['permissions']);
            
            // Check if role already exists
            $existingRole = DB::table('roles')->where('name', $roleData['name'])->first();
            
            if ($existingRole) {
                $roleId = $existingRole->id;
                // Clear existing permissions for this role
                DB::table('role_permission')->where('role_id', $roleId)->delete();
            } else {
                $roleData['is_active'] = true;
                $roleData['created_at'] = $now;
                $roleData['updated_at'] = $now;
                
                $roleId = DB::table('roles')->insertGetId($roleData);
            }
            
            // Assign permissions to role
            $rolePermissions = [];
            foreach ($permissions as $permissionName) {
                if (isset($permissionIds[$permissionName])) {
                    // Check if permission already assigned
                    $existing = DB::table('role_permission')
                        ->where('role_id', $roleId)
                        ->where('permission_id', $permissionIds[$permissionName])
                        ->first();
                    
                    if (!$existing) {
                        $rolePermissions[] = [
                            'role_id' => $roleId,
                            'permission_id' => $permissionIds[$permissionName],
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }
            }
            
            if (!empty($rolePermissions)) {
                DB::table('role_permission')->insert($rolePermissions);
            }
        }

        $this->command->info('Roles and permissions seeded successfully!');
    }
}

