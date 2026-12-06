<?php

declare(strict_types=1);

namespace Zenith\Tests\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zenith\Domain\Content\ContentSanitizer;
use Zenith\Domain\Content\Slugger;

final class ContentHelpersTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function slugs(): iterable
    {
        yield 'punctuation' => ['Hello, World!', 'hello-world'];
        yield 'spaces and dashes' => ['  --a  b--  ', 'a-b'];
        yield 'numbers' => ['PHP 8.4 released', 'php-8-4-released'];
        yield 'nothing usable' => ['!!!', ''];
    }

    #[DataProvider('slugs')]
    public function testSlugify(string $title, string $slug): void
    {
        self::assertSame($slug, Slugger::slugify($title));
    }

    public function testSlugsAreLimitedInLength(): void
    {
        self::assertSame('aaaa', Slugger::slugify('aaaa-bbbb', 5));
    }

    public function testUniqueSlugsGetANumber(): void
    {
        $taken = ['post', 'post-2'];

        self::assertSame('post-3', Slugger::unique('post', static fn (string $s): bool => in_array($s, $taken, true)));
    }

    public function testSafeHtmlIsKept(): void
    {
        $html = '<h2>Title</h2><p><strong>a</strong> <em>b</em> <a href="https://example.com">c</a></p><ul><li>x</li></ul><img src="https://example.com/a.png" alt="A">';

        $clean = (new ContentSanitizer())->sanitize($html);

        self::assertStringContainsString('<h2>Title</h2>', $clean);
        self::assertStringContainsString('<strong>a</strong>', $clean);
        self::assertStringContainsString('href="https://example.com"', $clean);
        self::assertStringContainsString('rel="noopener noreferrer"', $clean);
        self::assertStringContainsString('<img src="https://example.com/a.png" alt="A"', $clean);
    }

    public function testDangerousHtmlIsRemoved(): void
    {
        $clean = (new ContentSanitizer())->sanitize(
            '<p style="x" onmouseover="a()">t</p><iframe src="https://evil.test"></iframe><img src="data:image/png;base64,AAA"><a href="vbscript:x">v</a><style>body{}</style>',
        );

        foreach (['style', 'onmouseover', 'iframe', 'data:', 'vbscript'] as $needle) {
            self::assertStringNotContainsString($needle, $clean);
        }
    }

    public function testAnEmptyEditorStoresNothing(): void
    {
        self::assertSame('', (new ContentSanitizer())->sanitize('<p></p>'));
    }

    public function testPlainTextShortensOnWholeCharacters(): void
    {
        self::assertSame('Héllo wörld…', ContentSanitizer::plainText('<p>Héllo</p><p>wörld and more</p>', 12));
    }
}
