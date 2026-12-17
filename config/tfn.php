<?php

declare(strict_types=1);

return [
    'currency' => 'NGN',
    'display_timezone' => 'Africa/Lagos',

    'course_fee_kobo' => (int) env('TFN_COURSE_FEE_KOBO', 15_000_000),
    'payment_window_minutes' => (int) env('TFN_PAYMENT_WINDOW_MINUTES', 30),
    'scholarship_decision_working_days' => (int) env('TFN_SCHOLARSHIP_DECISION_WORKING_DAYS', 5),
    'hub_closing_time' => (string) env('TFN_HUB_CLOSING_TIME', '18:00'),

    // Minimum aptitude score needed to be awarded, by scholarship code (on top of the test pass mark).
    'scholarship_min_scores' => [
        'talent' => 85,
    ],

    // When true, starting, claiming and renewing a payment need the applicant's email or status token.
    'require_payment_proof' => (bool) env('TFN_REQUIRE_PAYMENT_PROOF', false),

    'payment_gateway' => (string) env('PAYMENT_GATEWAY', 'paystack'),

    'paystack' => [
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'webhook_secret' => env('PAYSTACK_WEBHOOK_SECRET'),
        'callback_url' => env('PAYSTACK_CALLBACK_URL'),
        'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
    ],

    'bank' => [
        'name' => env('TFN_BANK_NAME'),
        'account_name' => env('TFN_BANK_ACCOUNT_NAME'),
        'account_number' => env('TFN_BANK_ACCOUNT_NUMBER'),
    ],

    // Public certificate-check page on the website, with `{number}` where the number goes. Empty = no link is sent.
    'certificate_verify_url' => env('CERTIFICATE_VERIFY_URL'),

    'whatsapp_number' => (string) env('TFN_WHATSAPP_NUMBER', '2347120033922'),
    'public_media_disk' => (string) env('TFN_PUBLIC_MEDIA_DISK', 'public'),
    'captcha_secret' => env('CAPTCHA_SECRET'),
    'honeypot_field' => (string) env('TFN_HONEYPOT_FIELD', 'website'),
    'consent_version' => (string) env('TFN_CONSENT_VERSION', 'v1'),

    'mailboxes' => [
        'admissions' => (string) env('TFN_MAILBOX_ADMISSIONS', 'admissions@tfnacademy.ng'),
        'contact' => (string) env('TFN_MAILBOX_CONTACT', 'info@tfnacademy.ng'),
        'corporate' => (string) env('TFN_MAILBOX_CORPORATE', 'corporate@tfnacademy.ng'),
        'consultations' => (string) env('TFN_MAILBOX_CONSULTATIONS', 'talent@tfnacademy.ng'),
        'careers' => (string) env('TFN_MAILBOX_CAREERS', 'careers@tfnacademy.ng'),
        'hub' => (string) env('TFN_MAILBOX_HUB', 'hub@tfnacademy.ng'),
    ],

    'hub' => [
        'address' => (string) env(
            'TFN_HUB_ADDRESS',
            'Office B31, 4th Floor, Awka Trade Centre Complex, Plot 71 Emeka Anyaoku Boulevard, Aroma Junction, 420110, Awka'
        ),
        'plans' => [
            'hourly' => [
                'label' => 'Hourly',
                'unit' => 'hour',
                'max_units' => 10,
            ],
            'daily' => [
                'label' => 'Daily',
                'unit' => 'day',
                'max_units' => 30,
            ],
            'monthly' => [
                'label' => 'Monthly',
                'unit' => 'month',
                'max_units' => 12,
            ],
            'annual' => [
                'label' => 'Annually',
                'unit' => 'year',
                'max_units' => 5,
            ],
        ],
    ],

    'private_media_disk' => (string) env('TFN_PRIVATE_MEDIA_DISK', 'local'),

    'uploads' => [
        // Max sizes in kilobytes per kind (admin file uploads).
        'max_kb' => [
            'image' => (int) env('TFN_UPLOAD_MAX_IMAGE_KB', 5120),
            'pdf' => (int) env('TFN_UPLOAD_MAX_PDF_KB', 5120),
            'video' => (int) env('TFN_UPLOAD_MAX_VIDEO_KB', 102400),
        ],
        // Lifetime of signed download links, in minutes.
        'signed_url_minutes' => (int) env('TFN_SIGNED_URL_MINUTES', 10),
        // Reject images above this many pixels (decompression-bomb guard).
        'max_image_pixels' => (int) env('TFN_UPLOAD_MAX_IMAGE_PIXELS', 40_000_000),
    ],

    'pagination' => [
        'default' => 15,
        'max' => 100,
    ],

    'initial_super_admin' => [
        'email' => env('INITIAL_SUPER_ADMIN_EMAIL'),
        'password' => env('INITIAL_SUPER_ADMIN_PASSWORD'),
    ],
];
