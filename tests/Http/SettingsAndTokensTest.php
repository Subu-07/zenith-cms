<?php

declare(strict_types=1);

namespace Zenith\Tests\Http;

use Zenith\Domain\Content\Post;
use Zenith\Domain\Users\ApiToken;
use Zenith\Tests\TestCase;

final class SettingsAndTokensTest extends TestCase
{
    public function testAdministratorsChangeTheSiteSettings(): void
    {
        $this->signIn($this->createUser());

        $page = self::json($this->visit('/admin/settings'));
        self::assertSame('Settings/Index', $page['component']);
        self::assertSame(['name' => 'Zenith CMS', 'tagline' => '', 'posts_per_page' => 10], $page['props']['settings'] ?? null);

        $invalid = $this->post('/admin/settings', ['name' => '', 'tagline' => 'x', 'posts_per_page' => '0']);
        self::assertSame(422, $invalid->getStatusCode());
        self::assertSame(['name', 'posts_per_page'], array_keys(self::json($invalid)['errors'] ?? []));

        $saved = $this->post('/admin/settings', ['name' => 'My Blog', 'tagline' => 'Notes & ideas', 'posts_per_page' => '2']);
        self::assertSame('/admin/settings', self::json($saved)['redirect'] ?? null);

        for ($i = 1; $i <= 3; ++$i) {
            $post = new Post();
            $post->forceFill(['type' => Post::TYPE_POST, 'title' => 'Post ' . $i, 'slug' => 'post-' . $i, 'status' => Post::STATUS_PUBLISHED, 'published_at' => Post::now()->modify(sprintf('-%d hours', 4 - $i))])->save();
        }
        $home = (string) $this->request('GET', '/')->getBody();

        self::assertStringContainsString('<title>My Blog</title>', $home);
        self::assertStringContainsString('Notes &amp; ideas', $home);
        self::assertStringContainsString('<meta name="description" content="Notes &amp; ideas">', $home);
        self::assertStringContainsString('Post 3', $home);
        self::assertStringContainsString('Post 2', $home);
        self::assertStringNotContainsString('Post 1<', $home);
        self::assertStringContainsString('<title>My Blog</title>', (string) $this->request('GET', '/feed.xml')->getBody());
    }

    public function testOnlyAdministratorsSeeSettings(): void
    {
        $this->createUser();
        $this->signIn($this->createUser('editor', 'editor@example.test'));

        self::assertSame(403, $this->visit('/admin/settings')->getStatusCode());
        self::assertSame(403, $this->post('/admin/settings', ['name' => 'Taken over', 'posts_per_page' => '5'])->getStatusCode());
    }

    public function testUsersManageTheirOwnApiTokens(): void
    {
        $user = $this->createUser('author', 'author@example.test');
        $this->signIn($user);

        self::assertSame(422, $this->post('/admin/profile/tokens', ['name' => ''])->getStatusCode());
        self::assertSame('/admin/profile', self::json($this->post('/admin/profile/tokens', ['name' => 'Website']))['redirect'] ?? null);

        $page = self::json($this->visit('/admin/profile'));
        $plain = $page['props']['newToken'] ?? null;
        self::assertIsString($plain);
        self::assertStringStartsWith('zen_', $plain);
        self::assertSame('Website', $page['props']['tokens'][0]['name'] ?? null);
        self::assertArrayNotHasKey('token_hash', $page['props']['tokens'][0]);
        self::assertSame(200, $this->request('GET', '/api/v1', ['Authorization' => 'Bearer ' . $plain])->getStatusCode());

        // The token is shown once.
        self::assertNull(self::json($this->visit('/admin/profile'))['props']['newToken'] ?? null);

        $id = $page['props']['tokens'][0]['id'];
        self::assertIsInt($id);
        $this->post('/admin/profile/tokens/' . $id . '/revoke');

        self::assertNull(ApiToken::find($id));
        self::assertSame(401, $this->request('GET', '/api/v1', ['Authorization' => 'Bearer ' . $plain])->getStatusCode());
    }

    public function testUsersCannotRevokeOtherUsersTokens(): void
    {
        $other = $this->createUser('editor', 'editor@example.test');
        $token = new ApiToken();
        $token->forceFill(['user_id' => $other->id, 'name' => 'Theirs', 'token_hash' => str_repeat('a', 64), 'prefix' => 'zen_aaaaaaaa'])->save();
        $this->signIn($this->createUser());

        $this->post('/admin/profile/tokens/' . $token->id . '/revoke');

        self::assertNotNull(ApiToken::find($token->id));
    }
}
