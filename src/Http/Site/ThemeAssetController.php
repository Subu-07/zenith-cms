<?php

declare(strict_types=1);

namespace Zenith\Http\Site;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Zenith\Extension\Themes\ThemeManager;
use ZiraPHP\Core\Http\Exception\HttpException;
use ZiraPHP\Router\Attribute\Get;

/**
 * Serves files from a theme's assets/ folder at /themes/{theme}/{path}.
 * Themes live outside public/, so this works without copying files or
 * symbolic links. Only the file types below are served.
 */
final class ThemeAssetController
{
    private const TYPES = [
        'css' => 'text/css; charset=utf-8',
        'js' => 'text/javascript; charset=utf-8',
        'mjs' => 'text/javascript; charset=utf-8',
        'map' => 'application/json; charset=utf-8',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
    ];

    public function __construct(
        private readonly ThemeManager $themes,
        private readonly ResponseFactoryInterface $responses,
        private readonly StreamFactoryInterface $streams,
    ) {
    }

    #[Get('/themes/{theme:' . ThemeManager::NAME_PATTERN . '}/{path:.+}', name: 'theme.asset')]
    public function __invoke(ServerRequestInterface $request, string $theme, string $path): ResponseInterface
    {
        $type = self::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
        $file = $type === null ? null : $this->themes->assetFile($theme, $path);
        if ($file === null) {
            throw HttpException::notFound();
        }

        $modified = (int) filemtime($file);
        $etag = sprintf('"%x-%x"', $modified, (int) filesize($file));
        // URLs from theme_asset() carry ?v=<time>, so they can be cached for a year.
        $cache = isset($request->getQueryParams()['v']) ? 'public, max-age=31536000, immutable' : 'public, max-age=3600';

        $response = $this->responses->createResponse()
            ->withHeader('Cache-Control', $cache)
            ->withHeader('ETag', $etag)
            ->withHeader('Last-Modified', gmdate('D, d M Y H:i:s', $modified) . ' GMT')
            ->withHeader('X-Content-Type-Options', 'nosniff');

        if (trim($request->getHeaderLine('If-None-Match')) === $etag) {
            return $response->withStatus(304);
        }

        return $response
            ->withHeader('Content-Type', $type)
            ->withHeader('Content-Length', (string) filesize($file))
            ->withBody($this->streams->createStreamFromFile($file));
    }
}
