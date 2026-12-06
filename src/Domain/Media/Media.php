<?php

declare(strict_types=1);

namespace Zenith\Domain\Media;

use DateTimeImmutable;
use Zenith\Domain\Users\User;
use ZiraPHP\Orm\Model\Model;
use ZiraPHP\Orm\Model\Relation\BelongsTo;

/**
 * An uploaded file. $path is relative to the media storage, such as
 * "2026/12/3f9a1c0b7d2e4f61.jpg"; $sizes holds the smaller copies of an image.
 *
 * @property int $id
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size
 * @property int|null $width
 * @property int|null $height
 * @property array<string, array{path: string, width: int, height: int}>|null $sizes
 * @property string|null $alt
 * @property int|null $uploaded_by
 * @property DateTimeImmutable|null $created_at
 * @property DateTimeImmutable|null $updated_at
 */
final class Media extends Model
{
    public const KIND_IMAGE = 'image';
    public const KIND_DOCUMENT = 'document';
    public const KIND_AUDIO = 'audio';
    public const KIND_VIDEO = 'video';

    protected ?string $table = 'media';

    protected array $fillable = ['alt'];

    protected array $casts = [
        'id' => 'int',
        'size' => 'int',
        'width' => 'int',
        'height' => 'int',
        'sizes' => 'array',
        'uploaded_by' => 'int',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /** @return BelongsTo<User> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function kind(): string
    {
        return self::kindOf($this->mime_type);
    }

    public static function kindOf(string $mimeType): string
    {
        return match (true) {
            str_starts_with($mimeType, 'image/') => self::KIND_IMAGE,
            str_starts_with($mimeType, 'audio/') => self::KIND_AUDIO,
            str_starts_with($mimeType, 'video/') => self::KIND_VIDEO,
            default => self::KIND_DOCUMENT,
        };
    }

    public function isImage(): bool
    {
        return $this->kind() === self::KIND_IMAGE;
    }

    /**
     * Every stored file of this upload: the original and its smaller copies.
     *
     * @return list<string>
     */
    public function files(): array
    {
        $files = [$this->path];
        foreach ($this->sizes ?? [] as $size) {
            $files[] = $size['path'];
        }

        return $files;
    }
}
