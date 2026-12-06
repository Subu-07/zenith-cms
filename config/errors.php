<?php

declare(strict_types=1);

// ziraphp/error-handler: https://github.com/Subu-07/ziraphp-error-handler
return [
    'debug' => null,            // follows APP_DEBUG
    'json_paths' => ['/api/'],  // always answer these paths with JSON
    'templates' => 'errors',    // templates/errors/404.html.twig, then templates/errors/error.html.twig
];
