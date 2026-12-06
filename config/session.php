<?php

declare(strict_types=1);

use ZiraPHP\ServiceProvider\Config\Env;

return [
    // 'native' uses PHP sessions; 'array' keeps data in memory (tests).
    'driver' => 'native',
    'name' => 'zenith_session',
    'lifetime' => 0,          // cookie lifetime in seconds; 0 = until the browser closes
    'secure' => Env::get('SESSION_SECURE_COOKIE'),   // null = only over HTTPS requests
    'same_site' => 'Lax',
];
