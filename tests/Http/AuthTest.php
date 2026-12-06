<?php

declare(strict_types=1);

namespace Zenith\Tests\Http;

use Zenith\Domain\Users\User;
use Zenith\Infrastructure\Session\ArraySession;
use Zenith\Infrastructure\Session\SessionInterface;
use Zenith\Tests\TestCase;

final class AuthTest extends TestCase
{
    public function testGuestsAreSentToTheSignInPage(): void
    {
        $response = $this->request('GET', '/admin');

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/admin/login', $response->getHeaderLine('Location'));
    }

    public function testClientVisitsOfGuestsGetAFullPageRedirect(): void
    {
        $response = $this->visit('/admin/users');

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('/admin/login', $response->getHeaderLine('X-Zira-Location'));
    }

    public function testTheSignInPageIsAnImpulsePage(): void
    {
        $response = $this->request('GET', '/admin/login');

        self::assertSame(200, $response->getStatusCode());
        $body = (string) $response->getBody();
        self::assertStringContainsString('id="zenith-admin"', $body);
        self::assertStringContainsString('Auth&#x2F;Login', $body);
        self::assertStringContainsString('noindex', $body);
    }

    public function testUsersSignInAndOut(): void
    {
        $user = $this->createUser();
        $session = $this->service(SessionInterface::class);
        self::assertInstanceOf(ArraySession::class, $session);
        $generation = $session->generation();

        $response = $this->post('/admin/login', ['email' => 'ADMIN@example.test ', 'password' => self::PASSWORD]);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['redirect' => '/admin'], self::json($response));
        self::assertGreaterThan($generation, $session->generation(), 'The session id must change on sign-in.');

        $page = self::json($this->visit('/admin'));
        self::assertSame('Dashboard', $page['component']);
        self::assertIsArray($page['props']);
        self::assertSame($user->id, $page['props']['auth']['user']['id']);
        self::assertArrayNotHasKey('password_hash', $page['props']['auth']['user']);
        self::assertNotNull(User::find($user->id)?->getAttribute('last_login_at'));

        self::assertSame(['redirect' => '/admin/login'], self::json($this->post('/admin/logout')));
        self::assertSame(409, $this->visit('/admin')->getStatusCode());
    }

    public function testWrongPasswordsAreRejectedWithoutSayingWhichPartWasWrong(): void
    {
        $this->createUser();

        $wrongPassword = $this->post('/admin/login', ['email' => 'admin@example.test', 'password' => 'nope-nope-nope']);
        $unknownEmail = $this->post('/admin/login', ['email' => 'nobody@example.test', 'password' => self::PASSWORD]);

        self::assertSame(422, $wrongPassword->getStatusCode());
        self::assertSame(422, $unknownEmail->getStatusCode());
        self::assertSame(self::json($wrongPassword)['errors'], self::json($unknownEmail)['errors']);
    }

    public function testEmptyFieldsAreReported(): void
    {
        $response = $this->post('/admin/login', ['email' => '', 'password' => '']);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['email', 'password'], array_keys((array) self::json($response)['errors']));
    }

    public function testDisabledUsersCannotSignIn(): void
    {
        $this->createUser('administrator', 'admin@example.test');
        $this->createUser('editor', 'disabled@example.test', User::STATUS_DISABLED);

        $response = $this->post('/admin/login', ['email' => 'disabled@example.test', 'password' => self::PASSWORD]);

        self::assertSame(422, $response->getStatusCode());
    }

    public function testRepeatedFailuresLockTheAccountOutForThatAddress(): void
    {
        $this->createUser();
        for ($i = 0; $i < 5; ++$i) {
            $this->post('/admin/login', ['email' => 'admin@example.test', 'password' => 'wrong-password']);
        }

        $response = $this->post('/admin/login', ['email' => 'admin@example.test', 'password' => self::PASSWORD]);

        self::assertSame(429, $response->getStatusCode());
        self::assertStringContainsString('Too many sign-in attempts', (string) self::json($response)['message']);
    }

    public function testFormsWithoutACsrfTokenAreRejected(): void
    {
        $this->createUser();

        $response = $this->request('POST', '/admin/login', [], ['email' => 'admin@example.test', 'password' => self::PASSWORD]);

        self::assertSame(403, $response->getStatusCode());
    }

    public function testSignedInUsersSkipTheSignInPage(): void
    {
        $this->signIn($this->createUser());

        self::assertSame(302, $this->request('GET', '/admin/login')->getStatusCode());
    }
}
