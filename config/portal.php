<?php

return [
    // Email + password login. Meant for first setup and testing; production normally uses Microsoft SSO.
    'local_auth' => (bool) env('ENABLE_LOCAL_AUTH', false),

    // Attachments: maximum size in kilobytes and allowed extensions.
    'attachments' => [
        'max_kb' => (int) env('ATTACHMENT_MAX_KB', 10240),
        'extensions' => array_filter(array_map('trim', explode(',', (string) env(
            'ATTACHMENT_EXTENSIONS',
            'jpg,jpeg,png,webp,gif'
        )))),
    ],
];
