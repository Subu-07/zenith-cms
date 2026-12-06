<?php

declare(strict_types=1);

use ZiraPHP\ServiceProvider\Config\Env;

return [
    'name' => Env::get('APP_NAME', 'Zenith CMS'),
    'url' => Env::get('APP_URL', 'http://localhost:8080'),

    // Zenith's own providers. Providers of installed ziraphp/* packages are
    // registered automatically before these.
    'providers' => [
        Zenith\Provider\ZenithServiceProvider::class,
    ],
];
