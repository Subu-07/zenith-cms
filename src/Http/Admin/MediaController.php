<?php

declare(strict_types=1);

namespace Zenith\Http\Admin;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Zenith\Domain\Exception\ValidationException;
use Zenith\Domain\Media\Media;
use Zenith\Domain\Media\MediaPolicy;
use Zenith\Domain\Media\MediaService;
use Zenith\Domain\Users\User;
use Zenith\Http\Admin\Support\AdminResponder;
use Zenith\Http\Auth\Guard;
use Zenith\Http\Middleware\Authenticate;
use ZiraPHP\Core\Http\Exception\HttpException;
use ZiraPHP\Core\Http\Responder;
use ZiraPHP\Orm\Model\ModelQuery;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Router\Attribute\Middleware;
use ZiraPHP\Router\Attribute\Post;
use ZiraPHP\Router\Attribute\Prefix;

/**
 * The media library page, plus the JSON endpoints the library and the media
 * picker in the editor use: list, details, upload.
 */
#[Prefix('/admin/media', name: 'admin.media.')]
#[Middleware(Authenticate::class)]
final class MediaController
{
    private const KINDS = ['all', Media::KIND_IMAGE, Media::KIND_DOCUMENT, Media::KIND_AUDIO, Media::KIND_VIDEO];

    public function __construct(
        private readonly AdminResponder $respond,
        private readonly Responder $responder,
        private readonly MediaService $media,
        private readonly MediaPolicy $policy,
        private readonly int $perPage = 40,
    ) {
    }

    #[Get('', name: 'index')]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $user = $this->authorizeLibrary($request);
        [$kind, $search, $page] = self::filters($request);

        $counts = [];
        foreach (self::KINDS as $k) {
            $counts[$k] = self::ofKind(Media::query(), $k)->count();
        }

        return $this->respond->page($request, 'Media/Index', [
            ...$this->listing($user, $kind, $search, $page),
            'counts' => $counts,
            'kind' => $kind,
            'search' => $search,
            'upload' => $this->uploadRules(),
        ]);
    }

    /** The library as JSON, for the media picker. */
    #[Get('/library', name: 'library')]
    public function library(ServerRequestInterface $request): ResponseInterface
    {
        $user = $this->authorizeLibrary($request);
        [$kind, $search, $page] = self::filters($request);

        return $this->responder->json([
            ...$this->listing($user, $kind, $search, $page),
            'upload' => $this->uploadRules(),
        ]);
    }

    /** One file, with where it is used, as JSON. */
    #[Get('/{id:\d+}', name: 'show')]
    public function show(ServerRequestInterface $request, int $id): ResponseInterface
    {
        $user = $this->authorizeLibrary($request);
        $media = self::find($id);

        return $this->responder->json([
            'media' => [
                ...$this->media->summary($media, self::uploader($media)),
                'can_change' => $this->policy->canChange($user, $media),
                'usage' => $this->media->usage($media),
            ],
        ]);
    }

    #[Post('', name: 'store')]
    public function store(ServerRequestInterface $request): ResponseInterface
    {
        $user = $this->authorizeLibrary($request);
        $file = $request->getUploadedFiles()['file'] ?? null;

        if (!$file instanceof UploadedFileInterface) {
            $length = (int) $request->getHeaderLine('Content-Length');
            $limit = self::iniBytes('post_max_size');

            return $this->respond->invalid(['file' => $limit > 0 && $length > $limit
                ? sprintf('The file is larger than the server allows (%s).', MediaService::formatBytes($limit))
                : 'Choose a file to upload.']);
        }

        $error = match ($file->getError()) {
            UPLOAD_ERR_OK => null,
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => sprintf('The file is larger than the server allows (%s).', MediaService::formatBytes($this->maxUploadSize())),
            UPLOAD_ERR_PARTIAL => 'The upload was interrupted. Try again.',
            UPLOAD_ERR_NO_FILE => 'Choose a file to upload.',
            default => 'The server could not receive the file (error ' . $file->getError() . ').',
        };
        if ($error !== null) {
            return $this->respond->invalid(['file' => $error]);
        }

        $temporary = (string) tempnam(sys_get_temp_dir(), 'zenith-upload-');
        try {
            $file->moveTo($temporary);
            $media = $this->media->store($temporary, (string) $file->getClientFilename(), $user);
        } catch (ValidationException $e) {
            return $this->respond->invalid($e->errors());
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }

        return $this->responder->json([
            'media' => [...$this->media->summary($media, $user), 'can_change' => true],
        ], 201);
    }

    #[Post('/{id:\d+}', name: 'update')]
    public function update(ServerRequestInterface $request, int $id): ResponseInterface
    {
        $media = $this->findChangeable($request, $id);
        $input = AdminResponder::input($request);

        try {
            $this->media->update($media, $input);
        } catch (ValidationException $e) {
            return $this->respond->invalid($e->errors());
        }

        return $this->respond->redirect(self::back($input), sprintf('"%s" was updated.', $media->original_name));
    }

    #[Post('/{id:\d+}/delete', name: 'delete')]
    public function delete(ServerRequestInterface $request, int $id): ResponseInterface
    {
        $media = $this->findChangeable($request, $id);
        $this->media->delete($media);

        return $this->respond->redirect(self::back(AdminResponder::input($request), dropPage: true), sprintf('"%s" was deleted.', $media->original_name));
    }

    /**
     * @return array{items: list<array<string, mixed>>, pagination: array{page: int, last_page: int, total: int}}
     */
    private function listing(User $user, string $kind, string $search, int $page): array
    {
        $query = self::ofKind(Media::query()->with('uploader'), $kind)->orderByDesc('id');
        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('original_name', 'like', '%' . $search . '%')->orWhere('alt', 'like', '%' . $search . '%');
            });
        }
        $result = $query->paginate($this->perPage, $page);
        if ($page > 1 && $result->items === []) {
            throw HttpException::notFound();
        }

        return [
            'items' => array_map(fn (Media $media): array => [
                ...$this->media->summary($media, self::uploader($media)),
                'can_change' => $this->policy->canChange($user, $media),
            ], $result->items),
            'pagination' => ['page' => $result->currentPage, 'last_page' => $result->lastPage(), 'total' => $result->total],
        ];
    }

    /**
     * @param ModelQuery<Media> $query
     * @return ModelQuery<Media>
     */
    private static function ofKind(ModelQuery $query, string $kind): ModelQuery
    {
        return match ($kind) {
            Media::KIND_IMAGE => $query->where('mime_type', 'like', 'image/%'),
            Media::KIND_AUDIO => $query->where('mime_type', 'like', 'audio/%'),
            Media::KIND_VIDEO => $query->where('mime_type', 'like', 'video/%'),
            Media::KIND_DOCUMENT => $query->where('mime_type', 'not like', 'image/%')
                ->where('mime_type', 'not like', 'audio/%')
                ->where('mime_type', 'not like', 'video/%'),
            default => $query,
        };
    }

    /** @return array{max_size: int, max_size_label: string, accept: string, extensions: list<string>} */
    private function uploadRules(): array
    {
        $max = $this->maxUploadSize();
        $extensions = $this->media->allowedExtensions();

        return [
            'max_size' => $max,
            'max_size_label' => MediaService::formatBytes($max),
            'accept' => implode(',', [...$this->media->allowedTypes(), ...array_map(static fn (string $e): string => '.' . $e, $extensions)]),
            'extensions' => $extensions,
        ];
    }

    /** The largest upload that gets through: Zenith's limit or PHP's, whichever is lower. */
    private function maxUploadSize(): int
    {
        $limits = array_filter(
            [$this->media->maxSize(), self::iniBytes('upload_max_filesize'), self::iniBytes('post_max_size')],
            static fn (int $limit): bool => $limit > 0,
        );

        return $limits === [] ? $this->media->maxSize() : min($limits);
    }

    /** A php.ini size such as "8M" in bytes; 0 for no limit. */
    private static function iniBytes(string $key): int
    {
        $value = trim((string) ini_get($key));
        if ($value === '' || !preg_match('/^(\d+)\s*([KMG]?)/i', $value, $m)) {
            return 0;
        }

        return (int) $m[1] * match (strtoupper($m[2])) {
            'G' => 1024 ** 3,
            'M' => 1024 ** 2,
            'K' => 1024,
            default => 1,
        };
    }

    /** @return array{string, string, int} kind, search, page */
    private static function filters(ServerRequestInterface $request): array
    {
        $query = $request->getQueryParams();
        $kind = is_string($query['type'] ?? null) && in_array($query['type'], self::KINDS, true) ? $query['type'] : 'all';
        $search = is_string($query['q'] ?? null) ? mb_substr(trim($query['q']), 0, 100) : '';
        $page = is_numeric($query['page'] ?? null) ? max(1, (int) $query['page']) : 1;

        return [$kind, $search, $page];
    }

    private function authorizeLibrary(ServerRequestInterface $request): User
    {
        $user = Guard::userFrom($request);
        if (!$this->policy->canUpload($user)) {
            throw new HttpException(403, 'Forbidden');
        }

        return $user;
    }

    private function findChangeable(ServerRequestInterface $request, int $id): Media
    {
        $media = self::find($id);
        if (!$this->policy->canChange(Guard::userFrom($request), $media)) {
            throw new HttpException(403, 'Forbidden');
        }

        return $media;
    }

    private static function find(int $id): Media
    {
        $media = Media::with('uploader')->find($id);
        if (!$media instanceof Media) {
            throw HttpException::notFound();
        }

        return $media;
    }

    private static function uploader(Media $media): ?User
    {
        $uploader = $media->getAttribute('uploader');

        return $uploader instanceof User ? $uploader : null;
    }

    /**
     * Where to go after a change: the library page the user came from. After
     * a delete that page may be empty, so the list starts from page 1 again.
     *
     * @param array<string, mixed> $input
     */
    private static function back(array $input, bool $dropPage = false): string
    {
        $back = is_string($input['back'] ?? null) ? $input['back'] : '';
        if (preg_match('~^/admin/media(\?[^\s#]*)?$~', $back) !== 1) {
            return '/admin/media';
        }
        if ($dropPage && str_contains($back, '?')) {
            parse_str((string) parse_url($back, PHP_URL_QUERY), $query);
            unset($query['page']);
            $back = '/admin/media' . ($query === [] ? '' : '?' . http_build_query($query));
        }

        return $back;
    }
}
