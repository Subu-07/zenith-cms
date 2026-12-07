<?php

declare(strict_types=1);

namespace Zenith\Domain\Users;

use DateTimeImmutable;
use ZiraPHP\Orm\Model\Model;
use ZiraPHP\Orm\Model\Relation\BelongsTo;

/**
 * A token for the content API. It acts as its user: it sees the drafts that
 * user may see. The token itself is shown once; only its hash is stored.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $token_hash
 * @property string $prefix
 * @property DateTimeImmutable|null $last_used_at
 * @property DateTimeImmutable|null $created_at
 * @property DateTimeImmutable|null $updated_at
 */
final class ApiToken extends Model
{
    protected array $fillable = ['name'];

    protected array $casts = [
        'id' => 'int',
        'user_id' => 'int',
        'last_used_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /** @return BelongsTo<User> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
