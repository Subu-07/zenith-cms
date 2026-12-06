<?php

declare(strict_types=1);

namespace Zenith\Domain\Users;

use DateTimeImmutable;
use ZiraPHP\Orm\Model\Model;
use ZiraPHP\Orm\Model\Relation\BelongsTo;

/**
 * Someone who can sign in to the admin panel.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password_hash
 * @property int $role_id
 * @property string $status
 * @property DateTimeImmutable|null $last_login_at
 * @property DateTimeImmutable|null $created_at
 */
final class User extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_DISABLED = 'disabled';

    public const STATUSES = [self::STATUS_ACTIVE, self::STATUS_DISABLED];

    protected array $fillable = ['name', 'email', 'role_id', 'status'];

    protected array $hidden = ['password_hash'];

    protected array $casts = [
        'id' => 'int',
        'role_id' => 'int',
        'last_login_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /** @return BelongsTo<Role> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function roleModel(): ?Role
    {
        $role = $this->getAttribute('role');

        return $role instanceof Role ? $role : null;
    }

    public function can(string $permission): bool
    {
        return $this->isActive() && ($this->roleModel()?->allows($permission) ?? false);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public static function findByEmail(string $email): ?self
    {
        $user = self::query()->where('email', self::normalizeEmail($email))->first();

        return $user instanceof self ? $user : null;
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * What the admin panel may show about a user: no password hash.
     *
     * @return array{id: int, name: string, email: string, status: string, role: array{id: int, name: string, label: string}|null, last_login_at: string|null, created_at: string|null}
     */
    public function summary(): array
    {
        $role = $this->roleModel();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'status' => $this->status,
            'role' => $role === null ? null : ['id' => $role->id, 'name' => $role->name, 'label' => $role->label],
            'last_login_at' => $this->last_login_at?->format(DATE_ATOM),
            'created_at' => $this->created_at?->format(DATE_ATOM),
        ];
    }
}
