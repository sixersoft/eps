<?php

return [
    /*
    |--------------------------------------------------------------------------
    | EPS Payment Gateway Configuration
    |--------------------------------------------------------------------------
    |
    | Easy Payment System (eps.com.bd) integration for Laravel.
    | Get your credentials from EPS merchant portal.
    */

    'is_sandbox' => env('EPS_IS_SANDBOX', true),

    'merchant_id' => env('EPS_MERCHANT_ID', ''),
    'store_id' => env('EPS_STORE_ID', ''),
    'username' => env('EPS_USERNAME', ''),
    'password' => env('EPS_PASSWORD', ''),
    'hash_key' => env('EPS_HASH_KEY', ''),

    /*
    | Optional: Override API endpoints (usually not needed)
    */
    'token_url' => env('EPS_TOKEN_URL'),
    'init_url' => env('EPS_INIT_URL'),
    'verify_url' => env('EPS_VERIFY_URL'),

    /*
    |--------------------------------------------------------------------------
    | Currency Conversion to BDT (Optional Feature)
    |--------------------------------------------------------------------------
    |
    | If your product prices are in USD/EUR etc., enable this to automatically
    | convert to BDT before sending to EPS (EPS only accepts BDT).
    |
    | - Set 'enabled' => true to activate.
    | - Update 'rates' with current exchange rates (manual is simplest & reliable).
    | - You can also update rates at runtime using EPS::currency()->setRate('USD', 118.5);
    |
    | If disabled (default), you must always send amount in BDT.
    */
    'currency_conversion' => [
        'enabled' => env('EPS_CURRENCY_CONVERSION', false),

        'default_to' => 'BDT',

        'rates' => [
            'USD' => (float) env('EPS_RATE_USD', 117.50),
            'EUR' => (float) env('EPS_RATE_EUR', 127.00),
            'GBP' => (float) env('EPS_RATE_GBP', 150.00),
            'INR' => (float) env('EPS_RATE_INR', 1.40),
            // Add more currencies as needed
        ],
    ],

    'log_channel' => env('EPS_LOG_CHANNEL', 'daily'),
];
