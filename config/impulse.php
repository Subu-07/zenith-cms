<?php

declare(strict_types=1);

// ziraphp/impulse renders the Vue admin panel: https://github.com/Subu-07/ziraphp-impulse
return [
    'template' => 'admin/app.html.twig',
    'root_id' => 'zenith-admin',
    'version_file' => 'public/build/assets/admin.js',
    'shared' => [Zenith\Http\Admin\Support\AdminProps::class],
];
