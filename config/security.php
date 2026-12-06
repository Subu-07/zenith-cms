<?php

declare(strict_types=1);

// ziraphp/security-basic: https://github.com/Subu-07/ziraphp-security-basic
return [
    // Security headers on every response, and CSRF checks on every
    // POST, PUT, PATCH and DELETE request.
    'middleware' => ['headers', 'csrf'],
    'csrf' => [
        'except' => [],   // e.g. '/webhooks/*'
    ],
    'hashing' => [
        'algorithm' => 'default',
    ],
    'headers' => [
        'Content-Security-Policy' => "default-src 'self'; style-src 'self' 'unsafe-inline'",
    ],
];
