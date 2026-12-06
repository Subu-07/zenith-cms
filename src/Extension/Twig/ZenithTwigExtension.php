<?php

declare(strict_types=1);

namespace Zenith\Extension\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use Zenith\Extension\Hooks\Filter;
use Zenith\Extension\Hooks\Hooks;
use Zenith\Extension\Themes\ThemeManager;

/**
 * Twig functions for themes:
 *
 * - hook('post.meta', post): the HTML plugins add at that place (an HTML filter, see Filter).
 * - theme_asset('site.css'): the URL of a file in the theme's assets/ folder.
 * - site_nav(): the navigation links, after plugins changed them.
 */
final class ZenithTwigExtension extends AbstractExtension
{
    public function __construct(
        private readonly Hooks $hooks,
        private readonly ThemeManager $themes,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('hook', $this->hook(...), ['is_safe' => ['html']]),
            new TwigFunction('theme_asset', $this->themes->assetUrl(...)),
            new TwigFunction('site_nav', $this->nav(...)),
        ];
    }

    public function hook(string $filter, mixed ...$arguments): string
    {
        $html = $this->hooks->applyFilters($filter, '', ...$arguments);

        return is_string($html) ? $html : '';
    }

    /** @return list<array{label: string, url: string}> */
    public function nav(): array
    {
        $items = $this->hooks->applyFilters(Filter::SITE_NAV, [
            ['label' => 'Blog', 'url' => '/blog'],
            ['label' => 'RSS', 'url' => '/feed.xml'],
        ]);

        $nav = [];
        foreach (is_array($items) ? $items : [] as $item) {
            if (is_array($item) && is_string($item['label'] ?? null) && is_string($item['url'] ?? null)) {
                $nav[] = ['label' => $item['label'], 'url' => $item['url']];
            }
        }

        return $nav;
    }
}
