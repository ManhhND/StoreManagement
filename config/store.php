<?php

return [

    /*
    | Products whose stock is at or below this value are listed as
    | "low stock" on the dashboard.
    */
    'low_stock_threshold' => (int) env('STORE_LOW_STOCK_THRESHOLD', 5),

    /*
    | Accounts created by the database seeder. Passwords must come from the
    | environment; the seeder refuses to run without them.
    */
    'seed' => [
        'admin' => [
            'name' => env('SEED_ADMIN_NAME', 'Administrator'),
            'email' => env('SEED_ADMIN_EMAIL'),
            'password' => env('SEED_ADMIN_PASSWORD'),
        ],
        'staff' => [
            'name' => env('SEED_STAFF_NAME', 'Staff'),
            'email' => env('SEED_STAFF_EMAIL'),
            'password' => env('SEED_STAFF_PASSWORD'),
        ],
    ],

];
