<?php

declare(strict_types=1);

namespace Zenith\Domain\Media;

use DateTimeInterface;
use finfo;
use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;
use Zenith\Domain\Exception\ValidationException;
use Zenith\Domain\Media\Event\MediaDeleted;
use Zenith\Domain\Media\Event\MediaUploaded;
use Zenith\Domain\Users\User;
use ZiraPHP\Orm\Connection;

/**
 * Stores, describes and deletes uploads.
 *
 * The file type is detected from the content, never taken from the name, and
 * the stored name is random, so an upload cannot pose as a script or replace
 * another file.
 */
final class MediaService
{
    /**
     * @param array<string, string> $types MIME type => extension
     * @param array<string, array{int, int}> $sizes name => [max width, max height]
     */
    public function __construct(
        private readonly MediaStorage $storage,
        private readonly ImageResizer $resizer,
        private readonly Connection $connection,
        private readonly int $maxSize,
        private readonly int $maxPixels,
        private readonly array $types,
        private readonly array $sizes,
        private readonly ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Store the local file $file, uploaded as $originalName.
     *
     * @throws ValidationException
     */
    public function store(string $file, string $originalName, User $uploader): Media
    {
        $size = is_file($file) ? (int) filesize($file) : 0;
        if ($size === 0) {
            throw new ValidationException(['file' => 'The file is empty.']);
        }
        if ($size > $this->maxSize) {
            throw new ValidationException(['file' => sprintf('The file is larger than %s.', self::formatBytes($this->maxSize))]);
        }

        $mimeType = (string) (new finfo(FILEINFO_MIME_TYPE))->file($file);
        $extension = $this->types[$mimeType] ?? null;
        if ($extension === null) {
            throw new ValidationException(['file' => sprintf(
                'This type of file is not allowed. Upload one of: %s.',
                implode(', ', $this->allowedExtensions()),
            )]);
        }

        $width = $height = null;
        if (Media::kindOf($mimeType) === Media::KIND_IMAGE) {
            $dimensions = $this->resizer->dimensions($file, $mimeType);
            if ($dimensions === null) {
                throw new ValidationException(['file' => 'The image could not be read. It may be damaged.']);
            }
            [$width, $height] = $dimensions;
            if ($width * $height > $this->maxPixels) {
                throw new ValidationException(['file' => sprintf(
                    'The image is too large (%d × %d pixels). Make it smaller than %d megapixels.',
                    $width,
                    $height,
                    intdiv($this->maxPixels, 1_000_000),
                )]);
            }
        }

        $base = gmdate('Y/m') . '/' . bin2hex(random_bytes(8));
        $path = $base . '.' . $extension;
        $stored = [];
        try {
            $this->storage->put($file, $path);
            $stored[] = $path;
            $copies = $this->copies($file, $mimeType, $base, $stored);
        } catch (Throwable $e) {
            foreach ($stored as $storedPath) {
                $this->storage->delete($storedPath);
            }
            throw $e;
        }

        $media = new Media();
        $media->forceFill([
            'path' => $path,
            'original_name' => self::cleanName($originalName, $extension),
            'mime_type' => $mimeType,
            'size' => $size,
            'width' => $width,
            'height' => $height,
            'sizes' => $copies === [] ? null : $copies,
            'uploaded_by' => $uploader->id,
        ]);
        $media->save();
        $this->events?->dispatch(new MediaUploaded($media));

        return $media;
    }

    /**
     * @param array<string, mixed> $data alt
     * @throws ValidationException
     */
    public function update(Media $media, array $data): Media
    {
        $alt = $data['alt'] ?? '';
        $alt = is_scalar($alt) ? trim((string) $alt) : '';
        if (mb_strlen($alt) > 255) {
            throw new ValidationException(['alt' => 'The alt text may be at most 255 characters.']);
        }
        $media->forceFill(['alt' => $alt === '' ? null : $alt]);
        $media->save();

        return $media;
    }

    public function delete(Media $media): void
    {
        $media->delete();
        foreach ($media->files() as $path) {
            $this->storage->delete($path);
        }
        $this->events?->dispatch(new MediaDeleted($media));
    }

    public function url(Media $media, ?string $size = null): string
    {
        $path = $size !== null ? ($media->sizes[$size]['path'] ?? $media->path) : $media->path;

        return $this->storage->url($path);
    }

    /**
     * How many posts and pages show this file, in their body or as featured image.
     */
    public function usage(Media $media): int
    {
        $urls = array_map($this->storage->url(...), $media->files());

        return $this->connection->table('posts')->where(function ($query) use ($urls): void {
            foreach ($urls as $url) {
                $query->orWhere('featured_image', $url)->orWhere('body', 'like', '%' . $url . '%');
            }
        })->count();
    }

    /**
     * What the admin panel shows about a file.
     *
     * @return array<string, mixed>
     */
    public function summary(Media $media, ?User $uploader = null): array
    {
        $sizes = [];
        foreach ($media->sizes ?? [] as $name => $copy) {
            $sizes[$name] = ['url' => $this->storage->url($copy['path']), 'width' => $copy['width'], 'height' => $copy['height']];
        }
        $url = $this->url($media);

        return [
            'id' => $media->id,
            'url' => $url,
            'thumb' => $media->isImage() ? ($sizes['thumb']['url'] ?? $url) : null,
            'sizes' => (object) $sizes,
            'name' => $media->original_name,
            'mime_type' => $media->mime_type,
            'kind' => $media->kind(),
            'extension' => strtolower(pathinfo($media->path, PATHINFO_EXTENSION)),
            'size' => $media->size,
            'width' => $media->width,
            'height' => $media->height,
            'alt' => $media->alt ?? '',
            'uploaded_by' => $uploader?->name,
            'created_at' => $media->created_at?->format(DateTimeInterface::ATOM),
        ];
    }

    /** @return list<string> */
    public function allowedExtensions(): array
    {
        return array_values(array_unique($this->types));
    }

    /** @return list<string> */
    public function allowedTypes(): array
    {
        return array_keys($this->types);
    }

    public function maxSize(): int
    {
        return $this->maxSize;
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            return rtrim(rtrim(number_format($bytes / 1024 / 1024, 1), '0'), '.') . ' MB';
        }

        return $bytes >= 1024 ? round($bytes / 1024) . ' KB' : $bytes . ' bytes';
    }

    /**
     * Make the smaller copies of an image and store them next to the original.
     *
     * @param list<string> $stored Paths written so far; copies are added.
     * @return array<string, array{path: string, width: int, height: int}>
     */
    private function copies(string $file, string $mimeType, string $base, array &$stored): array
    {
        if (!$this->resizer->supports($mimeType)) {
            return [];
        }

        $copies = [];
        foreach ($this->sizes as $name => [$maxWidth, $maxHeight]) {
            $copy = $this->resizer->resize($file, $mimeType, $maxWidth, $maxHeight);
            if ($copy === null) {
                continue;
            }
            try {
                $path = $base . '-' . $name . '.' . ($this->types[$copy['mime_type']] ?? 'png');
                $this->storage->put($copy['file'], $path);
                $stored[] = $path;
                $copies[$name] = ['path' => $path, 'width' => $copy['width'], 'height' => $copy['height']];
            } finally {
                @unlink($copy['file']);
            }
        }

        return $copies;
    }

    /** The uploaded name, for display only: no folders or control characters, and the right extension. */
    private static function cleanName(string $name, string $extension): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', $name));
        $stem = pathinfo($name, PATHINFO_FILENAME);
        if ($stem === '' || $stem === '.') {
            $stem = 'file';
        }

        return mb_substr($stem, 0, 200) . '.' . $extension;
    }
}
