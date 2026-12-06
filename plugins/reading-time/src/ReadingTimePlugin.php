<?php

declare(strict_types=1);

namespace Zenith\Plugins\ReadingTime;

use Zenith\Extension\Hooks\Filter;
use Zenith\Extension\Plugins\Plugin;
use Zenith\Extension\Plugins\PluginContext;

/**
 * Adds "· 4 min read" after the date of each post.
 *
 * It uses the post.meta filter: themes print the filter's HTML with
 * {{ hook('post.meta', post) }}, and this plugin appends to it.
 */
final class ReadingTimePlugin extends Plugin
{
    private const WORDS_PER_MINUTE = 220;

    public function boot(PluginContext $plugin): void
    {
        $plugin->hooks()->addFilter(Filter::POST_META, function (string $html, array $post): string {
            $body = is_string($post['body'] ?? null) ? $post['body'] : '';

            return $html . sprintf(' · <span class="reading-time">%d min read</span>', self::minutes($body));
        });
    }

    public static function minutes(string $html): int
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $words = preg_match_all('/[\p{L}\p{N}]+(?:[\'’-][\p{L}\p{N}]+)*/u', $text);

        return max(1, (int) ceil(((int) $words) / self::WORDS_PER_MINUTE));
    }
}
