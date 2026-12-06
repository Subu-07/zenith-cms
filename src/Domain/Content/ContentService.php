<?php

declare(strict_types=1);

namespace Zenith\Domain\Content;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Psr\EventDispatcher\EventDispatcherInterface;
use Zenith\Domain\Content\Event\PostDeleted;
use Zenith\Domain\Content\Event\PostSaved;
use Zenith\Domain\Exception\ValidationException;
use Zenith\Domain\Users\User;
use ZiraPHP\Orm\Connection;

/**
 * Creates, changes and deletes posts and pages, keeping revisions and
 * enforcing every rule, whoever calls it.
 */
final class ContentService
{
    /** Revisions kept per post; older ones are removed. */
    public const MAX_REVISIONS = 30;

    /** Page slugs that would hide the site's own routes. */
    public const RESERVED_PAGE_SLUGS = ['admin', 'api', 'blog', 'build', 'category', 'tag', 'css', 'js', 'feed', 'sitemap', 'install', 'login', 'logout', 'media', 'uploads', 'themes', 'plugins'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ContentSanitizer $sanitizer,
        private readonly ContentPolicy $policy,
        private readonly TermService $terms,
        private readonly EventDispatcherInterface $events,
    ) {
    }

    /**
     * @param array<string, mixed> $data Fields from the editor: title, slug, body, excerpt, status,
     *     published_at, featured_image, seo_title, seo_description, categories (ids), tags (names).
     * @throws ValidationException
     */
    public function create(string $type, array $data, User $author): Post
    {
        if (!in_array($type, Post::TYPES, true)) {
            throw new ValidationException(['type' => 'Unknown content type.']);
        }

        $post = new Post();
        $post->forceFill(['type' => $type]);
        $attributes = $this->validate($post, $data, $author);

        $this->connection->transaction(function () use ($post, $attributes, $data, $author): void {
            $post->forceFill([...$attributes, 'author_id' => $author->id]);
            $post->save();
            $this->syncTerms($post, $data);
        });
        $this->events->dispatch(new PostSaved($post, true, $author));

        return $post;
    }

    /**
     * @param array<string, mixed> $data
     * @throws ValidationException
     */
    public function update(Post $post, array $data, User $editor): Post
    {
        $attributes = $this->validate($post, $data, $editor);

        $this->connection->transaction(function () use ($post, $attributes, $data, $editor): void {
            $changed = $attributes['title'] !== $post->title
                || $attributes['body'] !== $post->body
                || $attributes['excerpt'] !== $post->excerpt;
            if ($changed) {
                $this->saveRevision($post, $editor);
            }

            $post->forceFill($attributes);
            $post->save();
            $this->syncTerms($post, $data);
        });
        $this->events->dispatch(new PostSaved($post, false, $editor));

        return $post;
    }

    public function delete(Post $post): void
    {
        $post->delete();
        $this->events->dispatch(new PostDeleted($post));
    }

    /** Bring back an earlier version. The current version becomes a revision itself, so this can be undone. */
    public function restore(Post $post, Revision $revision, User $editor): Post
    {
        if ($revision->post_id !== $post->id) {
            throw new ValidationException(['revision' => 'This revision belongs to another post.']);
        }

        $this->connection->transaction(function () use ($post, $revision, $editor): void {
            $this->saveRevision($post, $editor);
            $post->forceFill(['title' => $revision->title, 'excerpt' => $revision->excerpt, 'body' => $revision->body]);
            $post->save();
        });
        $this->events->dispatch(new PostSaved($post, false, $editor));

        return $post;
    }

    /** @return list<Revision> Newest first. */
    public function revisions(Post $post): array
    {
        return Revision::query()->where('post_id', $post->id)->with('author')->orderByDesc('id')->get();
    }

    private function saveRevision(Post $post, User $editor): void
    {
        $revision = new Revision();
        $revision->forceFill([
            'post_id' => $post->id,
            'author_id' => $editor->id,
            'title' => $post->title,
            'excerpt' => $post->excerpt,
            'body' => $post->body,
        ]);
        $revision->save();

        $keep = $this->connection->table('revisions')->where('post_id', $post->id)
            ->orderByDesc('id')->limit(self::MAX_REVISIONS)->pluck('id');
        $this->connection->table('revisions')->where('post_id', $post->id)->whereNotIn('id', $keep)->delete();
    }

    /** @param array<string, mixed> $data */
    private function syncTerms(Post $post, array $data): void
    {
        if ($post->isPage()) {
            return;
        }
        $categories = array_values(array_filter(
            array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, self::list($data['categories'] ?? [])),
            static fn (int $id): bool => $id > 0,
        ));
        $tags = array_values(array_filter(
            array_map(static fn (mixed $tag): string => is_scalar($tag) ? trim((string) $tag) : '', self::list($data['tags'] ?? [])),
            static fn (string $tag): bool => $tag !== '',
        ));
        $this->terms->sync($post, $categories, array_slice($tags, 0, 30));
    }

    /**
     * @param array<string, mixed> $data
     * @return array{title: string, slug: string, body: string|null, excerpt: string|null, status: string, published_at: DateTimeImmutable|null, featured_image: string|null, seo_title: string|null, seo_description: string|null}
     * @throws ValidationException
     */
    private function validate(Post $post, array $data, User $user): array
    {
        $errors = [];
        $type = $post->type;

        $title = trim(self::string($data, 'title'));
        if ($title === '') {
            $errors['title'] = 'Enter a title.';
        } elseif (mb_strlen($title) > 200) {
            $errors['title'] = 'The title may be at most 200 characters.';
        }

        $slug = strtolower(trim(self::string($data, 'slug')));
        $slugGiven = $slug !== '';
        if (!$slugGiven) {
            $slug = Slugger::slugify($title) ?: ($type === Post::TYPE_PAGE ? 'page' : 'post');
        }
        if (!Slugger::isValid($slug) || strlen($slug) > 200) {
            $errors['slug'] = 'Use lowercase letters, digits and hyphens.';
        } elseif ($slugGiven && $type === Post::TYPE_PAGE && in_array($slug, self::RESERVED_PAGE_SLUGS, true)) {
            $errors['slug'] = sprintf('"%s" is used by the site itself; choose another slug.', $slug);
        } elseif ($slugGiven) {
            if ($this->slugTaken($type, $slug, $post)) {
                $errors['slug'] = 'Another ' . $type . ' already uses this slug.';
            }
        } else {
            $slug = Slugger::unique($slug, fn (string $candidate): bool => $this->slugTaken($type, $candidate, $post)
                || ($type === Post::TYPE_PAGE && in_array($candidate, self::RESERVED_PAGE_SLUGS, true)));
        }

        $body = $this->sanitizer->sanitize(self::string($data, 'body'));
        $excerpt = trim(self::string($data, 'excerpt'));
        if (mb_strlen($excerpt) > 1000) {
            $errors['excerpt'] = 'The excerpt may be at most 1000 characters.';
        }

        $status = self::string($data, 'status') ?: Post::STATUS_DRAFT;
        if (!in_array($status, Post::STATUSES, true)) {
            $errors['status'] = 'Choose draft or published.';
            $status = Post::STATUS_DRAFT;
        }
        $wasPublished = $post->isPersisted() && $post->status === Post::STATUS_PUBLISHED;
        if (($status === Post::STATUS_PUBLISHED || $wasPublished) && !$this->policy->canPublish($user, $type)) {
            $errors['status'] = 'You do not have permission to publish.';
        }

        $publishedAt = null;
        $dateInput = trim(self::string($data, 'published_at'));
        if ($dateInput !== '') {
            try {
                $publishedAt = (new DateTimeImmutable($dateInput))->setTimezone(new DateTimeZone('UTC'));
            } catch (Exception) {
                $errors['published_at'] = 'Enter a valid date and time.';
            }
        }
        if ($status === Post::STATUS_PUBLISHED && $publishedAt === null) {
            $publishedAt = $post->published_at ?? Post::now();
        }

        $image = trim(self::string($data, 'featured_image'));
        if ($image !== '' && (strlen($image) > 500 || !self::isSafeUrl($image))) {
            $errors['featured_image'] = 'Enter an https:// address or a path starting with /.';
        }

        $seoTitle = trim(self::string($data, 'seo_title'));
        if (mb_strlen($seoTitle) > 200) {
            $errors['seo_title'] = 'The SEO title may be at most 200 characters.';
        }
        $seoDescription = trim(self::string($data, 'seo_description'));
        if (mb_strlen($seoDescription) > 300) {
            $errors['seo_description'] = 'The meta description may be at most 300 characters.';
        }

        ValidationException::throwIfAny($errors);

        return [
            'title' => $title,
            'slug' => $slug,
            'body' => $body === '' ? null : $body,
            'excerpt' => $excerpt === '' ? null : $excerpt,
            'status' => $status,
            'published_at' => $publishedAt,
            'featured_image' => $image === '' ? null : $image,
            'seo_title' => $seoTitle === '' ? null : $seoTitle,
            'seo_description' => $seoDescription === '' ? null : $seoDescription,
        ];
    }

    private function slugTaken(string $type, string $slug, Post $post): bool
    {
        $query = Post::query()->where('type', $type)->where('slug', $slug);
        if ($post->isPersisted()) {
            $query->where('id', '<>', $post->id);
        }

        return $query->exists();
    }

    private static function isSafeUrl(string $url): bool
    {
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return true;
        }

        return filter_var($url, FILTER_VALIDATE_URL) !== false && str_starts_with(strtolower($url), 'https://');
    }

    /** @param array<string, mixed> $data */
    private static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    /** @return list<mixed> */
    private static function list(mixed $value): array
    {
        if (is_string($value)) {
            $value = $value === '' ? [] : explode(',', $value);
        }

        return is_array($value) ? array_values($value) : [];
    }
}
