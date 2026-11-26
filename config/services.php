<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'biometric' => [
        'url' => env('BIOMETRIC_API_URL', 'http://103.25.129.247/prac1111/practice/practice2/get_today_data_api_new.php'),
        'punches_url' => env('BIOMETRIC_PUNCHES_URL', 'http://103.25.129.247/prac1111/attt/get_employee_punches_api.php'),
        'update_punches_url' => env('BIOMETRIC_UPDATE_PUNCHES_URL', 'http://103.25.129.247/prac1111/attt/update_day_punches_api.php'),
        'cron_token' => env('BIOMETRIC_CRON_TOKEN', 'roi_attendance_secure_sync_2026'),
        'override' => [
            'enabled' => env('ATTENDANCE_OVERRIDE_ENABLED', true),
            'target_employee_id' => env('ATTENDANCE_OVERRIDE_EMPLOYEE_ID', 'I2K2-0340'),
            'target_card_no' => env('ATTENDANCE_OVERRIDE_CARD_NO', '1234'),
        ],
    ],

    'greythr' => [
        'domain'     => env('GREYTHR_DOMAIN', 'i2k2-networks.greythr.com'),
        'username'   => env('GREYTHR_API_USERNAME', 'I2k2apiuser'),
        'password'   => env('GREYTHR_API_PASSWORD', '40f33d1e-fe49-4212-9569-268e90003ca1'),
        'token_url'  => env('GREYTHR_TOKEN_URL', 'https://api.greythr.com/oauth2/v2/client-token'),
        'swipes_url' => env('GREYTHR_SWIPES_URL', 'https://api.greythr.com/attendance/v2/employee/swipes'),
        'cron_token' => env('GREYTHR_CRON_TOKEN', 'greythr_secure_push_sync_2026'),
    ],

    'i2u2' => [
        'employee_list_url'  => env('I2U2_EMPLOYEE_LIST_URL', 'https://i2u2.i2k2.in/api/employee_list'),
        'password'           => env('I2U2_API_PASSWORD', '254032'),
        'default_company_id' => (int) env('I2U2_DEFAULT_COMPANY_ID', 2),
    ],

];
