<?php

declare(strict_types=1);

// Tests write uploads to a throw-away folder instead of public/uploads, and
// load the test plugins. Plugins load while the application boots, before a
// test's database exists, so the test plugins are switched on here.
return [
    'media' => [
        'directory' => 'var/testing/uploads',
    ],
    'plugins' => [
        'directory' => 'tests/Fixtures/plugins',
        'always_enabled' => ['hello', 'broken'],
    ],
];
