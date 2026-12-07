<?php

declare(strict_types=1);

namespace Zenith\Http\Api;

use DateTimeInterface;
use Zenith\Domain\Content\Post;
use Zenith\Domain\Content\Term;
use Zenith\Domain\Media\Media;
use Zenith\Domain\Media\MediaService;
use Zenith\Domain\Users\User;
use Zenith\Extension\Hooks\Filter;
use Zenith\Extension\Hooks\Hooks;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;

/** Turns models into the JSON the content API returns. URLs are absolute, dates ISO 8601 in UTC. */
final class ApiPresenter
{
    public function __construct(
        private readonly ConfigInterface $config,
        private readonly MediaService $media,
        private readonly Hooks $hooks,
    ) {
    }

    /**
     * @param array{category: list<Term>, tag: list<Term>} $terms
     * @return array<string, mixed>
     */
    public function post(Post $post, array $terms): array
    {
        $author = $post->authorModel();
        $data = [
            'id' => $post->id,
            'type' => $post->type,
            'title' => $post->title,
            'slug' => $post->slug,
            'url' => $this->absolute($post->url()),
            'status' => $post->state(),
            'excerpt' => $post->excerpt,
            // HTML, cleaned of anything unsafe when it was saved. Site-relative links
            // and images become absolute, so the HTML works on another site too.
            'body' => $this->absoluteLinks($post->body ?? ''),
            'featured_image' => $post->featured_image !== null ? $this->absolute($post->featured_image) : null,
            'published_at' => self::date($post->published_at),
            'updated_at' => self::date($post->updated_at),
            'author' => $author instanceof User ? ['id' => $author->id, 'name' => $author->name] : null,
            'seo' => ['title' => $post->seo_title, 'description' => $post->seo_description],
        ];
        if (!$post->isPage()) {
            $data['categories'] = array_map($this->term(...), $terms[Term::CATEGORY]);
            $data['tags'] = array_map($this->term(...), $terms[Term::TAG]);
        }

        $filtered = $this->hooks->applyFilters(Filter::API_POST, $data, $post);

        return is_array($filtered) ? $filtered : $data;
    }

    /** @return array{id: int, name: string, slug: string, url: string} */
    public function term(Term $term): array
    {
        return ['id' => $term->id, 'name' => $term->name, 'slug' => $term->slug, 'url' => $this->absolute($term->url())];
    }

    /** @return array<string, mixed> */
    public function media(Media $media): array
    {
        $summary = $this->media->summary($media);
        $sizes = [];
        foreach ($media->sizes ?? [] as $name => $copy) {
            $sizes[$name] = ['url' => $this->absolute($this->media->url($media, $name)), 'width' => $copy['width'], 'height' => $copy['height']];
        }

        return [
            'id' => $media->id,
            'url' => $this->absolute($this->media->url($media)),
            'name' => $media->original_name,
            'mime_type' => $media->mime_type,
            'kind' => $media->kind(),
            'size' => $media->size,
            'width' => $media->width,
            'height' => $media->height,
            'alt' => $summary['alt'],
            'sizes' => (object) $sizes,
            'created_at' => self::date($media->created_at),
        ];
    }

    public function absolute(string $url): string
    {
        if (!str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return $url;
        }

        return rtrim($this->config->string('app.url', 'http://localhost:8080'), '/') . $url;
    }

    private function absoluteLinks(string $html): string
    {
        $base = rtrim($this->config->string('app.url', 'http://localhost:8080'), '/');

        return preg_replace_callback(
            '~(\s(?:src|href)=")/(?!/)~i',
            static fn (array $match): string => $match[1] . $base . '/',
            $html,
        ) ?? $html;
    }

    private static function date(?DateTimeInterface $date): ?string
    {
        return $date?->format('Y-m-d\TH:i:s\Z');
    }
}
