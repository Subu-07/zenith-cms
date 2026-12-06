<?php

declare(strict_types=1);

namespace Zenith\Domain\Content;

use DateTimeImmutable;
use Zenith\Domain\Users\User;
use ZiraPHP\Orm\Model\Model;
use ZiraPHP\Orm\Model\Relation\BelongsTo;

/**
 * An earlier version of a post, saved just before it was changed.
 *
 * @property int $id
 * @property int $post_id
 * @property int|null $author_id
 * @property string $title
 * @property string|null $excerpt
 * @property string|null $body
 * @property DateTimeImmutable|null $created_at
 */
final class Revision extends Model
{
    protected array $casts = [
        'id' => 'int',
        'post_id' => 'int',
        'author_id' => 'int',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /** @return BelongsTo<User> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return array{id: int, title: string, author: string|null, created_at: string|null} */
    public function summary(): array
    {
        $author = $this->getAttribute('author');

        return [
            'id' => $this->id,
            'title' => $this->title,
            'author' => $author instanceof User ? $author->name : null,
            'created_at' => $this->created_at?->format(DATE_ATOM),
        ];
    }
}
