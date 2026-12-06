<?php

declare(strict_types=1);

namespace Zenith\Domain\Content;

use DateTimeImmutable;
use DateTimeZone;
use Zenith\Domain\Users\User;
use ZiraPHP\Orm\Model\Model;
use ZiraPHP\Orm\Model\ModelQuery;
use ZiraPHP\Orm\Model\Relation\BelongsTo;

/**
 * A post or a page. Pages live at /{slug}, posts at /blog/{slug}.
 *
 * A published post whose publish date is in the future is "scheduled": it
 * appears on the site by itself once that date passes.
 *
 * @property int $id
 * @property string $type
 * @property string $title
 * @property string $slug
 * @property string|null $excerpt
 * @property string|null $body
 * @property string $status
 * @property DateTimeImmutable|null $published_at
 * @property int|null $author_id
 * @property string|null $featured_image
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property DateTimeImmutable|null $created_at
 * @property DateTimeImmutable|null $updated_at
 */
final class Post extends Model
{
    public const TYPE_POST = 'post';
    public const TYPE_PAGE = 'page';
    public const TYPES = [self::TYPE_POST, self::TYPE_PAGE];

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_PUBLISHED];

    /** What editors see: draft, scheduled (published with a future date) or published. */
    public const STATE_DRAFT = 'draft';
    public const STATE_SCHEDULED = 'scheduled';
    public const STATE_PUBLISHED = 'published';

    protected array $fillable = [
        'title', 'slug', 'excerpt', 'body', 'status', 'published_at',
        'featured_image', 'seo_title', 'seo_description',
    ];

    protected array $casts = [
        'id' => 'int',
        'author_id' => 'int',
        'published_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /** @return BelongsTo<User> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function authorModel(): ?User
    {
        $author = $this->getAttribute('author');

        return $author instanceof User ? $author : null;
    }

    public function isPage(): bool
    {
        return $this->type === self::TYPE_PAGE;
    }

    public function state(?DateTimeImmutable $now = null): string
    {
        if ($this->status !== self::STATUS_PUBLISHED) {
            return self::STATE_DRAFT;
        }
        $publishedAt = $this->published_at;
        if ($publishedAt !== null && $publishedAt > ($now ?? self::now())) {
            return self::STATE_SCHEDULED;
        }

        return self::STATE_PUBLISHED;
    }

    public function isVisible(?DateTimeImmutable $now = null): bool
    {
        return $this->state($now) === self::STATE_PUBLISHED;
    }

    /** The public URL path. */
    public function url(): string
    {
        return self::urlFor($this->type, $this->slug);
    }

    public static function urlFor(string $type, string $slug): string
    {
        return $type === self::TYPE_PAGE ? '/' . $slug : '/blog/' . $slug;
    }

    /**
     * Posts or pages visitors may see: published, with a publish date that has passed.
     *
     * @return ModelQuery<self>
     */
    public static function visible(string $type): ModelQuery
    {
        return self::query()
            ->where('type', $type)
            ->where('status', self::STATUS_PUBLISHED)
            ->where('published_at', '<=', self::now()->format('Y-m-d H:i:s'));
    }

    public static function findVisible(string $type, string $slug): ?self
    {
        $post = self::visible($type)->where('slug', $slug)->with('author')->first();

        return $post instanceof self ? $post : null;
    }

    public static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
