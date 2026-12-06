<?php

declare(strict_types=1);

namespace Zenith\Http\Admin;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Content\ContentPolicy;
use Zenith\Domain\Content\Post;
use Zenith\Domain\Users\Permission;
use Zenith\Domain\Users\User;
use Zenith\Http\Admin\Support\AdminResponder;
use Zenith\Http\Auth\Guard;
use Zenith\Http\Middleware\Authenticate;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Router\Attribute\Middleware;

#[Middleware(Authenticate::class)]
final class DashboardController
{
    public function __construct(
        private readonly AdminResponder $respond,
        private readonly ContentPolicy $policy,
    ) {
    }

    #[Get('/admin', name: 'admin.dashboard')]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $user = Guard::userFrom($request);

        return $this->respond->page($request, 'Dashboard', [
            'content' => [
                'posts' => $this->contentStats($user, Post::TYPE_POST),
                'pages' => $this->contentStats($user, Post::TYPE_PAGE),
            ],
            'drafts' => $this->recentDrafts($user),
            'stats' => $user->can(Permission::USERS_MANAGE)
                ? ['users' => User::query()->count(), 'active_users' => User::query()->where('status', User::STATUS_ACTIVE)->count()]
                : null,
            'system' => [
                'php' => PHP_VERSION,
                'database' => (new User())->getConnection()->getDriverName(),
            ],
        ]);
    }

    /** @return array{published: int, drafts: int}|null Null when the user cannot work with this type. */
    private function contentStats(User $user, string $type): ?array
    {
        if (!$this->policy->canCreate($user, $type)) {
            return null;
        }
        $query = Post::query()->where('type', $type);
        if (!$this->policy->canSeeAll($user, $type)) {
            $query->where('author_id', $user->id);
        }

        return [
            'published' => (clone $query)->where('status', Post::STATUS_PUBLISHED)->count(),
            'drafts' => (clone $query)->where('status', Post::STATUS_DRAFT)->count(),
        ];
    }

    /** @return list<array{id: int, title: string, section: string, updated_at: string|null}> The user's own latest drafts. */
    private function recentDrafts(User $user): array
    {
        $drafts = Post::query()->where('author_id', $user->id)->where('status', Post::STATUS_DRAFT)
            ->orderByDesc('updated_at')->limit(5)->get();

        return array_map(static fn (Post $post): array => [
            'id' => $post->id,
            'title' => $post->title,
            'section' => $post->isPage() ? 'pages' : 'posts',
            'updated_at' => $post->updated_at?->format(DATE_ATOM),
        ], $drafts);
    }
}
