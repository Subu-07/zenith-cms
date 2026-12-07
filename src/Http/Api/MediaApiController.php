<?php

declare(strict_types=1);

namespace Zenith\Http\Api;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Media\Media;
use Zenith\Domain\Media\MediaPolicy;
use ZiraPHP\Core\Http\Responder;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Router\Attribute\Middleware;

/**
 * GET /api/v1/media: the media library. It may list files that no published
 * post uses yet, so it needs a token whose user may upload media.
 */
#[Middleware(ApiMiddleware::class)]
final class MediaApiController
{
    public function __construct(
        private readonly ApiPresenter $present,
        private readonly ApiMiddleware $api,
        private readonly Responder $responder,
        private readonly MediaPolicy $policy,
    ) {
    }

    #[Get('/api/v1/media', name: 'api.media.index')]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $denied = $this->denied($request);
        if ($denied !== null) {
            return $denied;
        }

        $params = $request->getQueryParams();
        [$page, $perPage] = ContentApiController::paging($params, 20);
        $query = Media::query()->orderByDesc('id');
        $kind = $params['kind'] ?? null;
        if (in_array($kind, [Media::KIND_IMAGE, Media::KIND_AUDIO, Media::KIND_VIDEO], true)) {
            $query->where('mime_type', 'like', $kind . '/%');
        }
        $result = $query->paginate($perPage, $page);

        return $this->responder->json([
            'data' => array_map($this->present->media(...), $result->items),
            'meta' => ['page' => $result->currentPage, 'per_page' => $perPage, 'total' => $result->total, 'last_page' => $result->lastPage()],
            'links' => ContentApiController::links($request, $result->currentPage, $result->lastPage()),
        ]);
    }

    #[Get('/api/v1/media/{id:\d+}', name: 'api.media.show')]
    public function show(ServerRequestInterface $request, int $id): ResponseInterface
    {
        $denied = $this->denied($request);
        if ($denied !== null) {
            return $denied;
        }
        $media = Media::find($id);

        return $media instanceof Media
            ? $this->responder->json(['data' => $this->present->media($media)])
            : $this->api->error(404, sprintf('There is no file with id %d.', $id));
    }

    private function denied(ServerRequestInterface $request): ?ResponseInterface
    {
        $user = ApiMiddleware::user($request);
        if ($user === null) {
            return $this->api->error(401, 'The media library needs an API token.');
        }

        return $this->policy->canUpload($user) ? null : $this->api->error(403, 'This token\'s user may not use the media library.');
    }
}
