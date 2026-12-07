<?php

declare(strict_types=1);

namespace Zenith\Http\Install;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Zenith\Infrastructure\Install\Installer;
use ZiraPHP\Core\Http\Responder;

/**
 * Sends visitors of a site that is not installed yet to /install, instead of
 * showing a database error. Once installed this costs nothing: the check
 * reads a setting that is loaded anyway.
 */
final class RedirectToInstaller implements MiddlewareInterface
{
    /** Paths that work before installation. */
    private const ALLOWED = ['/install', '/build/', '/themes/', '/uploads/', '/css/', '/api/health', '/favicon.ico'];

    public function __construct(
        private readonly Installer $installer,
        private readonly Responder $responder,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        foreach (self::ALLOWED as $allowed) {
            if (str_starts_with($path, $allowed)) {
                return $handler->handle($request);
            }
        }

        return $this->installer->isInstalled()
            ? $handler->handle($request)
            : $this->responder->redirect('/install', 302);
    }
}
