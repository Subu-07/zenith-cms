<?php

declare(strict_types=1);

namespace BrokenPlugin;

use RuntimeException;
use Zenith\Extension\Plugins\Plugin;
use Zenith\Extension\Plugins\PluginContext;

/** Test plugin that fails while booting; the site must keep working. */
final class BrokenPlugin extends Plugin
{
    public function boot(PluginContext $plugin): void
    {
        throw new RuntimeException('Broken on purpose.');
    }
}
