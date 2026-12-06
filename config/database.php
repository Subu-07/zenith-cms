<?php

declare(strict_types=1);

use ZiraPHP\ServiceProvider\Config\Env;

// ziraphp/orm: https://github.com/Subu-07/ziraphp-orm
return [
    'default' => Env::get('DB_CONNECTION', 'sqlite'),
    'connections' => [
        'sqlite' => [
            'driver' => 'sqlite',
            'database' => Env::get('DB_DATABASE', 'var/zenith.sqlite'),
        ],
        'mysql' => [
            'driver' => 'mysql',
            'host' => Env::get('DB_HOST', '127.0.0.1'),
            'port' => (int) (Env::get('DB_PORT') ?: 3306),
            'database' => Env::get('DB_DATABASE', 'app'),
            'username' => Env::get('DB_USERNAME', ''),
            'password' => Env::get('DB_PASSWORD', ''),
        ],
        'pgsql' => [
            'driver' => 'pgsql',
            'host' => Env::get('DB_HOST', '127.0.0.1'),
            'port' => (int) (Env::get('DB_PORT') ?: 5432),
            'database' => Env::get('DB_DATABASE', 'app'),
            'username' => Env::get('DB_USERNAME', ''),
            'password' => Env::get('DB_PASSWORD', ''),
        ],
    ],
    'migrations' => [
        'table' => 'migrations',
        'paths' => ['database/migrations'],
    ],
];
