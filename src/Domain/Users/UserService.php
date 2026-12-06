<?php

declare(strict_types=1);

namespace Zenith\Domain\Users;

use Zenith\Domain\Exception\ValidationException;
use ZiraPHP\Security\Exception\InvalidPasswordException;
use ZiraPHP\Security\Hashing\PasswordHasherInterface;

/**
 * Creates, changes and deletes users, enforcing the rules every caller
 * (admin panel, console, API) must follow.
 */
final class UserService
{
    public function __construct(
        private readonly PasswordHasherInterface $hasher,
        private readonly int $minPasswordLength = 10,
    ) {
    }

    /**
     * @param array{name?: mixed, email?: mixed, password?: mixed, role_id?: mixed, status?: mixed} $data
     * @throws ValidationException
     */
    public function create(array $data): User
    {
        [$attributes, $password] = $this->validate($data, null);
        if ($password === null) {
            throw new ValidationException(['password' => 'Enter a password.']);
        }

        $user = new User();
        $user->fill($attributes);
        $user->forceFill(['password_hash' => $this->hash($password)]);
        $user->save();

        return $user;
    }

    /**
     * Change a user. An empty or missing password keeps the current one.
     *
     * @param array{name?: mixed, email?: mixed, password?: mixed, role_id?: mixed, status?: mixed} $data
     * @throws ValidationException
     */
    public function update(User $user, array $data, ?User $actingUser = null): User
    {
        [$attributes, $password] = $this->validate($data, $user);

        if ($actingUser !== null && $actingUser->id === $user->id) {
            if ($attributes['status'] !== User::STATUS_ACTIVE) {
                throw new ValidationException(['status' => 'You cannot disable your own account.']);
            }
            if ($attributes['role_id'] !== $user->role_id && !$this->roleAllowsUserManagement($attributes['role_id'])) {
                throw new ValidationException(['role_id' => 'You cannot remove your own permission to manage users.']);
            }
        }
        $this->guardLastAdministrator($user, $attributes['role_id'], $attributes['status']);

        $user->fill($attributes);
        if ($password !== null) {
            $user->forceFill(['password_hash' => $this->hash($password)]);
        }
        $user->save();
        $user->setRelation('role', Role::find($user->role_id));

        return $user;
    }

    /**
     * Change only the name, email address and password: what users may change about themselves.
     *
     * @param array{name?: mixed, email?: mixed, password?: mixed} $data
     * @throws ValidationException
     */
    public function updateProfile(User $user, array $data): User
    {
        return $this->update($user, [
            ...$data,
            'role_id' => $user->role_id,
            'status' => $user->status,
        ]);
    }

    /** @throws ValidationException When deleting the user would leave the site without an administrator. */
    public function delete(User $user, ?User $actingUser = null): void
    {
        if ($actingUser !== null && $actingUser->id === $user->id) {
            throw new ValidationException(['user' => 'You cannot delete your own account.']);
        }
        $this->guardLastAdministrator($user, null, null);
        $user->delete();
    }

    /**
     * @param array<string, mixed> $data
     * @return array{0: array{name: string, email: string, role_id: int, status: string}, 1: string|null}
     * @throws ValidationException
     */
    private function validate(array $data, ?User $existing): array
    {
        $errors = [];

        $name = trim(self::string($data['name'] ?? ''));
        if ($name === '') {
            $errors['name'] = 'Enter a name.';
        } elseif (mb_strlen($name) > 100) {
            $errors['name'] = 'The name may be at most 100 characters.';
        }

        $email = User::normalizeEmail(self::string($data['email'] ?? ''));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 190) {
            $errors['email'] = 'Enter a valid email address.';
        } else {
            $other = User::findByEmail($email);
            if ($other !== null && ($existing === null || $other->id !== $existing->id)) {
                $errors['email'] = 'Another user already has this email address.';
            }
        }

        $password = self::string($data['password'] ?? '');
        if ($password === '') {
            $password = null;
        } elseif (mb_strlen($password) < $this->minPasswordLength) {
            $errors['password'] = sprintf('The password must be at least %d characters.', $this->minPasswordLength);
        } elseif (strlen($password) > 72) {
            $errors['password'] = 'The password may be at most 72 bytes.';
        }

        $roleId = filter_var($data['role_id'] ?? null, FILTER_VALIDATE_INT);
        if ($roleId === false || Role::find($roleId) === null) {
            $errors['role_id'] = 'Choose a role.';
            $roleId = 0;
        }

        $status = self::string($data['status'] ?? User::STATUS_ACTIVE);
        if (!in_array($status, User::STATUSES, true)) {
            $errors['status'] = 'Choose a status.';
        }

        ValidationException::throwIfAny($errors);

        return [['name' => $name, 'email' => $email, 'role_id' => $roleId, 'status' => $status], $password];
    }

    /**
     * Refuse a change that would leave no active user able to manage users.
     * $roleId and $status are the user's new values; null for both means the user is being deleted.
     */
    private function guardLastAdministrator(User $user, ?int $roleId, ?string $status): void
    {
        $managedBefore = $user->isActive() && $this->roleAllowsUserManagement($user->role_id);
        $managesAfter = $roleId !== null && $status === User::STATUS_ACTIVE && $this->roleAllowsUserManagement($roleId);
        if (!$managedBefore || $managesAfter) {
            return;
        }

        foreach (User::query()->where('status', User::STATUS_ACTIVE)->where('id', '<>', $user->id)->get() as $other) {
            if ($this->roleAllowsUserManagement($other->role_id)) {
                return;
            }
        }

        throw new ValidationException(['user' => 'At least one active user must be able to manage users.']);
    }

    private function roleAllowsUserManagement(int $roleId): bool
    {
        $role = Role::find($roleId);

        return $role instanceof Role && $role->allows(Permission::USERS_MANAGE);
    }

    private function hash(string $password): string
    {
        try {
            return $this->hasher->hash($password);
        } catch (InvalidPasswordException $e) {
            throw new ValidationException(['password' => $e->getMessage()]);
        }
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
