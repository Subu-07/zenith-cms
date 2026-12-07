<?php

declare(strict_types=1);

namespace Zenith\Extension\Plugins;

use Psr\Log\LoggerInterface;
use Throwable;
use Zenith\Domain\Exception\ValidationException;
use Zenith\Domain\Settings\Settings;
use Zenith\Extension\Hooks\Hooks;
use ZiraPHP\Interfaces\Container\ContainerInterface;

/**
 * Finds the plugins in plugins/, remembers which are enabled and loads them.
 *
 * Plugins are installed by copying their folder into plugins/ and enabled in
 * the admin panel. A plugin that fails to load is skipped and its error is
 * shown in the admin panel; the rest of the site keeps working. (A PHP fatal
 * error in a plugin cannot be caught: remove the folder to recover.)
 */
final class PluginManager
{
    public const SETTING = 'plugins.enabled';

    /** @var array<string, PluginManifest>|null */
    private ?array $plugins = null;

    /** @var array<string, string> name => why it did not load */
    private array $failures = [];

    /** @var list<string> */
    private array $loaded = [];

    /** @var list<array{directory: string, namespace: string}> */
    private array $routes = [];

    private bool $booted = false;

    /**
     * @param list<string> $alwaysEnabled Plugins enabled in configuration; they cannot be disabled in the admin panel.
     * @param string|null $routeCache The route cache file, removed when the enabled plugins change.
     */
    public function __construct(
        private readonly string $directory,
        private readonly Settings $settings,
        private readonly array $alwaysEnabled = [],
        private readonly ?LoggerInterface $logger = null,
        private readonly ?string $routeCache = null,
    ) {
    }

    /** The folder plugins are installed in. */
    public function directory(): string
    {
        return $this->directory;
    }

    /**
     * Forget the plugin list after plugin folders changed (the marketplace
     * installed, updated or removed one), and drop cached routes.
     */
    public function refresh(): void
    {
        $this->plugins = null;
        $this->clearRouteCache();
    }

    /** @return array<string, PluginManifest> Every plugin folder, by name, valid or not. */
    public function all(): array
    {
        if ($this->plugins === null) {
            $plugins = [];
            foreach (glob($this->directory . '/*/plugin.json') ?: [] as $manifest) {
                $plugin = PluginManifest::read(dirname($manifest));
                if ($plugin !== null) {
                    $plugins[$plugin->name] = $plugin;
                }
            }
            ksort($plugins);
            $this->plugins = $plugins;
        }

        return $this->plugins;
    }

    public function find(string $name): ?PluginManifest
    {
        return $this->all()[$name] ?? null;
    }

    /** @return list<string> Installed plugins that are enabled. */
    public function enabled(): array
    {
        $names = array_unique([...$this->settings->strings(self::SETTING), ...$this->alwaysEnabled]);

        return array_values(array_filter($names, fn (string $name): bool => isset($this->all()[$name])));
    }

    public function isEnabled(string $name): bool
    {
        return in_array($name, $this->enabled(), true);
    }

    /** Enabled in configuration, so the admin panel cannot turn it off. */
    public function isLocked(string $name): bool
    {
        return in_array($name, $this->alwaysEnabled, true);
    }

    /** @throws ValidationException */
    public function enable(string $name): PluginManifest
    {
        $plugin = $this->find($name);
        if ($plugin === null) {
            throw new ValidationException(['plugin' => sprintf('There is no plugin "%s".', $name)]);
        }
        if (!$plugin->isValid()) {
            throw new ValidationException(['plugin' => implode(' ', $plugin->errors)]);
        }

        $this->save(array_unique([...$this->settings->strings(self::SETTING), $name]));

        return $plugin;
    }

    /** @throws ValidationException */
    public function disable(string $name): PluginManifest
    {
        $plugin = $this->find($name);
        if ($plugin === null) {
            throw new ValidationException(['plugin' => sprintf('There is no plugin "%s".', $name)]);
        }
        if ($this->isLocked($name)) {
            throw new ValidationException(['plugin' => sprintf('"%s" is enabled in the configuration (zenith.plugins.always_enabled), so it cannot be disabled here.', $plugin->title)]);
        }

        $this->save(array_filter($this->settings->strings(self::SETTING), static fn (string $n): bool => $n !== $name));

        return $plugin;
    }

    /** Register, then boot, every enabled plugin. Runs once, when the application boots. */
    public function boot(ContainerInterface $container, Hooks $hooks): void
    {
        if ($this->booted) {
            return;
        }
        $this->booted = true;

        /** @var array<string, Plugin> $instances */
        $instances = [];
        foreach ($this->enabled() as $name) {
            $manifest = $this->all()[$name];
            if (!$manifest->isValid()) {
                $this->fail($name, implode(' ', $manifest->errors));
                continue;
            }
            try {
                $instance = $this->instantiate($manifest);
                $instance->register($container);
                $instances[$name] = $instance;
            } catch (Throwable $e) {
                $this->fail($name, $e);
            }
        }

        foreach ($instances as $name => $instance) {
            $context = new PluginContext($this->all()[$name], $container, $hooks);
            try {
                $instance->boot($context);
                $this->routes = [...$this->routes, ...$context->routeDirectories()];
                $this->loaded[] = $name;
            } catch (Throwable $e) {
                $this->fail($name, $e);
            }
        }
    }

    /** @return list<string> Plugins that loaded without errors. */
    public function loaded(): array
    {
        return $this->loaded;
    }

    /** @return array<string, string> Plugins that failed to load, and why. */
    public function failures(): array
    {
        return $this->failures;
    }

    /** @return list<array{directory: string, namespace: string}> Controller folders the plugins added. */
    public function routeDirectories(): array
    {
        return $this->routes;
    }

    private function instantiate(PluginManifest $manifest): Plugin
    {
        if (is_file($manifest->path . '/vendor/autoload.php')) {
            require_once $manifest->path . '/vendor/autoload.php';
        }
        if ($manifest->psr4 !== []) {
            spl_autoload_register(static function (string $class) use ($manifest): void {
                foreach ($manifest->psr4 as $prefix => $folder) {
                    if (str_starts_with($class, $prefix)) {
                        $file = $folder . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                        if (is_file($file)) {
                            require $file;

                            return;
                        }
                    }
                }
            });
        }

        $class = (string) $manifest->class;
        if (!class_exists($class)) {
            throw new \RuntimeException(sprintf('The plugin class "%s" was not found. Check "class" and "autoload" in plugin.json.', $class));
        }
        if (!is_subclass_of($class, Plugin::class)) {
            throw new \RuntimeException(sprintf('"%s" must extend %s.', $class, Plugin::class));
        }

        return new $class();
    }

    /** @param iterable<string> $names */
    private function save(iterable $names): void
    {
        $names = array_values([...$names]);
        sort($names);
        $this->settings->set(self::SETTING, $names);
        $this->clearRouteCache();
    }

    /** Cached routes would keep a removed or disabled plugin's routes, or miss a new one's. */
    private function clearRouteCache(): void
    {
        if ($this->routeCache !== null && is_file($this->routeCache)) {
            @unlink($this->routeCache);
        }
    }

    private function fail(string $name, Throwable|string $error): void
    {
        $message = $error instanceof Throwable ? $error->getMessage() : $error;
        $this->failures[$name] = $message;
        $this->logger?->error('The plugin "{plugin}" was not loaded: {message}', [
            'plugin' => $name,
            'message' => $message,
            'exception' => $error instanceof Throwable ? $error : null,
        ]);
    }
}
