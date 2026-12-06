<?php

declare(strict_types=1);

// Router for PHP's built-in web server (composer serve). Without it the server
// answers paths that look like files, such as /feed.xml, with its own 404
// instead of passing them to Zenith. Existing files are served as they are.

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$public = dirname(__DIR__) . '/public';

if (is_string($path) && $path !== '/' && is_file($public . $path) && !str_contains($path, '..')) {
    return false;
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $public . '/index.php';

require $public . '/index.php';
