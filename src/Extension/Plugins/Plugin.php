<?php

declare(strict_types=1);

namespace Zenith\Extension\Plugins;

use ZiraPHP\Interfaces\Container\ContainerInterface;

/**
 * The class a plugin's plugin.json names. Zenith calls register() on every
 * enabled plugin first, then boot() on each:
 *
 *     final class ReadingTimePlugin extends Plugin
 *     {
 *         public function boot(PluginContext $plugin): void
 *         {
 *             $plugin->hooks()->addFilter(Filter::POST_META, fn (string $html, array $post) => ...);
 *         }
 *     }
 */
abstract class Plugin
{
    /** Add services to the container. Other plugins' services may not exist yet. */
    public function register(ContainerInterface $container): void
    {
    }

    /** Add hooks, routes, templates and admin menu entries. Every plugin is registered by now. */
    public function boot(PluginContext $plugin): void
    {
    }
}
