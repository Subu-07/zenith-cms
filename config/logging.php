<?php

declare(strict_types=1);

use ZiraPHP\ServiceProvider\Config\Env;

// ziraphp/logging: https://github.com/Subu-07/ziraphp-logging
return [
    'default' => 'app',
    'channels' => [
        'app' => [
            'driver' => 'daily',
            'path' => 'var/log/app.log',
            'days' => 14,
            'level' => Env::get('LOG_LEVEL', 'info'),
        ],
    ],
    'requests' => false,   // a log level such as 'info' logs one line per request
];
