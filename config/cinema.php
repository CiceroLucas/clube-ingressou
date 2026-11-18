<?php

return [
    'demo' => env('CINEMA_DEMO', true),
    'hold_minutes' => 5,
    'companion_discount' => 50,
    'concessions' => [
        'popcorn' => ['name' => 'Pipoca', 'price' => 1500],
        'soda' => ['name' => 'Refrigerante', 'price' => 1000],
    ],
    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'version' => '2025-03-31.basil',
    ],
    'plans' => [
        'pipoca' => ['name' => 'Pipoca', 'price' => 2990, 'credits' => 2, 'rollover' => 0, 'formats' => ['2D'], 'vip' => false, 'combo' => false, 'snack_discount' => 10, 'stripe_price' => env('STRIPE_PRICE_PIPOCA')],
        'cineasta' => ['name' => 'Cineasta', 'price' => 4990, 'credits' => 4, 'rollover' => 2, 'formats' => ['2D', '3D'], 'vip' => false, 'combo' => false, 'snack_discount' => 0, 'stripe_price' => env('STRIPE_PRICE_CINEASTA')],
        'imax-vip' => ['name' => 'IMAX VIP', 'price' => 7990, 'credits' => null, 'rollover' => 0, 'formats' => ['2D', '3D', 'IMAX'], 'vip' => true, 'combo' => true, 'snack_discount' => 0, 'stripe_price' => env('STRIPE_PRICE_IMAX_VIP')],
    ],
];
