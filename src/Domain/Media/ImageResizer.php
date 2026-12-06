<?php

declare(strict_types=1);

namespace Zenith\Domain\Media;

use GdImage;

/**
 * Makes smaller copies of images with GD. JPEG photos are turned upright
 * using their EXIF orientation first.
 */
final class ImageResizer
{
    private const READERS = [
        'image/jpeg' => 'imagecreatefromjpeg',
        'image/png' => 'imagecreatefrompng',
        'image/gif' => 'imagecreatefromgif',
        'image/webp' => 'imagecreatefromwebp',
    ];

    public function supports(string $mimeType): bool
    {
        $reader = self::READERS[$mimeType] ?? null;

        return $reader !== null && function_exists($reader);
    }

    /**
     * The width and height the image is shown at, after EXIF rotation.
     *
     * @return array{int, int}|null Null when the file is not a readable image.
     */
    public function dimensions(string $file, string $mimeType): ?array
    {
        $info = @getimagesize($file);
        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            return null;
        }

        return self::orientation($file, $mimeType) >= 5 ? [$info[1], $info[0]] : [$info[0], $info[1]];
    }

    /**
     * Write a copy of $file that fits in $maxWidth x $maxHeight to a temporary file.
     *
     * @return array{file: string, width: int, height: int, mime_type: string}|null Null when the
     *     image already fits or cannot be read. The caller deletes the file.
     */
    public function resize(string $file, string $mimeType, int $maxWidth, int $maxHeight): ?array
    {
        $dimensions = $this->dimensions($file, $mimeType);
        if ($dimensions === null || !$this->supports($mimeType)) {
            return null;
        }
        [$width, $height] = $dimensions;
        if ($width <= $maxWidth && $height <= $maxHeight) {
            return null;
        }

        $image = $this->read($file, $mimeType);
        if ($image === null) {
            return null;
        }

        $scale = min($maxWidth / $width, $maxHeight / $height);
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $copy = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagefill($copy, 0, 0, (int) imagecolorallocatealpha($copy, 0, 0, 0, 127));
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $newWidth, $newHeight, imagesx($image), imagesy($image));
        imagedestroy($image);

        $target = (string) tempnam(sys_get_temp_dir(), 'zenith-');
        // GIF copies become PNG: GD's GIF output would lose the smooth edges of resampling.
        $outputType = $mimeType === 'image/gif' ? 'image/png' : $mimeType;
        $written = match ($outputType) {
            'image/jpeg' => imagejpeg($copy, $target, 82),
            'image/webp' => imagewebp($copy, $target, 80),
            default => imagepng($copy, $target, 6),
        };
        imagedestroy($copy);
        if (!$written) {
            @unlink($target);

            return null;
        }

        return ['file' => $target, 'width' => $newWidth, 'height' => $newHeight, 'mime_type' => $outputType];
    }

    private function read(string $file, string $mimeType): ?GdImage
    {
        $reader = self::READERS[$mimeType];
        $image = @$reader($file);
        if (!$image instanceof GdImage) {
            return null;
        }
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        $rotated = match (self::orientation($file, $mimeType)) {
            3 => imagerotate($image, 180, 0),
            5, 6 => imagerotate($image, -90, 0),
            7, 8 => imagerotate($image, 90, 0),
            default => $image,
        };
        if (!$rotated instanceof GdImage) {
            return $image;
        }
        match (self::orientation($file, $mimeType)) {
            2, 5, 7 => imageflip($rotated, IMG_FLIP_HORIZONTAL),
            4 => imageflip($rotated, IMG_FLIP_VERTICAL),
            default => null,
        };

        return $rotated;
    }

    /** The EXIF orientation of a JPEG (1 to 8); 1, upright, for anything else. */
    private static function orientation(string $file, string $mimeType): int
    {
        if ($mimeType !== 'image/jpeg' || !function_exists('exif_read_data')) {
            return 1;
        }
        $exif = @exif_read_data($file);
        $orientation = is_array($exif) ? ($exif['Orientation'] ?? 1) : 1;

        return is_int($orientation) && $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
    }
}
