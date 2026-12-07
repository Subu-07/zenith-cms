<?php

declare(strict_types=1);

namespace Zenith\Http\Api;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Content\Slugger;
use Zenith\Domain\Content\Term;
use Zenith\Domain\Content\TermService;
use ZiraPHP\Core\Http\Responder;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Router\Attribute\Middleware;

/** GET /api/v1/categories and /api/v1/tags. Counts include only published posts. */
#[Middleware(ApiMiddleware::class)]
final class TaxonomyApiController
{
    private const TAXONOMY = '{taxonomy:categories|tags}';

    public function __construct(
        private readonly ApiPresenter $present,
        private readonly ApiMiddleware $api,
        private readonly Responder $responder,
        private readonly TermService $terms,
    ) {
    }

    #[Get('/api/v1/' . self::TAXONOMY, name: 'api.terms.index')]
    public function index(ServerRequestInterface $request, string $taxonomy): ResponseInterface
    {
        [$page, $perPage] = ContentApiController::paging($request->getQueryParams(), 100);
        $result = Term::query()->where('taxonomy', self::taxonomy($taxonomy))->orderBy('name')->paginate($perPage, $page);
        $counts = $this->terms->publishedCounts();

        return $this->responder->json([
            'data' => array_map(fn (Term $term): array => $this->item($term, $counts), $result->items),
            'meta' => ['page' => $result->currentPage, 'per_page' => $perPage, 'total' => $result->total, 'last_page' => $result->lastPage()],
            'links' => ContentApiController::links($request, $result->currentPage, $result->lastPage()),
        ]);
    }

    #[Get('/api/v1/' . self::TAXONOMY . '/{slug:' . Slugger::PATTERN . '}', name: 'api.terms.show')]
    public function show(string $taxonomy, string $slug): ResponseInterface
    {
        $term = Term::findBySlug(self::taxonomy($taxonomy), $slug);
        if ($term === null) {
            return $this->api->error(404, sprintf('There is no %s "%s".', self::taxonomy($taxonomy), $slug));
        }

        return $this->responder->json(['data' => $this->item($term, $this->terms->publishedCounts())]);
    }

    /**
     * @param array<int, int> $counts
     * @return array<string, mixed>
     */
    private function item(Term $term, array $counts): array
    {
        return [...$this->present->term($term), 'description' => $term->description, 'count' => $counts[$term->id] ?? 0];
    }

    private static function taxonomy(string $plural): string
    {
        return $plural === 'tags' ? Term::TAG : Term::CATEGORY;
    }
}
