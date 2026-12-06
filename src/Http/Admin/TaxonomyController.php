<?php

declare(strict_types=1);

namespace Zenith\Http\Admin;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Content\Term;
use Zenith\Domain\Content\TermService;
use Zenith\Domain\Exception\ValidationException;
use Zenith\Domain\Users\Permission;
use Zenith\Http\Admin\Support\AdminResponder;
use Zenith\Http\Auth\Guard;
use Zenith\Http\Middleware\Authenticate;
use ZiraPHP\Core\Http\Exception\HttpException;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Router\Attribute\Middleware;
use ZiraPHP\Router\Attribute\Post;
use ZiraPHP\Router\Attribute\Prefix;

/** Categories and tags. */
#[Prefix('/admin/taxonomy', name: 'admin.taxonomy.')]
#[Middleware(Authenticate::class)]
final class TaxonomyController
{
    public function __construct(
        private readonly AdminResponder $respond,
        private readonly TermService $terms,
    ) {
    }

    #[Get('', name: 'index')]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        Guard::authorize($request, Permission::TAXONOMY_MANAGE);
        $tab = ($request->getQueryParams()['tab'] ?? null) === Term::TAG ? Term::TAG : Term::CATEGORY;
        $counts = $this->terms->counts();

        $terms = [];
        foreach (Term::query()->where('taxonomy', $tab)->orderBy('name')->get() as $term) {
            $terms[] = [
                ...$term->summary(),
                'description' => $term->description ?? '',
                'count' => $counts[$term->id] ?? 0,
            ];
        }

        return $this->respond->page($request, 'Taxonomy/Index', ['tab' => $tab, 'terms' => $terms]);
    }

    #[Post('', name: 'store')]
    public function store(ServerRequestInterface $request): ResponseInterface
    {
        Guard::authorize($request, Permission::TAXONOMY_MANAGE);
        $input = AdminResponder::input($request);
        $taxonomy = is_string($input['taxonomy'] ?? null) ? $input['taxonomy'] : '';

        try {
            $term = $this->terms->create($taxonomy, self::fields($input));
        } catch (ValidationException $e) {
            return $this->respond->invalid($e->errors());
        }

        return $this->respond->redirect('/admin/taxonomy?tab=' . $term->taxonomy, sprintf('"%s" was added.', $term->name));
    }

    #[Post('/{id:\d+}', name: 'update')]
    public function update(ServerRequestInterface $request, int $id): ResponseInterface
    {
        Guard::authorize($request, Permission::TAXONOMY_MANAGE);
        $term = self::find($id);

        try {
            $this->terms->update($term, self::fields(AdminResponder::input($request)));
        } catch (ValidationException $e) {
            return $this->respond->invalid($e->errors());
        }

        return $this->respond->redirect('/admin/taxonomy?tab=' . $term->taxonomy, sprintf('"%s" was updated.', $term->name));
    }

    #[Post('/{id:\d+}/delete', name: 'delete')]
    public function delete(ServerRequestInterface $request, int $id): ResponseInterface
    {
        Guard::authorize($request, Permission::TAXONOMY_MANAGE);
        $term = self::find($id);
        $this->terms->delete($term);

        return $this->respond->redirect('/admin/taxonomy?tab=' . $term->taxonomy, sprintf('"%s" was deleted.', $term->name));
    }

    private static function find(int $id): Term
    {
        $term = Term::find($id);
        if (!$term instanceof Term) {
            throw HttpException::notFound();
        }

        return $term;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{name: mixed, slug: mixed, description: mixed}
     */
    private static function fields(array $input): array
    {
        return ['name' => $input['name'] ?? null, 'slug' => $input['slug'] ?? null, 'description' => $input['description'] ?? null];
    }
}
