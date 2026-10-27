<?php

return [
    'sms' => [
        'provider' => env('HC_SMS_PROVIDER', 'log'),
        'twilio_sid' => env('TWILIO_ACCOUNT_SID'),
        'twilio_token' => env('TWILIO_AUTH_TOKEN'),
        'twilio_from' => env('TWILIO_FROM'),
    ],
    'push' => [
        'provider' => env('HC_PUSH_PROVIDER', 'log'),
        'fcm_project_id' => env('FCM_PROJECT_ID'),
        'fcm_access_token' => env('FCM_ACCESS_TOKEN'),
    ],
    'whatsapp' => [
        'provider' => env('HC_WHATSAPP_PROVIDER', 'log'),
        'token' => env('WHATSAPP_ACCESS_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
    ],
    'paymob' => [
        'hmac_secret' => env('PAYMOB_HMAC_SECRET'),
        'api_key' => env('PAYMOB_API_KEY'),
        'integration_id' => env('PAYMOB_INTEGRATION_ID'),
    ],
    'routing' => [
        'base_url' => env('ROUTING_BASE_URL'),
        'benchmark_token' => env('ROUTING_BENCHMARK_TOKEN'),
    ],
    'malware' => [
        'clamd_host' => env('CLAMD_HOST'),
        'clamd_port' => env('CLAMD_PORT'),
    ],
];