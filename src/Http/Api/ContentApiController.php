<?php

declare(strict_types=1);

namespace Zenith\Http\Api;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Content\ContentPolicy;
use Zenith\Domain\Content\Post;
use Zenith\Domain\Content\Slugger;
use Zenith\Domain\Content\Term;
use Zenith\Domain\Content\TermService;
use Zenith\Domain\Users\User;
use ZiraPHP\Core\Http\Responder;
use ZiraPHP\Orm\Model\ModelQuery;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Router\Attribute\Middleware;

/**
 * GET /api/v1/posts and /api/v1/pages, and one post or page by slug.
 *
 * Anonymous requests see what the site shows. With a token, ?status=draft,
 * scheduled or any also returns unpublished content the token's user may edit,
 * for example to preview drafts in a separate front end.
 */
#[Middleware(ApiMiddleware::class)]
final class ContentApiController
{
    private const SECTION = '{section:posts|pages}';
    private const STATUSES = ['published', 'draft', 'scheduled', 'any'];

    public function __construct(
        private readonly ApiPresenter $present,
        private readonly ApiMiddleware $api,
        private readonly Responder $responder,
        private readonly TermService $terms,
        private readonly ContentPolicy $policy,
    ) {
    }

    #[Get('/api/v1/' . self::SECTION, name: 'api.content.index')]
    public function index(ServerRequestInterface $request, string $section): ResponseInterface
    {
        $type = $section === 'pages' ? Post::TYPE_PAGE : Post::TYPE_POST;
        $user = ApiMiddleware::user($request);
        $params = $request->getQueryParams();

        $status = is_string($params['status'] ?? null) ? $params['status'] : 'published';
        if (!in_array($status, self::STATUSES, true)) {
            return $this->api->error(400, 'status must be one of: ' . implode(', ', self::STATUSES) . '.');
        }
        if ($status !== 'published' && $user === null) {
            return $this->api->error(401, 'Unpublished content needs an API token.');
        }

        $query = $status === 'published' ? Post::visible($type) : $this->editable($type, $user);
        $now = Post::now()->format('Y-m-d H:i:s');
        match ($status) {
            'draft' => $query->where('status', Post::STATUS_DRAFT),
            'scheduled' => $query->where('status', Post::STATUS_PUBLISHED)->where('published_at', '>', $now),
            default => null,
        };

        if ($type === Post::TYPE_POST) {
            foreach ([Term::CATEGORY => 'category', Term::TAG => 'tag'] as $taxonomy => $param) {
                $slug = $params[$param] ?? null;
                if (is_string($slug) && $slug !== '') {
                    $term = Term::findBySlug($taxonomy, $slug);
                    $ids = $term instanceof Term ? $this->terms->postIdsWith($term) : [];
                    $query->whereIn('id', $ids === [] ? [0] : $ids);
                }
            }
        }
        $search = is_string($params['search'] ?? null) ? mb_substr(trim($params['search']), 0, 100) : '';
        if ($search !== '') {
            $query->where('title', 'like', '%' . $search . '%');
        }

        $status === 'published'
            ? $query->orderByDesc('published_at')->orderByDesc('id')
            : $query->orderByDesc('updated_at')->orderByDesc('id');

        [$page, $perPage] = self::paging($params);
        $result = $query->with('author')->paginate($perPage, $page);
        $terms = $this->terms->termsFor(array_map(static fn (Post $p): int => $p->id, $result->items));

        return $this->responder->json([
            'data' => array_map(fn (Post $post): array => $this->present->post($post, $terms[$post->id]), $result->items),
            'meta' => ['page' => $result->currentPage, 'per_page' => $perPage, 'total' => $result->total, 'last_page' => $result->lastPage()],
            'links' => self::links($request, $result->currentPage, $result->lastPage()),
        ]);
    }

    #[Get('/api/v1/' . self::SECTION . '/{slug:' . Slugger::PATTERN . '}', name: 'api.content.show')]
    public function show(ServerRequestInterface $request, string $section, string $slug): ResponseInterface
    {
        $type = $section === 'pages' ? Post::TYPE_PAGE : Post::TYPE_POST;
        $user = ApiMiddleware::user($request);

        $post = Post::findVisible($type, $slug);
        if ($post === null && $user !== null) {
            $candidate = Post::query()->where('type', $type)->where('slug', $slug)->with('author')->first();
            $post = $candidate instanceof Post && $this->policy->canEdit($user, $candidate) ? $candidate : null;
        }
        if ($post === null) {
            return $this->api->error(404, sprintf('There is no %s "%s".', $type, $slug));
        }

        return $this->responder->json(['data' => $this->present->post($post, $this->terms->termsOf($post))]);
    }

    /** @return ModelQuery<Post> Content of this type the user may edit. */
    private function editable(string $type, ?User $user): ModelQuery
    {
        $query = Post::query()->where('type', $type);
        if ($user === null || !$this->policy->canCreate($user, $type)) {
            return $query->where('id', 0);
        }

        return $this->policy->canSeeAll($user, $type) ? $query : $query->where('author_id', $user->id);
    }

    /**
     * @param array<string, mixed> $params
     * @return array{int, int} page, per page
     */
    public static function paging(array $params, int $default = 10): array
    {
        $page = is_numeric($params['page'] ?? null) ? max(1, (int) $params['page']) : 1;
        $perPage = is_numeric($params['per_page'] ?? null) ? min(100, max(1, (int) $params['per_page'])) : $default;

        return [$page, $perPage];
    }

    /** @return array{prev: string|null, next: string|null} */
    public static function links(ServerRequestInterface $request, int $page, int $lastPage): array
    {
        $link = static function (int $target) use ($request): string {
            $query = [...$request->getQueryParams(), 'page' => $target];

            return $request->getUri()->getPath() . '?' . http_build_query($query);
        };

        return [
            'prev' => $page > 1 ? $link(min($page - 1, max(1, $lastPage))) : null,
            'next' => $page < $lastPage ? $link($page + 1) : null,
        ];
    }
}
