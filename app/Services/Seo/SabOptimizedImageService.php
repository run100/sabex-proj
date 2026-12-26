<?php

namespace App\Services\Seo;

use GdImage;
use RuntimeException;
use Throwable;

class SabOptimizedImageService
{
    public const OPT_RELATIVE_ROOT = 'uploads/images/sab-opt';

    public const OPT_STORAGE_SUBPATH = 'app/public/images/sab-opt';

    public const MANIFEST_STORAGE_SUBPATH = 'app/public/images/sab-opt/manifest.json';

    /** @var array<string, array{width: int, height: int}|null> */
    private static array $dimensionsCache = [];

    /** @var array<string, array{width?: int, height?: int}>|null */
    private static ?array $manifestImagesCache = null;

    private static ?string $manifestCacheKey = null;

    /** @var array<string, bool> */
    private static array $fileExistsCache = [];

    public static function clearCache(): void
    {
        self::$dimensionsCache = [];
        self::$manifestImagesCache = null;
        self::$manifestCacheKey = null;
        self::$fileExistsCache = [];
    }

    public static function manifestPath(): string
    {
        return storage_path(self::MANIFEST_STORAGE_SUBPATH);
    }

    public static function optStoragePath(string $subpath = ''): string
    {
        $base = storage_path(self::OPT_STORAGE_SUBPATH);

        return $subpath === '' ? $base : $base.'/'.ltrim($subpath, '/');
    }

    public static function resolve(?string $url, string $preset = 'auto'): ?string
    {
        if ($url === null) {
            return null;
        }

        $trimmed = trim($url);
        if ($trimmed === '' || self::isExternalOrDataUrl($trimmed)) {
            return $url;
        }

        $hasLeadingSlash = str_starts_with($trimmed, '/');
        $cleanPath = self::stripQueryAndFragment($trimmed);
        $normalizedRel = ltrim($cleanPath, '/');
        if ($normalizedRel === '' || str_contains($normalizedRel, '..')) {
            return $url;
        }

        $effectivePreset = $preset === 'auto'
            ? self::detectPresetFromPath($normalizedRel)
            : $preset;

        if ($effectivePreset === null) {
            return $url;
        }

        $basename = pathinfo($normalizedRel, PATHINFO_FILENAME);
        if ($basename === '') {
            return $url;
        }

        $resolvedRel = match ($effectivePreset) {
            'thumb64' => self::resolveThumb64($normalizedRel, $basename),
            'card256' => self::resolveCard256($normalizedRel, $basename),
            'gallery240' => self::resolvePresetDerivative($normalizedRel, $basename, 'gallery', '240'),
            'mutation64' => self::resolvePresetDerivative($normalizedRel, $basename, 'mutations', '64'),
            'news1200' => self::resolvePresetDerivative($normalizedRel, $basename, 'news', '1200'),
            'game480' => self::resolvePresetDerivative($normalizedRel, $basename, 'games', '480'),
            'code960' => self::resolvePresetDerivative($normalizedRel, $basename, 'codes', '960'),
            default => null,
        };

        if ($resolvedRel === null) {
            return $url;
        }

        return self::formatUrlWithSlashStyle($resolvedRel, $hasLeadingSlash);
    }

    /**
     * @return array{width: int, height: int}|null
     */
    public static function dimensions(?string $url): ?array
    {
        if ($url === null) {
            return null;
        }

        $trimmed = trim($url);
        if ($trimmed === '' || self::isExternalOrDataUrl($trimmed)) {
            return null;
        }

        $cleanPath = self::stripQueryAndFragment($trimmed);
        $relative = ltrim($cleanPath, '/');
        if ($relative === '' || str_contains($relative, '..')) {
            return null;
        }

        $isUnitTest = self::isRunningUnitTests();
        if (! $isUnitTest && array_key_exists($relative, self::$dimensionsCache)) {
            return self::$dimensionsCache[$relative];
        }

        $manifestImages = self::loadManifestImages();
        if (isset($manifestImages[$relative])) {
            $entry = $manifestImages[$relative];
            $width = isset($entry['width']) ? (int) $entry['width'] : 0;
            $height = isset($entry['height']) ? (int) $entry['height'] : 0;
            if ($width > 0 && $height > 0 && (! $isUnitTest || self::publicFileExists($relative))) {
                $dims = ['width' => $width, 'height' => $height];
                if (! $isUnitTest) {
                    self::$dimensionsCache[$relative] = $dims;
                }

                return $dims;
            }
        }

        $absolute = self::resolveReadableLocalPath($relative);
        if ($absolute === null) {
            if (! $isUnitTest) {
                self::$dimensionsCache[$relative] = null;
            }

            return null;
        }

        $info = @getimagesize($absolute);
        if (! is_array($info) || ($info[0] ?? 0) <= 0 || ($info[1] ?? 0) <= 0) {
            if (! $isUnitTest) {
                self::$dimensionsCache[$relative] = null;
            }

            return null;
        }

        $dims = [
            'width' => (int) $info[0],
            'height' => (int) $info[1],
        ];
        if (! $isUnitTest) {
            self::$dimensionsCache[$relative] = $dims;
        }

        return $dims;
    }

    public static function rebirthSrcset(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $trimmed = trim($url);
        if ($trimmed === '' || self::isExternalOrDataUrl($trimmed)) {
            return null;
        }

        $cleanPath = self::stripQueryAndFragment($trimmed);
        $relative = ltrim($cleanPath, '/');
        if (preg_match('#^uploads/images/sab/rebirths/([a-zA-Z0-9._-]+)\.webp$#', $relative, $matches) !== 1) {
            return null;
        }

        $name = $matches[1];
        $rel768 = self::OPT_RELATIVE_ROOT."/rebirths/{$name}-768.webp";
        $rel1280 = self::OPT_RELATIVE_ROOT."/rebirths/{$name}-1280.webp";

        if (! self::publicFileExists($rel768) || ! self::publicFileExists($rel1280)) {
            return null;
        }

        return "/{$rel768} 768w, /{$rel1280} 1280w, {$trimmed} 1800w";
    }

    /**
     * Resize and convert a single image file to WebP (or PNG/JPEG), preserving alpha transparency.
     *
     * @return array{width: int, height: int, bytes: int}|null
     */
    public static function resizeToWebp(
        string $sourcePath,
        string $targetPath,
        int $maxWidth,
        ?int $maxHeight = null,
        int $quality = 80,
        bool $squarePad = false,
    ): ?array {
        return self::resizeToFile(
            $sourcePath,
            $targetPath,
            $maxWidth,
            $maxHeight ?? $maxWidth,
            'webp',
            $quality,
            $squarePad,
        );
    }

    /**
     * Resize and encode an image file using PHP GD while auto-detecting actual binary format.
     *
     * @return array{width: int, height: int, bytes: int}|null
     */
    public static function resizeToFile(
        string $sourcePath,
        string $targetPath,
        int $maxWidth,
        int $maxHeight,
        string $format = 'webp',
        int $quality = 80,
        bool $squarePad = false,
    ): ?array {
        self::assertSafeWritableTarget($targetPath);

        if (! is_file($sourcePath) || ! is_readable($sourcePath)) {
            return null;
        }

        $bytes = @file_get_contents($sourcePath);
        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        $srcImg = @imagecreatefromstring($bytes);
        unset($bytes);
        if (! ($srcImg instanceof GdImage)) {
            return null;
        }

        try {
            @imagepalettetotruecolor($srcImg);
            $srcW = imagesx($srcImg);
            $srcH = imagesy($srcImg);
            if ($srcW <= 0 || $srcH <= 0) {
                return null;
            }

            $maxWidth = max(1, $maxWidth);
            $maxHeight = max(1, $maxHeight);

            if ($squarePad) {
                $canvasW = $maxWidth;
                $canvasH = $maxHeight;
                $scale = min($canvasW / $srcW, $canvasH / $srcH);
                $drawW = max(1, (int) round($srcW * $scale));
                $drawH = max(1, (int) round($srcH * $scale));
                $offsetX = (int) floor(($canvasW - $drawW) / 2);
                $offsetY = (int) floor(($canvasH - $drawH) / 2);
            } else {
                $scale = min(1.0, $maxWidth / $srcW, $maxHeight / $srcH);
                $drawW = max(1, (int) round($srcW * $scale));
                $drawH = max(1, (int) round($srcH * $scale));
                $canvasW = $drawW;
                $canvasH = $drawH;
                $offsetX = 0;
                $offsetY = 0;
            }

            $dstImg = imagecreatetruecolor($canvasW, $canvasH);
            if (! ($dstImg instanceof GdImage)) {
                return null;
            }

            try {
                imagealphablending($dstImg, false);
                imagesavealpha($dstImg, true);
                $transparent = imagecolorallocatealpha($dstImg, 0, 0, 0, 127);
                imagefilledrectangle($dstImg, 0, 0, $canvasW, $canvasH, $transparent);

                if ($drawW === $srcW && $drawH === $srcH && $offsetX === 0 && $offsetY === 0) {
                    imagecopy($dstImg, $srcImg, 0, 0, 0, 0, $srcW, $srcH);
                } else {
                    imagecopyresampled($dstImg, $srcImg, $offsetX, $offsetY, 0, 0, $drawW, $drawH, $srcW, $srcH);
                }

                $dir = dirname($targetPath);
                if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
                    return null;
                }

                $tmpPath = $targetPath.'.tmp.'.bin2hex(random_bytes(4));
                $formatLower = strtolower($format);
                $ok = match ($formatLower) {
                    'webp' => @imagewebp($dstImg, $tmpPath, max(1, min(100, $quality))),
                    'png' => @imagepng($dstImg, $tmpPath, 9),
                    'jpg', 'jpeg' => self::writeFlattenedJpeg($dstImg, $tmpPath, $canvasW, $canvasH, $quality),
                    default => @imagewebp($dstImg, $tmpPath, max(1, min(100, $quality))),
                };

                if (! $ok || ! is_file($tmpPath) || (int) @filesize($tmpPath) <= 0) {
                    @unlink($tmpPath);

                    return null;
                }

                if (! @rename($tmpPath, $targetPath)) {
                    @unlink($tmpPath);

                    return null;
                }

                clearstatcache(true, $targetPath);
                self::clearCache();

                return [
                    'width' => $canvasW,
                    'height' => $canvasH,
                    'bytes' => (int) @filesize($targetPath),
                ];
            } finally {
                imagedestroy($dstImg);
            }
        } finally {
            imagedestroy($srcImg);
        }
    }

    /**
     * Post-download hook for SabRotCalculatorSyncService: safely converge newly downloaded
     * workspace images and generate 64px / 256px WebP derivatives without throwing on fake test bytes.
     */
    public static function optimizeSyncedCalculatorImage(string $absolutePath, string $type, string $slug): void
    {
        if ($slug === '' || ! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return;
        }

        try {
            $raw = @file_get_contents($absolutePath);
            if (! is_string($raw) || $raw === '') {
                return;
            }
            $probe = @imagecreatefromstring($raw);
            unset($raw);
            if (! ($probe instanceof GdImage)) {
                return;
            }
            $origW = imagesx($probe);
            $origH = imagesy($probe);
            imagedestroy($probe);

            if ($origW <= 0 || $origH <= 0) {
                return;
            }

            if ($type === 'brainrots') {
                $thumbTarget = self::optStoragePath("thumbs/{$slug}-64.webp");
                self::resizeToWebp($absolutePath, $thumbTarget, 64, 64, 78, true);

                $ext = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));
                if (! self::isReadOnlySharedPath($absolutePath)) {
                    $size = (int) @filesize($absolutePath);
                    if ($origW > 256 || $origH > 256 || $size > 25 * 1024) {
                        $inPlaceFormat = match ($ext) {
                            'png' => 'png',
                            'jpg', 'jpeg' => 'jpeg',
                            default => 'webp',
                        };
                        self::resizeToFile($absolutePath, $absolutePath, 256, 256, $inPlaceFormat, 80, false);
                    }
                }

                if ($ext !== 'webp' || self::isReadOnlySharedPath($absolutePath)) {
                    $cardTarget = self::optStoragePath("cards/{$slug}-256.webp");
                    self::resizeToWebp($absolutePath, $cardTarget, 256, 256, 80, false);
                }
            } elseif ($type === 'mutations') {
                $mutationTarget = self::optStoragePath("mutations/{$slug}-64.webp");
                self::resizeToWebp($absolutePath, $mutationTarget, 64, 64, 80, false);
            }
        } catch (Throwable) {
            // Silently ignore invalid/mocked image bytes in tests or transient I/O errors.
        }
    }

    public static function assertSafeWritableTarget(string $targetPath): void
    {
        if (self::isReadOnlySharedPath($targetPath)) {
            throw new RuntimeException("Refusing to write into read-only shared directory: {$targetPath}");
        }

        $normalized = str_replace('\\', '/', $targetPath);
        $allowedPrefixes = [
            str_replace('\\', '/', storage_path('app/public/images/sab-opt/')),
            str_replace('\\', '/', storage_path('app/public/images/sab-calculator/')),
            str_replace('\\', '/', public_path('uploads/images/sab-opt/')),
            str_replace('\\', '/', public_path('uploads/images/sab-calculator/')),
            str_replace('\\', '/', public_path('static/img/trades-')),
        ];

        foreach ($allowedPrefixes as $prefix) {
            if (str_starts_with($normalized, $prefix)) {
                return;
            }
        }

        throw new RuntimeException("Target path is outside allowed media optimization boundaries: {$targetPath}");
    }

    public static function isReadOnlySharedPath(string $path): bool
    {
        $normalized = str_replace('\\', '/', $path);
        if (
            str_contains($normalized, 'geo-ant-design-pro')
            || preg_match('#/(?:uploads|app/public)/images/sab(?:/|$)#', $normalized) === 1
        ) {
            return true;
        }

        $cursor = is_dir($path) ? $path : dirname($path);
        for ($i = 0; $i < 10; $i++) {
            if (is_link($cursor)) {
                $linkTarget = str_replace('\\', '/', (string) readlink($cursor));
                if (
                    str_contains($linkTarget, 'geo-ant-design-pro')
                    || str_ends_with($linkTarget, '/images/sab')
                    || str_contains($linkTarget, '/images/sab/')
                ) {
                    return true;
                }
            }
            $real = @realpath($cursor);
            if (is_string($real)) {
                $realNorm = str_replace('\\', '/', $real);
                if (str_contains($realNorm, 'geo-ant-design-pro')) {
                    return true;
                }
            }
            $parent = dirname($cursor);
            if ($parent === $cursor) {
                break;
            }
            $cursor = $parent;
        }

        return false;
    }

    private static function resolveThumb64(string $normalizedRel, string $basename): ?string
    {
        if (
            (str_starts_with($normalizedRel, 'uploads/images/sab/thumbs/')
                || str_starts_with($normalizedRel, self::OPT_RELATIVE_ROOT.'/thumbs/'))
            && str_ends_with($normalizedRel, '-64.webp')
            && self::publicFileExists($normalizedRel)
        ) {
            return $normalizedRel;
        }

        $stems = [$basename];
        if (preg_match('/^(.+)-(?:64|128|256)$/', $basename, $m) === 1 && $m[1] !== '') {
            $stems[] = $m[1];
        }

        foreach ($stems as $stem) {
            $optCandidate = self::OPT_RELATIVE_ROOT."/thumbs/{$stem}-64.webp";
            if (self::publicFileExists($optCandidate)) {
                return $optCandidate;
            }

            $sabThumbCandidate = "uploads/images/sab/thumbs/{$stem}-64.webp";
            if (self::publicFileExists($sabThumbCandidate)) {
                return $sabThumbCandidate;
            }
        }

        return null;
    }

    private static function resolveCard256(string $normalizedRel, string $basename): ?string
    {
        if (
            str_starts_with($normalizedRel, self::OPT_RELATIVE_ROOT.'/cards/')
            && str_ends_with($normalizedRel, '-256.webp')
            && self::publicFileExists($normalizedRel)
        ) {
            return $normalizedRel;
        }

        $stem = $basename;
        if (preg_match('/^(.+)-256$/', $basename, $m) === 1 && $m[1] !== '') {
            $stem = $m[1];
        }

        $optCard = self::OPT_RELATIVE_ROOT."/cards/{$stem}-256.webp";
        if (self::publicFileExists($optCard)) {
            return $optCard;
        }

        $localCalcWebp = "uploads/images/sab-calculator/brainrots/{$stem}.webp";
        if (self::publicFileExists($localCalcWebp)) {
            $dims = self::dimensions($localCalcWebp);
            if ($dims !== null && $dims['width'] <= 256 && $dims['height'] <= 256) {
                return $localCalcWebp;
            }
        }

        return null;
    }

    private static function resolvePresetDerivative(
        string $normalizedRel,
        string $basename,
        string $folder,
        string $suffix,
    ): ?string {
        $alreadyPrefix = self::OPT_RELATIVE_ROOT."/{$folder}/";
        $alreadySuffix = "-{$suffix}.webp";
        if (
            str_starts_with($normalizedRel, $alreadyPrefix)
            && str_ends_with($normalizedRel, $alreadySuffix)
            && self::publicFileExists($normalizedRel)
        ) {
            return $normalizedRel;
        }

        $candidate = self::OPT_RELATIVE_ROOT."/{$folder}/{$basename}-{$suffix}.webp";
        if (self::publicFileExists($candidate)) {
            return $candidate;
        }

        return null;
    }

    private static function detectPresetFromPath(string $normalizedRel): ?string
    {
        if (str_contains($normalizedRel, '/gallery/')) {
            return 'gallery240';
        }
        if (str_contains($normalizedRel, '/mutations/')) {
            return 'mutation64';
        }
        if (str_contains($normalizedRel, '/news/')) {
            return 'news1200';
        }
        if (str_contains($normalizedRel, '/games/')) {
            return 'game480';
        }
        if (str_contains($normalizedRel, '/codes/')) {
            return 'code960';
        }
        if (str_contains($normalizedRel, '/thumbs/')) {
            return 'thumb64';
        }
        if (str_contains($normalizedRel, '/brainrots/') || str_contains($normalizedRel, '/cards/')) {
            return 'card256';
        }

        return null;
    }

    private static function isExternalOrDataUrl(string $trimmed): bool
    {
        if (str_starts_with(strtolower($trimmed), 'data:')) {
            return true;
        }

        return preg_match('#^(?:https?:)?//#i', $trimmed) === 1;
    }

    private static function stripQueryAndFragment(string $url): string
    {
        $qPos = strpos($url, '?');
        if ($qPos !== false) {
            $url = substr($url, 0, $qPos);
        }
        $hPos = strpos($url, '#');
        if ($hPos !== false) {
            $url = substr($url, 0, $hPos);
        }

        return $url;
    }

    private static function formatUrlWithSlashStyle(string $relative, bool $hasLeadingSlash): string
    {
        $clean = ltrim($relative, '/');

        return $hasLeadingSlash ? '/'.$clean : $clean;
    }

    private static function publicFileExists(string $relative): bool
    {
        $relative = ltrim($relative, '/');
        $isUnitTest = self::isRunningUnitTests();
        if (! $isUnitTest) {
            self::syncCacheWithManifestState();
            if (array_key_exists($relative, self::$fileExistsCache)) {
                return self::$fileExistsCache[$relative];
            }
        }

        $exists = self::resolveReadableLocalPath($relative) !== null;
        if (! $isUnitTest && $exists) {
            self::$fileExistsCache[$relative] = true;
        }

        return $exists;
    }

    private static function syncCacheWithManifestState(): void
    {
        $path = self::manifestPath();
        $currentKey = is_file($path)
            ? $path.'|'.(int) @filemtime($path).'|'.(int) @filesize($path)
            : 'missing';

        if (self::$manifestCacheKey !== null && self::$manifestCacheKey !== $currentKey) {
            self::$dimensionsCache = [];
            self::$fileExistsCache = [];
            self::$manifestImagesCache = null;
        }
    }

    private static function resolveReadableLocalPath(string $relative): ?string
    {
        $relative = ltrim($relative, '/');
        if ($relative === '' || str_contains($relative, '..')) {
            return null;
        }

        $pub = public_path($relative);
        if (is_file($pub) && is_readable($pub)) {
            return $pub;
        }

        if (str_starts_with($relative, 'uploads/')) {
            $storageFallback = storage_path('app/public/'.substr($relative, strlen('uploads/')));
            if (is_file($storageFallback) && is_readable($storageFallback)) {
                return $storageFallback;
            }
        }

        return null;
    }

    /**
     * @return array<string, array{width?: int, height?: int}>
     */
    private static function loadManifestImages(): array
    {
        $path = self::manifestPath();
        if (! is_file($path) || ! is_readable($path)) {
            self::$manifestImagesCache = null;
            self::$manifestCacheKey = null;

            return [];
        }

        $key = $path.'|'.(int) @filemtime($path).'|'.(int) @filesize($path);
        if (! self::isRunningUnitTests() && self::$manifestCacheKey === $key && self::$manifestImagesCache !== null) {
            return self::$manifestImagesCache;
        }

        $decoded = json_decode((string) @file_get_contents($path), true);
        $images = is_array($decoded) && is_array($decoded['images'] ?? null) ? $decoded['images'] : [];

        self::$manifestCacheKey = $key;
        self::$manifestImagesCache = $images;

        return $images;
    }

    private static function writeFlattenedJpeg(GdImage $src, string $tmpPath, int $w, int $h, int $quality): bool
    {
        $flat = imagecreatetruecolor($w, $h);
        if (! ($flat instanceof GdImage)) {
            return false;
        }

        try {
            $bg = imagecolorallocate($flat, 15, 23, 42);
            imagefilledrectangle($flat, 0, 0, $w, $h, $bg);
            imagealphablending($flat, true);
            imagecopy($flat, $src, 0, 0, 0, 0, $w, $h);

            return @imagejpeg($flat, $tmpPath, max(1, min(100, $quality)));
        } finally {
            imagedestroy($flat);
        }
    }

    private static function isRunningUnitTests(): bool
    {
        try {
            return function_exists('app') && app()->bound('env') && app()->runningUnitTests();
        } catch (Throwable) {
            return false;
        }
    }
}
