<?php

declare(strict_types=1);

// ziraphp/security-basic: https://github.com/Subu-07/ziraphp-security-basic
return [
    // Security headers on every response, and CSRF checks on every
    // POST, PUT, PATCH and DELETE request.
    'middleware' => ['headers', 'csrf'],
    'csrf' => [
        // The content API is read-only and uses bearer tokens, not the session cookie.
        'except' => ['/api/v1/*'],
    ],
    'hashing' => [
        'algorithm' => 'default',
    ],
    'headers' => [
        // Images in posts may come from other sites (https) until the media library arrives.
        'Content-Security-Policy' => "default-src 'self'; img-src 'self' https: data:; style-src 'self' 'unsafe-inline'; object-src 'none'; base-uri 'self'; frame-ancestors 'self'",
    ],
];
