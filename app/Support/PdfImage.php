<?php

namespace App\Support;

use GdImage;
use Illuminate\Support\Facades\Storage;

/**
 * Prépare les images intégrées dans les PDF Dompdf : redimensionnement à la
 * résolution d'impression utile, suppression des métadonnées et réencodage
 * (PNG compressé / PNG palette quand c'est sans perte, JPEG sinon).
 *
 * Les fichiers originaux ne sont jamais modifiés : les dérivés sont mis en
 * cache sous storage/app/public/fournisseurs/pdf/{sha1}/{mtime}-{largeur}-{WxH}.{ext}.
 */
class PdfImage
{
    /**
     * Facteur entre la largeur d'affichage CSS (px à 96 dpi) et la largeur
     * maximale du dérivé (~240 dpi : qualité d'impression avec marge).
     */
    private const DPI_FACTOR = 2.5;

    private const JPEG_QUALITY = 85;

    private const MAX_PALETTE_COLORS = 256;

    /** @var array<string, string|null> */
    private static array $cache = [];

    public static function dataUri(?string $relativePath, int $displayWidthPx): ?string
    {
        if (! $relativePath) {
            return null;
        }

        $disk = Storage::disk('public');
        $source = $disk->path($relativePath);

        if (! is_file($source)) {
            return null;
        }

        $cacheKey = $relativePath.'|'.$displayWidthPx.'|'.(@filemtime($source) ?: 0);

        if (array_key_exists($cacheKey, self::$cache)) {
            return self::$cache[$cacheKey];
        }

        $target = self::optimize($relativePath, $displayWidthPx);

        if ($target !== null) {
            $bytes = @file_get_contents($target);
            $mime = mime_content_type($target) ?: 'image/png';
        } else {
            $bytes = @file_get_contents($source);
            $mime = mime_content_type($source) ?: 'image/png';
        }

        if ($bytes === false) {
            return self::$cache[$cacheKey] = null;
        }

        return self::$cache[$cacheKey] = 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    /**
     * Supprime les dérivés d'une image (remplacement ou suppression du fournisseur).
     */
    public static function forget(?string $relativePath): void
    {
        if (! $relativePath) {
            return;
        }

        $disk = Storage::disk('public');
        $directory = self::derivativeDirectory($relativePath);

        if ($disk->exists($directory)) {
            $disk->deleteDirectory($directory);
        }

        foreach (array_keys(self::$cache) as $key) {
            if (str_starts_with($key, $relativePath.'|')) {
                unset(self::$cache[$key]);
            }
        }
    }

    private static function derivativeDirectory(string $relativePath): string
    {
        return 'fournisseurs/pdf/'.sha1($relativePath);
    }

    private static function optimize(string $relativePath, int $displayWidthPx): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $disk = Storage::disk('public');
        $source = $disk->path($relativePath);
        $stat = @getimagesize($source);

        if (! $stat || empty($stat[0]) || empty($stat[1])) {
            return null;
        }

        $maxWidth = (int) ceil($displayWidthPx * self::DPI_FACTOR);
        $maxHeight = $maxWidth * 2;
        $directory = self::derivativeDirectory($relativePath);
        $mtime = @filemtime($source) ?: 0;

        foreach ($disk->files($directory) as $existing) {
            if (str_starts_with(basename($existing), $mtime.'-'.$maxWidth.'-')) {
                return $disk->path($existing);
            }
        }

        $data = @file_get_contents($source);

        if ($data === false) {
            return null;
        }

        $image = @imagecreatefromstring($data);

        if (! $image instanceof GdImage) {
            return null;
        }

        $resized = null;

        try {
            $width = imagesx($image);
            $height = imagesy($image);
            $scale = min(1, $maxWidth / $width, $maxHeight / $height);
            $newWidth = max(1, (int) round($width * $scale));
            $newHeight = max(1, (int) round($height * $scale));

            $resized = imagecreatetruecolor($newWidth, $newHeight);
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
            imagefilledrectangle($resized, 0, 0, $newWidth, $newHeight, $transparent);
            imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

            $hasAlpha = self::hasTransparency($resized, $newWidth, $newHeight);
            $candidates = [];

            if ($hasAlpha) {
                $png = self::encodePng($resized);
                if ($png !== null) {
                    $candidates['png'] = $png;
                }
            } else {
                $palettePng = self::encodePalettePng($resized);
                if ($palettePng !== null) {
                    $candidates['png'] = $palettePng;
                }

                if (! isset($candidates['png'])) {
                    $png = self::encodePng($resized);
                    if ($png !== null) {
                        $candidates['png'] = $png;
                    }
                }

                $jpeg = self::encodeJpeg($resized);
                if ($jpeg !== null) {
                    $candidates['jpg'] = $jpeg;
                }
            }

            $bestBytes = null;
            $bestExtension = null;

            foreach ($candidates as $extension => $bytes) {
                if ($bestBytes === null || strlen($bytes) < strlen($bestBytes)) {
                    $bestBytes = $bytes;
                    $bestExtension = $extension;
                }
            }

            if ($bestBytes === null || $bestExtension === null) {
                return null;
            }

            $sourceMime = mime_content_type($source) ?: '';

            if (in_array($sourceMime, ['image/png', 'image/jpeg'], true) && strlen($bestBytes) >= strlen($data)) {
                return $source;
            }

            $relativeTarget = $directory.'/'.$mtime.'-'.$maxWidth.'-'.$newWidth.'x'.$newHeight.'.'.$bestExtension;
            $disk->put($relativeTarget, $bestBytes);

            return $disk->path($relativeTarget);
        } finally {
            if ($resized instanceof GdImage) {
                imagedestroy($resized);
            }
            imagedestroy($image);
        }
    }

    private static function hasTransparency(GdImage $image, int $width, int $height): bool
    {
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if (((imagecolorat($image, $x, $y) >> 24) & 0x7F) > 0) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function countDistinctColors(GdImage $image, int $width, int $height): int
    {
        $colors = [];

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $colors[imagecolorat($image, $x, $y)] = true;

                if (count($colors) > self::MAX_PALETTE_COLORS) {
                    return self::MAX_PALETTE_COLORS + 1;
                }
            }
        }

        return count($colors);
    }

    private static function encodePng(GdImage $image): ?string
    {
        ob_start();
        $ok = imagepng($image, null, 9);
        $bytes = ob_get_clean();

        return ($ok && is_string($bytes) && $bytes !== '') ? $bytes : null;
    }

    /**
     * PNG indexé, uniquement si l'image contient <= 256 couleurs : conversion
     * strictement sans perte, beaucoup plus compacte pour un logo à plat.
     */
    private static function encodePalettePng(GdImage $image): ?string
    {
        $width = imagesx($image);
        $height = imagesy($image);

        if (self::countDistinctColors($image, $width, $height) > self::MAX_PALETTE_COLORS) {
            return null;
        }

        $copy = imagecreatetruecolor($width, $height);
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagecopy($copy, $image, 0, 0, 0, 0, $width, $height);

        if (! imagetruecolortopalette($copy, false, self::MAX_PALETTE_COLORS)) {
            imagedestroy($copy);

            return null;
        }

        $bytes = self::encodePng($copy);
        imagedestroy($copy);

        return $bytes;
    }

    private static function encodeJpeg(GdImage $image): ?string
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $opaque = imagecreatetruecolor($width, $height);

        imagefill($opaque, 0, 0, imagecolorallocate($opaque, 255, 255, 255));
        imagecopy($opaque, $image, 0, 0, 0, 0, $width, $height);

        ob_start();
        $ok = imagejpeg($opaque, null, self::JPEG_QUALITY);
        $bytes = ob_get_clean();
        imagedestroy($opaque);

        return ($ok && is_string($bytes) && $bytes !== '') ? $bytes : null;
    }
}
