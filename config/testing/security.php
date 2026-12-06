<?php

declare(strict_types=1);

// Tests run without a browser session, so CSRF tokens are kept in memory.
return [
    'csrf' => [
        'storage' => 'array',
    ],
];
