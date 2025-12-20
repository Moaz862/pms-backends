<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\AccountRole;
use Illuminate\Support\Facades\DB;

class AccountRoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::beginTransaction();

        try {
            $systemRoles = [
                // Asset Roles
                ['role_code' => 'CASH', 'role_name' => 'Cash Account', 'role_category' => 'ASSET', 'normal_balance' => 'DEBIT', 'description' => 'Cash in hand account', 'display_order' => 1],
                ['role_code' => 'BANK', 'role_name' => 'Bank Account', 'role_category' => 'ASSET', 'normal_balance' => 'DEBIT', 'description' => 'Bank account for transactions', 'display_order' => 2],
                ['role_code' => 'ACCOUNTS_RECEIVABLE', 'role_name' => 'Accounts Receivable', 'role_category' => 'ASSET', 'normal_balance' => 'DEBIT', 'description' => 'Amounts owed by customers', 'display_order' => 3],
                ['role_code' => 'PDC_RECEIVABLE', 'role_name' => 'PDC Receivable', 'role_category' => 'ASSET', 'normal_balance' => 'DEBIT', 'description' => 'Post-dated cheques receivable', 'display_order' => 4],
                
                // Liability Roles
                ['role_code' => 'ACCOUNTS_PAYABLE', 'role_name' => 'Accounts Payable', 'role_category' => 'LIABILITY', 'normal_balance' => 'CREDIT', 'description' => 'Amounts owed to vendors', 'display_order' => 1],
                ['role_code' => 'SECURITY_DEPOSITS_PAYABLE', 'role_name' => 'Security Deposits Payable', 'role_category' => 'LIABILITY', 'normal_balance' => 'CREDIT', 'description' => 'Tenant security deposits held', 'display_order' => 2],
                ['role_code' => 'VAT_PAYABLE', 'role_name' => 'VAT Payable', 'role_category' => 'LIABILITY', 'normal_balance' => 'CREDIT', 'description' => 'VAT collected from customers', 'display_order' => 3],
                ['role_code' => 'OWNER_PAYABLES', 'role_name' => 'Owner Payables', 'role_category' => 'LIABILITY', 'normal_balance' => 'CREDIT', 'description' => 'Amounts payable to property owners', 'display_order' => 4],
                ['role_code' => 'UNEARNED_REVENUE', 'role_name' => 'Unearned Revenue', 'role_category' => 'LIABILITY', 'normal_balance' => 'CREDIT', 'description' => 'Revenue from PDC not yet cleared/earned', 'display_order' => 5],
                
                // Revenue Roles - Properties Revenue
                ['role_code' => 'PROPERTIES_REVENUE', 'role_name' => 'Properties Revenue', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Income from property rentals', 'display_order' => 1],
                
                // Revenue Roles - Fees Collections
                ['role_code' => 'COMMISSION_FEES', 'role_name' => 'Commission Fees', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Commission fees collected', 'display_order' => 2],
                ['role_code' => 'ADMIN_CHARGES', 'role_name' => 'Administration Charges', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Administrative service charges', 'display_order' => 3],
                ['role_code' => 'TERMINATION_FEES', 'role_name' => 'Termination Fees', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Contract termination fees', 'display_order' => 4],
                ['role_code' => 'CHEQUE_FINE', 'role_name' => 'Cheque Return or hold Fine', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Fines for bounced or held cheques', 'display_order' => 5],
                ['role_code' => 'OTHER_REVENUE', 'role_name' => 'Other Revenue', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Other miscellaneous revenue', 'display_order' => 6],
                ['role_code' => 'MAINTENANCE_FEES', 'role_name' => 'Maintenance Fees', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Maintenance fees collected', 'display_order' => 7],
                ['role_code' => 'PARKING_FEES', 'role_name' => 'Parking Fees', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Parking fees collected', 'display_order' => 8],
                ['role_code' => 'SEWERAGE_FEES', 'role_name' => 'Sewerage Fees', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Sewerage fees collected', 'display_order' => 9],
                ['role_code' => 'CASE_CHARGES', 'role_name' => 'Case Charges Fees', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Legal case charges', 'display_order' => 10],
                ['role_code' => 'TENANCY_ATTESTATION', 'role_name' => 'Tenancy Attestation Fees', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Tenancy attestation fees', 'display_order' => 11],
                ['role_code' => 'EJARI_FEES', 'role_name' => 'Ejari Fees collected', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Ejari registration fees', 'display_order' => 12],
                
                // Revenue Roles - Indirect Income
                ['role_code' => 'DISCOUNT_RECEIVED', 'role_name' => 'Discount Received', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Discounts received from vendors', 'display_order' => 13],
                ['role_code' => 'MISC_INCOME', 'role_name' => 'Miscellaneous Income', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Miscellaneous income', 'display_order' => 14],
                ['role_code' => 'INTEREST_RECEIVED', 'role_name' => 'Interest Received', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Interest income', 'display_order' => 15],
                ['role_code' => 'ROUND_OFF', 'role_name' => 'Round Off', 'role_category' => 'REVENUE', 'normal_balance' => 'CREDIT', 'description' => 'Rounding adjustments', 'display_order' => 16],
                
                // Equity Roles
                ['role_code' => 'SHARE_CAPITAL', 'role_name' => 'Share Capital', 'role_category' => 'EQUITY', 'normal_balance' => 'CREDIT', 'description' => 'Owner share capital contributions', 'display_order' => 1],
                ['role_code' => 'STATUTORY_RESERVE', 'role_name' => 'Statutory Reserve', 'role_category' => 'EQUITY', 'normal_balance' => 'CREDIT', 'description' => 'Legal reserve requirements', 'display_order' => 2],
                ['role_code' => 'RETAINED_EARNINGS', 'role_name' => 'Retained Earnings', 'role_category' => 'EQUITY', 'normal_balance' => 'CREDIT', 'description' => 'Accumulated profits retained in business', 'display_order' => 3],
                ['role_code' => 'CURRENT_ACCOUNT', 'role_name' => 'Current Account', 'role_category' => 'EQUITY', 'normal_balance' => 'CREDIT', 'description' => 'Owner/Director current accounts', 'display_order' => 4],
                
                // Expense Roles
                ['role_code' => 'BUILDING_MAINTENANCE', 'role_name' => 'Building Maintenance', 'role_category' => 'EXPENSE', 'normal_balance' => 'DEBIT', 'description' => 'Building maintenance costs', 'display_order' => 1],
                ['role_code' => 'UTILITIES', 'role_name' => 'Utilities', 'role_category' => 'EXPENSE', 'normal_balance' => 'DEBIT', 'description' => 'Utility expenses', 'display_order' => 2],
                ['role_code' => 'SALARIES', 'role_name' => 'Salaries', 'role_category' => 'EXPENSE', 'normal_balance' => 'DEBIT', 'description' => 'Staff salaries', 'display_order' => 3],
                ['role_code' => 'OFFICE_EXPENSES', 'role_name' => 'Office Expenses', 'role_category' => 'EXPENSE', 'normal_balance' => 'DEBIT', 'description' => 'General office expenses', 'display_order' => 4],
                ['role_code' => 'AGENT_COMMISSION', 'role_name' => 'Agent Commission', 'role_category' => 'EXPENSE', 'normal_balance' => 'DEBIT', 'description' => 'Commission paid to agents', 'display_order' => 5],
            ];

            foreach ($systemRoles as $roleData) {
                AccountRole::updateOrCreate(
                    ['role_code' => $roleData['role_code']],
                    array_merge($roleData, ['is_system_role' => true, 'is_active' => true])
                );
            }

            DB::commit();

            $this->command->info('System roles seeded successfully!');
            $this->command->info('Total roles: ' . count($systemRoles));

        } catch (\Exception $e) {
            DB::rollBack();
            $this->command->error('Failed to seed system roles: ' . $e->getMessage());
            throw $e;
        }
    }
}
