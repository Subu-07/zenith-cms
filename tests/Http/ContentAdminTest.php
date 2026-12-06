<?php

declare(strict_types=1);

namespace Zenith\Tests\Http;

use Zenith\Domain\Content\Post;
use Zenith\Domain\Content\Revision;
use Zenith\Domain\Content\Term;
use Zenith\Domain\Users\User;
use Zenith\Tests\TestCase;

final class ContentAdminTest extends TestCase
{
    public function testEditorsWriteAndPublishPosts(): void
    {
        $this->signIn($this->createUser('editor', 'editor@example.test'));
        $news = $this->category('News');

        $response = $this->post('/admin/posts', [
            'title' => 'Hello, Wörld!',
            'body' => '<p>First <strong>post</strong></p>',
            'status' => 'published',
            'categories' => [(string) $news->id],
            'tags' => ['PHP', 'Release Notes', 'php'],
        ]);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $post = Post::query()->where('slug', 'hello-world')->first();
        self::assertInstanceOf(Post::class, $post);
        self::assertSame(['redirect' => "/admin/posts/{$post->id}/edit"], self::json($response));
        self::assertSame(Post::STATE_PUBLISHED, $post->state());
        self::assertNotNull($post->published_at);

        $page = self::json($this->visit("/admin/posts/{$post->id}/edit"));
        self::assertSame('Content/Edit', $page['component']);
        self::assertIsArray($page['props']);
        self::assertSame([$news->id], $page['props']['post']['categories']);
        self::assertSame(['PHP', 'Release Notes'], $page['props']['post']['tags'], 'Tags with the same slug are one tag.');
    }

    public function testSlugsAreMadeUniqueOrRejectedWhenTaken(): void
    {
        $this->signIn($this->createUser());

        $this->post('/admin/posts', ['title' => 'Same title']);
        $this->post('/admin/posts', ['title' => 'Same title']);
        $taken = $this->post('/admin/posts', ['title' => 'Other', 'slug' => 'same-title']);
        $invalid = $this->post('/admin/posts', ['title' => 'Other', 'slug' => 'Not a slug!']);

        $slugs = array_map(static fn (Post $p): string => $p->slug, Post::query()->orderBy('id')->get());
        self::assertSame(['same-title', 'same-title-2'], $slugs);
        self::assertSame(422, $taken->getStatusCode());
        self::assertSame(422, $invalid->getStatusCode());
    }

    public function testPagesCannotTakeTheSitesOwnAddresses(): void
    {
        $this->signIn($this->createUser());

        $response = $this->post('/admin/pages', ['title' => 'Admin', 'slug' => 'admin']);
        $automatic = $this->post('/admin/pages', ['title' => 'Blog']);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(200, $automatic->getStatusCode());
        self::assertSame('blog-2', Post::query()->where('type', 'page')->first()?->getAttribute('slug'));
    }

    public function testScriptsAreRemovedFromTheBody(): void
    {
        $this->signIn($this->createUser());

        $this->post('/admin/posts', [
            'title' => 'XSS',
            'body' => '<p onclick="steal()">Hi<script>alert(1)</script></p><a href="javascript:alert(1)">x</a><img src="x" onerror="alert(1)"><h1>Big</h1>',
        ]);

        $body = (string) Post::query()->first()?->getAttribute('body');
        self::assertStringNotContainsString('script', $body);
        self::assertStringNotContainsString('onclick', $body);
        self::assertStringNotContainsString('onerror', $body);
        self::assertStringNotContainsString('javascript:', $body);
        self::assertStringContainsString('<h2>Big</h2>', $body);
    }

    public function testAuthorsWriteDraftsButSeeAndEditOnlyTheirOwnPosts(): void
    {
        $editor = $this->createUser('editor', 'editor@example.test');
        $author = $this->createUser('author', 'author@example.test');
        $theirs = $this->createPost($editor, 'Editor post');
        $this->signIn($author);

        $this->post('/admin/posts', ['title' => 'My draft']);
        $list = self::json($this->visit('/admin/posts'));

        self::assertIsArray($list['props']);
        self::assertSame(['My draft'], array_column($list['props']['items'], 'title'));
        self::assertSame(403, $this->visit("/admin/posts/{$theirs->id}/edit")->getStatusCode());
        self::assertSame(403, $this->post("/admin/posts/{$theirs->id}", ['title' => 'Hijacked'])->getStatusCode());
        self::assertSame(403, $this->visit('/admin/pages')->getStatusCode());
        self::assertSame('Editor post', Post::find($theirs->id)?->getAttribute('title'));
    }

    public function testAuthorsDeleteTheirDraftsButNotTheirPublishedPosts(): void
    {
        $author = $this->createUser('author', 'author@example.test');
        $draft = $this->createPost($author, 'Draft');
        $live = $this->createPost($author, 'Live', Post::STATUS_PUBLISHED);
        $this->signIn($author);

        self::assertSame(403, $this->post("/admin/posts/{$live->id}/delete")->getStatusCode());
        self::assertSame(200, $this->post("/admin/posts/{$draft->id}/delete")->getStatusCode());
        self::assertNull(Post::find($draft->id));
        self::assertNotNull(Post::find($live->id));
    }

    public function testUsersWithoutPublishPermissionCannotPublish(): void
    {
        $this->createUser();
        // A custom role that may write but not publish.
        $role = new \Zenith\Domain\Users\Role();
        $role->forceFill(['name' => 'contributor', 'label' => 'Contributor', 'permissions' => ['admin.access', 'posts.create']])->save();
        $this->signIn($this->createUser('contributor', 'contributor@example.test'));

        $response = $this->post('/admin/posts', ['title' => 'Sneaky', 'status' => 'published']);

        self::assertSame(422, $response->getStatusCode());
        self::assertArrayHasKey('status', (array) self::json($response)['errors']);
        self::assertSame(0, Post::query()->count());
    }

    public function testEditsKeepRevisionsThatCanBeRestored(): void
    {
        $this->signIn($this->createUser());
        $this->post('/admin/posts', ['title' => 'Version 1', 'body' => '<p>One</p>']);
        $post = Post::query()->first();
        self::assertInstanceOf(Post::class, $post);

        $this->post("/admin/posts/{$post->id}", ['title' => 'Version 2', 'slug' => $post->slug, 'body' => '<p>Two</p>']);
        // Saving without changes to title, excerpt or body adds no revision.
        $this->post("/admin/posts/{$post->id}", ['title' => 'Version 2', 'slug' => $post->slug, 'body' => '<p>Two</p>', 'seo_title' => 'SEO']);

        $revisions = Revision::query()->where('post_id', $post->id)->get();
        self::assertCount(1, $revisions);
        self::assertSame('Version 1', $revisions[0]->title);

        $response = $this->post("/admin/posts/{$post->id}/revisions/{$revisions[0]->id}/restore");

        self::assertSame(200, $response->getStatusCode());
        $restored = Post::find($post->id);
        self::assertInstanceOf(Post::class, $restored);
        self::assertSame('Version 1', $restored->title);
        self::assertSame('<p>One</p>', $restored->body);
        self::assertSame(2, Revision::query()->where('post_id', $post->id)->count(), 'Restoring keeps the replaced version.');
    }

    public function testScheduledPostsShowAsScheduled(): void
    {
        $this->signIn($this->createUser());

        $this->post('/admin/posts', ['title' => 'Later', 'status' => 'published', 'published_at' => '2999-01-01T09:00:00+02:00']);

        $post = Post::query()->first();
        self::assertInstanceOf(Post::class, $post);
        self::assertSame(Post::STATE_SCHEDULED, $post->state());
        self::assertSame('2999-01-01 07:00:00', $post->getRawAttribute('published_at'), 'Dates are stored in UTC.');

        $list = self::json($this->visit('/admin/posts?state=scheduled'));
        self::assertIsArray($list['props']);
        self::assertSame(1, $list['props']['counts']['scheduled']);
        self::assertSame(['Later'], array_column($list['props']['items'], 'title'));
    }

    public function testDraftsCanBePreviewedOnlyByTheirEditors(): void
    {
        $editor = $this->createUser('editor', 'editor@example.test');
        $draft = $this->createPost($editor, 'Secret draft');

        self::assertSame(404, $this->request('GET', '/blog/secret-draft')->getStatusCode());

        $this->signIn($editor);
        $preview = $this->request('GET', "/admin/posts/{$draft->id}/preview");

        self::assertSame(200, $preview->getStatusCode());
        self::assertStringContainsString('Secret draft', (string) $preview->getBody());
        self::assertStringContainsString('noindex', (string) $preview->getBody());
        self::assertSame('no-store', $preview->getHeaderLine('Cache-Control'));
    }

    public function testAdministratorsManageCategoriesAndTags(): void
    {
        $this->signIn($this->createUser());

        $created = $this->post('/admin/taxonomy', ['taxonomy' => 'category', 'name' => 'Product News']);
        $duplicate = $this->post('/admin/taxonomy', ['taxonomy' => 'category', 'name' => 'Product news']);

        self::assertSame(['redirect' => '/admin/taxonomy?tab=category'], self::json($created));
        self::assertSame(422, $duplicate->getStatusCode());
        $term = Term::findBySlug('category', 'product-news');
        self::assertInstanceOf(Term::class, $term);

        $this->post("/admin/taxonomy/{$term->id}", ['name' => 'Announcements', 'slug' => 'announcements']);
        self::assertSame('Announcements', Term::find($term->id)?->getAttribute('name'));

        $this->post("/admin/taxonomy/{$term->id}/delete");
        self::assertNull(Term::find($term->id));
    }

    public function testAuthorsCannotManageTaxonomies(): void
    {
        $this->createUser();
        $this->signIn($this->createUser('author', 'author@example.test'));

        self::assertSame(403, $this->visit('/admin/taxonomy')->getStatusCode());
        self::assertSame(403, $this->post('/admin/taxonomy', ['taxonomy' => 'tag', 'name' => 'x'])->getStatusCode());
    }

    public function testDeletingAnAuthorKeepsTheirPosts(): void
    {
        $this->signIn($this->createUser());
        $author = $this->createUser('author', 'author@example.test');
        $post = $this->createPost($author, 'Orphan', Post::STATUS_PUBLISHED);

        $this->post("/admin/users/{$author->id}/delete");

        $kept = Post::find($post->id);
        self::assertInstanceOf(Post::class, $kept);
        self::assertNull($kept->author_id);
    }

    private function category(string $name): Term
    {
        $term = new Term();
        $term->forceFill(['taxonomy' => Term::CATEGORY, 'name' => $name, 'slug' => strtolower($name)])->save();

        return $term;
    }

    private function createPost(User $author, string $title, string $status = Post::STATUS_DRAFT): Post
    {
        $post = new Post();
        $post->forceFill([
            'type' => Post::TYPE_POST,
            'title' => $title,
            'slug' => strtolower(str_replace(' ', '-', $title)),
            'status' => $status,
            'published_at' => $status === Post::STATUS_PUBLISHED ? Post::now()->modify('-1 hour') : null,
            'author_id' => $author->id,
        ])->save();

        return $post;
    }
}
