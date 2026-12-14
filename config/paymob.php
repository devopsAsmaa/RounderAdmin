<?php

return [
    'api_url' => env('PAYMOB_API_URL', 'https://ksa.paymob.com/v1/intention/'),
    'api_token' => env('PAYMOB_API_TOKEN'),
    'public_key' => env('PAYMOB_PUBLIC_KEY'),
    'payment_method_id' => env('PAYMOB_PAYMENT_METHOD_ID'),
    'currency' => env('PAYMOB_CURRENCY', 'SAR'),
];
