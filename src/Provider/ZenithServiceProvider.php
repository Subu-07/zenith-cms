<?php

declare(strict_types=1);

namespace Zenith\Provider;

use Zenith\Console\CreateUserCommand;
use Zenith\Console\InstallCommand;
use Zenith\Domain\Media\ImageResizer;
use Zenith\Domain\Media\MediaService;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Twig\Environment;
use Zenith\Domain\Media\MediaStorage;
use Zenith\Domain\Settings\Settings;
use Zenith\Domain\Users\LoginThrottle;
use Zenith\Domain\Users\UserService;
use Zenith\Extension\Hooks\Hooks;
use Zenith\Console\PackageCommand;
use Zenith\Extension\Marketplace\CurlHttpClient;
use Zenith\Extension\Marketplace\HttpClient;
use Zenith\Extension\Marketplace\PackageInstaller;
use Zenith\Extension\Marketplace\Registry;
use Zenith\Extension\Marketplace\StreamHttpClient;
use Zenith\Extension\Plugins\PluginManager;
use Zenith\Extension\Themes\ThemeManager;
use Zenith\Http\Admin\Support\AdminMenu;
use Zenith\Http\Install\RedirectToInstaller;
use Zenith\Infrastructure\Install\Installer;
use Zenith\Infrastructure\Session\ArraySession;
use Zenith\Infrastructure\Session\NativeSession;
use Zenith\Infrastructure\Session\SessionInterface;
use Zenith\Infrastructure\Storage\LocalMediaStorage;
use ZiraPHP\Console\CommandCollection;
use ZiraPHP\Interfaces\ApplicationInterface;
use ZiraPHP\Interfaces\Container\ContainerInterface;
use ZiraPHP\Orm\Connection;
use ZiraPHP\Orm\Migration\Migrator;
use ZiraPHP\Router\AttributeLoader;
use ZiraPHP\Router\RouteCache;
use ZiraPHP\Security\Hashing\PasswordHasherInterface;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;
use ZiraPHP\ServiceProvider\ServiceProvider;

/** Wires Zenith's services, routes and console commands into the application. */
final class ZenithServiceProvider extends ServiceProvider
{
    /**
     * Controller directories (relative to src/) and their namespaces. Plugin
     * controllers are loaded between the two: the site goes last, because its
     * page route (/{slug}) matches any top-level path.
     */
    private const ADMIN_CONTROLLERS = ['Http/Admin', 'Zenith\\Http\\Admin'];
    private const API_CONTROLLERS = ['Http/Api', 'Zenith\\Http\\Api'];
    private const INSTALL_CONTROLLERS = ['Http/Install', 'Zenith\\Http\\Install'];
    private const SITE_CONTROLLERS = ['Http/Site', 'Zenith\\Http\\Site'];

    public function register(ContainerInterface $container): void
    {
        $container->singleton(SessionInterface::class, static function (ContainerInterface $c): SessionInterface {
            $config = self::config($c);
            if ($config->string('session.driver', 'native') === 'array') {
                return new ArraySession();
            }

            $secure = $config->get('session.secure');
            if (PHP_SAPI !== 'cli') {
                NativeSession::configure(
                    $config->string('session.name', 'zenith_session'),
                    $config->int('session.lifetime', 0),
                    is_bool($secure) ? $secure : null,
                    $config->string('session.same_site', 'Lax'),
                );
            }

            return new NativeSession();
        });

        $container->singleton(LoginThrottle::class, static fn (ContainerInterface $c): LoginThrottle => new LoginThrottle(
            self::typed($c, Connection::class),
            self::config($c)->int('zenith.login.max_attempts', 5),
            self::config($c)->int('zenith.login.lockout_seconds', 900),
        ));

        $container->singleton(UserService::class, static fn (ContainerInterface $c): UserService => new UserService(
            self::typed($c, PasswordHasherInterface::class),
            self::config($c)->int('zenith.users.min_password_length', 10),
        ));

        $container->singleton(AdminMenu::class);

        $container->singleton(MediaStorage::class, static function (ContainerInterface $c): MediaStorage {
            $config = self::config($c);
            $directory = $config->string('zenith.media.directory', 'public/uploads');
            $isAbsolute = str_starts_with($directory, '/') || preg_match('~^[A-Za-z]:[\\\\/]~', $directory) === 1;

            return new LocalMediaStorage(
                $isAbsolute ? $directory : dirname(__DIR__, 2) . '/' . $directory,
                $config->string('zenith.media.url', '/uploads'),
            );
        });

        $container->singleton(MediaService::class, static function (ContainerInterface $c): MediaService {
            $config = self::config($c);
            /** @var array<string, string> $types */
            $types = $config->array('zenith.media.types', ['image/jpeg' => 'jpg', 'image/png' => 'png']);
            /** @var array<string, array{int, int}> $sizes */
            $sizes = $config->array('zenith.media.sizes', []);

            return new MediaService(
                self::typed($c, MediaStorage::class),
                new ImageResizer(),
                self::typed($c, Connection::class),
                $config->int('zenith.media.max_size', 10 * 1024 * 1024),
                $config->int('zenith.media.max_pixels', 40_000_000),
                $types,
                $sizes,
                self::typed($c, EventDispatcherInterface::class),
            );
        });

        $container->singleton(Settings::class);
        $container->singleton(Hooks::class);

        $container->singleton(ThemeManager::class, static fn (ContainerInterface $c): ThemeManager => new ThemeManager(
            self::path(self::config($c)->string('zenith.themes.directory', 'themes')),
            self::typed($c, Settings::class),
            self::config($c)->string('zenith.themes.default', 'default'),
        ));

        $container->singleton(PluginManager::class, static function (ContainerInterface $c): PluginManager {
            $always = array_values(array_filter(self::config($c)->array('zenith.plugins.always_enabled', []), is_string(...)));

            return new PluginManager(
                self::path(self::config($c)->string('zenith.plugins.directory', 'plugins')),
                self::typed($c, Settings::class),
                $always,
                $c->has(LoggerInterface::class) ? self::typed($c, LoggerInterface::class) : null,
                dirname(__DIR__, 2) . '/var/cache/routes.php',
            );
        });

        $container->singleton(HttpClient::class, static fn (): HttpClient => CurlHttpClient::isAvailable() ? new CurlHttpClient() : new StreamHttpClient());

        $container->singleton(Registry::class, static fn (ContainerInterface $c): Registry => new Registry(
            self::typed($c, HttpClient::class),
            self::config($c)->string('zenith.marketplace.registry', 'https://subu-07.github.io/zenith-marketplace/registry.json'),
            self::path(self::config($c)->string('zenith.marketplace.cache_file', 'var/cache/marketplace.json')),
            self::config($c)->int('zenith.marketplace.cache_seconds', 3600),
        ));

        $container->singleton(PackageInstaller::class, static fn (ContainerInterface $c): PackageInstaller => new PackageInstaller(
            self::typed($c, HttpClient::class),
            self::typed($c, ThemeManager::class),
            self::typed($c, PluginManager::class),
            self::typed($c, Settings::class),
            dirname(__DIR__, 2) . '/var/marketplace',
        ));

        $container->singleton(Installer::class,static fn (ContainerInterface $c): Installer => new Installer(
            self::typed($c, Migrator::class),
            self::typed($c, Connection::class),
            self::typed($c, UserService::class),
            self::typed($c, Settings::class),
            self::config($c),
            dirname(__DIR__, 2),
        ));
    }

    public function boot(ApplicationInterface $application): void
    {
        $container = $application->getContainer();

        // Configure the session cookie before CSRF protection or anything else starts the session.
        $container->get(SessionInterface::class);

        try {
            self::typed($container, ThemeManager::class)->configure(self::typed($container, Environment::class));
        } catch (RuntimeException $e) {
            // The admin panel still works without a theme; the site shows the error.
            if ($container->has(LoggerInterface::class)) {
                self::typed($container, LoggerInterface::class)->error($e->getMessage(), ['exception' => $e]);
            }
        }

        if (self::config($container)->get('zenith.marketplace.enabled', true) !== true) {
            self::typed($container, AdminMenu::class)->remove('marketplace');
        }

        $plugins = self::typed($container, PluginManager::class);
        $plugins->boot($container, self::typed($container, Hooks::class));

        $this->routes($application, $plugins->routeDirectories());

        // Until Zenith is installed, pages lead to the web installer.
        $application->pipe(RedirectToInstaller::class);

        if ($container->bound(CommandCollection::class)) {
            self::typed($container, CommandCollection::class)->add(InstallCommand::class, CreateUserCommand::class, PackageCommand::class);
        }
    }

    /**
     * Routes come from #[Get], #[Post]... attributes on the controllers. Web
     * requests use the route cache when "vendor/bin/zira route:cache" wrote one.
     */
    /** @param list<array{directory: string, namespace: string}> $pluginRoutes */
    private function routes(ApplicationInterface $application, array $pluginRoutes): void
    {
        $router = $application->getRouter();
        if (PHP_SAPI !== 'cli') {
            $cache = new RouteCache($application->basePath('var/cache/routes.php'));
            if ($cache->load($router) !== null) {
                return;
            }
        }

        $loader = new AttributeLoader();
        $loader->loadDirectory($router, dirname(__DIR__) . '/' . self::ADMIN_CONTROLLERS[0], self::ADMIN_CONTROLLERS[1]);
        $loader->loadDirectory($router, dirname(__DIR__) . '/' . self::INSTALL_CONTROLLERS[0], self::INSTALL_CONTROLLERS[1]);
        foreach ($pluginRoutes as $routes) {
            $loader->loadDirectory($router, $routes['directory'], $routes['namespace']);
        }
        // After plugins, so a plugin can add API endpoints before the API's catch-all 404,
        // and before the site, whose /{slug} route would otherwise see API paths first.
        $loader->loadDirectory($router, dirname(__DIR__) . '/' . self::API_CONTROLLERS[0], self::API_CONTROLLERS[1]);
        $loader->loadDirectory($router, dirname(__DIR__) . '/' . self::SITE_CONTROLLERS[0], self::SITE_CONTROLLERS[1]);
    }

    /** A configured folder: absolute, or relative to the project root. */
    private static function path(string $directory): string
    {
        $isAbsolute = str_starts_with($directory, '/') || preg_match('~^[A-Za-z]:[\\\\/]~', $directory) === 1;

        return $isAbsolute ? rtrim($directory, '/') : dirname(__DIR__, 2) . '/' . trim($directory, '/');
    }

    private static function config(ContainerInterface $container): ConfigInterface
    {
        return self::typed($container, ConfigInterface::class);
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private static function typed(ContainerInterface $container, string $class): object
    {
        $service = $container->get($class);
        if (!$service instanceof $class) {
            throw new \LogicException(sprintf('The container entry "%s" is not a %s.', $class, $class));
        }

        return $service;
    }
}
