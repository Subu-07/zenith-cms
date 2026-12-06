<?php

declare(strict_types=1);

namespace Zenith\Provider;

use Zenith\Console\CreateUserCommand;
use Zenith\Console\InstallCommand;
use Zenith\Domain\Media\ImageResizer;
use Zenith\Domain\Media\MediaService;
use Zenith\Domain\Media\MediaStorage;
use Zenith\Domain\Users\LoginThrottle;
use Zenith\Domain\Users\UserService;
use Zenith\Http\Admin\Support\AdminMenu;
use Zenith\Infrastructure\Session\ArraySession;
use Zenith\Infrastructure\Session\NativeSession;
use Zenith\Infrastructure\Session\SessionInterface;
use Zenith\Infrastructure\Storage\LocalMediaStorage;
use ZiraPHP\Console\CommandCollection;
use ZiraPHP\Interfaces\ApplicationInterface;
use ZiraPHP\Interfaces\Container\ContainerInterface;
use ZiraPHP\Orm\Connection;
use ZiraPHP\Router\AttributeLoader;
use ZiraPHP\Router\RouteCache;
use ZiraPHP\Security\Hashing\PasswordHasherInterface;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;
use ZiraPHP\ServiceProvider\ServiceProvider;

/** Wires Zenith's services, routes and console commands into the application. */
final class ZenithServiceProvider extends ServiceProvider
{
    /**
     * Controller directories (relative to src/) and their namespaces. The
     * site goes last: its page route (/{slug}) matches any top-level path.
     */
    private const CONTROLLERS = [
        'Http/Admin' => 'Zenith\\Http\\Admin',
        'Http/Site' => 'Zenith\\Http\\Site',
    ];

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
            );
        });
    }

    public function boot(ApplicationInterface $application): void
    {
        $container = $application->getContainer();

        // Configure the session cookie before CSRF protection or anything else starts the session.
        $container->get(SessionInterface::class);

        $this->routes($application);

        if ($container->bound(CommandCollection::class)) {
            self::typed($container, CommandCollection::class)->add(InstallCommand::class, CreateUserCommand::class);
        }
    }

    /**
     * Routes come from #[Get], #[Post]... attributes on the controllers. Web
     * requests use the route cache when "vendor/bin/zira route:cache" wrote one.
     */
    private function routes(ApplicationInterface $application): void
    {
        $router = $application->getRouter();
        if (PHP_SAPI !== 'cli') {
            $cache = new RouteCache($application->basePath('var/cache/routes.php'));
            if ($cache->load($router) !== null) {
                return;
            }
        }

        $loader = new AttributeLoader();
        foreach (self::CONTROLLERS as $directory => $namespace) {
            $loader->loadDirectory($router, dirname(__DIR__) . '/' . $directory, $namespace);
        }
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
