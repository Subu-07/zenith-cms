<?php

declare(strict_types=1);

namespace Zenith\Http\Api;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zenith\Zenith;
use ZiraPHP\Core\Http\Responder;
use ZiraPHP\Router\Attribute\Any;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Router\Attribute\Middleware;

/** The API's front door, CORS preflight requests and JSON 404s for unknown API paths. */
#[Middleware(ApiMiddleware::class)]
final class ApiController
{
    public function __construct(
        private readonly ApiPresenter $present,
        private readonly ApiMiddleware $api,
        private readonly Responder $responder,
    ) {
    }

    #[Get('/api/v1', name: 'api.index')]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $endpoints = [];
        foreach (['posts', 'pages', 'categories', 'tags', 'media'] as $name) {
            $endpoints[$name] = $this->present->absolute('/api/v1/' . $name);
        }

        return $this->responder->json([
            'name' => 'Zenith CMS content API',
            'version' => 'v1',
            'zenith' => Zenith::VERSION,
            'authenticated' => ApiMiddleware::user($request) !== null,
            'endpoints' => $endpoints,
        ]);
    }

    /** Matches whatever no other API route matched. OPTIONS requests never get here: ApiMiddleware answers them. */
    #[Any('/api/v1/{path:.*}', name: 'api.fallback', priority: -50)]
    public function fallback(ServerRequestInterface $request): ResponseInterface
    {
        return in_array($request->getMethod(), ['GET', 'HEAD'], true)
            ? $this->api->error(404, 'There is no such API endpoint. See ' . $this->present->absolute('/api/v1') . '.')
            : $this->api->error(405, 'The content API is read-only.')->withHeader('Allow', 'GET, HEAD, OPTIONS');
    }
}
