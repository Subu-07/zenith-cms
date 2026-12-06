<?php

declare(strict_types=1);

namespace Zenith\Domain\Content;

use ZiraPHP\Orm\Model\Model;

/**
 * A category or a tag.
 *
 * @property int $id
 * @property string $taxonomy
 * @property string $name
 * @property string $slug
 * @property string|null $description
 */
final class Term extends Model
{
    public const CATEGORY = 'category';
    public const TAG = 'tag';
    public const TAXONOMIES = [self::CATEGORY, self::TAG];

    protected array $fillable = ['taxonomy', 'name', 'slug', 'description'];

    protected array $casts = ['id' => 'int'];

    public function url(): string
    {
        return '/' . $this->taxonomy . '/' . $this->slug;
    }

    public static function findBySlug(string $taxonomy, string $slug): ?self
    {
        $term = self::query()->where('taxonomy', $taxonomy)->where('slug', $slug)->first();

        return $term instanceof self ? $term : null;
    }

    /** @return array{id: int, name: string, slug: string, url: string} */
    public function summary(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'slug' => $this->slug, 'url' => $this->url()];
    }
}
