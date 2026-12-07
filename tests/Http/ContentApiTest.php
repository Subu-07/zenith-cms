<?php

declare(strict_types=1);

namespace Zenith\Tests\Http;

use Psr\Http\Message\ResponseInterface;
use Zenith\Domain\Content\Post;
use Zenith\Domain\Content\Term;
use Zenith\Domain\Content\TermService;
use Zenith\Domain\Users\ApiToken;
use Zenith\Domain\Users\ApiTokenService;
use Zenith\Domain\Users\User;
use Zenith\Tests\TestCase;

final class ContentApiTest extends TestCase
{
    public function testTheIndexListsTheEndpoints(): void
    {
        $data = self::json($this->api('/api/v1'));

        self::assertSame('v1', $data['version']);
        self::assertFalse($data['authenticated']);
        self::assertIsArray($data['endpoints']);
        self::assertSame('http://localhost:8080/api/v1/posts', $data['endpoints']['posts']);
    }

    public function testAnonymousClientsSeeOnlyPublishedContent(): void
    {
        $this->content('Live post', status: Post::STATUS_PUBLISHED, extra: ['body' => '<p>Hello <a href="/about">us</a> <a href="https://x.test/a">x</a></p><img src="/uploads/a.png" alt="">', 'excerpt' => 'Short']);
        $this->content('Draft post');
        $this->content('Future post', status: Post::STATUS_PUBLISHED, publishedAt: '+1 day');
        $this->content('About', type: Post::TYPE_PAGE, status: Post::STATUS_PUBLISHED);

        $response = $this->api('/api/v1/posts');
        $data = self::json($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame('public, max-age=60', $response->getHeaderLine('Cache-Control'));
        self::assertSame(['Live post'], self::titles($data));
        self::assertSame(['page' => 1, 'per_page' => 10, 'total' => 1, 'last_page' => 1], $data['meta']);
        self::assertIsArray($data['data']);
        $post = $data['data'][0];
        self::assertIsArray($post);
        self::assertSame('live-post', $post['slug']);
        self::assertSame('http://localhost:8080/blog/live-post', $post['url']);
        self::assertSame('<p>Hello <a href="http://localhost:8080/about">us</a> <a href="https://x.test/a">x</a></p><img src="http://localhost:8080/uploads/a.png" alt="">', $post['body']);
        self::assertStringContainsString('Authorization', $response->getHeaderLine('Vary'));
        self::assertSame('Short', $post['excerpt']);
        self::assertSame([], $post['categories']);

        self::assertSame(['About'], self::titles(self::json($this->api('/api/v1/pages'))));
        self::assertSame(200, $this->api('/api/v1/posts/live-post')->getStatusCode());
        self::assertSame(404, $this->api('/api/v1/posts/draft-post')->getStatusCode());
        self::assertSame(404, $this->api('/api/v1/posts/future-post')->getStatusCode());
        self::assertSame(404, $this->api('/api/v1/posts/about')->getStatusCode());
    }

    public function testErrorsAreJson(): void
    {
        $missing = $this->api('/api/v1/posts/missing');
        $unknown = $this->api('/api/v1/nothing/here');
        $write = $this->request('POST', '/api/v1/posts');

        self::assertSame(404, $missing->getStatusCode());
        self::assertSame(404, self::json($missing)['error']['status'] ?? null);
        self::assertSame(404, $unknown->getStatusCode());
        self::assertArrayHasKey('error', self::json($unknown));
        self::assertSame(405, $write->getStatusCode());
        self::assertArrayHasKey('error', self::json($write));
        self::assertSame(400, $this->api('/api/v1/posts?status=deleted')->getStatusCode());
    }

    public function testListsArePaginatedAndFiltered(): void
    {
        for ($i = 1; $i <= 12; ++$i) {
            $this->content(sprintf('Post %02d', $i), status: Post::STATUS_PUBLISHED, publishedAt: sprintf('-%d hours', 13 - $i));
        }
        $tagged = $this->content('Tagged entry', status: Post::STATUS_PUBLISHED, publishedAt: '-1 day');
        $category = new Term();
        $category->forceFill(['taxonomy' => Term::CATEGORY, 'name' => 'Guides', 'slug' => 'guides'])->save();
        $this->service(TermService::class)->sync($tagged, [$category->id], ['Deep Dive']);

        $second = self::json($this->api('/api/v1/posts?per_page=5&page=2'));

        self::assertSame(['Post 07', 'Post 06', 'Post 05', 'Post 04', 'Post 03'], self::titles($second));
        self::assertSame(['page' => 2, 'per_page' => 5, 'total' => 13, 'last_page' => 3], $second['meta']);
        self::assertSame(['prev' => '/api/v1/posts?per_page=5&page=1', 'next' => '/api/v1/posts?per_page=5&page=3'], $second['links']);
        self::assertSame(['Tagged entry'], self::titles(self::json($this->api('/api/v1/posts?category=guides'))));
        self::assertSame(['Tagged entry'], self::titles(self::json($this->api('/api/v1/posts?tag=deep-dive'))));
        self::assertSame([], self::titles(self::json($this->api('/api/v1/posts?tag=missing'))));
        self::assertSame(['Post 09', 'Post 08'], self::titles(self::json($this->api('/api/v1/posts?search=Post+0&per_page=2'))));

        $single = self::json($this->api('/api/v1/posts/tagged-entry'))['data'];
        self::assertIsArray($single);
        self::assertSame([['id' => $category->id, 'name' => 'Guides', 'slug' => 'guides', 'url' => 'http://localhost:8080/category/guides']], $single['categories']);
    }

    public function testTermsCountOnlyPublishedPosts(): void
    {
        $live = $this->content('Live', status: Post::STATUS_PUBLISHED);
        $draft = $this->content('Draft');
        $category = new Term();
        $category->forceFill(['taxonomy' => Term::CATEGORY, 'name' => 'News', 'slug' => 'news'])->save();
        $this->service(TermService::class)->sync($live, [$category->id], []);
        $this->service(TermService::class)->sync($draft, [$category->id], []);

        $categories = self::json($this->api('/api/v1/categories'))['data'];
        $news = self::json($this->api('/api/v1/categories/news'))['data'];

        self::assertIsArray($categories);
        self::assertCount(1, $categories);
        self::assertIsArray($news);
        self::assertSame(1, $news['count']);
        self::assertSame([], self::json($this->api('/api/v1/tags'))['data']);
        self::assertSame(404, $this->api('/api/v1/tags/news')->getStatusCode());
    }

    public function testTokensShowDraftsTheirUserMayEdit(): void
    {
        $author = $this->createUser('author', 'author@example.test');
        $other = $this->createUser('author', 'other@example.test');
        $this->content('Mine', extra: ['author_id' => $author->id]);
        $this->content('Theirs', extra: ['author_id' => $other->id]);
        $token = $this->token($author);

        self::assertSame(401, $this->api('/api/v1/posts?status=draft')->getStatusCode());

        $response = $this->api('/api/v1/posts?status=draft', $token);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame(['Mine'], self::titles(self::json($response)));
        self::assertSame(200, $this->api('/api/v1/posts/mine', $token)->getStatusCode());
        self::assertSame(404, $this->api('/api/v1/posts/theirs', $token)->getStatusCode());

        $admin = $this->token($this->createUser());
        self::assertSame(['Theirs', 'Mine'], self::titles(self::json($this->api('/api/v1/posts?status=any', $admin))));
    }

    public function testBadTokensAreRefused(): void
    {
        $wrong = $this->api('/api/v1/posts', 'zen_' . str_repeat('0', 40));
        $malformed = $this->request('GET', '/api/v1/posts', ['Authorization' => 'Token abc']);

        self::assertSame(401, $wrong->getStatusCode());
        self::assertStringContainsString('Bearer', $wrong->getHeaderLine('WWW-Authenticate'));
        self::assertSame(401, $malformed->getStatusCode());
    }

    public function testTokensOfSuspendedUsersStopWorking(): void
    {
        $user = $this->createUser('editor', 'editor@example.test');
        $token = $this->token($user);
        self::assertTrue(self::json($this->api('/api/v1', $token))['authenticated']);

        $user->forceFill(['status' => User::STATUS_DISABLED])->save();

        self::assertSame(401, $this->api('/api/v1', $token)->getStatusCode());
    }

    public function testTokensAreStoredHashedAndCanBeRevoked(): void
    {
        $user = $this->createUser();
        $tokens = $this->service(ApiTokenService::class);
        ['token' => $record, 'plain' => $plain] = $tokens->create($user, 'Website');

        self::assertMatchesRegularExpression('/^zen_[0-9a-f]{40}$/', $plain);
        self::assertSame(hash('sha256', $plain), $record->token_hash);
        self::assertSame(substr($plain, 0, 12), $record->prefix);
        self::assertSame(200, $this->api('/api/v1', $plain)->getStatusCode());
        self::assertNotNull(ApiToken::find($record->id)?->last_used_at);

        $tokens->revoke($record);

        self::assertSame(401, $this->api('/api/v1', $plain)->getStatusCode());
    }

    public function testTheMediaLibraryNeedsAToken(): void
    {
        $admin = $this->token($this->createUser());

        self::assertSame(401, $this->api('/api/v1/media')->getStatusCode());
        self::assertSame(['data' => [], 'meta' => ['page' => 1, 'per_page' => 20, 'total' => 0, 'last_page' => 1], 'links' => ['prev' => null, 'next' => null]], self::json($this->api('/api/v1/media', $admin)));
        self::assertSame(404, $this->api('/api/v1/media/99', $admin)->getStatusCode());
    }

    public function testPreflightRequestsGetCorsHeaders(): void
    {
        $response = $this->request('OPTIONS', '/api/v1/posts', ['Origin' => 'https://app.example', 'Access-Control-Request-Method' => 'GET']);
        $get = $this->request('GET', '/api/v1/posts', ['Origin' => 'https://app.example']);

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('*', $response->getHeaderLine('Access-Control-Allow-Origin'));
        self::assertStringContainsString('Authorization', $response->getHeaderLine('Access-Control-Allow-Headers'));
        self::assertSame('*', $get->getHeaderLine('Access-Control-Allow-Origin'));
    }

    private function api(string $uri, ?string $token = null): ResponseInterface
    {
        return $this->request('GET', $uri, $token === null ? ['Accept' => 'application/json'] : ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . $token]);
    }

    private function token(User $user): string
    {
        return $this->service(ApiTokenService::class)->create($user, 'Test')['plain'];
    }

    /**
     * @param array<string, mixed> $data
     * @return list<mixed>
     */
    private static function titles(array $data): array
    {
        self::assertIsArray($data['data']);

        return array_values(array_map(static fn (mixed $item): mixed => is_array($item) ? $item['title'] : null, $data['data']));
    }

    /** @param array<string, mixed> $extra */
    private function content(string $title, string $type = Post::TYPE_POST, string $status = Post::STATUS_DRAFT, string $publishedAt = '-1 hour', array $extra = []): Post
    {
        $post = new Post();
        $post->forceFill([
            'type' => $type,
            'title' => $title,
            'slug' => trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-'),
            'status' => $status,
            'published_at' => $status === Post::STATUS_PUBLISHED ? Post::now()->modify($publishedAt) : null,
            ...$extra,
        ])->save();

        return $post;
    }
}
