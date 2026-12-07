<?php

declare(strict_types=1);

// Tests write uploads, themes and plugins to throw-away folders: TestCase
// copies the default theme and the test themes and plugins from
// tests/Fixtures into var/testing before each test. Plugins load while the
// application boots, before a test's database exists, so the test plugins
// are switched on here. The marketplace registry is never really downloaded:
// tests replace the HTTP client.
return [
    'media' => [
        'directory' => 'var/testing/uploads',
    ],
    'themes' => [
        'directory' => 'var/testing/themes',
    ],
    'plugins' => [
        'directory' => 'var/testing/plugins',
        'always_enabled' => ['hello', 'broken'],
    ],
    'marketplace' => [
        'registry' => 'https://registry.test/registry.json',
        'cache_file' => 'var/testing/marketplace.json',
    ],
];
