<?php

declare(strict_types=1);

namespace Zenith\Extension\Plugins;

use LogicException;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Zenith\Extension\Hooks\Hooks;
use ZiraPHP\Interfaces\Container\ContainerInterface;

/** What a plugin gets in boot(): its folder, the hooks, and ways to add routes and templates. */
final class PluginContext
{
    /** @var list<array{directory: string, namespace: string}> */
    private array $routes = [];

    public function __construct(
        private readonly PluginManifest $manifest,
        private readonly ContainerInterface $container,
        private readonly Hooks $hooks,
    ) {
    }

    public function name(): string
    {
        return $this->manifest->name;
    }

    /** The plugin's folder, or a path inside it. */
    public function path(string $relative = ''): string
    {
        return $relative === '' ? $this->manifest->path : $this->manifest->path . '/' . ltrim($relative, '/');
    }

    public function hooks(): Hooks
    {
        return $this->hooks;
    }

    public function container(): ContainerInterface
    {
        return $this->container;
    }

    /**
     * A service from the container, such as AdminMenu or Settings.
     *
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    public function service(string $class): object
    {
        $service = $this->container->get($class);
        if (!$service instanceof $class) {
            throw new LogicException(sprintf('The container entry "%s" is not a %s.', $class, $class));
        }

        return $service;
    }

    /**
     * Load routes from the #[Get], #[Post]... attributes of the controllers in
     * $directory (relative to the plugin). Plugin routes are matched before the
     * site's page route, so /{slug} pages never hide them.
     */
    public function routes(string $directory, string $namespace): void
    {
        $this->routes[] = ['directory' => $this->path($directory), 'namespace' => trim($namespace, '\\')];
    }

    /** Make the Twig templates in $directory available as "@<plugin name>/...". */
    public function views(string $directory = 'templates'): void
    {
        $loader = $this->service(Environment::class)->getLoader();
        if ($loader instanceof FilesystemLoader) {
            $loader->addPath($this->path($directory), $this->manifest->name);
        }
    }

    /** @return list<array{directory: string, namespace: string}> */
    public function routeDirectories(): array
    {
        return $this->routes;
    }
}
