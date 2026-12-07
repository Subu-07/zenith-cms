<?php

declare(strict_types=1);

namespace Zenith\Http\Install;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Exception\ValidationException;
use Zenith\Infrastructure\Install\Installer;
use Zenith\Zenith;
use ZiraPHP\Core\Http\Exception\HttpException;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Router\Attribute\Post;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;
use ZiraPHP\Templating\View;

/**
 * The web installer at /install. It works without JavaScript and without the
 * admin panel's files, and disappears (404) once Zenith is installed.
 *
 * Whoever opens it first on a fresh server becomes the administrator. Set
 * INSTALL_TOKEN in .env to require "/install?token=..." on public servers.
 */
final class InstallController
{
    public function __construct(
        private readonly Installer $installer,
        private readonly View $view,
        private readonly ConfigInterface $config,
    ) {
    }

    #[Get('/install', name: 'install')]
    public function show(ServerRequestInterface $request): ResponseInterface
    {
        $this->guard();
        $token = $request->getQueryParams()['token'] ?? null;
        if (!$this->tokenMatches($token)) {
            return $this->page($request, ['locked' => true], 403);
        }

        return $this->page($request, ['token' => $token, 'input' => ['site_name' => $this->config->string('app.name', 'Zenith CMS')]]);
    }

    #[Post('/install')]
    public function install(ServerRequestInterface $request): ResponseInterface
    {
        $this->guard();
        $body = $request->getParsedBody();
        $input = is_array($body) ? $body : [];
        $token = $input['token'] ?? null;
        if (!$this->tokenMatches($token)) {
            return $this->page($request, ['locked' => true], 403);
        }

        $old = [
            'site_name' => is_string($input['site_name'] ?? null) ? $input['site_name'] : '',
            'name' => is_string($input['name'] ?? null) ? $input['name'] : '',
            'email' => is_string($input['email'] ?? null) ? $input['email'] : '',
        ];
        $requirements = $this->installer->requirements();
        if (!Installer::passes($requirements) || $this->installer->databaseError() !== null) {
            return $this->page($request, ['token' => $token, 'input' => $old, 'message' => 'Fix the problems marked below first.'], 422);
        }
        if (!hash_equals(is_string($input['password'] ?? null) ? $input['password'] : '', is_string($input['password_confirmation'] ?? null) ? $input['password_confirmation'] : '')) {
            return $this->page($request, ['token' => $token, 'input' => $old, 'errors' => ['password_confirmation' => 'The passwords do not match.']], 422);
        }

        try {
            $user = $this->installer->install($input);
        } catch (ValidationException $e) {
            return $this->page($request, ['token' => $token, 'input' => $old, 'errors' => $e->errors()], 422);
        }

        return $this->view->render('install/done.html.twig', ['email' => $user->email, 'version' => Zenith::VERSION]);
    }

    /** Once installed, the installer is gone, so nobody can run it again. */
    private function guard(): void
    {
        if ($this->installer->isInstalled()) {
            throw HttpException::notFound();
        }
    }

    private function tokenMatches(mixed $given): bool
    {
        $expected = $this->config->string('zenith.install.token', '');

        return $expected === '' || (is_string($given) && hash_equals($expected, $given));
    }

    /** @param array<string, mixed> $context */
    private function page(ServerRequestInterface $request, array $context, int $status = 200): ResponseInterface
    {
        $requirements = ($context['locked'] ?? false) === true ? [] : $this->installer->requirements(self::origin($request));

        return $this->view->render('install/index.html.twig', [
            'version' => Zenith::VERSION,
            'requirements' => $requirements,
            'ready' => Installer::passes($requirements),
            'database_error' => ($context['locked'] ?? false) === true ? null : $this->installer->databaseError(),
            'database' => $this->config->string('database.default', 'sqlite'),
            'errors' => [],
            'input' => [],
            'message' => null,
            'locked' => false,
            'token' => null,
            ...$context,
        ], $status, ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
    }

    /** "https://example.com" or "http://localhost:8080": the address the installer was opened at. */
    private static function origin(ServerRequestInterface $request): ?string
    {
        $uri = $request->getUri();
        if ($uri->getHost() === '') {
            return null;
        }
        $port = $uri->getPort();

        return $uri->getScheme() . '://' . $uri->getHost() . ($port !== null ? ':' . $port : '');
    }
}
