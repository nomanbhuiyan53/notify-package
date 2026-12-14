<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default delivery channels
    |--------------------------------------------------------------------------
    |
    | Each message can override this list. Available channels include "mail",
    | "in-app", "sms", and "push".
    |
    */
    'default_channels' => ['in-app'],

    /*
    |--------------------------------------------------------------------------
    | Custom channel transports
    |--------------------------------------------------------------------------
    |
    | Set each transport to a class implementing
    | Bytezoro\Notify\Contracts\ChannelTransport. Keep credentials in
    | environment variables and read them from your transport's config.
    |
    */
    'channels' => [
        'sms' => [
            'transport' => env('NOTIFICATIONS_SMS_TRANSPORT'),
        ],
        'push' => [
            'transport' => env('NOTIFICATIONS_PUSH_TRANSPORT'),
        ],
    ],

    'providers' => [
        'sms' => [
            'twilio' => \Bytezoro\Notify\Transports\TwilioSmsTransport::class,
            'vonage' => \Bytezoro\Notify\Transports\VonageSmsTransport::class,
            'ssl_wireless' => \Bytezoro\Notify\Transports\SslWirelessSmsTransport::class,
        ],
        'push' => [
            'fcm' => \Bytezoro\Notify\Transports\FcmPushTransport::class,
            'onesignal' => \Bytezoro\Notify\Transports\OneSignalPushTransport::class,
            'pusher_beams' => \Bytezoro\Notify\Transports\PusherBeamsTransport::class,
        ],
    ],

    'provider_fields' => [
        'sms' => [
            'twilio' => [
                'account_sid' => ['label' => 'Account SID', 'required' => true],
                'auth_token' => ['label' => 'Auth Token', 'required' => true, 'secret' => true],
                'from' => ['label' => 'Sender number', 'required' => true],
            ],
            'vonage' => [
                'api_key' => ['label' => 'API Key', 'required' => true],
                'api_secret' => ['label' => 'API Secret', 'required' => true, 'secret' => true],
                'from' => ['label' => 'Sender ID', 'required' => true],
            ],
            'ssl_wireless' => [
                'api_token' => ['label' => 'API Token', 'required' => true, 'secret' => true],
                'sid' => ['label' => 'SID', 'required' => true],
                'sender_id' => ['label' => 'Sender ID (optional)', 'required' => false],
                'endpoint' => ['label' => 'Custom API Endpoint (optional)', 'required' => false],
            ],
        ],
        'push' => [
            'fcm' => [
                'service_account' => ['label' => 'Service account JSON', 'required' => true, 'secret' => true, 'textarea' => true],
            ],
            'onesignal' => [
                'app_id' => ['label' => 'App ID', 'required' => true],
                'api_key' => ['label' => 'REST API Key', 'required' => true, 'secret' => true],
            ],
            'pusher_beams' => [
                'instance_id' => ['label' => 'Instance ID', 'required' => true],
                'secret_key' => ['label' => 'Secret Key', 'required' => true, 'secret' => true],
            ],
        ],
    ],

    'provider_labels' => [
        'sms' => [
            'twilio' => 'Twilio',
            'vonage' => 'Vonage',
            'ssl_wireless' => 'SSL Wireless',
        ],
        'push' => [
            'fcm' => 'Firebase FCM',
            'onesignal' => 'OneSignal',
            'pusher_beams' => 'Pusher Beams',
        ],
    ],

    'provider_defaults' => [
        'sms' => env('NOTIFICATIONS_SMS_PROVIDER'),
        'push' => env('NOTIFICATIONS_PUSH_PROVIDER'),
    ],

    'credentials' => [
        'sms' => [
            'twilio' => [
                'account_sid' => env('TWILIO_ACCOUNT_SID'),
                'auth_token' => env('TWILIO_AUTH_TOKEN'),
                'from' => env('TWILIO_FROM'),
            ],
            'vonage' => [
                'api_key' => env('VONAGE_API_KEY'),
                'api_secret' => env('VONAGE_API_SECRET'),
                'from' => env('VONAGE_FROM'),
            ],
            'ssl_wireless' => [
                'api_token' => env('SSL_WIRELESS_API_TOKEN'),
                'sid' => env('SSL_WIRELESS_SID'),
                'sender_id' => env('SSL_WIRELESS_SENDER_ID'),
                'endpoint' => env('SSL_WIRELESS_ENDPOINT'),
            ],
        ],
        'push' => [
            'fcm' => [
                'service_account' => env('FCM_SERVICE_ACCOUNT'),
            ],
            'onesignal' => [
                'app_id' => env('ONESIGNAL_APP_ID'),
                'api_key' => env('ONESIGNAL_API_KEY'),
            ],
            'pusher_beams' => [
                'instance_id' => env('PUSHER_BEAMS_INSTANCE_ID'),
                'secret_key' => env('PUSHER_BEAMS_SECRET_KEY'),
            ],
        ],
    ],

    'tenancy' => [
        'mode' => 'single',
        'resolver' => \Bytezoro\Notify\Tenancy\NullTenantResolver::class,
    ],

    'settings' => [
        'web' => [
            'enabled' => true,
            'prefix' => 'notification-settings',
            'middleware' => ['web', 'auth', 'can:manage-notification-settings'],
        ],
        'api' => [
            'enabled' => true,
            'prefix' => 'api/notification-settings',
            'middleware' => ['api', 'auth', 'can:manage-notification-settings'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP client & queue defaults
    |--------------------------------------------------------------------------
    */
    'http' => [
        'timeout' => (int) env('NOTIFICATIONS_HTTP_TIMEOUT', 10),
        'retry_times' => (int) env('NOTIFICATIONS_HTTP_RETRY_TIMES', 0),
        'retry_sleep_ms' => (int) env('NOTIFICATIONS_HTTP_RETRY_SLEEP_MS', 100),
    ],

    'queue' => [
        'enabled' => (bool) env('NOTIFICATIONS_QUEUE_ENABLED', false),
        'connection' => env('NOTIFICATIONS_QUEUE_CONNECTION'),
        'name' => env('NOTIFICATIONS_QUEUE_NAME'),
    ],

    /*
    |--------------------------------------------------------------------------
    | In-app notifications API
    |--------------------------------------------------------------------------
    */
    'api' => [
        'enabled' => true,
        'prefix' => 'api/notifications',
        'middleware' => ['api', 'auth'],
        'per_page' => 20,
    ],
];
