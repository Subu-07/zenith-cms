<?php

declare(strict_types=1);

namespace Zenith\Tests\Http;

use Zenith\Domain\Settings\Settings;
use Zenith\Domain\Settings\SiteSettings;
use Zenith\Domain\Users\User;
use Zenith\Infrastructure\Install\Installer;
use Zenith\Tests\TestCase;
use ZiraPHP\Security\Csrf\CsrfTokenManager;

final class InstallerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // A fresh site: no users and no "installed" marker.
        $this->service(Settings::class)->forget(Installer::INSTALLED);
    }

    public function testAFreshSiteLeadsToTheInstaller(): void
    {
        $home = $this->request('GET', '/');
        $admin = $this->request('GET', '/admin/login');

        self::assertSame(302, $home->getStatusCode());
        self::assertSame('/install', $home->getHeaderLine('Location'));
        self::assertSame('/install', $admin->getHeaderLine('Location'));
        self::assertSame(200, $this->request('GET', '/api/health')->getStatusCode());

        $page = $this->request('GET', '/install');
        $html = (string) $page->getBody();
        self::assertSame(200, $page->getStatusCode());
        self::assertSame('no-store', $page->getHeaderLine('Cache-Control'));
        self::assertStringContainsString('Install Zenith CMS', $html);
        self::assertStringContainsString('Database connection (sqlite)', $html);
        self::assertStringContainsString('name="_token"', $html);
    }

    public function testTheInstallerCreatesTheAdministrator(): void
    {
        $this->requireBuiltAssets();

        $response = $this->install([
            'site_name' => 'My New Site',
            'name' => 'Ada',
            'email' => 'ada@example.test',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ]);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertStringContainsString('Zenith CMS is installed', (string) $response->getBody());
        $user = User::query()->where('email', 'ada@example.test')->first();
        self::assertInstanceOf(User::class, $user);
        self::assertSame('administrator', $user->roleModel()?->name);
        self::assertSame('My New Site', $this->service(SiteSettings::class)->name());

        // The installer is gone and the site works.
        self::assertSame(404, $this->request('GET', '/install')->getStatusCode());
        self::assertSame(404, $this->install(['site_name' => 'Again'])->getStatusCode());
        self::assertSame(200, $this->request('GET', '/')->getStatusCode());
        $this->signIn($user);
    }

    public function testInvalidInputIsShownAgain(): void
    {
        $this->requireBuiltAssets();

        $mismatch = $this->install(['site_name' => 'Site', 'name' => 'Ada', 'email' => 'ada@example.test', 'password' => self::PASSWORD, 'password_confirmation' => 'different']);
        $invalid = $this->install(['site_name' => 'Site', 'name' => 'Ada', 'email' => 'not-an-email', 'password' => 'short', 'password_confirmation' => 'short']);

        self::assertSame(422, $mismatch->getStatusCode());
        self::assertStringContainsString('The passwords do not match.', (string) $mismatch->getBody());
        self::assertSame(422, $invalid->getStatusCode());
        self::assertStringContainsString('id="email-error"', (string) $invalid->getBody());
        self::assertStringContainsString('value="not-an-email"', (string) $invalid->getBody());
        self::assertSame(0, User::query()->count());
    }

    public function testSitesWithUsersCountAsInstalled(): void
    {
        $this->createUser();

        self::assertSame(404, $this->request('GET', '/install')->getStatusCode());
        self::assertNotNull($this->service(Settings::class)->get(Installer::INSTALLED));
    }

    /** @param array<string, string> $fields */
    private function install(array $fields): \Psr\Http\Message\ResponseInterface
    {
        return $this->request('POST', '/install', [], [
            '_token' => $this->service(CsrfTokenManager::class)->getToken(),
            ...$fields,
        ]);
    }

    private function requireBuiltAssets(): void
    {
        if (!is_file(dirname(__DIR__, 2) . '/public/build/assets/admin.js')) {
            self::markTestSkipped('The admin panel is not built (npm run build), so the installer refuses to run.');
        }
    }
}
