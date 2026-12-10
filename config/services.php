<?php

return [
    'google' => [
        'client_ids' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('GOOGLE_CLIENT_IDS', ''))
        ))),
    ],
    'apple' => [
        'client_ids' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('APPLE_CLIENT_IDS', ''))
        ))),
    ],
    'firebase' => [
        'project_id' => env('FIREBASE_PROJECT_ID'),
        'credentials_path' => env('FIREBASE_CREDENTIALS_PATH'),
    ],
    'overstay' => [
        'minutes' => (int) env('OVERSTAY_MINUTES', 30),
        'radius_meters' => (int) env('OVERSTAY_RADIUS_METERS', 100),
        'exit_radius_meters' => (int) env('OVERSTAY_EXIT_RADIUS_METERS', 150),
    ],
];
