<?php

declare(strict_types=1);

namespace Zenith\Http\Site;

use Psr\Http\Message\ResponseInterface;
use Zenith\Domain\Content\ContentSanitizer;
use Zenith\Domain\Content\Post;
use Zenith\Domain\Content\Term;
use Zenith\Domain\Content\TermService;
use Zenith\Domain\Settings\SiteSettings;
use Zenith\Extension\Hooks\Filter;
use Zenith\Extension\Hooks\Hooks;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;
use ZiraPHP\Templating\View;

/**
 * Renders content with the active theme's templates ("@theme/..."). Shared by
 * the public pages and the admin preview, so a preview looks exactly like the
 * real page.
 */
final class SiteRenderer
{
    public function __construct(
        private readonly View $view,
        private readonly TermService $terms,
        private readonly ConfigInterface $config,
        private readonly Hooks $hooks,
        private readonly SiteSettings $site,
    ) {
    }

    public function renderPost(Post $post, bool $preview = false): ResponseInterface
    {
        $terms = $post->isPage() ? [Term::CATEGORY => [], Term::TAG => []] : $this->terms->termsOf($post);

        $data = $this->postData($post);
        $body = $this->hooks->applyFilters(Filter::CONTENT_HTML, $data['body'], $post);
        $data['body'] = is_string($body) ? $body : '';

        $response = $this->view->render($post->isPage() ? '@theme/page.html.twig' : '@theme/post.html.twig', [
            'post' => $data,
            'categories' => array_map(static fn (Term $t): array => $t->summary(), $terms[Term::CATEGORY]),
            'tags' => array_map(static fn (Term $t): array => $t->summary(), $terms[Term::TAG]),
            'preview' => $preview,
            'seo' => $this->seo(
                title: $post->seo_title ?? $post->title,
                description: $post->seo_description ?? $post->excerpt ?? ContentSanitizer::plainText($post->body ?? '', 160),
                path: $post->url(),
                image: $post->featured_image,
                type: $post->isPage() ? 'website' : 'article',
                noindex: $preview,
            ),
        ]);

        // Previews must never be cached or indexed.
        return $preview
            ? $response->withHeader('Cache-Control', 'no-store')->withHeader('X-Robots-Tag', 'noindex')
            : $response;
    }

    /**
     * @param list<Post> $posts
     * @param array{page: int, last_page: int} $pagination
     * @param array{title: string, description?: string|null}|null $archive
     */
    public function renderList(array $posts, array $pagination, string $path, ?array $archive = null): ResponseInterface
    {
        $siteName = $this->siteName();
        $title = $archive['title'] ?? $siteName;
        if ($pagination['page'] > 1) {
            $title .= sprintf(' (page %d)', $pagination['page']);
        }

        return $this->view->render('@theme/list.html.twig', [
            'posts' => array_map(fn (Post $post): array => $this->postData($post), $posts),
            'pagination' => $pagination,
            'path' => $path,
            'archive' => $archive,
            'seo' => $this->seo(
                title: $title,
                description: $archive !== null ? ($archive['description'] ?? null) : $this->site->tagline(),
                path: $pagination['page'] > 1 ? $path . '?page=' . $pagination['page'] : $path,
                image: null,
                type: 'website',
                appendSiteName: $archive !== null,
            ),
        ]);
    }

    /** @return array<string, mixed> */
    private function postData(Post $post): array
    {
        return [
            'title' => $post->title,
            'url' => $post->url(),
            'body' => $post->body ?? '',
            'excerpt' => $post->excerpt ?? ContentSanitizer::plainText($post->body ?? '', 220),
            'featured_image' => $post->featured_image,
            'published_at' => $post->published_at,
            'updated_at' => $post->updated_at,
            'author' => $post->authorModel()?->name,
            'state' => $post->state(),
        ];
    }

    /**
     * The page's title and meta tags, after the site.seo filter.
     *
     * @return array<string, mixed>
     */
    private function seo(string $title, ?string $description, string $path, ?string $image, string $type, bool $noindex = false, bool $appendSiteName = true): array
    {
        $siteName = $this->siteName();
        $base = rtrim($this->config->string('app.url', 'http://localhost:8080'), '/');
        if ($image !== null && str_starts_with($image, '/')) {
            $image = $base . $image;
        }

        $seo = [
            'title' => $appendSiteName && $title !== $siteName ? $title . ' · ' . $siteName : $title,
            'description' => $description === null || $description === '' ? null : $description,
            'canonical' => $base . $path,
            'image' => $image,
            'type' => $type,
            'noindex' => $noindex,
            'site_name' => $siteName,
            'site_tagline' => $this->site->tagline(),
        ];
        $filtered = $this->hooks->applyFilters(Filter::SITE_SEO, $seo);

        // A plugin may change values, but the template needs every key.
        return is_array($filtered) ? [...$seo, ...$filtered] : $seo;
    }

    private function siteName(): string
    {
        return $this->site->name();
    }
}
