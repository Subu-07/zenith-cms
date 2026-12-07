<?php

declare(strict_types=1);

namespace Zenith\Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Zenith\Domain\Settings\Settings;
use Zenith\Extension\Marketplace\HttpClient;
use Zenith\Extension\Marketplace\MarketplaceException;
use Zenith\Extension\Marketplace\Package;
use Zenith\Extension\Marketplace\PackageBuilder;
use Zenith\Extension\Marketplace\PackageInstaller;
use Zenith\Extension\Plugins\PluginManager;
use Zenith\Extension\Themes\ThemeManager;
use Zenith\Tests\Support\FakeHttpClient;
use Zenith\Tests\TestCase;
use ZipArchive;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;

/**
 * The marketplace, against a registry and zips served by a fake HTTP client.
 * Themes and plugins are installed into var/testing (see TestCase).
 */
final class MarketplaceTest extends TestCase
{
    private const REGISTRY = 'https://registry.test/registry.json';

    private FakeHttpClient $http;

    protected function setUp(): void
    {
        parent::setUp();
        $this->http = new FakeHttpClient();
        $this->app()->getContainer()->set(HttpClient::class, $this->http);
    }

    public function testThePageListsTheRegistryWithEachItemsStatus(): void
    {
        $this->publish([
            $this->item('theme', 'aurora', '1.0.0', self::themeZip('aurora', '1.0.0'), ['tags' => ['dark', 'blog']]),
            $this->item('plugin', 'counter', '1.0.0', self::pluginZip('counter', '1.0.0')),
            // A test plugin that was copied into plugins/ by hand.
            $this->item('plugin', 'greeter', '2.0.0', self::pluginZip('greeter', '2.0.0')),
            ['type' => 'plugin', 'name' => 'Not Valid!', 'title' => 'Skipped'],
        ]);
        $this->signIn($this->createUser());

        $props = self::json($this->visit('/admin/marketplace'))['props'];
        self::assertIsArray($props);
        $items = array_column($props['items'], null, 'name');

        self::assertSame(['aurora', 'counter', 'greeter'], array_keys($items), 'Sorted by title; the invalid entry is left out.');
        self::assertSame('available', $items['aurora']['status']);
        self::assertSame(['dark', 'blog'], $items['aurora']['tags']);
        self::assertTrue($items['aurora']['compatible']);
        self::assertSame('manual', $items['greeter']['status']);
        self::assertTrue($props['canInstall']);
        self::assertNull($props['error']);

        // The list is cached: the next visit does not download it again.
        $this->visit('/admin/marketplace');
        self::assertSame([self::REGISTRY], $this->http->requested);
    }

    public function testAThemeIsInstalledThenUpdated(): void
    {
        $this->publish([$this->item('theme', 'aurora', '1.0.0', self::themeZip('aurora', '1.0.0', inFolder: false))]);
        $this->signIn($this->createUser());

        $response = $this->post('/admin/marketplace/theme/aurora/install');

        self::assertSame(['redirect' => '/admin/marketplace'], self::json($response));
        $folder = $this->themesDirectory() . '/aurora';
        self::assertFileExists($folder . '/theme.json');
        self::assertFileExists($folder . '/assets/aurora.css');
        self::assertFileDoesNotExist($folder . '/.git/config', 'Ignored files are not unpacked.');
        self::assertSame(['theme/aurora' => '1.0.0'], $this->service(Settings::class)->get(PackageInstaller::SETTING));
        self::assertSame('1.0.0', $this->service(ThemeManager::class)->find('aurora')?->version);

        // It can be used right away.
        self::assertSame(['redirect' => '/admin/themes'], self::json($this->post('/admin/themes/aurora/activate')));
        self::assertStringContainsString('/themes/aurora/aurora.css', (string) $this->request('GET', '/')->getBody());

        // A new version is listed.
        $this->publish([$this->item('theme', 'aurora', '1.1.0', self::themeZip('aurora', '1.1.0'))]);
        self::assertSame(['redirect' => '/admin/marketplace'], self::json($this->post('/admin/marketplace/refresh')));
        $items = array_column(self::props($this->visit('/admin/marketplace'))['items'], null, 'name');
        self::assertSame('update', $items['aurora']['status']);
        self::assertSame('1.0.0', $items['aurora']['installedVersion']);

        self::assertSame(['redirect' => '/admin/marketplace'], self::json($this->post('/admin/marketplace/theme/aurora/install')));
        self::assertSame('1.1.0', $this->service(ThemeManager::class)->find('aurora')?->version);
        self::assertSame(['theme/aurora' => '1.1.0'], $this->service(Settings::class)->get(PackageInstaller::SETTING));
        $flash = self::props($this->visit('/admin/marketplace'))['flash'];
        self::assertSame('Aurora was updated to 1.1.0.', $flash['message'] ?? null);
        self::assertSame([], glob($this->workDirectory() . '/*') ?: [], 'Nothing is left behind in var/marketplace.');

        // The same version again is refused.
        self::assertSame(422, $this->post('/admin/marketplace/theme/aurora/install')->getStatusCode());
    }

    public function testPluginsAreInstalledSwitchedOff(): void
    {
        $this->publish([$this->item('plugin', 'counter', '1.0.0', self::pluginZip('counter', '1.0.0'))]);
        $this->signIn($this->createUser());

        self::assertSame(['redirect' => '/admin/marketplace'], self::json($this->post('/admin/marketplace/plugin/counter/install')));

        $plugins = $this->service(PluginManager::class);
        self::assertFileExists($this->pluginsDirectory() . '/counter/src/CounterPlugin.php');
        self::assertSame('1.0.0', $plugins->find('counter')?->version);
        self::assertFalse($plugins->isEnabled('counter'));
        $flash = self::props($this->visit('/admin/marketplace'))['flash'];
        self::assertSame('Counter was installed. Enable it on the Plugins page to use it.', $flash['message'] ?? null);
    }

    public function testDownloadsThatDoNotMatchTheirChecksumAreRefused(): void
    {
        $item = $this->item('theme', 'aurora', '1.0.0', self::themeZip('aurora', '1.0.0'));
        $this->publish([$item]);
        // The file was changed after it was listed.
        $this->http->responses[$item['download']] = self::themeZip('aurora', '1.0.0', css: 'body { background: red; }');
        $this->signIn($this->createUser());

        $response = $this->post('/admin/marketplace/theme/aurora/install');

        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString('does not match its checksum', (string) self::json($response)['message']);
        self::assertDirectoryDoesNotExist($this->themesDirectory() . '/aurora');
        self::assertNull($this->service(Settings::class)->get(PackageInstaller::SETTING));
    }

    /** @return iterable<string, array{array<string, string|null>, string, string}> */
    public static function unsafePackages(): iterable
    {
        $manifest = (string) json_encode(['title' => 'Aurora', 'version' => '1.0.0', 'parent' => 'default']);

        yield 'parent folder' => [['aurora/theme.json' => $manifest, 'aurora/../../evil.txt' => 'x'], 'theme', 'unsafe path'];
        yield 'absolute path' => [['theme.json' => $manifest, '/tmp/evil.txt' => 'x'], 'theme', 'unsafe path'];
        yield 'backslash' => [['theme.json' => $manifest, 'assets\\..\\..\\evil.txt' => 'x'], 'theme', 'unsafe path'];
        yield 'drive letter' => [['theme.json' => $manifest, 'C:/evil.txt' => 'x'], 'theme', 'unsafe path'];
        yield 'symbolic link' => [['theme.json' => $manifest, 'assets/link' => null], 'theme', 'symbolic link'];
        yield 'PHP in a theme' => [['theme.json' => $manifest, 'assets/shell.php' => '<?php echo 1;'], 'theme', 'may not contain PHP'];
        yield 'no manifest' => [['readme.txt' => 'hello'], 'theme', 'no theme.json'];
        yield 'files beside the folder' => [['aurora/theme.json' => $manifest, 'other.txt' => 'x'], 'theme', 'no theme.json'];
        yield 'not a zip' => [[], 'theme', 'not a valid zip'];
    }

    /** @param array<string, string|null> $files Null makes a symbolic link. */
    #[DataProvider('unsafePackages')]
    public function testUnsafePackagesAreRefused(array $files, string $type, string $error): void
    {
        $zip = $files === [] ? 'this is not a zip file' : self::zip($files);
        $this->publish([$this->item($type, 'aurora', '1.0.0', $zip)]);
        $this->signIn($this->createUser());

        $response = $this->post('/admin/marketplace/theme/aurora/install');

        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString($error, (string) self::json($response)['message']);
        self::assertDirectoryDoesNotExist($this->themesDirectory() . '/aurora');
        self::assertFileDoesNotExist(dirname(__DIR__, 2) . '/var/evil.txt');
        self::assertSame([], glob($this->workDirectory() . '/*') ?: []);
    }

    public function testThePackageMustBeTheVersionTheRegistryLists(): void
    {
        $this->publish([$this->item('theme', 'aurora', '1.2.0', self::themeZip('aurora', '1.0.0'))]);
        $this->signIn($this->createUser());

        $response = $this->post('/admin/marketplace/theme/aurora/install');

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('The package says it is version "1.0.0", but the registry lists 1.2.0.', self::json($response)['message']);
    }

    public function testFoldersCopiedInByHandAreNeverReplaced(): void
    {
        $this->publish([$this->item('plugin', 'greeter', '2.0.0', self::pluginZip('greeter', '2.0.0'))]);
        $this->signIn($this->createUser());

        $response = $this->post('/admin/marketplace/plugin/greeter/install');

        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString('was not installed from the marketplace', (string) self::json($response)['message']);
        self::assertFileExists($this->pluginsDirectory() . '/greeter/src/GreeterPlugin.php');
        self::assertSame(422, $this->post('/admin/marketplace/plugin/greeter/remove')->getStatusCode());
        self::assertFileExists($this->pluginsDirectory() . '/greeter/plugin.json');
    }

    public function testItemsForANewerZenithAreNotInstalled(): void
    {
        $this->publish([$this->item('theme', 'aurora', '1.0.0', self::themeZip('aurora', '1.0.0'), ['zenith' => '99.0.0'])]);
        $this->signIn($this->createUser());

        $items = self::props($this->visit('/admin/marketplace'))['items'];
        self::assertFalse($items[0]['compatible']);

        $response = $this->post('/admin/marketplace/theme/aurora/install');
        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString('needs Zenith CMS 99.0.0 or newer', (string) self::json($response)['message']);
        self::assertSame([self::REGISTRY], $this->http->requested, 'The zip is not even downloaded.');
    }

    public function testRemovingFollowsTheRules(): void
    {
        $this->publish([
            $this->item('theme', 'aurora', '1.0.0', self::themeZip('aurora', '1.0.0')),
            $this->item('plugin', 'counter', '1.0.0', self::pluginZip('counter', '1.0.0')),
        ]);
        $this->signIn($this->createUser());
        $this->post('/admin/marketplace/theme/aurora/install');
        $this->post('/admin/marketplace/plugin/counter/install');

        // The active theme stays.
        $this->post('/admin/themes/aurora/activate');
        $response = $this->post('/admin/marketplace/theme/aurora/remove');
        self::assertSame(422, $response->getStatusCode());
        self::assertSame('This is the active theme. Activate another theme first.', self::json($response)['message']);

        // So does an enabled plugin.
        $this->post('/admin/plugins/counter/enable');
        $response = $this->post('/admin/marketplace/plugin/counter/remove');
        self::assertSame(422, $response->getStatusCode());
        self::assertSame('Disable the plugin on the Plugins page first.', self::json($response)['message']);
        $items = array_column(self::props($this->visit('/admin/marketplace'))['items'], null, 'name');
        self::assertFalse($items['aurora']['removable']);
        self::assertFalse($items['counter']['removable']);

        $this->post('/admin/themes/default/activate');
        $this->post('/admin/plugins/counter/disable');
        self::assertSame(['redirect' => '/admin/marketplace'], self::json($this->post('/admin/marketplace/theme/aurora/remove')));
        self::assertSame(['redirect' => '/admin/marketplace'], self::json($this->post('/admin/marketplace/plugin/counter/remove')));

        self::assertDirectoryDoesNotExist($this->themesDirectory() . '/aurora');
        self::assertDirectoryDoesNotExist($this->pluginsDirectory() . '/counter');
        self::assertSame([], $this->service(Settings::class)->get(PackageInstaller::SETTING));
        $items = array_column(self::props($this->visit('/admin/marketplace'))['items'], null, 'name');
        self::assertSame('available', $items['aurora']['status']);
    }

    public function testAChildThemeNeedsItsParent(): void
    {
        $this->publish([$this->item('theme', 'dusk', '1.0.0', self::themeZip('dusk', '1.0.0', parent: 'aurora'))]);
        $this->signIn($this->createUser());

        $response = $this->post('/admin/marketplace/theme/dusk/install');

        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString('It builds on the theme "aurora", which is not installed.', (string) self::json($response)['message']);
    }

    public function testInstallingCanBeSwitchedOff(): void
    {
        $this->service(ConfigInterface::class)->set('zenith.marketplace.install', false);
        $this->publish([$this->item('theme', 'aurora', '1.0.0', self::themeZip('aurora', '1.0.0'))]);
        $this->signIn($this->createUser());

        $props = self::props($this->visit('/admin/marketplace'));
        self::assertFalse($props['canInstall']);
        self::assertCount(1, $props['items'], 'The list is still shown.');

        self::assertSame(403, $this->post('/admin/marketplace/theme/aurora/install')->getStatusCode());
        self::assertDirectoryDoesNotExist($this->themesDirectory() . '/aurora');
    }

    public function testTheMarketplaceCanBeSwitchedOffEntirely(): void
    {
        $this->service(ConfigInterface::class)->set('zenith.marketplace.enabled', false);
        $this->signIn($this->createUser());

        self::assertSame(404, $this->visit('/admin/marketplace')->getStatusCode());
        self::assertSame([], $this->http->requested);
    }

    public function testOnlyUsersWhoManageThemesOrPluginsMayUseIt(): void
    {
        $this->publish([$this->item('theme', 'aurora', '1.0.0', self::themeZip('aurora', '1.0.0'))]);
        $this->createUser();
        $this->signIn($this->createUser('editor', 'editor@example.test'));

        self::assertSame(403, $this->visit('/admin/marketplace')->getStatusCode());
        self::assertSame(403, $this->post('/admin/marketplace/theme/aurora/install')->getStatusCode());
        self::assertSame(403, $this->post('/admin/marketplace/refresh')->getStatusCode());
        self::assertDirectoryDoesNotExist($this->themesDirectory() . '/aurora');
    }

    public function testAnUnreachableRegistryFallsBackToTheLastList(): void
    {
        $this->signIn($this->createUser());

        // Never downloaded: an empty page with the reason.
        $this->http->responses[self::REGISTRY] = new MarketplaceException('Could not reach registry.test (timed out).');
        $props = self::props($this->visit('/admin/marketplace'));
        self::assertSame([], $props['items']);
        self::assertSame('Could not reach registry.test (timed out).', $props['error']);

        $this->publish([$this->item('theme', 'aurora', '1.0.0', self::themeZip('aurora', '1.0.0'))]);
        $this->post('/admin/marketplace/refresh');
        self::assertCount(1, self::props($this->visit('/admin/marketplace'))['items']);

        // The registry goes away, or answers with something that is not a registry: the old list stays.
        $this->http->responses[self::REGISTRY] = '<html>Maintenance</html>';
        $this->post('/admin/marketplace/refresh');
        $props = self::props($this->visit('/admin/marketplace'));
        self::assertCount(1, $props['items']);
        self::assertSame('The marketplace registry is not valid JSON with an "items" list.', $props['error']);
        self::assertSame('error', $props['flash']['type'] ?? null);
    }

    public function testThePackageCommandBuildsZipsThatInstall(): void
    {
        $output = sys_get_temp_dir() . '/zenith-package-' . bin2hex(random_bytes(4));
        $source = $this->themesDirectory() . '/night';
        mkdir($source . '/.git');
        file_put_contents($source . '/.git/HEAD', 'ref: refs/heads/main');

        try {
            $package = PackageBuilder::build($source, $output);
            self::assertSame('theme', $package['type']);
            self::assertSame('night', $package['name']);
            self::assertSame('1.0.0', $package['version']);
            self::assertSame('night-1.0.0.zip', basename($package['file']));
            self::assertSame(hash_file('sha256', $package['file']), $package['sha256']);

            $zip = new ZipArchive();
            self::assertTrue($zip->open($package['file']));
            $names = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $names[] = (string) $zip->getNameIndex($i);
            }
            $zip->close();
            self::assertSame(['night/', 'night/assets/night.css', 'night/templates/layout.html.twig', 'night/theme.json'], $names);

            // Building again gives the same bytes, so the checksum stays the same.
            self::assertSame($package['sha256'], PackageBuilder::build($source, $output)['sha256']);

            PackageInstaller::unpack($package['file'], $output . '/unpacked/night', 'theme');
            self::assertFileEquals($source . '/assets/night.css', $output . '/unpacked/night/assets/night.css');

            // Themes with PHP are not packed.
            file_put_contents($source . '/assets/x.php', '<?php');
            $this->expectException(MarketplaceException::class);
            $this->expectExceptionMessage('Themes may not contain PHP files ("assets/x.php").');
            PackageBuilder::build($source, $output);
        } finally {
            Package::deleteDirectory($output);
        }
    }

    /**
     * Serve a registry with these entries.
     *
     * @param list<array<string, mixed>> $items
     */
    private function publish(array $items): void
    {
        $this->http->responses[self::REGISTRY] = (string) json_encode(['schema' => 1, 'items' => $items]);
    }

    /**
     * A registry entry, with its zip served at its download address.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function item(string $type, string $name, string $version, string $zip, array $overrides = []): array
    {
        $download = sprintf('https://downloads.test/%s-%s.zip', $name, $version);
        $this->http->responses[$download] = $zip;

        return $overrides + [
            'type' => $type,
            'name' => $name,
            'title' => ucfirst($name),
            'description' => 'A test ' . $type . '.',
            'author' => 'Tester',
            'version' => $version,
            'zenith' => '0.1.0',
            'download' => $download,
            'sha256' => hash('sha256', $zip),
        ];
    }

    private static function themeZip(string $name, string $version, bool $inFolder = true, string $css = 'body { color: navy; }', string $parent = 'default'): string
    {
        $prefix = $inFolder ? $name . '/' : '';

        return self::zip([
            $prefix . 'theme.json' => (string) json_encode(['title' => ucfirst($name), 'version' => $version, 'author' => 'Tester', 'parent' => $parent]),
            $prefix . 'assets/' . $name . '.css' => $css,
            $prefix . 'templates/layout.html.twig' => "{% extends '@theme-" . $parent . "/layout.html.twig' %}\n{% block styles %}{{ parent() }}<link rel=\"stylesheet\" href=\"{{ theme_asset('" . $name . ".css') }}\">{% endblock %}\n",
            $prefix . '.git/config' => '[core]',
        ]);
    }

    private static function pluginZip(string $name, string $version): string
    {
        $class = ucfirst($name) . 'Plugin';
        $namespace = 'Marketplace' . ucfirst($name);

        return self::zip([
            $name . '/plugin.json' => (string) json_encode([
                'title' => ucfirst($name),
                'version' => $version,
                'author' => 'Tester',
                'class' => $namespace . '\\' . $class,
                'autoload' => ['psr-4' => [$namespace . '\\' => 'src/']],
            ]),
            $name . '/src/' . $class . '.php' => "<?php\n\nnamespace " . $namespace . ";\n\nuse Zenith\\Extension\\Plugins\\Plugin;\n\nfinal class " . $class . " extends Plugin\n{\n}\n",
        ]);
    }

    /** @param array<string, string|null> $files Null makes a symbolic link. */
    private static function zip(array $files): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'zenith-zip');
        $zip = new ZipArchive();
        self::assertTrue($zip->open($path, ZipArchive::OVERWRITE));
        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents ?? '/etc/passwd');
            if ($contents === null) {
                $zip->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, (0120777 << 16));
            }
        }
        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    /** @return array<string, mixed> */
    private static function props(ResponseInterface $response): array
    {
        $props = self::json($response)['props'] ?? null;
        self::assertIsArray($props);

        /** @var array<string, mixed> $props */
        return $props;
    }

    private function themesDirectory(): string
    {
        return $this->service(ThemeManager::class)->directory();
    }

    private function pluginsDirectory(): string
    {
        return $this->service(PluginManager::class)->directory();
    }

    private function workDirectory(): string
    {
        return dirname(__DIR__, 2) . '/var/marketplace';
    }
}
