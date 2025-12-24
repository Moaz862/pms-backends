<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Accounting Configuration
    |--------------------------------------------------------------------------
    |
    | This file contains the configuration for the accounting system including
    | fee item mappings, payment category mappings, and default accounts.
    |
    */

    // Fee Item Mappings (22 items)
    'fee_item_accounts' => [
        '1st Installment' => [
            'account_code' => '4010',
            'account_name' => 'Rental Income'
        ],
        '2nd Installment' => [
            'account_code' => '4010',
            'account_name' => 'Rental Income'
        ],
        '3rd Installment' => [
            'account_code' => '4010',
            'account_name' => 'Rental Income'
        ],
        '4th Installment' => [
            'account_code' => '4010',
            'account_name' => 'Rental Income'
        ],
        '5th Installment' => [
            'account_code' => '4010',
            'account_name' => 'Rental Income'
        ],
        '6th Installment' => [
            'account_code' => '4010',
            'account_name' => 'Rental Income'
        ],
        '1st VAT' => [
            'account_code' => '4050',
            'account_name' => 'VAT Income'
        ],
        '2nd VAT' => [
            'account_code' => '4050',
            'account_name' => 'VAT Income'
        ],
        '3rd VAT' => [
            'account_code' => '4050',
            'account_name' => 'VAT Income'
        ],
        '4th VAT' => [
            'account_code' => '4050',
            'account_name' => 'VAT Income'
        ],
        '5th VAT' => [
            'account_code' => '4050',
            'account_name' => 'VAT Income'
        ],
        '6th VAT' => [
            'account_code' => '4050',
            'account_name' => 'VAT Income'
        ],
        'Administration Fees' => [
            'account_code' => '4020',
            'account_name' => 'Admin Fees'
        ],
        'Security Deposit' => [
            'account_code' => '2015',
            'account_name' => 'Security Deposits Payable'
        ],
        'Parking Fees' => [
            'account_code' => '4040',
            'account_name' => 'Parking Fees'
        ],
        'Apply VAT %' => [
            'account_code' => '4050',
            'account_name' => 'VAT Income'
        ],
        'Attestation Fees' => [
            'account_code' => '4020',
            'account_name' => 'Admin Fees'
        ],
        'Booking Fees' => [
            'account_code' => '4020',
            'account_name' => 'Admin Fees'
        ],
        'Ejari Registration Fees' => [
            'account_code' => '4020',
            'account_name' => 'Admin Fees'
        ],
        'Guarantee Cheque' => [
            'account_code' => '2015',
            'account_name' => 'Security Deposits Payable'
        ],
        'Commission Fees' => [
            'account_code' => '4030',
            'account_name' => 'Commission Fees'
        ],
        'Sewerage Fees' => [
            'account_code' => '5050',
            'account_name' => 'Utilities'
        ],
        'Agent Commission' => [
            'account_code' => '5060',
            'account_name' => 'Agent Commission'
        ]
    ],

    // Payment Category Mappings (13 items for payables)
    'payment_category_accounts' => [
        'General' => [
            'account_code' => '5130',
            'account_name' => 'General Expenses'
        ],
        'Building Expenses' => [
            'account_code' => '5040',
            'account_name' => 'Building Maintenance'
        ],
        'Office Expenses' => [
            'account_code' => '5020',
            'account_name' => 'Office Expenses'
        ],
        'Advance Payment' => [
            'account_code' => '1040',
            'account_name' => 'Advances to Vendors'
        ],
        'Bank Deposit' => [
            'account_code' => '1010',
            'account_name' => 'Bank Account'
        ],
        'Owner Payments' => [
            'account_code' => '2030',
            'account_name' => 'Owner Payables'
        ],
        'Petty Cash Feeding' => [
            'account_code' => '1015',
            'account_name' => 'Cash in Hand'
        ],
        'Refund to Customer' => [
            'account_code' => '2015',
            'account_name' => 'Security Deposits Payable'
        ],
        'Debt Note Adjustment' => [
            'account_code' => '1020',
            'account_name' => 'Accounts Receivable'
        ],
        'Adjustment' => [
            'account_code' => '5130',
            'account_name' => 'General Expenses'
        ],
        'Supplier Payments' => [
            'account_code' => '2010',
            'account_name' => 'Accounts Payable'
        ],
        'Cash Feeding' => [
            'account_code' => '1015',
            'account_name' => 'Cash in Hand'
        ],
        'Cash Transfer' => [
            'account_code' => '1010',
            'account_name' => 'Bank Account'
        ]
    ],

    // Default Accounts
    'default_accounts' => [
        'bank_account' => '1010',
        'cash_account' => '1015',
        'accounts_receivable' => '1020',
        'accounts_payable' => '2010',
        'security_deposits_payable' => '2015',
        'owner_payables' => '2030',
        'rental_income' => '4010',
        'admin_fees' => '4020',
        'commission_fees' => '4030',
        'parking_fees' => '4040',
        'vat_income' => '4050',
        'penalty_income' => '4060',
        'building_maintenance' => '5040',
        'utilities' => '5050',
        'general_expenses' => '5130',
        'agent_commission' => '5060'
    ],

    // Bounce Penalty Configuration
    // ⚠️ Auto-posting of penalty fees is DISABLED
    // Penalty fees must be manually added via New Receipt Voucher in /finance/receipts
    'bounce_penalty' => [
        'enabled' => false, // Changed from true - auto-posting disabled
        'amount' => 500, // AED (for reference only, not auto-posted)
        'account_code' => '4060',
        'account_name' => 'Penalty Income'
    ],

    // Voucher Numbering
    'voucher_numbering' => [
        'prefix' => '',
        'length' => 5,
        'start_from' => 1
    ],

    // Journal Entry Numbering
    'journal_entry_numbering' => [
        'prefix' => '',
        'length' => 5,
        'start_from' => 1
    ]
];
