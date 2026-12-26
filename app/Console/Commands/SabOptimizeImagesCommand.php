<?php

namespace App\Console\Commands;

use App\Services\Seo\SabOptimizedImageService;
use Illuminate\Console\Command;

class SabOptimizeImagesCommand extends Command
{
    protected $signature = 'seo:sab-optimize-images {--force : Regenerate all derivatives even if already up to date}';

    protected $description = 'Optimize workspace static/calculator images and generate WebP derivatives into sab-opt';

    /** @var array<string, array{width: int, height: int, bytes: int, source?: string}> */
    private array $manifestImages = [];

    public function handle(): int
    {
        if (PHP_SAPI === 'cli') {
            ini_set('memory_limit', '512M');
        }

        $force = (bool) $this->option('force');
        $this->info('Starting SAB image optimization & derivative generation...');

        $stats = [];

        $stats['static_icons'] = $this->optimizeStaticIcons();
        $stats['thumbs_64'] = $this->generateBrainrotThumbs64($force);
        $stats['local_calc_brainrots'] = $this->optimizeLocalCalculatorBrainrots();
        $stats['cards_256'] = $this->generateSharedBrainrotCards256($force);
        $stats['gallery_240'] = $this->generateGallery240($force);
        $stats['mutations_64'] = $this->generateMutations64($force);
        $stats['news_1200'] = $this->generateNews1200($force);
        $stats['games_480'] = $this->generateGames480($force);
        $stats['codes_960'] = $this->generateCodes960($force);
        $stats['rebirths'] = $this->generateRebirthsResponsive($force);

        $this->indexRemainingReadableImagesForManifest();
        $manifestCount = $this->writeManifest();
        SabOptimizedImageService::clearCache();

        $rows = [];
        $totalBefore = 0;
        $totalAfter = 0;
        foreach ($stats as $group => $row) {
            $totalBefore += $row['before_bytes'];
            $totalAfter += $row['after_bytes'];
            $savedPct = $row['before_bytes'] > 0
                ? round((1 - ($row['after_bytes'] / $row['before_bytes'])) * 100, 1).'%'
                : '0.0%';
            $rows[] = [
                $group,
                (string) $row['count'],
                $this->formatKb($row['before_bytes']),
                $this->formatKb($row['after_bytes']),
                $savedPct,
            ];
        }

        $this->table(['Group', 'Files', 'Source Size', 'Optimized Size', 'Reduction'], $rows);
        $this->info(sprintf(
            'Completed. Total source=%s -> optimized=%s (manifest entries=%d).',
            $this->formatKb($totalBefore),
            $this->formatKb($totalAfter),
            $manifestCount,
        ));

        return self::SUCCESS;
    }

    /**
     * @return array{count: int, before_bytes: int, after_bytes: int}
     */
    private function optimizeStaticIcons(): array
    {
        $count = 0;
        $before = 0;
        $after = 0;

        $transferPath = public_path('static/img/trades-transfer.png');
        if (is_file($transferPath)) {
            $origSize = (int) filesize($transferPath);
            $before += $origSize;
            $info = @getimagesize($transferPath);
            if (($info[0] ?? 0) > 48 || ($info[1] ?? 0) > 48 || $origSize > 2048) {
                SabOptimizedImageService::resizeToFile($transferPath, $transferPath, 48, 48, 'png', 90, false);
            }
            clearstatcache(true, $transferPath);
            $newSize = (int) filesize($transferPath);
            $after += $newSize;
            $count++;
            $this->recordManifestFile('static/img/trades-transfer.png', $transferPath);
            $this->line(sprintf('  trades-transfer.png: %s -> %s', $this->formatKb($origSize), $this->formatKb($newSize)));
        }

        $avatarPath = public_path('static/img/trades-default-avatar.webp');
        if (is_file($avatarPath)) {
            $origSize = (int) filesize($avatarPath);
            $before += $origSize;
            $info = @getimagesize($avatarPath);
            $isWebp = ($info['mime'] ?? '') === 'image/webp';
            if (! $isWebp || ($info[0] ?? 0) > 144 || ($info[1] ?? 0) > 144 || $origSize > 3072) {
                $res = SabOptimizedImageService::resizeToWebp($avatarPath, $avatarPath, 144, 144, 80, false);
                if ($res !== null && $res['bytes'] > 3000) {
                    SabOptimizedImageService::resizeToWebp($avatarPath, $avatarPath, 144, 144, 72, false);
                }
            }
            clearstatcache(true, $avatarPath);
            $newSize = (int) filesize($avatarPath);
            $after += $newSize;
            $count++;
            $this->recordManifestFile('static/img/trades-default-avatar.webp', $avatarPath);
            $this->line(sprintf('  trades-default-avatar.webp: %s -> %s', $this->formatKb($origSize), $this->formatKb($newSize)));
        }

        return ['count' => $count, 'before_bytes' => $before, 'after_bytes' => $after];
    }

    /**
     * @return array{count: int, before_bytes: int, after_bytes: int}
     */
    private function optimizeLocalCalculatorBrainrots(): array
    {
        $dir = storage_path('app/public/images/sab-calculator/brainrots');
        $files = array_values(array_filter(glob($dir.'/*') ?: [], 'is_file'));
        $count = 0;
        $before = 0;
        $after = 0;

        foreach ($files as $file) {
            $origSize = (int) filesize($file);
            $before += $origSize;
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            $stem = pathinfo($file, PATHINFO_FILENAME);
            $info = @getimagesize($file);
            $w = (int) ($info[0] ?? 0);
            $h = (int) ($info[1] ?? 0);

            // Generate true WebP card derivative first from full-res source when original is non-webp
            if ($ext !== 'webp') {
                $cardTarget = SabOptimizedImageService::optStoragePath("cards/{$stem}-256.webp");
                SabOptimizedImageService::resizeToWebp($file, $cardTarget, 256, 256, 80, false);
                $this->recordManifestFile(
                    SabOptimizedImageService::OPT_RELATIVE_ROOT."/cards/{$stem}-256.webp",
                    $cardTarget,
                    "uploads/images/sab-calculator/brainrots/".basename($file),
                );
            }

            if ($w > 256 || $h > 256 || $origSize > 25 * 1024 || ($ext === 'png' && ($info['mime'] ?? '') !== 'image/png')) {
                $inPlaceFormat = match ($ext) {
                    'png' => 'png',
                    'jpg', 'jpeg' => 'jpeg',
                    default => 'webp',
                };
                SabOptimizedImageService::resizeToFile($file, $file, 256, 256, $inPlaceFormat, 80, false);
            }

            clearstatcache(true, $file);
            $newSize = (int) filesize($file);
            $after += $newSize;
            $count++;
            $this->recordManifestFile('uploads/images/sab-calculator/brainrots/'.basename($file), $file);
        }

        return ['count' => $count, 'before_bytes' => $before, 'after_bytes' => $after];
    }

    /**
     * Generate 64x64 transparent square WebP thumbnails for all workspace and shared calculator brainrots.
     *
     * @return array{count: int, before_bytes: int, after_bytes: int}
     */
    private function generateBrainrotThumbs64(bool $force): array
    {
        $sourcesByStem = [];
        foreach (glob(public_path('uploads/images/sab/calculator/brainrots/*')) ?: [] as $file) {
            if (is_file($file)) {
                $sourcesByStem[pathinfo($file, PATHINFO_FILENAME)] = [
                    'path' => $file,
                    'rel' => 'uploads/images/sab/calculator/brainrots/'.basename($file),
                ];
            }
        }
        foreach (glob(storage_path('app/public/images/sab-calculator/brainrots/*')) ?: [] as $file) {
            if (is_file($file)) {
                $stem = pathinfo($file, PATHINFO_FILENAME);
                if (! isset($sourcesByStem[$stem])) {
                    $sourcesByStem[$stem] = [
                        'path' => $file,
                        'rel' => 'uploads/images/sab-calculator/brainrots/'.basename($file),
                    ];
                }
            }
        }

        $count = 0;
        $before = 0;
        $after = 0;

        foreach ($sourcesByStem as $stem => $src) {
            $target = SabOptimizedImageService::optStoragePath("thumbs/{$stem}-64.webp");
            $targetRel = SabOptimizedImageService::OPT_RELATIVE_ROOT."/thumbs/{$stem}-64.webp";
            $srcSize = (int) filesize($src['path']);

            if (! $force && is_file($target) && @filemtime($target) >= @filemtime($src['path'])) {
                $before += $srcSize;
                $after += (int) filesize($target);
                $count++;
                $this->recordManifestFile($targetRel, $target, $src['rel']);

                continue;
            }

            $res = SabOptimizedImageService::resizeToWebp($src['path'], $target, 64, 64, 78, true);
            if ($res !== null) {
                $before += $srcSize;
                $after += $res['bytes'];
                $count++;
                $this->manifestImages[$targetRel] = [
                    'width' => $res['width'],
                    'height' => $res['height'],
                    'bytes' => $res['bytes'],
                    'source' => $src['rel'],
                ];
            }
        }

        return ['count' => $count, 'before_bytes' => $before, 'after_bytes' => $after];
    }

    /**
     * Generate <=256px WebP card derivatives for read-only shared sab/calculator/brainrots/* images.
     *
     * @return array{count: int, before_bytes: int, after_bytes: int}
     */
    private function generateSharedBrainrotCards256(bool $force): array
    {
        $files = array_values(array_filter(
            glob(public_path('uploads/images/sab/calculator/brainrots/*')) ?: [],
            'is_file',
        ));

        $count = 0;
        $before = 0;
        $after = 0;

        foreach ($files as $file) {
            $stem = pathinfo($file, PATHINFO_FILENAME);
            $srcRel = 'uploads/images/sab/calculator/brainrots/'.basename($file);
            $srcSize = (int) filesize($file);
            $info = @getimagesize($file);
            $w = (int) ($info[0] ?? 0);
            $h = (int) ($info[1] ?? 0);
            if ($w <= 0 || $h <= 0) {
                continue;
            }
            if ($w <= 256 && $h <= 256 && $srcSize <= 25 * 1024 && ($info['mime'] ?? '') === 'image/webp') {
                continue;
            }

            $target = SabOptimizedImageService::optStoragePath("cards/{$stem}-256.webp");
            $targetRel = SabOptimizedImageService::OPT_RELATIVE_ROOT."/cards/{$stem}-256.webp";

            if (! $force && is_file($target) && @filemtime($target) >= @filemtime($file)) {
                $before += $srcSize;
                $after += (int) filesize($target);
                $count++;
                $this->recordManifestFile($targetRel, $target, $srcRel);

                continue;
            }

            $res = SabOptimizedImageService::resizeToWebp($file, $target, 256, 256, 80, false);
            if ($res !== null) {
                $before += $srcSize;
                $after += $res['bytes'];
                $count++;
                $this->manifestImages[$targetRel] = [
                    'width' => $res['width'],
                    'height' => $res['height'],
                    'bytes' => $res['bytes'],
                    'source' => $srcRel,
                ];
            }
        }

        return ['count' => $count, 'before_bytes' => $before, 'after_bytes' => $after];
    }

    /**
     * @return array{count: int, before_bytes: int, after_bytes: int}
     */
    private function generateGallery240(bool $force): array
    {
        $files = array_values(array_filter(glob(public_path('uploads/images/sab/gallery/*')) ?: [], 'is_file'));
        $count = 0;
        $before = 0;
        $after = 0;

        foreach ($files as $file) {
            $stem = pathinfo($file, PATHINFO_FILENAME);
            $srcRel = 'uploads/images/sab/gallery/'.basename($file);
            $srcSize = (int) filesize($file);
            $target = SabOptimizedImageService::optStoragePath("gallery/{$stem}-240.webp");
            $targetRel = SabOptimizedImageService::OPT_RELATIVE_ROOT."/gallery/{$stem}-240.webp";

            if (! $force && is_file($target) && @filemtime($target) >= @filemtime($file)) {
                $before += $srcSize;
                $after += (int) filesize($target);
                $count++;
                $this->recordManifestFile($targetRel, $target, $srcRel);

                continue;
            }

            // Proportional resize constrained to max width 240px (height unconstrained up to 4096)
            $res = SabOptimizedImageService::resizeToWebp($file, $target, 240, 4096, 80, false);
            if ($res !== null) {
                $before += $srcSize;
                $after += $res['bytes'];
                $count++;
                $this->manifestImages[$targetRel] = [
                    'width' => $res['width'],
                    'height' => $res['height'],
                    'bytes' => $res['bytes'],
                    'source' => $srcRel,
                ];
            }
        }

        return ['count' => $count, 'before_bytes' => $before, 'after_bytes' => $after];
    }

    /**
     * @return array{count: int, before_bytes: int, after_bytes: int}
     */
    private function generateMutations64(bool $force): array
    {
        $sourcesByStem = [];
        $patterns = [
            [public_path('uploads/images/sab/mutations/*'), 'uploads/images/sab/mutations/'],
            [public_path('uploads/images/sab/calculator/mutations/*'), 'uploads/images/sab/calculator/mutations/'],
            [storage_path('app/public/images/sab-calculator/mutations/*'), 'uploads/images/sab-calculator/mutations/'],
        ];

        foreach ($patterns as [$globPattern, $relPrefix]) {
            foreach (glob($globPattern) ?: [] as $file) {
                if (is_file($file)) {
                    $sourcesByStem[pathinfo($file, PATHINFO_FILENAME)] = [
                        'path' => $file,
                        'rel' => $relPrefix.basename($file),
                    ];
                }
            }
        }

        $count = 0;
        $before = 0;
        $after = 0;

        foreach ($sourcesByStem as $stem => $src) {
            $srcSize = (int) filesize($src['path']);
            $target = SabOptimizedImageService::optStoragePath("mutations/{$stem}-64.webp");
            $targetRel = SabOptimizedImageService::OPT_RELATIVE_ROOT."/mutations/{$stem}-64.webp";

            if (! $force && is_file($target) && @filemtime($target) >= @filemtime($src['path'])) {
                $before += $srcSize;
                $after += (int) filesize($target);
                $count++;
                $this->recordManifestFile($targetRel, $target, $src['rel']);

                continue;
            }

            $res = SabOptimizedImageService::resizeToWebp($src['path'], $target, 64, 64, 80, false);
            if ($res !== null) {
                $before += $srcSize;
                $after += $res['bytes'];
                $count++;
                $this->manifestImages[$targetRel] = [
                    'width' => $res['width'],
                    'height' => $res['height'],
                    'bytes' => $res['bytes'],
                    'source' => $src['rel'],
                ];
            }
        }

        return ['count' => $count, 'before_bytes' => $before, 'after_bytes' => $after];
    }

    /**
     * @return array{count: int, before_bytes: int, after_bytes: int}
     */
    private function generateNews1200(bool $force): array
    {
        $files = array_values(array_filter(glob(public_path('uploads/images/sab/news/*')) ?: [], 'is_file'));
        $byStem = [];
        foreach ($files as $file) {
            $byStem[pathinfo($file, PATHINFO_FILENAME)][] = $file;
        }

        $count = 0;
        $before = 0;
        $after = 0;

        foreach ($byStem as $stem => $groupFiles) {
            $maxBytes = max(array_map(static fn (string $f): int => (int) filesize($f), $groupFiles));
            $minBytes = min(array_map(static fn (string $f): int => (int) filesize($f), $groupFiles));
            if ($maxBytes <= 80 * 1024) {
                continue;
            }

            // Prefer lossless PNG source when duplicate formats share the same stem
            usort($groupFiles, static function (string $a, string $b): int {
                $aPng = strtolower(pathinfo($a, PATHINFO_EXTENSION)) === 'png' ? 0 : 1;
                $bPng = strtolower(pathinfo($b, PATHINFO_EXTENSION)) === 'png' ? 0 : 1;

                return $aPng <=> $bPng ?: ((int) filesize($b) <=> (int) filesize($a));
            });

            $chosen = $groupFiles[0];
            $srcRel = 'uploads/images/sab/news/'.basename($chosen);
            $target = SabOptimizedImageService::optStoragePath("news/{$stem}-1200.webp");
            $targetRel = SabOptimizedImageService::OPT_RELATIVE_ROOT."/news/{$stem}-1200.webp";

            if (! $force && is_file($target) && @filemtime($target) >= @filemtime($chosen)) {
                $before += $maxBytes;
                $after += (int) filesize($target);
                $count++;
                $this->recordManifestFile($targetRel, $target, $srcRel);

                continue;
            }

            $res = SabOptimizedImageService::resizeToWebp($chosen, $target, 1200, 4096, 80, false);
            if ($res !== null && $res['bytes'] > $minBytes && count($groupFiles) > 1) {
                $resLow = SabOptimizedImageService::resizeToWebp($chosen, $target, 1200, 4096, 74, false);
                if ($resLow !== null) {
                    $res = $resLow;
                }
            }
            if ($res !== null) {
                $before += $maxBytes;
                $after += $res['bytes'];
                $count++;
                $this->manifestImages[$targetRel] = [
                    'width' => $res['width'],
                    'height' => $res['height'],
                    'bytes' => $res['bytes'],
                    'source' => $srcRel,
                ];
            }
        }

        return ['count' => $count, 'before_bytes' => $before, 'after_bytes' => $after];
    }

    /**
     * @return array{count: int, before_bytes: int, after_bytes: int}
     */
    private function generateGames480(bool $force): array
    {
        $files = array_values(array_filter(glob(public_path('uploads/images/sab/games/*')) ?: [], 'is_file'));
        $count = 0;
        $before = 0;
        $after = 0;

        foreach ($files as $file) {
            $stem = pathinfo($file, PATHINFO_FILENAME);
            $srcRel = 'uploads/images/sab/games/'.basename($file);
            $srcSize = (int) filesize($file);
            $target = SabOptimizedImageService::optStoragePath("games/{$stem}-480.webp");
            $targetRel = SabOptimizedImageService::OPT_RELATIVE_ROOT."/games/{$stem}-480.webp";

            if (! $force && is_file($target) && @filemtime($target) >= @filemtime($file)) {
                $before += $srcSize;
                $after += (int) filesize($target);
                $count++;
                $this->recordManifestFile($targetRel, $target, $srcRel);

                continue;
            }

            $res = SabOptimizedImageService::resizeToWebp($file, $target, 480, 4096, 82, false);
            if ($res !== null) {
                $before += $srcSize;
                $after += $res['bytes'];
                $count++;
                $this->manifestImages[$targetRel] = [
                    'width' => $res['width'],
                    'height' => $res['height'],
                    'bytes' => $res['bytes'],
                    'source' => $srcRel,
                ];
            }
        }

        return ['count' => $count, 'before_bytes' => $before, 'after_bytes' => $after];
    }

    /**
     * @return array{count: int, before_bytes: int, after_bytes: int}
     */
    private function generateCodes960(bool $force): array
    {
        $files = array_values(array_filter(glob(public_path('uploads/images/sab/codes/*')) ?: [], 'is_file'));
        $count = 0;
        $before = 0;
        $after = 0;

        foreach ($files as $file) {
            $srcSize = (int) filesize($file);
            if ($srcSize <= 60 * 1024) {
                continue;
            }

            $stem = pathinfo($file, PATHINFO_FILENAME);
            $srcRel = 'uploads/images/sab/codes/'.basename($file);
            $target = SabOptimizedImageService::optStoragePath("codes/{$stem}-960.webp");
            $targetRel = SabOptimizedImageService::OPT_RELATIVE_ROOT."/codes/{$stem}-960.webp";

            if (! $force && is_file($target) && @filemtime($target) >= @filemtime($file)) {
                $before += $srcSize;
                $after += (int) filesize($target);
                $count++;
                $this->recordManifestFile($targetRel, $target, $srcRel);

                continue;
            }

            $res = SabOptimizedImageService::resizeToWebp($file, $target, 960, 4096, 80, false);
            if ($res !== null) {
                $before += $srcSize;
                $after += $res['bytes'];
                $count++;
                $this->manifestImages[$targetRel] = [
                    'width' => $res['width'],
                    'height' => $res['height'],
                    'bytes' => $res['bytes'],
                    'source' => $srcRel,
                ];
            }
        }

        return ['count' => $count, 'before_bytes' => $before, 'after_bytes' => $after];
    }

    /**
     * @return array{count: int, before_bytes: int, after_bytes: int}
     */
    private function generateRebirthsResponsive(bool $force): array
    {
        $files = array_values(array_filter(glob(public_path('uploads/images/sab/rebirths/*.webp')) ?: [], 'is_file'));
        $count = 0;
        $before = 0;
        $after = 0;

        foreach ($files as $file) {
            $info = @getimagesize($file);
            $origW = (int) ($info[0] ?? 0);
            if ($origW <= 768) {
                continue;
            }

            $stem = pathinfo($file, PATHINFO_FILENAME);
            $srcRel = 'uploads/images/sab/rebirths/'.basename($file);
            $srcSize = (int) filesize($file);

            $widths = [768];
            if ($origW > 1280) {
                $widths[] = 1280;
            }

            foreach ($widths as $targetWidth) {
                $target = SabOptimizedImageService::optStoragePath("rebirths/{$stem}-{$targetWidth}.webp");
                $targetRel = SabOptimizedImageService::OPT_RELATIVE_ROOT."/rebirths/{$stem}-{$targetWidth}.webp";

                if (! $force && is_file($target) && @filemtime($target) >= @filemtime($file)) {
                    if ($targetWidth === 768) {
                        $before += $srcSize;
                    }
                    $after += (int) filesize($target);
                    $count++;
                    $this->recordManifestFile($targetRel, $target, $srcRel);

                    continue;
                }

                $res = SabOptimizedImageService::resizeToWebp($file, $target, $targetWidth, 4096, 80, false);
                if ($res !== null) {
                    if ($targetWidth === 768) {
                        $before += $srcSize;
                    }
                    $after += $res['bytes'];
                    $count++;
                    $this->manifestImages[$targetRel] = [
                        'width' => $res['width'],
                        'height' => $res['height'],
                        'bytes' => $res['bytes'],
                        'source' => $srcRel,
                    ];
                }
            }
        }

        return ['count' => $count, 'before_bytes' => $before, 'after_bytes' => $after];
    }

    /**
     * Record dimensions for read-only source images (news, gallery, games, codes, rebirths, mutations)
     * into manifest.json so SabOptimizedImageService::dimensions() hits O(1) memory cache even on fallbacks.
     */
    private function indexRemainingReadableImagesForManifest(): void
    {
        $readOnlyGlobs = [
            [public_path('uploads/images/sab/gallery/*'), 'uploads/images/sab/gallery/'],
            [public_path('uploads/images/sab/news/*'), 'uploads/images/sab/news/'],
            [public_path('uploads/images/sab/games/*'), 'uploads/images/sab/games/'],
            [public_path('uploads/images/sab/codes/*'), 'uploads/images/sab/codes/'],
            [public_path('uploads/images/sab/codes/rewards/*'), 'uploads/images/sab/codes/rewards/'],
            [public_path('uploads/images/sab/rebirths/*'), 'uploads/images/sab/rebirths/'],
            [public_path('uploads/images/sab/calculator/mutations/*'), 'uploads/images/sab/calculator/mutations/'],
            [storage_path('app/public/images/sab-calculator/mutations/*'), 'uploads/images/sab-calculator/mutations/'],
            [storage_path('app/public/images/sab-calculator/traits/*'), 'uploads/images/sab-calculator/traits/'],
        ];

        foreach ($readOnlyGlobs as [$pattern, $relPrefix]) {
            foreach (glob($pattern) ?: [] as $file) {
                if (is_file($file)) {
                    $rel = $relPrefix.basename($file);
                    if (! isset($this->manifestImages[$rel])) {
                        $this->recordManifestFile($rel, $file);
                    }
                }
            }
        }
    }

    private function recordManifestFile(string $relativeKey, string $absolutePath, ?string $sourceRel = null): void
    {
        if (! is_file($absolutePath)) {
            return;
        }
        $info = @getimagesize($absolutePath);
        if (! is_array($info) || ($info[0] ?? 0) <= 0 || ($info[1] ?? 0) <= 0) {
            return;
        }

        $entry = [
            'width' => (int) $info[0],
            'height' => (int) $info[1],
            'bytes' => (int) filesize($absolutePath),
        ];
        if ($sourceRel !== null) {
            $entry['source'] = $sourceRel;
        }
        $this->manifestImages[ltrim($relativeKey, '/')] = $entry;
    }

    private function writeManifest(): int
    {
        ksort($this->manifestImages);
        $manifestPath = SabOptimizedImageService::manifestPath();
        SabOptimizedImageService::assertSafeWritableTarget($manifestPath);

        $dir = dirname($manifestPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $payload = json_encode([
            'generated_at' => now()->toIso8601String(),
            'count' => count($this->manifestImages),
            'images' => $this->manifestImages,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $tmpPath = $manifestPath.'.tmp.'.bin2hex(random_bytes(4));
        file_put_contents($tmpPath, (string) $payload);
        rename($tmpPath, $manifestPath);

        return count($this->manifestImages);
    }

    private function formatKb(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            return number_format($bytes / (1024 * 1024), 2).' MB';
        }

        return number_format($bytes / 1024, 1).' KB';
    }
}
