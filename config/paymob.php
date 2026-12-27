<?php

return [
    'api_url'    => env('PAYMOB_API_URL', 'https://ksa.paymob.com/v1/intention/'),
    'secret_key' => env('PAYMOB_SECRET_KEY'),
    'public_key' => env('PAYMOB_PUBLIC_KEY'),
    'hmac'       => env('PAYMOB_HMAC_SECRET'),
    'currency'   => env('PAYMOB_CURRENCY', 'SAR'),

    // Integration IDs من لوحة Paymob مفصولة بفاصلة
    'integration_ids' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('PAYMOB_INTEGRATION_IDS', ''))
    ))),

    // الصورة الافتراضية لطريقة الدفع 
    'default_method_image' => env('PAYMOB_DEFAULT_METHOD_IMAGE', 'assets/images/payments/paymob.png'),

    // صور مخصصة لكل Integration ID 
    'method_images' => [
        9059 => 'assets/images/payments/paymob.png',
    ],


];
