<?php

declare(strict_types=1);

namespace Zenith\Tests\Http;

use HelloPlugin\HelloPlugin;
use Zenith\Domain\Content\Post;
use Zenith\Domain\Settings\Settings;
use Zenith\Extension\Plugins\PluginManager;
use Zenith\Plugins\ReadingTime\ReadingTimePlugin;
use Zenith\Tests\TestCase;

/**
 * The test plugins live in tests/Fixtures/plugins. "hello" and "broken" are
 * switched on in config/testing/zenith.php; "greeter" is installed but off.
 */
final class PluginsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        HelloPlugin::$saved = [];
    }

    public function testPluginRoutesComeBeforeTheSitesPageRoute(): void
    {
        $page = new Post();
        $page->forceFill(['type' => 'page', 'title' => 'Hello plugin', 'slug' => 'hello-plugin', 'status' => 'published', 'published_at' => Post::now()->modify('-1 hour')])->save();

        $response = $this->request('GET', '/hello-plugin');

        self::assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        self::assertStringContainsString('<h1>Hello from a plugin</h1>', $html, 'The plugin template, in the theme layout.');
        self::assertStringContainsString('/themes/default/site.css', $html);
    }

    public function testFiltersChangeTheSite(): void
    {
        $post = new Post();
        $post->forceFill(['type' => 'post', 'title' => 'Greetings & more', 'slug' => 'greetings', 'status' => 'published', 'body' => '<p>Say [hello]</p>', 'published_at' => Post::now()->modify('-1 hour')])->save();

        $html = (string) $this->request('GET', '/blog/greetings')->getBody();
        $home = (string) $this->request('GET', '/')->getBody();

        self::assertStringContainsString('<p>Say <strong>Hello!</strong></p>', $html, 'content.html');
        self::assertStringContainsString('<span class="hello">Hello, Greetings &amp; more</span>', $html, 'post.meta');
        self::assertStringContainsString('<meta name="hello-plugin" content="1">', $html, 'site.head');
        self::assertStringContainsString('<a href="/hello-plugin">Hello</a>', $html, 'site.nav');
        self::assertStringContainsString('<meta name="description" content="Said hello.">', $home, 'site.seo');
    }

    public function testPluginsHearAboutSavedPosts(): void
    {
        $this->signIn($this->createUser());

        $this->post('/admin/posts', ['title' => 'Announced']);

        self::assertSame(['Announced'], HelloPlugin::$saved);
    }

    public function testABrokenPluginDoesNotTakeTheSiteDown(): void
    {
        $this->signIn($this->createUser());

        self::assertSame(200, $this->request('GET', '/')->getStatusCode());
        $page = self::json($this->visit('/admin/plugins'))['props'];

        self::assertIsArray($page);
        $plugins = array_column($page['plugins'], null, 'name');
        self::assertSame(['broken', 'greeter', 'hello', 'invalid'], array_keys($plugins));
        self::assertSame('Broken on purpose.', $plugins['broken']['failure']);
        self::assertFalse($plugins['broken']['running']);
        self::assertTrue($plugins['hello']['running']);
        self::assertTrue($plugins['hello']['locked']);
        self::assertFalse($plugins['greeter']['enabled']);
        self::assertStringStartsWith('plugin.json is not valid JSON', $plugins['invalid']['errors'][0]);
        self::assertSame(['hello'], $this->service(PluginManager::class)->loaded());
    }

    public function testAdministratorsEnableAndDisablePlugins(): void
    {
        $this->signIn($this->createUser());
        $settings = $this->service(Settings::class);

        $enabled = $this->post('/admin/plugins/greeter/enable');
        self::assertSame(['redirect' => '/admin/plugins'], self::json($enabled));
        self::assertSame(['greeter'], $settings->strings(PluginManager::SETTING));

        $this->post('/admin/plugins/greeter/disable');
        self::assertSame([], $settings->strings(PluginManager::SETTING));

        $locked = $this->post('/admin/plugins/hello/disable');
        $invalid = $this->post('/admin/plugins/invalid/enable');
        $unknown = $this->post('/admin/plugins/nope/enable');
        self::assertSame(422, $locked->getStatusCode());
        self::assertStringContainsString('cannot be disabled here', (string) self::json($locked)['message']);
        self::assertSame(422, $invalid->getStatusCode());
        self::assertSame(422, $unknown->getStatusCode());
    }

    public function testEditorsCannotManagePlugins(): void
    {
        $this->createUser();
        $this->signIn($this->createUser('editor', 'editor@example.test'));

        self::assertSame(403, $this->visit('/admin/plugins')->getStatusCode());
        self::assertSame(403, $this->post('/admin/plugins/greeter/enable')->getStatusCode());
    }

    public function testTheReadingTimeExampleCountsWords(): void
    {
        require_once dirname(__DIR__, 2) . '/plugins/reading-time/src/ReadingTimePlugin.php';

        self::assertSame(1, ReadingTimePlugin::minutes('<p>Short.</p>'));
        self::assertSame(2, ReadingTimePlugin::minutes('<p>' . str_repeat('word ', 221) . '</p>'));
        self::assertSame(1, ReadingTimePlugin::minutes('<p>Don’t count <strong>tags</strong> &amp; entities</p>'));
    }
}
