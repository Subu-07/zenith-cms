<?php

declare(strict_types=1);

return [
    'login' => [
        // Failed sign-ins allowed per email address and IP address before a lockout.
        'max_attempts' => 5,
        'lockout_seconds' => 900,
    ],

    'users' => [
        'per_page' => 20,
        'min_password_length' => 10,
    ],
];
