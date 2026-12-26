<?php

return [
    'annual_limit' => (int) env('LEAVE_ANNUAL_LIMIT', 12),

    'timezone' => env('LEAVE_TIMEZONE', 'Asia/Jakarta'),

    'attachment' => [
        'disk' => 'private_attachments',
        'max_kb' => (int) env('LEAVE_ATTACHMENT_MAX_KB', 2048),
        'allowed_extensions' => ['pdf', 'jpg', 'jpeg', 'png'],
    ],

    'oauth' => [
        'allowed_providers' => ['google', 'github'],
    ],
];
