<?php

declare(strict_types=1);

namespace Zenith\Tests\Http;

use Zenith\Domain\Content\Post;
use Zenith\Domain\Content\Term;
use Zenith\Domain\Content\TermService;
use Zenith\Tests\TestCase;

final class PublicSiteTest extends TestCase
{
    public function testPublishedPostsAppearAndOthersDoNot(): void
    {
        $this->content('Live post', status: Post::STATUS_PUBLISHED);
        $this->content('Draft post');
        $this->content('Future post', status: Post::STATUS_PUBLISHED, publishedAt: '+1 day');

        $home = (string) $this->request('GET', '/')->getBody();

        self::assertStringContainsString('Live post', $home);
        self::assertStringNotContainsString('Draft post', $home);
        self::assertStringNotContainsString('Future post', $home);
        self::assertSame(200, $this->request('GET', '/blog/live-post')->getStatusCode());
        self::assertSame(404, $this->request('GET', '/blog/draft-post')->getStatusCode());
        self::assertSame(404, $this->request('GET', '/blog/future-post')->getStatusCode());
    }

    public function testPostPagesHaveSeoTags(): void
    {
        $this->content('SEO post', status: Post::STATUS_PUBLISHED, extra: [
            'seo_title' => 'Custom <title>',
            'seo_description' => 'A "quoted" description',
            'featured_image' => '/images/cover.jpg',
            'body' => '<p>Body text</p>',
        ]);

        $html = (string) $this->request('GET', '/blog/seo-post')->getBody();

        self::assertStringContainsString('<title>Custom &lt;title&gt; · Zenith CMS</title>', $html);
        self::assertStringContainsString('<meta name="description" content="A &quot;quoted&quot; description">', $html);
        self::assertStringContainsString('<link rel="canonical" href="http://localhost:8080/blog/seo-post">', $html);
        self::assertStringContainsString('<meta property="og:image" content="http://localhost:8080/images/cover.jpg">', $html);
        self::assertStringContainsString('<p>Body text</p>', $html);
    }

    public function testPagesLiveAtTheTopLevel(): void
    {
        $this->content('About us', type: Post::TYPE_PAGE, status: Post::STATUS_PUBLISHED);

        $response = $this->request('GET', '/about-us');

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<h1>About us</h1>', (string) $response->getBody());
        self::assertSame(404, $this->request('GET', '/blog/about-us')->getStatusCode());
        self::assertSame(404, $this->request('GET', '/no-such-page')->getStatusCode());
    }

    public function testCategoryAndTagArchivesListTheirPosts(): void
    {
        $tagged = $this->content('Tagged post', status: Post::STATUS_PUBLISHED);
        $this->content('Other post', status: Post::STATUS_PUBLISHED);
        $category = new Term();
        $category->forceFill(['taxonomy' => Term::CATEGORY, 'name' => 'Guides', 'slug' => 'guides', 'description' => 'How-to guides'])->save();
        $this->service(TermService::class)->sync($tagged, [$category->id], ['Deep Dive']);

        $categoryPage = (string) $this->request('GET', '/category/guides')->getBody();
        $tagPage = (string) $this->request('GET', '/tag/deep-dive')->getBody();

        self::assertStringContainsString('Tagged post', $categoryPage);
        self::assertStringNotContainsString('Other post', $categoryPage);
        self::assertStringContainsString('How-to guides', $categoryPage);
        self::assertStringContainsString('Tagged: Deep Dive', $tagPage);
        self::assertSame(404, $this->request('GET', '/category/missing')->getStatusCode());
    }

    public function testTheBlogIsPaginated(): void
    {
        for ($i = 1; $i <= 12; ++$i) {
            $this->content("Post {$i}", status: Post::STATUS_PUBLISHED, publishedAt: "-{$i} hours");
        }

        $first = (string) $this->request('GET', '/blog')->getBody();
        $second = (string) $this->request('GET', '/blog?page=2')->getBody();

        self::assertStringContainsString('Post 1<', $first);
        self::assertStringNotContainsString('Post 11<', $first);
        self::assertStringContainsString('Post 11<', $second);
        self::assertStringContainsString('rel="next"', $first);
        self::assertSame(404, $this->request('GET', '/blog?page=9')->getStatusCode());
    }

    public function testTheFeedListsPublishedPosts(): void
    {
        $this->content('Feed & news', status: Post::STATUS_PUBLISHED);
        $this->content('Hidden draft');

        $response = $this->request('GET', '/feed.xml');

        self::assertStringContainsString('application/rss+xml', $response->getHeaderLine('Content-Type'));
        $xml = simplexml_load_string((string) $response->getBody());
        self::assertNotFalse($xml);
        self::assertSame('Feed & news', (string) $xml->channel->item[0]->title);
        self::assertCount(1, $xml->channel->item);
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
