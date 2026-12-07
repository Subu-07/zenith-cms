<?php

declare(strict_types=1);

namespace Zenith\Http\Api;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Zenith\Domain\Users\ApiTokenService;
use Zenith\Domain\Users\User;
use ZiraPHP\Core\Http\Exception\HttpException;
use ZiraPHP\Core\Http\Responder;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;

/**
 * Runs around every content API request:
 *
 * - Reads "Authorization: Bearer zen_..." and attaches the token's user. A
 *   wrong token is refused (401) rather than ignored, so a client notices.
 *   Without a token the API shows published content, unless
 *   zenith.api.require_token is on.
 * - Answers CORS preflight requests and adds CORS headers, so browser apps on
 *   other sites can read the API (zenith.api.cors_origins).
 * - Turns HTTP errors into JSON: {"error": {"status": 404, "message": "..."}}.
 * - Lets shared caches keep anonymous responses for a minute; responses for a
 *   token are private.
 */
final class ApiMiddleware implements MiddlewareInterface
{
    public const USER_ATTRIBUTE = 'zenith.api.user';

    public function __construct(
        private readonly ApiTokenService $tokens,
        private readonly Responder $responder,
        private readonly ConfigInterface $config,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!$this->config->bool('zenith.api.enabled', true)) {
            return $this->finish($request, $this->error(404, 'The content API is turned off.'), null);
        }
        if ($request->getMethod() === 'OPTIONS') {
            return $this->finish($request, $this->responder->empty(204)
                ->withHeader('Access-Control-Allow-Methods', 'GET, HEAD, OPTIONS')
                ->withHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type')
                ->withHeader('Access-Control-Max-Age', '86400'), null);
        }

        $user = null;
        $header = trim($request->getHeaderLine('Authorization'));
        if ($header !== '') {
            if (preg_match('/^Bearer\s+(\S+)$/i', $header, $match) !== 1) {
                return $this->finish($request, $this->unauthorized('Send the token as "Authorization: Bearer <token>".'), null);
            }
            $user = $this->tokens->authenticate($match[1]);
            if ($user === null) {
                return $this->finish($request, $this->unauthorized('The API token is not valid. It may have been revoked.'), null);
            }
        } elseif ($this->config->bool('zenith.api.require_token', false)) {
            return $this->finish($request, $this->unauthorized('This API needs a token. Create one on your profile page in the admin panel.'), null);
        }

        try {
            $response = $handler->handle($request->withAttribute(self::USER_ATTRIBUTE, $user));
        } catch (HttpException $e) {
            $response = $this->error($e->getStatusCode(), $e->getStatusCode() === 404 ? 'Not found.' : $e->getMessage());
        }

        return $this->finish($request, $response, $user);
    }

    /** The user of the request's API token, or null for an anonymous request. */
    public static function user(ServerRequestInterface $request): ?User
    {
        $user = $request->getAttribute(self::USER_ATTRIBUTE);

        return $user instanceof User ? $user : null;
    }

    public function error(int $status, string $message): ResponseInterface
    {
        return $this->responder->json(['error' => ['status' => $status, 'message' => $message]], $status);
    }

    private function unauthorized(string $message): ResponseInterface
    {
        return $this->error(401, $message)->withHeader('WWW-Authenticate', 'Bearer realm="Zenith CMS"');
    }

    private function finish(ServerRequestInterface $request, ResponseInterface $response, ?User $user): ResponseInterface
    {
        $response = $response->withHeader('X-Content-Type-Options', 'nosniff');
        if (!$response->hasHeader('Cache-Control')) {
            $cacheable = $user === null && $response->getStatusCode() === 200;
            $response = $response->withHeader('Cache-Control', $cacheable ? 'public, max-age=60' : 'private, no-store');
        }
        // A shared cache must not answer a request with a token from an anonymous copy.
        $response = $response->withAddedHeader('Vary', 'Authorization');

        $origins = array_values(array_filter($this->config->array('zenith.api.cors_origins', ['*']), is_string(...)));
        $origin = $request->getHeaderLine('Origin');
        if (in_array('*', $origins, true)) {
            return $response->withHeader('Access-Control-Allow-Origin', '*');
        }
        if ($origin !== '' && in_array($origin, $origins, true)) {
            return $response->withHeader('Access-Control-Allow-Origin', $origin)->withAddedHeader('Vary', 'Origin');
        }

        return $response;
    }
}
