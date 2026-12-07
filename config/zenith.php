<?php

declare(strict_types=1);

use ZiraPHP\ServiceProvider\Config\Env;

return [
    'install' => [
        // When set, the web installer needs /install?token=<this value>. Use it on
        // public servers, so nobody else can install the site before you do.
        'token' => Env::get('INSTALL_TOKEN', ''),
    ],

    'login' => [
        // Failed sign-ins allowed per email address and IP address before a lockout.
        'max_attempts' => 5,
        'lockout_seconds' => 900,
    ],

    'api' => [
        // The read-only JSON content API at /api/v1.
        'enabled' => true,
        // When true, every API request needs a token (create one under Profile in the admin).
        'require_token' => false,
        // Sites whose browser scripts may read the API. ['*'] allows any site.
        'cors_origins' => ['*'],
    ],

    'users' => [
        'per_page' => 20,
        'min_password_length' => 10,
    ],

    'media' => [
        // Where uploads are stored (relative to the project root) and the URL they are served from.
        'directory' => 'public/uploads',
        'url' => '/uploads',
        // Largest upload in bytes. PHP's upload_max_filesize and post_max_size must allow it too.
        'max_size' => 10 * 1024 * 1024,
        // Images with more pixels than this are refused: resizing them would need too much memory.
        'max_pixels' => 40_000_000,
        // Allowed file types: MIME type (detected from the content, not the name) => extension.
        // SVG is left out on purpose: SVG files can carry scripts.
        'types' => [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            'audio/mpeg' => 'mp3',
            'video/mp4' => 'mp4',
            'video/webm' => 'webm',
        ],
        // Smaller copies made of each image: name => [max width, max height].
        'sizes' => [
            'thumb' => [400, 400],
            'medium' => [1200, 1200],
        ],
    ],

    'themes' => [
        // Themes live in this folder (relative to the project root), one folder per theme.
        'directory' => 'themes',
        // Used when no theme was chosen, and for templates other themes do not have.
        'default' => 'default',
    ],

    'plugins' => [
        'directory' => 'plugins',
        // Plugins that are always on, whatever the admin panel says. For sites
        // that manage plugins in code: they cannot be disabled in the admin panel.
        'always_enabled' => [],
    ],

    'marketplace' => [
        // The Marketplace page in the admin panel, listing themes and plugins from the registry.
        'enabled' => true,
        // The registry: a JSON list of themes and plugins (https only).
        'registry' => Env::get('MARKETPLACE_REGISTRY', 'https://subu-07.github.io/zenith-marketplace/registry.json'),
        // One-click installs. Set to false on sites where themes and plugins are
        // deployed with the code; the page then only lists what is available.
        'install' => true,
        // How long the registry list is kept before it is downloaded again.
        'cache_seconds' => 3600,
    ],
];
