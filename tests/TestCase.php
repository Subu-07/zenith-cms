<?php

declare(strict_types=1);

namespace Zenith\Tests;

use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;
use PHPUnit\Framework\TestCase as BaseTestCase;
use Psr\Http\Message\ResponseInterface;
use Zenith\Domain\Users\Role;
use Zenith\Domain\Users\User;
use Zenith\Domain\Users\UserService;
use Zenith\Extension\Marketplace\Package;
use Zenith\Infrastructure\Install\Installer;
use ZiraPHP\Core\Application;
use ZiraPHP\Orm\Migration\Migrator;
use ZiraPHP\Security\Csrf\CsrfTokenManager;

/**
 * Sends requests through the whole application, built by bootstrap/app.php
 * with the "testing" configuration: an in-memory SQLite database (migrated
 * for each test), an in-memory session and in-memory CSRF tokens.
 *
 * One application serves every request of a test, so the session and
 * database carry over between requests, as they would in a browser.
 */
abstract class TestCase extends BaseTestCase
{
    protected const PASSWORD = 'correct-horse-battery';

    private ?Application $app = null;

    protected function setUp(): void
    {
        parent::setUp();
        self::resetExtensions();
        $this->app = null;
        $this->app()->boot();
        $this->service(Migrator::class)->run();
        Role::ensureDefaults();
        // Tests run against an installed site, unless they forget this setting.
        $this->service(Installer::class)->markInstalled();
    }

    /**
     * Fresh copies of the themes and plugins tests use (config/testing/zenith.php
     * points at var/testing), so tests that install or remove them change
     * nothing else. Also forgets the cached marketplace registry.
     */
    private static function resetExtensions(): void
    {
        $root = dirname(__DIR__);
        $testing = $root . '/var/testing';
        Package::deleteDirectory($testing . '/themes');
        Package::deleteDirectory($testing . '/plugins');
        @unlink($testing . '/marketplace.json');

        self::copyDirectory($root . '/themes/default', $testing . '/themes/default');
        foreach (['themes', 'plugins'] as $type) {
            foreach (glob($root . '/tests/Fixtures/' . $type . '/*', GLOB_ONLYDIR) ?: [] as $fixture) {
                self::copyDirectory($fixture, $testing . '/' . $type . '/' . basename($fixture));
            }
        }
    }

    private static function copyDirectory(string $from, string $to): void
    {
        if (!is_dir($to)) {
            mkdir($to, 0775, true);
        }
        foreach (scandir($from) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            is_dir($from . '/' . $entry)
                ? self::copyDirectory($from . '/' . $entry, $to . '/' . $entry)
                : copy($from . '/' . $entry, $to . '/' . $entry);
        }
    }

    protected function app(): Application
    {
        if ($this->app === null) {
            $app = require dirname(__DIR__) . '/bootstrap/app.php';
            self::assertInstanceOf(Application::class, $app);
            $this->app = $app;
        }

        return $this->app;
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    protected function service(string $class): object
    {
        $service = $this->app()->getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>|null $body Form fields.
     */
    protected function request(string $method, string $uri, array $headers = [], ?array $body = null): ResponseInterface
    {
        $request = new ServerRequest($method, $uri, $headers, null, '1.1', ['REMOTE_ADDR' => '203.0.113.7']);
        if ($body !== null) {
            $request = $request->withParsedBody($body);
        }

        return $this->app()->handle($request);
    }

    /** An admin-panel page visit, as the Vue client makes it: the page object comes back as JSON. */
    protected function visit(string $uri): ResponseInterface
    {
        return $this->request('GET', $uri, ['X-Zira-Impulse' => 'true', 'Accept' => 'application/json']);
    }

    /**
     * A form post, as useForm() sends it: with a valid CSRF token.
     *
     * @param array<string, mixed> $body
     */
    protected function post(string $uri, array $body = []): ResponseInterface
    {
        return $this->request('POST', $uri, [
            'X-CSRF-Token' => $this->service(CsrfTokenManager::class)->getToken(),
            'X-Zira-Impulse' => 'true',
            'Accept' => 'application/json',
        ], $body);
    }

    /**
     * A file upload, as the admin panel sends it: multipart, field "file", with a valid CSRF token.
     *
     * @param array<string, mixed> $fields
     */
    protected function upload(string $uri, string $contents, string $filename, array $fields = []): ResponseInterface
    {
        $request = (new ServerRequest('POST', $uri, [
            'X-CSRF-Token' => $this->service(CsrfTokenManager::class)->getToken(),
            'X-Zira-Impulse' => 'true',
            'Accept' => 'application/json',
        ], null, '1.1', ['REMOTE_ADDR' => '203.0.113.7']))
            ->withParsedBody($fields)
            ->withUploadedFiles(['file' => new UploadedFile(Stream::create($contents), strlen($contents), UPLOAD_ERR_OK, $filename)]);

        return $this->app()->handle($request);
    }

    protected function createUser(string $role = 'administrator', string $email = 'admin@example.test', string $status = User::STATUS_ACTIVE): User
    {
        $roleModel = Role::findByName($role);
        self::assertNotNull($roleModel);

        return $this->service(UserService::class)->create([
            'name' => ucfirst($role) . ' User',
            'email' => $email,
            'password' => self::PASSWORD,
            'role_id' => $roleModel->id,
            'status' => $status,
        ]);
    }

    protected function signIn(User $user): void
    {
        $response = $this->post('/admin/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
    }

    /** @return array<string, mixed> */
    protected static function json(ResponseInterface $response): array
    {
        $data = json_decode((string) $response->getBody(), true);
        self::assertIsArray($data, 'The response is not JSON: ' . $response->getBody());

        /** @var array<string, mixed> $data */
        return $data;
    }
}
