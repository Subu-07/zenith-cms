<?php

declare(strict_types=1);

namespace Zenith\Tests\Http;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Zenith\Domain\Exception\ValidationException;
use Zenith\Domain\Settings\Settings;
use Zenith\Extension\Themes\ThemeManager;
use Zenith\Tests\TestCase;

final class ThemesTest extends TestCase
{
    public function testTheDefaultThemeRendersTheSite(): void
    {
        $html = (string) $this->request('GET', '/')->getBody();

        self::assertMatchesRegularExpression('~<link rel="stylesheet" href="/themes/default/site\.css\?v=\d+">~', $html);
        self::assertStringNotContainsString('midnight.css', $html);
    }

    public function testThemeAssetsAreServedWithCacheHeaders(): void
    {
        $plain = $this->request('GET', '/themes/default/site.css');
        $versioned = $this->request('GET', '/themes/default/site.css?v=123');

        self::assertSame(200, $plain->getStatusCode());
        self::assertSame('text/css; charset=utf-8', $plain->getHeaderLine('Content-Type'));
        self::assertSame('nosniff', $plain->getHeaderLine('X-Content-Type-Options'));
        self::assertSame('public, max-age=3600', $plain->getHeaderLine('Cache-Control'));
        self::assertStringContainsString('.site-header', (string) $plain->getBody());
        self::assertStringContainsString('immutable', $versioned->getHeaderLine('Cache-Control'));

        $again = $this->request('GET', '/themes/default/site.css', ['If-None-Match' => $plain->getHeaderLine('ETag')]);
        self::assertSame(304, $again->getStatusCode());
        self::assertSame('', (string) $again->getBody());
    }

    public function testOnlyFilesInsideAThemesAssetsFolderAreServed(): void
    {
        foreach ([
            '/themes/default/../theme.json',
            '/themes/default/..%2Ftheme.json',
            '/themes/default/../templates/layout.html.twig',
            '/themes/default/../../../composer.json',
            '/themes/default/missing.css',
            '/themes/nope/site.css',
            '/themes/Default/site.css',
        ] as $path) {
            self::assertSame(404, $this->request('GET', $path)->getStatusCode(), $path);
        }
    }

    public function testAdministratorsSwitchToAChildTheme(): void
    {
        $this->signIn($this->createUser());

        $page = self::json($this->visit('/admin/themes'))['props'];
        self::assertIsArray($page);
        $themes = array_column($page['themes'], null, 'name');
        self::assertTrue($themes['default']['active']);
        self::assertFalse($themes['midnight']['active']);
        self::assertSame('Zenith Default', $themes['midnight']['parent']);

        $response = $this->post('/admin/themes/midnight/activate');
        self::assertSame(['redirect' => '/admin/themes'], self::json($response));

        $html = (string) $this->request('GET', '/')->getBody();
        // The child keeps the parent's stylesheet and template, and adds its own.
        self::assertMatchesRegularExpression('~href="/themes/default/site\.css\?v=\d+"~', $html);
        self::assertMatchesRegularExpression('~href="/themes/midnight/midnight\.css\?v=\d+"~', $html);
        self::assertStringContainsString('Midnight theme', $html);
        self::assertSame('midnight', $this->service(Settings::class)->get('theme'));
    }

    public function testUnknownThemesCannotBeActivated(): void
    {
        $this->signIn($this->createUser());

        $response = $this->post('/admin/themes/nope/activate');

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('There is no theme "nope".', self::json($response)['message']);
    }

    public function testEditorsCannotChangeTheTheme(): void
    {
        $this->createUser();
        $this->signIn($this->createUser('editor', 'editor@example.test'));

        self::assertSame(403, $this->visit('/admin/themes')->getStatusCode());
        self::assertSame(403, $this->post('/admin/themes/midnight/activate')->getStatusCode());
    }

    public function testBrokenThemesAreReportedAndNeverUsed(): void
    {
        $directory = sys_get_temp_dir() . '/zenith-themes-' . bin2hex(random_bytes(4));
        self::theme($directory, 'default', '{"title": "Base"}', withTemplates: true);
        self::theme($directory, 'orphan', '{"parent": "missing"}');
        self::theme($directory, 'loop-a', '{"parent": "loop-b"}');
        self::theme($directory, 'loop-b', '{"parent": "loop-a"}');
        self::theme($directory, 'bare', '{"title": "No templates"}');
        self::theme($directory, 'garbled', '{"title": ');
        self::theme($directory, 'Bad_Name', '{}', withTemplates: true);

        try {
            $settings = $this->service(Settings::class);
            $themes = new ThemeManager($directory, $settings);

            self::assertSame(['bare', 'default', 'garbled', 'loop-a', 'loop-b', 'orphan'], array_keys($themes->all()));
            self::assertTrue($themes->find('default')?->isValid());
            self::assertSame(['Its parent theme "missing" is not installed.'], $themes->find('orphan')?->errors);
            self::assertSame(['Its parent themes form a loop.'], $themes->find('loop-a')?->errors);
            self::assertSame(['It has no templates folder.'], $themes->find('bare')?->errors);
            self::assertStringStartsWith('theme.json is not valid JSON', (string) ($themes->find('garbled')?->errors[0] ?? ''));

            try {
                $themes->activate('orphan');
                self::fail('A broken theme was activated.');
            } catch (ValidationException $e) {
                self::assertSame('Its parent theme "missing" is not installed.', $e->errors()['theme']);
            }

            // A broken theme chosen earlier (for example, before a file went missing) is ignored.
            $settings->set('theme', 'orphan');
            self::assertSame('default', $themes->active()->name);
        } finally {
            self::remove($directory);
        }
    }

    private static function theme(string $directory, string $name, string $json, bool $withTemplates = false): void
    {
        mkdir($directory . '/' . $name . ($withTemplates ? '/templates' : ''), 0777, true);
        file_put_contents($directory . '/' . $name . '/theme.json', $json);
    }

    private static function remove(string $directory): void
    {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($directory);
    }
}
