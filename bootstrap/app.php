<?php

declare(strict_types=1);

/*
 * Builds the application for web requests (public/index.php), the console
 * (vendor/bin/zira) and tests.
 *
 * 1. Environment variables from .env (and .env.local, .env.<APP_ENV>).
 * 2. Configuration from config/*.php, with config/<APP_ENV>/ on top.
 * 3. Service providers: those of installed ziraphp/* packages, found
 *    automatically, then the ones listed in config/app.php.
 */

use Symfony\Component\Dotenv\Dotenv;
use ZiraPHP\Core\Application;
use ZiraPHP\ServiceProvider\Bootstrapper;
use ZiraPHP\ServiceProvider\Config\Env;

require dirname(__DIR__) . '/vendor/autoload.php';

return (static function (): Application {
    // Dates are stored and compared in UTC; the admin panel shows them in the browser's time zone.
    date_default_timezone_set('UTC');

    $basePath = dirname(__DIR__);

    if (is_file($basePath . '/.env')) {
        (new Dotenv())->usePutenv(false)->loadEnv($basePath . '/.env');
    }

    $environment = Env::get('APP_ENV', 'production');
    $environment = is_string($environment) && $environment !== '' ? $environment : 'production';

    $app = new Application($basePath, null, Env::get('APP_DEBUG', false) === true);

    // The configuration cache is only read by web requests, so that
    // "zira config:cache" always caches the current files.
    $bootstrapper = new Bootstrapper($app);
    $bootstrapper->loadConfig(
        environment: $environment,
        cachePath: PHP_SAPI === 'cli' ? null : $app->basePath('var/cache/config.php'),
    );
    $bootstrapper->registerProviders($app->basePath('var/cache/providers.php'));

    return $app;
})();
