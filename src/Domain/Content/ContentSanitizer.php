<?php

declare(strict_types=1);

namespace Zenith\Domain\Content;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Cleans the HTML that the editor sends before it is stored, so a post can
 * never carry scripts, event handlers or javascript: links onto the site.
 */
final class ContentSanitizer
{
    /** Elements the editor produces, with the attributes each may keep. */
    private const ELEMENTS = [
        'p' => [], 'br' => [], 'hr' => [],
        'h2' => [], 'h3' => [], 'h4' => [],
        'strong' => [], 'b' => [], 'em' => [], 'i' => [], 's' => [], 'u' => [], 'code' => [],
        'blockquote' => [], 'pre' => [],
        'ul' => [], 'ol' => ['start'], 'li' => [],
        'a' => ['href', 'title', 'target', 'rel'],
        'img' => ['src', 'alt', 'title', 'width', 'height'],
        'figure' => [], 'figcaption' => [],
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'],
    ];

    private HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $config = (new HtmlSanitizerConfig())
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowMediaSchemes(['http', 'https'])
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->withMaxInputLength(500_000);

        foreach (self::ELEMENTS as $element => $attributes) {
            $config = $config->allowElement($element, $attributes);
        }
        // An h1 belongs to the page title; demote any in the body.
        $config = $config->allowElement('h1')->dropElement('script')->dropElement('style');

        $this->sanitizer = new HtmlSanitizer($config);
    }

    public function sanitize(string $html): string
    {
        $clean = trim($this->sanitizer->sanitize($html));
        $clean = (string) preg_replace('#<(/?)h1>#', '<$1h2>', $clean);

        return $clean === '<p></p>' ? '' : $clean;
    }

    /** Plain text, for excerpts and meta descriptions made from the body. */
    public static function plainText(string $html, int $maxLength = 0): string
    {
        $text = html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '</li>', '</h2>', '</h3>'], ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ($maxLength > 0 && mb_strlen($text) > $maxLength) {
            $text = rtrim(mb_substr($text, 0, $maxLength - 1)) . '…';
        }

        return $text;
    }
}
