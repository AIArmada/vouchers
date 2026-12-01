<?php

declare(strict_types=1);

$tablePrefix = env('VOUCHERS_TABLE_PREFIX', env('COMMERCE_TABLE_PREFIX', ''));

$tables = [
    'vouchers' => $tablePrefix . 'vouchers',
    'voucher_usage' => $tablePrefix . 'voucher_usage',
    'voucher_wallets' => $tablePrefix . 'voucher_wallets',
];

return [
    /*
    |--------------------------------------------------------------------------
    | Database
    |--------------------------------------------------------------------------
    */
    'database' => [
        'table_prefix' => $tablePrefix,
        'tables' => $tables,
        'json_column_type' => env('VOUCHERS_JSON_COLUMN_TYPE', 'jsonb'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Defaults
    |--------------------------------------------------------------------------
    */
    'default_currency' => 'MYR',

    'code' => [
        'prefix' => env('VOUCHERS_CODE_PREFIX', ''),
        'length' => (int) env('VOUCHERS_CODE_LENGTH', 8),
        'auto_uppercase' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Stacking Policies
    |--------------------------------------------------------------------------
    */
    'stacking' => [
        'mode' => env('VOUCHERS_STACKING_MODE', 'sequential'),

        'rules' => [
            [
                'type' => 'max_vouchers',
                'value' => (int) env('VOUCHERS_MAX_PER_CART', 1),
            ],
            [
                'type' => 'max_discount_percentage',
                'value' => 50,
            ],
            [
                'type' => 'type_restriction',
                'max_per_type' => [
                    'percentage' => 1,
                    'fixed' => 2,
                    'free_shipping' => 1,
                ],
            ],
        ],

        'auto_optimize' => false,
        'auto_replace' => true,
        'condition_order' => 50,
    ],

    /*
    |--------------------------------------------------------------------------
    | Validation
    |--------------------------------------------------------------------------
    */
    'validation' => [
        'check_user_limit' => true,
        'check_global_limit' => true,
        'check_min_cart_value' => true,
        'check_targeting' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Tracking
    |--------------------------------------------------------------------------
    */
    'tracking' => [
        'track_applications' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    */
    'cache' => [
        'lookup_ttl' => 300,
    ],

    /*
    |--------------------------------------------------------------------------
    | Ownership (Multi-Tenancy)
    |--------------------------------------------------------------------------
    */
    'owner' => [
        'enabled' => env('VOUCHERS_OWNER_ENABLED'),
        'include_global' => env('VOUCHERS_OWNER_INCLUDE_GLOBAL'),
        'auto_assign_on_create' => env('VOUCHERS_OWNER_AUTO_ASSIGN_ON_CREATE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Redemption
    |--------------------------------------------------------------------------
    */
    'redemption' => [
        'manual_requires_flag' => true,
        'manual_channel' => 'manual',
    ],

    /*
    |--------------------------------------------------------------------------
    | Reservation
    |--------------------------------------------------------------------------
    */
    'reservation' => [
        'ttl' => 900, // seconds (15 minutes)
    ],

    /*
    |--------------------------------------------------------------------------
    | Checkout Integration
    |--------------------------------------------------------------------------
    */
    'checkout' => [
        'block_on_invalid' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Affiliates Integration (aiarmada/affiliates)
    |--------------------------------------------------------------------------
    */
    'affiliates' => [
        'enabled' => env('VOUCHERS_AFFILIATES_ENABLED', false),
        'auto_create_voucher' => false,
        'create_on_activation' => true,
        'set_default_voucher_code' => true,
        'code_format' => 'code_only',
        'code_prefix' => 'REF',
        'voucher_defaults' => [
            'type' => 'percentage',
            'value' => 1000,
            'currency' => null,
            'status' => 'active',
        ],
    ],
];
