<?php

declare(strict_types=1);

namespace Zenith\Domain\Content;

/** Turns titles into URL slugs: "Héllo, World!" becomes "hello-world". */
final class Slugger
{
    /** Allowed in slugs: lowercase letters, digits and single hyphens between them. */
    public const PATTERN = '[a-z0-9]+(?:-[a-z0-9]+)*';

    private function __construct()
    {
    }

    public static function slugify(string $text, int $maxLength = 120): string
    {
        $text = trim($text);
        if (function_exists('transliterator_transliterate')) {
            $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII', $text);
            $text = is_string($ascii) ? $ascii : $text;
        }

        $slug = strtolower($text);
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');
        if (strlen($slug) > $maxLength) {
            $slug = rtrim(substr($slug, 0, $maxLength), '-');
        }

        return $slug;
    }

    public static function isValid(string $slug): bool
    {
        return preg_match('/^' . self::PATTERN . '$/', $slug) === 1;
    }

    /**
     * $base, or $base-2, $base-3... the first one $taken() says is free.
     *
     * @param callable(string): bool $taken
     */
    public static function unique(string $base, callable $taken): string
    {
        $slug = $base;
        for ($i = 2; $taken($slug); ++$i) {
            $slug = $base . '-' . $i;
        }

        return $slug;
    }
}
