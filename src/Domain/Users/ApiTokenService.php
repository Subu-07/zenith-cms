<?php

declare(strict_types=1);

namespace Zenith\Domain\Users;

use DateTimeImmutable;
use DateTimeZone;
use Zenith\Domain\Exception\ValidationException;

/** Creates, checks and revokes API tokens. */
final class ApiTokenService
{
    public const PREFIX = 'zen_';
    public const MAX_PER_USER = 20;

    /**
     * Create a token for $user. The returned plain token is shown to the user
     * once and never stored.
     *
     * @return array{token: ApiToken, plain: string}
     * @throws ValidationException
     */
    public function create(User $user, string $name): array
    {
        $name = trim($name);
        if ($name === '') {
            throw new ValidationException(['name' => 'Give the token a name, such as the site or app that uses it.']);
        }
        if (mb_strlen($name) > 100) {
            throw new ValidationException(['name' => 'The name may be at most 100 characters.']);
        }
        if (ApiToken::query()->where('user_id', $user->id)->count() >= self::MAX_PER_USER) {
            throw new ValidationException(['name' => sprintf('You can have at most %d tokens. Revoke one you no longer use.', self::MAX_PER_USER)]);
        }

        $plain = self::PREFIX . bin2hex(random_bytes(20));
        $token = new ApiToken();
        $token->forceFill([
            'user_id' => $user->id,
            'name' => $name,
            'token_hash' => hash('sha256', $plain),
            'prefix' => substr($plain, 0, 12),
        ]);
        $token->save();

        return ['token' => $token, 'plain' => $plain];
    }

    /**
     * The active user a token belongs to, or null for an unknown token or a
     * disabled user. Records when the token was last used (at most once a minute).
     */
    public function authenticate(string $plain): ?User
    {
        if (!str_starts_with($plain, self::PREFIX) || strlen($plain) !== strlen(self::PREFIX) + 40) {
            return null;
        }

        $token = ApiToken::query()->where('token_hash', hash('sha256', $plain))->first();
        if (!$token instanceof ApiToken) {
            return null;
        }
        $user = User::with('role')->find($token->user_id);
        if (!$user instanceof User || !$user->isActive()) {
            return null;
        }

        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        if ($token->last_used_at === null || $token->last_used_at < $now->modify('-1 minute')) {
            $token->forceFill(['last_used_at' => $now])->save();
        }

        return $user;
    }

    /** @return list<ApiToken> Newest first. */
    public function tokensOf(User $user): array
    {
        return ApiToken::query()->where('user_id', $user->id)->orderByDesc('id')->get();
    }

    public function revoke(ApiToken $token): void
    {
        $token->delete();
    }
}
