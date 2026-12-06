<?php

declare(strict_types=1);

// Tests write uploads to a throw-away folder instead of public/uploads.
return [
    'media' => [
        'directory' => 'var/testing/uploads',
    ],
];
