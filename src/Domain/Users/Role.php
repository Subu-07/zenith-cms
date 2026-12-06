<?php

declare(strict_types=1);

namespace Zenith\Domain\Users;

use ZiraPHP\Orm\Model\Model;

/**
 * A named set of permissions, such as "editor".
 *
 * @property int $id
 * @property string $name
 * @property string $label
 * @property list<string> $permissions
 */
final class Role extends Model
{
    protected array $fillable = ['name', 'label', 'permissions'];

    protected array $casts = ['id' => 'int', 'permissions' => 'array'];

    public function allows(string $permission): bool
    {
        return Permission::allows($this->permissionList(), $permission);
    }

    /** @return list<string> */
    public function permissionList(): array
    {
        $permissions = $this->getAttribute('permissions');

        return is_array($permissions) ? array_values(array_filter($permissions, 'is_string')) : [];
    }

    public static function findByName(string $name): ?self
    {
        $role = self::query()->where('name', $name)->first();

        return $role instanceof self ? $role : null;
    }

    /**
     * Create the default roles that do not exist yet. Existing roles are left
     * alone, so changes made on a site survive reinstalls and upgrades.
     *
     * @return list<string> Names of the roles that were created.
     */
    public static function ensureDefaults(): array
    {
        $created = [];
        foreach (Permission::DEFAULT_ROLES as $name => $role) {
            if (self::findByName($name) === null) {
                self::create(['name' => $name, 'label' => $role['label'], 'permissions' => $role['permissions']]);
                $created[] = $name;
            }
        }

        return $created;
    }
}
