<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Finance defaults
    |--------------------------------------------------------------------------
    |
    | All finance-facing labels, prefixes and enumerations live here so the
    | module can be extended without hunting through controllers or views.
    */
    'currency' => env('FINANCE_CURRENCY', 'MYR'),

    'invoice_prefix' => env('FINANCE_INVOICE_PREFIX', 'INV'),
    'payment_prefix' => env('FINANCE_PAYMENT_PREFIX', 'RCPT'),

    'default_fee_item_name' => env('FINANCE_DEFAULT_FEE_ITEM', 'Monthly Fee'),
    'default_fee_item_category' => 'tuition',
    'migrated_item_name' => 'Previous balance',

    'fee_categories' => [
        'tuition' => 'Tuition',
        'books' => 'Books',
        'uniform' => 'Uniform',
        'club' => 'Club',
        'activity' => 'Activity',
        'transport' => 'Transport',
        'other' => 'Other',
    ],

    'payment_methods' => [
        'stripe' => 'Card / Stripe',
        'cash' => 'Cash',
        'bank_transfer' => 'Bank transfer',
        'cheque' => 'Cheque',
        'other' => 'Other',
    ],

    'invoice_statuses' => [
        'draft' => 'Draft',
        'unpaid' => 'Unpaid',
        'partial' => 'Partially paid',
        'paid' => 'Paid',
        'void' => 'Void',
    ],

    'payment_statuses' => [
        'pending' => 'Pending',
        'paid' => 'Paid',
        'failed' => 'Failed',
        'refunded' => 'Refunded',
        'partially_refunded' => 'Partially refunded',
    ],

    // Days overdue boundaries used by the finance report.
    'aging_buckets' => [
        ['key' => 'current', 'label' => 'Not overdue', 'min' => null, 'max' => 0],
        ['key' => '1_30', 'label' => '1–30 days', 'min' => 1, 'max' => 30],
        ['key' => '31_60', 'label' => '31–60 days', 'min' => 31, 'max' => 60],
        ['key' => '61_90', 'label' => '61–90 days', 'min' => 61, 'max' => 90],
        ['key' => 'over_90', 'label' => 'Over 90 days', 'min' => 91, 'max' => null],
    ],
];
