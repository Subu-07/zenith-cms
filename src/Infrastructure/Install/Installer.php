<?php

declare(strict_types=1);

namespace Zenith\Infrastructure\Install;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;
use Zenith\Domain\Exception\ValidationException;
use Zenith\Domain\Settings\Settings;
use Zenith\Domain\Settings\SiteSettings;
use Zenith\Domain\Users\Role;
use Zenith\Domain\Users\User;
use Zenith\Domain\Users\UserService;
use ZiraPHP\Orm\Connection;
use ZiraPHP\Orm\Migration\Migrator;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;

/**
 * Installs Zenith CMS: checks the server, creates the database tables and
 * default roles, the first administrator and the site name. Used by the web
 * installer at /install and by "zira zenith:install".
 */
final class Installer
{
    /** Set when installation finishes, so later requests need no extra query to know. */
    public const INSTALLED = 'installed_at';

    public const MIN_PHP = '8.2.0';

    public function __construct(
        private readonly Migrator $migrator,
        private readonly Connection $connection,
        private readonly UserService $users,
        private readonly Settings $settings,
        private readonly ConfigInterface $config,
        private readonly string $basePath,
    ) {
    }

    /**
     * Installed means the tables exist and there is at least one user. Sites
     * installed before the marker setting existed are recognised by their users.
     */
    public function isInstalled(): bool
    {
        if ($this->settings->get(self::INSTALLED) !== null) {
            return true;
        }
        try {
            $hasUsers = User::query()->count() > 0;
        } catch (Throwable) {
            return false;
        }
        if ($hasUsers) {
            $this->markInstalled();
        }

        return $hasUsers;
    }

    /**
     * Server checks. A failed required check blocks installation; others are warnings.
     *
     * @param string|null $origin Where the installer was opened, such as "https://example.com",
     *                            to check that APP_URL points there.
     * @return list<array{label: string, ok: bool, required: bool, detail: string}>
     */
    public function requirements(?string $origin = null): array
    {
        $driver = $this->driver();
        $checks = [
            $this->check('PHP ' . self::MIN_PHP . ' or newer', version_compare(PHP_VERSION, self::MIN_PHP, '>='), true, 'This server runs PHP ' . PHP_VERSION . '.'),
            $this->check('PDO ' . $driver . ' driver', extension_loaded('pdo_' . $driver), true, 'Install the pdo_' . $driver . ' PHP extension, or choose another DB_CONNECTION in .env.'),
            $this->check('mbstring extension', extension_loaded('mbstring'), true, 'Install the mbstring PHP extension.'),
            $this->check('fileinfo extension', extension_loaded('fileinfo'), true, 'Install the fileinfo PHP extension. It checks the type of uploaded files.'),
            $this->check('GD extension', extension_loaded('gd'), false, 'Without GD, uploaded images are not resized: thumbnails use the full image.'),
            $this->check('zip and curl (or openssl) extensions', extension_loaded('zip') && (extension_loaded('curl') || extension_loaded('openssl')), false, 'Without them, themes and plugins cannot be installed from the marketplace; copy them into themes/ and plugins/ instead.'),
        ];
        foreach (['var', 'var/cache', $this->config->string('zenith.media.directory', 'public/uploads')] as $directory) {
            $path = $this->basePath . '/' . trim($directory, '/');
            if (!is_dir($path)) {
                @mkdir($path, 0775, true);
            }
            $checks[] = $this->check($directory . '/ is writable', is_dir($path) && is_writable($path), true, 'Let the web server write to ' . $path . '.');
        }
        $checks[] = $this->check(
            'Admin panel files',
            is_file($this->basePath . '/public/build/assets/admin.js'),
            true,
            'Download a release archive, which includes them, or run "npm ci && npm run build".',
        );
        if ($origin !== null) {
            $url = rtrim($this->config->string('app.url', ''), '/');
            $checks[] = $this->check(
                'APP_URL matches this address',
                strcasecmp($url, rtrim($origin, '/')) === 0,
                false,
                sprintf('APP_URL is "%s". Set APP_URL=%s in .env, so links in feeds, the API and search results point here.', $url, $origin),
            );
        }

        return $checks;
    }

    /** @param list<array{ok: bool, required: bool}> $requirements */
    public static function passes(array $requirements): bool
    {
        foreach ($requirements as $check) {
            if ($check['required'] && !$check['ok']) {
                return false;
            }
        }

        return true;
    }

    /** Why the database cannot be reached, or null when it can. */
    public function databaseError(): ?string
    {
        try {
            $this->connection->scalar('select 1');

            return null;
        } catch (Throwable $e) {
            return $e->getMessage();
        }
    }

    /** @return array{migrations: list<string>, roles: list<string>} What was created. */
    public function migrate(): array
    {
        $ran = $this->migrator->run();
        $roles = Role::ensureDefaults();

        return ['migrations' => $ran, 'roles' => $roles];
    }

    /**
     * The whole web installation: tables, roles, the site name and the first administrator.
     *
     * @param array<string, mixed> $input site_name, name, email, password
     * @throws ValidationException
     */
    public function install(array $input): User
    {
        $siteName = trim(is_scalar($input['site_name'] ?? null) ? (string) $input['site_name'] : '');
        if ($siteName === '' || mb_strlen($siteName) > 100) {
            throw new ValidationException(['site_name' => 'Enter a site name of up to 100 characters.']);
        }

        $this->migrate();
        $role = Role::findByName('administrator');
        if ($role === null) {
            throw new \RuntimeException('The administrator role is missing after installation.');
        }

        $user = $this->users->create([
            'name' => $input['name'] ?? null,
            'email' => $input['email'] ?? null,
            'password' => $input['password'] ?? null,
            'role_id' => $role->id,
            'status' => User::STATUS_ACTIVE,
        ]);
        $this->settings->set(SiteSettings::NAME, $siteName);
        $this->markInstalled();

        return $user;
    }

    public function markInstalled(): void
    {
        $this->settings->set(self::INSTALLED, (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM));
    }

    private function driver(): string
    {
        $default = $this->config->string('database.default', 'sqlite');
        $driver = $this->config->string('database.connections.' . $default . '.driver', $default);

        return $driver !== '' ? $driver : 'sqlite';
    }

    /** @return array{label: string, ok: bool, required: bool, detail: string} */
    private function check(string $label, bool $ok, bool $required, string $detail): array
    {
        return ['label' => $label, 'ok' => $ok, 'required' => $required, 'detail' => $ok ? '' : $detail];
    }
}
