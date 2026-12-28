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
        40443 => 'assets/images/payments/online-payment.png',
        40444 => 'assets/images/payments/apple-pay.png',
    ],

    // تعريف مخصص لطرق الدفع (الاسم والصورة لكل Integration ID)
    'methods' => [
        [
            'id' => 40443,
            'code' => 'paymob_40443',
            'name_ar' => 'الدفع الإلكتروني',
            'name_en' => 'Online Payment',
            'image' => 'assets/images/payments/online-payment.png',
        ],
        [
            'id' => 40444,
            'code' => 'paymob_40444',
            'name_ar' => 'أبل باي',
            'name_en' => 'Apple Pay',
            'image' => 'assets/images/payments/apple-pay.png',
        ],
    ],


];
