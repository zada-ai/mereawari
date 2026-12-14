<?php

namespace App\Support;

/**
 * Shrinks images used on the landing page: downscales anything wider than a limit and stores a
 * WebP copy (transparency kept). Phone screenshots straight from a device are often 1 MB+ PNGs,
 * which dominate the page weight.
 */
class LandingImage
{
    public const DIRECTORY = 'app/public/uploads/website/images';

    private const READERS = [
        'jpg' => 'imagecreatefromjpeg',
        'jpeg' => 'imagecreatefromjpeg',
        'png' => 'imagecreatefrompng',
        'webp' => 'imagecreatefromwebp',
    ];

    public static function path(string $filename): string
    {
        return storage_path(self::DIRECTORY . '/' . $filename);
    }

    /**
     * Writes an optimized WebP next to the original and returns its file name, or the original
     * name when it cannot be (or does not need to be) optimized.
     *
     * @param bool $deleteOriginal remove the source file when it was just uploaded and nothing else uses it
     */
    public static function optimize(?string $filename, int $maxWidth = 1200, int $quality = 82, bool $deleteOriginal = false): ?string
    {
        if (! $filename || str_contains($filename, '/') || str_contains($filename, ',')) {
            return $filename;
        }

        $source = self::path($filename);
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (! is_file($source) || ! isset(self::READERS[$extension]) || ! function_exists('imagewebp')) {
            return $filename;
        }

        $reader = self::READERS[$extension];
        $image = @$reader($source);

        if (! $image) {
            return $filename;
        }

        $isOptimized = str_ends_with($filename, '-opt.webp');

        // Already a WebP that fits: nothing left to gain.
        if ($isOptimized && imagesx($image) <= $maxWidth) {
            return $filename;
        }

        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        if (imagesx($image) > $maxWidth) {
            // The default (bilinear) mode: IMG_BICUBIC returns false on some GD builds.
            $scaled = imagescale($image, $maxWidth, -1);

            if ($scaled) {
                imagealphablending($scaled, false);
                imagesavealpha($scaled, true);
                $image = $scaled;
            }
        }

        $base = preg_replace('/(-opt)?\.[a-z0-9]+$/i', '', $filename);
        $target = $base . '-opt.webp';
        $temporary = self::path($target) . '.tmp';

        $written = imagewebp($image, $temporary, $quality);

        // Keep the original if the copy failed or did not save anything.
        if (! $written || ! is_file($temporary) || ($extension === 'webp' && ! $isOptimized && filesize($temporary) >= filesize($source))) {
            @unlink($temporary);

            return $filename;
        }

        rename($temporary, self::path($target));

        if ($deleteOriginal && $target !== $filename) {
            @unlink($source);
        }

        return $target;
    }
}
