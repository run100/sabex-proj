<?php

namespace App\Services\Seo;

use App\Models\SeoGame;
use App\Models\SeoItem;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Stores the derived Wiki item catalog so public pages do not rebuild all
 * Eloquent relationships on every request.
 */
final class SabWikiCatalogService
{
    public const SCHEMA_VERSION = 1;

    public const PUBLIC_PATH = '/data/seo/sab-wiki-catalog.json';

    private const STORAGE_PATH = 'app/seo/sab-wiki-catalog.json';

    private static ?string $readCacheKey = null;

    /** @var array{generated_at: string, url: string, rows: list<array<string, mixed>>, summary: array<string, mixed>}|null */
    private static ?array $readCacheValue = null;

    public static function path(): string
    {
        if (app()->environment('testing')) {
            return storage_path('framework/testing/sab-wiki-catalog.json');
        }

        return storage_path(self::STORAGE_PATH);
    }

    public static function publicUrl(): string
    {
        return self::PUBLIC_PATH;
    }

    /**
     * @return array{generated_at: string, url: string, rows: list<array<string, mixed>>, summary: array<string, mixed>}|null
     */
    public static function read(): ?array
    {
        $path = self::path();
        if (! is_file($path) || ! is_readable($path)) {
            self::$readCacheKey = null;
            self::$readCacheValue = null;

            return null;
        }

        $useStaticCache = ! app()->runningUnitTests();
        $cacheKey = null;
        if ($useStaticCache) {
            $cacheKey = $path.'|'.@filemtime($path).'|'.@filesize($path);
            if (self::$readCacheKey === $cacheKey && self::$readCacheValue !== null) {
                return self::$readCacheValue;
            }
        }

        try {
            $data = json_decode((string) File::get($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            self::$readCacheKey = null;
            self::$readCacheValue = null;
            Log::warning('SAB Wiki catalog JSON is invalid; using database fallback.', [
                'path' => $path,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        if (! is_array($data)
            || (int) ($data['schema_version'] ?? 0) !== self::SCHEMA_VERSION
            || ! is_string($data['generated_at'] ?? null)
            || ! is_array($data['rows'] ?? null)
            || $data['rows'] === []
            || ! is_array($data['summary'] ?? null)) {
            self::$readCacheKey = null;
            self::$readCacheValue = null;
            Log::warning('SAB Wiki catalog JSON has an invalid schema; using database fallback.', [
                'path' => $path,
            ]);

            return null;
        }

        $rows = array_values(array_filter($data['rows'], 'is_array'));
        $summary = $data['summary'];
        if (is_array($summary['rarity_counts'] ?? null)) {
            $summary['rarity_counts'] = self::normalizeRarityCounts($summary['rarity_counts']);
        }

        $result = [
            'generated_at' => $data['generated_at'],
            'url' => self::publicUrl(),
            'rows' => $rows,
            'summary' => $summary,
        ];

        if ($useStaticCache && $cacheKey !== null) {
            self::$readCacheKey = $cacheKey;
            self::$readCacheValue = $result;
        }

        return $result;
    }

    /**
     * @return array{path: string, generated_at: string, rows: int, bytes: int}
     */
    public function publish(SeoGame $game, ?callable $onProgress = null): array
    {
        $items = SeoItem::query()
            ->where('seo_game_id', $game->id)
            ->with([
                'variants' => fn ($query) => $query
                    ->whereIn('variant_type', ['base', 'mutation'])
                    ->with('currentValues.source'),
            ])
            ->get();

        $catalog = app(SabRenderService::class)->wikiCatalogForStorage($items);
        if ($catalog['rows'] === []) {
            throw new \RuntimeException('SAB Wiki catalog is empty; previous file was kept.');
        }

        $summary = $catalog['summary'];
        $summary['rarity_counts'] = self::countStandardRarities($catalog['rows']);

        $generatedAt = now()->toIso8601String();
        $payload = [
            'schema_version' => self::SCHEMA_VERSION,
            'generated_at' => $generatedAt,
            'rows' => $catalog['rows'],
            'summary' => $summary,
        ];
        $encoded = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );
        $encodedGz = \App\Support\GzipPayload::encode($encoded, 9);
        if (! is_string($encodedGz)) {
            throw new \RuntimeException('Unable to compress SAB Wiki catalog.');
        }

        $path = self::path();
        $gzPath = $path.'.gz';
        File::ensureDirectoryExists(dirname($path));
        $temporaryPath = $path.'.tmp-'.Str::uuid();
        $temporaryGzPath = $gzPath.'.tmp-'.Str::uuid();

        try {
            File::put($temporaryPath, $encoded);
            File::put($temporaryGzPath, $encodedGz);
            if (! @rename($temporaryPath, $path)) {
                throw new \RuntimeException('Unable to publish SAB Wiki catalog.');
            }
            if (! @rename($temporaryGzPath, $gzPath)) {
                throw new \RuntimeException('Unable to publish compressed SAB Wiki catalog.');
            }
        } catch (\Throwable $e) {
            if (is_file($temporaryPath)) {
                File::delete($temporaryPath);
            }
            if (is_file($temporaryGzPath)) {
                File::delete($temporaryGzPath);
            }

            throw $e;
        }

        self::$readCacheKey = null;
        self::$readCacheValue = null;

        if (is_callable($onProgress)) {
            $onProgress('SAB Wiki catalog published: rows='.count($catalog['rows']));
        }

        return [
            'path' => $path,
            'generated_at' => $generatedAt,
            'rows' => count($catalog['rows']),
            'bytes' => (int) (filesize($path) ?: 0),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int>
     */
    private static function countStandardRarities(array $rows): array
    {
        $counts = array_fill_keys(array_keys(SabWikiPageDefinitions::RARITY_PAGE_SLUGS), 0);
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $key = (string) ($row['rarityKey'] ?? '');
            if (array_key_exists($key, $counts)) {
                $counts[$key]++;
            }
        }

        return $counts;
    }

    /**
     * @param  array<string, mixed>  $rawCounts
     * @return array<string, int>
     */
    private static function normalizeRarityCounts(array $rawCounts): array
    {
        $counts = array_fill_keys(array_keys(SabWikiPageDefinitions::RARITY_PAGE_SLUGS), 0);
        foreach ($counts as $key => $_) {
            $counts[$key] = max(0, (int) ($rawCounts[$key] ?? 0));
        }

        return $counts;
    }
}
