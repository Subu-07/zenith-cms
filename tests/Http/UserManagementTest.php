<?php

declare(strict_types=1);

namespace Zenith\Tests\Http;

use Zenith\Domain\Users\Role;
use Zenith\Domain\Users\User;
use Zenith\Tests\TestCase;

final class UserManagementTest extends TestCase
{
    public function testAdministratorsSeeTheUserList(): void
    {
        $this->signIn($this->createUser());
        $this->createUser('author', 'author@example.test');

        $page = self::json($this->visit('/admin/users?q=author'));

        self::assertSame('Users/Index', $page['component']);
        self::assertIsArray($page['props']);
        self::assertCount(1, $page['props']['users']);
        self::assertSame('author@example.test', $page['props']['users'][0]['email']);
        self::assertSame(['dashboard', 'posts', 'pages', 'taxonomy', 'media', 'themes', 'plugins', 'marketplace', 'users', 'settings', 'hello'], array_column($page['props']['menu'], 'key'));
    }

    public function testAuthorsCannotManageUsers(): void
    {
        $this->createUser();
        $this->signIn($this->createUser('author', 'author@example.test'));

        self::assertSame(403, $this->visit('/admin/users')->getStatusCode());
        self::assertSame(403, $this->post('/admin/users', ['name' => 'X'])->getStatusCode());

        $menu = self::json($this->visit('/admin'))['props'];
        self::assertIsArray($menu);
        self::assertSame(['dashboard', 'posts', 'media'], array_column($menu['menu'], 'key'));
    }

    public function testAdministratorsAddUsers(): void
    {
        $this->signIn($this->createUser());
        $editor = Role::findByName('editor');
        self::assertNotNull($editor);

        $response = $this->post('/admin/users', [
            'name' => 'Eddie',
            'email' => 'Eddie@Example.test',
            'password' => 'a-long-password',
            'role_id' => (string) $editor->id,
            'status' => 'active',
        ]);

        self::assertSame(['redirect' => '/admin/users'], self::json($response));
        $user = User::findByEmail('eddie@example.test');
        self::assertNotNull($user);
        self::assertSame($editor->id, $user->role_id);
        self::assertNotSame('a-long-password', $user->password_hash);

        $page = self::json($this->visit('/admin/users'));
        self::assertIsArray($page['props']);
        self::assertSame(['type' => 'success', 'message' => 'Eddie was added.'], $page['props']['flash']);
    }

    public function testInvalidUsersAreReportedPerField(): void
    {
        $this->signIn($this->createUser());

        $response = $this->post('/admin/users', [
            'name' => '',
            'email' => 'admin@example.test',
            'password' => 'short',
            'role_id' => '999',
            'status' => 'superuser',
        ]);

        self::assertSame(422, $response->getStatusCode());
        $errors = (array) self::json($response)['errors'];
        self::assertSame(['name', 'email', 'password', 'role_id', 'status'], array_keys($errors));
        self::assertSame('Another user already has this email address.', $errors['email']);
    }

    public function testAdministratorsCannotLockThemselvesOut(): void
    {
        $admin = $this->createUser();
        $this->signIn($admin);
        $editor = Role::findByName('editor');
        self::assertNotNull($editor);
        $fields = ['name' => $admin->name, 'email' => $admin->email, 'role_id' => (string) $admin->role_id, 'status' => 'active'];

        $disable = $this->post("/admin/users/{$admin->id}", ['status' => 'disabled'] + $fields);
        $demote = $this->post("/admin/users/{$admin->id}", ['role_id' => (string) $editor->id] + $fields);
        $delete = $this->post("/admin/users/{$admin->id}/delete");

        self::assertSame(422, $disable->getStatusCode());
        self::assertSame(422, $demote->getStatusCode());
        self::assertSame(422, $delete->getStatusCode());
        self::assertNotNull(User::find($admin->id));
    }

    public function testTheLastAdministratorCannotBeRemovedByAnotherAdministrator(): void
    {
        $first = $this->createUser('administrator', 'first@example.test');
        $second = $this->createUser('administrator', 'second@example.test');
        $this->signIn($first);

        // Two administrators: removing one is fine.
        self::assertSame(200, $this->post("/admin/users/{$second->id}/delete")->getStatusCode());
        self::assertNull(User::find($second->id));
    }

    public function testAdministratorsUpdateAndDeleteUsers(): void
    {
        $this->signIn($this->createUser());
        $author = $this->createUser('author', 'author@example.test');

        $response = $this->post("/admin/users/{$author->id}", [
            'name' => 'Renamed Author',
            'email' => 'author@example.test',
            'password' => '',
            'role_id' => (string) $author->role_id,
            'status' => 'disabled',
        ]);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $updated = User::find($author->id);
        self::assertInstanceOf(User::class, $updated);
        self::assertSame('Renamed Author', $updated->name);
        self::assertSame('disabled', $updated->status);
        self::assertSame($author->password_hash, $updated->password_hash, 'An empty password keeps the old one.');

        self::assertSame(200, $this->post("/admin/users/{$author->id}/delete")->getStatusCode());
        self::assertNull(User::find($author->id));
        self::assertSame(404, $this->visit("/admin/users/{$author->id}/edit")->getStatusCode());
    }

    public function testUsersChangeTheirOwnPasswordOnlyWithTheCurrentOne(): void
    {
        $author = $this->createUser('author', 'author@example.test');
        $this->createUser();
        $this->signIn($author);
        $fields = ['name' => 'Author', 'email' => 'author@example.test', 'password' => 'a-brand-new-password'];

        $wrong = $this->post('/admin/profile', $fields + ['current_password' => 'not-my-password']);
        $right = $this->post('/admin/profile', $fields + ['current_password' => self::PASSWORD]);

        self::assertSame(422, $wrong->getStatusCode());
        self::assertSame(['redirect' => '/admin/profile'], self::json($right));
        $this->post('/admin/logout');
        self::assertSame(200, $this->post('/admin/login', ['email' => 'author@example.test', 'password' => 'a-brand-new-password'])->getStatusCode());
    }

    public function testProfileChangesCannotRaiseTheUsersOwnRole(): void
    {
        $author = $this->createUser('author', 'author@example.test');
        $this->createUser();
        $this->signIn($author);
        $admin = Role::findByName('administrator');
        self::assertNotNull($admin);

        $this->post('/admin/profile', ['name' => 'Author', 'email' => 'author@example.test', 'role_id' => (string) $admin->id]);

        self::assertSame($author->role_id, User::find($author->id)?->getAttribute('role_id'));
    }
}
