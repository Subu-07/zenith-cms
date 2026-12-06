<?php

declare(strict_types=1);

use ZiraPHP\ServiceProvider\Config\Env;

// ziraphp/templating: https://github.com/Subu-07/ziraphp-templating
return [
    'paths' => ['templates'],
    'cache' => 'var/cache/twig',
    'base_url' => Env::get('APP_URL', 'http://localhost:8080'),
    'globals' => [
        'app_name' => Env::get('APP_NAME', 'Zenith CMS'),
    ],
    'extensions' => [
        ZiraPHP\Security\Twig\CsrfExtension::class,   // csrf_field() and csrf_token()
        Zenith\Extension\Twig\ZenithTwigExtension::class,  // hook(), theme_asset() and site_nav() for themes
    ],
];
