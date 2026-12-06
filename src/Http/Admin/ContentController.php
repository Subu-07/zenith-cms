<?php

declare(strict_types=1);

namespace Zenith\Http\Admin;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Content\ContentPolicy;
use Zenith\Domain\Content\ContentService;
use Zenith\Domain\Content\Post;
use Zenith\Domain\Content\Revision;
use Zenith\Domain\Content\Term;
use Zenith\Domain\Content\TermService;
use Zenith\Domain\Exception\ValidationException;
use Zenith\Domain\Users\User;
use Zenith\Http\Admin\Support\AdminResponder;
use Zenith\Http\Auth\Guard;
use Zenith\Http\Middleware\Authenticate;
use Zenith\Http\Site\SiteRenderer;
use ZiraPHP\Core\Http\Exception\HttpException;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Router\Attribute\Middleware;
use ZiraPHP\Router\Attribute\Post as PostRoute;

/**
 * Posts and pages in the admin panel. Both share this controller; the
 * {section} part of the path ("posts" or "pages") selects the type.
 */
#[Middleware(Authenticate::class)]
final class ContentController
{
    private const SECTION = '{section:posts|pages}';
    private const PER_PAGE = 20;

    public function __construct(
        private readonly AdminResponder $respond,
        private readonly ContentService $content,
        private readonly ContentPolicy $policy,
        private readonly TermService $terms,
        private readonly SiteRenderer $site,
    ) {
    }

    #[Get('/admin/' . self::SECTION, name: 'admin.content.index')]
    public function index(ServerRequestInterface $request, string $section): ResponseInterface
    {
        $type = self::type($section);
        $user = Guard::userFrom($request);
        if (!$this->policy->canCreate($user, $type) && !$this->policy->canSeeAll($user, $type)) {
            throw new HttpException(403, 'Forbidden');
        }

        $params = $request->getQueryParams();
        $state = is_string($params['state'] ?? null) ? $params['state'] : 'all';
        $search = is_string($params['q'] ?? null) ? trim($params['q']) : '';
        $page = max(1, (int) (is_string($params['page'] ?? null) ? $params['page'] : 1));
        $now = Post::now()->format('Y-m-d H:i:s');

        $base = Post::query()->where('type', $type);
        if (!$this->policy->canSeeAll($user, $type)) {
            $base->where('author_id', $user->id);
        }
        $counts = [
            'all' => (clone $base)->count(),
            'draft' => (clone $base)->where('status', Post::STATUS_DRAFT)->count(),
            'scheduled' => (clone $base)->where('status', Post::STATUS_PUBLISHED)->where('published_at', '>', $now)->count(),
            'published' => (clone $base)->where('status', Post::STATUS_PUBLISHED)->where('published_at', '<=', $now)->count(),
        ];

        $query = (clone $base)->with('author')->orderByDesc('updated_at')->orderByDesc('id');
        match ($state) {
            'draft' => $query->where('status', Post::STATUS_DRAFT),
            'scheduled' => $query->where('status', Post::STATUS_PUBLISHED)->where('published_at', '>', $now),
            'published' => $query->where('status', Post::STATUS_PUBLISHED)->where('published_at', '<=', $now),
            default => $state = 'all',
        };
        if ($search !== '') {
            $query->where('title', 'like', '%' . $search . '%');
        }
        $result = $query->paginate(self::PER_PAGE, $page);

        $postIds = array_map(static fn (Post $post): int => $post->id, $result->items);
        $terms = $type === Post::TYPE_POST ? $this->terms->termsFor($postIds) : [];

        return $this->respond->page($request, 'Content/Index', [
            'section' => $section,
            'type' => $type,
            'items' => array_map(fn (Post $post): array => [
                ...$this->listItem($post, $user),
                'categories' => array_map(static fn (Term $t): string => $t->name, $terms[$post->id][Term::CATEGORY] ?? []),
            ], $result->items),
            'counts' => $counts,
            'state' => $state,
            'search' => $search,
            'pagination' => ['page' => $result->currentPage, 'last_page' => $result->lastPage(), 'total' => $result->total],
            'can_create' => $this->policy->canCreate($user, $type),
        ]);
    }

    #[Get('/admin/' . self::SECTION . '/create', name: 'admin.content.create')]
    public function create(ServerRequestInterface $request, string $section): ResponseInterface
    {
        $type = self::type($section);
        $user = Guard::userFrom($request);
        if (!$this->policy->canCreate($user, $type)) {
            throw new HttpException(403, 'Forbidden');
        }

        return $this->respond->page($request, 'Content/Edit', [
            'section' => $section,
            'type' => $type,
            'post' => null,
            'revisions' => [],
            ...$this->editorOptions($user, $type),
            'can_delete' => false,
        ]);
    }

    #[PostRoute('/admin/' . self::SECTION, name: 'admin.content.store')]
    public function store(ServerRequestInterface $request, string $section): ResponseInterface
    {
        $type = self::type($section);
        $user = Guard::userFrom($request);
        if (!$this->policy->canCreate($user, $type)) {
            throw new HttpException(403, 'Forbidden');
        }

        try {
            $post = $this->content->create($type, AdminResponder::input($request), $user);
        } catch (ValidationException $e) {
            return $this->respond->invalid($e->errors());
        }

        return $this->respond->redirect("/admin/{$section}/{$post->id}/edit", sprintf('"%s" was saved.', $post->title));
    }

    #[Get('/admin/' . self::SECTION . '/{id:\d+}/edit', name: 'admin.content.edit')]
    public function edit(ServerRequestInterface $request, string $section, int $id): ResponseInterface
    {
        $user = Guard::userFrom($request);
        $post = $this->editable($user, $section, $id);
        $terms = $this->terms->termsOf($post);

        return $this->respond->page($request, 'Content/Edit', [
            'section' => $section,
            'type' => $post->type,
            'post' => [
                ...$this->listItem($post, $user),
                'slug' => $post->slug,
                'body' => $post->body ?? '',
                'excerpt' => $post->excerpt ?? '',
                'status' => $post->status,
                'featured_image' => $post->featured_image ?? '',
                'seo_title' => $post->seo_title ?? '',
                'seo_description' => $post->seo_description ?? '',
                'categories' => array_map(static fn (Term $t): int => $t->id, $terms[Term::CATEGORY]),
                'tags' => array_map(static fn (Term $t): string => $t->name, $terms[Term::TAG]),
            ],
            'revisions' => array_map(static fn (Revision $r): array => $r->summary(), $this->content->revisions($post)),
            ...$this->editorOptions($user, $post->type),
            'can_delete' => $this->policy->canDelete($user, $post),
        ]);
    }

    #[PostRoute('/admin/' . self::SECTION . '/{id:\d+}', name: 'admin.content.update')]
    public function update(ServerRequestInterface $request, string $section, int $id): ResponseInterface
    {
        $user = Guard::userFrom($request);
        $post = $this->editable($user, $section, $id);

        try {
            $this->content->update($post, AdminResponder::input($request), $user);
        } catch (ValidationException $e) {
            return $this->respond->invalid($e->errors());
        }

        return $this->respond->redirect("/admin/{$section}/{$post->id}/edit", sprintf('"%s" was saved.', $post->title));
    }

    #[PostRoute('/admin/' . self::SECTION . '/{id:\d+}/delete', name: 'admin.content.delete')]
    public function delete(ServerRequestInterface $request, string $section, int $id): ResponseInterface
    {
        $user = Guard::userFrom($request);
        $post = $this->editable($user, $section, $id);
        if (!$this->policy->canDelete($user, $post)) {
            throw new HttpException(403, 'Forbidden');
        }

        $this->content->delete($post);

        return $this->respond->redirect("/admin/{$section}", sprintf('"%s" was deleted.', $post->title));
    }

    #[PostRoute('/admin/' . self::SECTION . '/{id:\d+}/revisions/{revision:\d+}/restore', name: 'admin.content.restore')]
    public function restore(ServerRequestInterface $request, string $section, int $id, int $revision): ResponseInterface
    {
        $user = Guard::userFrom($request);
        $post = $this->editable($user, $section, $id);
        $model = Revision::find($revision);
        if (!$model instanceof Revision || $model->post_id !== $post->id) {
            throw HttpException::notFound();
        }

        $this->content->restore($post, $model, $user);

        return $this->respond->redirect("/admin/{$section}/{$post->id}/edit", 'The earlier version was restored.');
    }

    /** The post as the public site would show it, for drafts and scheduled posts too. */
    #[Get('/admin/' . self::SECTION . '/{id:\d+}/preview', name: 'admin.content.preview')]
    public function preview(ServerRequestInterface $request, string $section, int $id): ResponseInterface
    {
        $post = $this->editable(Guard::userFrom($request), $section, $id);

        return $this->site->renderPost($post, preview: true);
    }

    private function editable(User $user, string $section, int $id): Post
    {
        $post = Post::with('author')->find($id);
        if (!$post instanceof Post || $post->type !== self::type($section)) {
            throw HttpException::notFound();
        }
        if (!$this->policy->canEdit($user, $post)) {
            throw new HttpException(403, 'Forbidden');
        }

        return $post;
    }

    /** @return array<string, mixed> */
    private function listItem(Post $post, User $user): array
    {
        return [
            'id' => $post->id,
            'title' => $post->title,
            'state' => $post->state(),
            'url' => $post->url(),
            'author' => $post->authorModel()?->name,
            'published_at' => $post->published_at?->format(DATE_ATOM),
            'updated_at' => $post->updated_at?->format(DATE_ATOM),
            'can_edit' => $this->policy->canEdit($user, $post),
        ];
    }

    /** @return array{categories: list<array{id: int, name: string}>, can_publish: bool} */
    private function editorOptions(User $user, string $type): array
    {
        $categories = [];
        if ($type === Post::TYPE_POST) {
            foreach (Term::query()->where('taxonomy', Term::CATEGORY)->orderBy('name')->get() as $term) {
                $categories[] = ['id' => $term->id, 'name' => $term->name];
            }
        }

        return ['categories' => $categories, 'can_publish' => $this->policy->canPublish($user, $type)];
    }

    private static function type(string $section): string
    {
        return $section === 'pages' ? Post::TYPE_PAGE : Post::TYPE_POST;
    }
}
