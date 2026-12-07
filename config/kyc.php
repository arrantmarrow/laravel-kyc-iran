<?php

use KycIran\Providers\ManualProvider;
use KycIran\Sms\LogSmsSender;

return [
    // Column on your users table that holds the account mobile (null if you have none).
    'mobile_column' => 'mobile',

    // Step definitions. type: form | image | video
    'steps' => [
        'mobile_national' => ['type' => 'form'],   // mobile (OTP) + national code
        'profile'         => ['type' => 'form'],   // father name + birth date
        'card'            => ['type' => 'form'],   // bank card number
        'id_card_photo'   => ['type' => 'image'],
        'selfie_photo'    => ['type' => 'image'],  // selfie holding the national card
        'selfie_video'    => ['type' => 'video'],
    ],

    // Each level lists only the NEW steps it adds; levels are cumulative.
    'levels' => [
        1 => ['name' => 'سطح ۱', 'steps' => ['mobile_national']],
        2 => ['name' => 'سطح ۲', 'steps' => ['profile', 'card']],
        3 => ['name' => 'سطح ۳', 'steps' => ['id_card_photo', 'selfie_photo', 'selfie_video']],
    ],

    // A step opens only after the previous one (in the order above) was submitted.
    'sequential' => true,

    // Who verifies a submitted step. ManualProvider sends everything to the admin;
    // MockProvider auto-approves form steps (for tests/demo). Write your own by implementing Contracts\Provider.
    'provider' => ManualProvider::class,

    // SMS gateway. Implement Contracts\SmsSender (see README for an iran-pay adapter).
    'sms' => LogSmsSender::class,
    'notify' => [
        'enabled' => true,
        'admin_mobiles' => [],          // get an SMS when a step waits for review
        'messages' => [                 // empty string = do not send
            'otp' => 'کد تأیید احراز هویت شما: :code. این کد تا :minutes دقیقه معتبر است.',
            'level_up' => 'احراز هویت شما در :level تأیید شد.',
            'step_rejected' => 'مرحله‌ی «:step» احراز هویت رد شد. دلیل: :reason',
            'admin_review' => 'یک درخواست احراز هویت منتظر بررسی است.',
        ],
    ],

    'otp' => [
        'ttl' => 300,            // seconds
        'max_attempts' => 5,
        'resend_after' => 60,    // seconds
        'sends_per_hour' => 5,   // SMS per user per hour (0 = unlimited)
        // If true, a mobile equal to the account mobile column needs no OTP (you already verified it at signup).
        'skip_if_account_mobile' => false,
    ],

    'storage' => [
        'disk' => 'local',       // must be a PRIVATE disk
        'path' => 'kyc',
        'max_image_kb' => 8192,
        'max_video_kb' => 25600,
    ],

    // Delete a user's documents this many days after their last approval (0 = keep forever).
    'retention_days' => 90,

    'rate_limit' => ['submissions_per_hour' => 20],

    // Built-in JSON API. Admin routes are protected by the gate named below.
    'routes' => [
        'enabled' => true,
        'prefix' => 'api/kyc',
        'middleware' => ['api', 'auth'],
        'admin_gate' => 'manage-kyc',
    ],
];
