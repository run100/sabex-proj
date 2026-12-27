<?php

namespace App\Services\Seo;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoItemCurrentValue;
use App\Models\SeoItemObservation;
use App\Models\SeoItemVariant;
use App\Models\SeoSite;
use App\Models\SeoValueSource;
use App\Support\SabCanonicalSlugs;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SabRotCalculatorSyncService
{
    public const SOURCE_SLUG = 'rot-rocks-calculator';

    public const IMAGE_ROOT = 'uploads/images/sab/calculator';

    private const LOCAL_IMAGE_ROOT = 'uploads/images/sab-calculator';

    private const BASE_URL = 'https://rot.rocks';

    private const BACKFILL_CHUNK_SIZE = 50;

    private ?int $nextObservationId = null;

    private int $imagesDownloaded = 0;

    /** @var callable(string): void|null */
    private $onProgress = null;

    /** @var Collection<string, array<string, mixed>>|null */
    private ?Collection $remoteItemsBySlugCache = null;

    public static function calculatorImageRoot(): string
    {
        return '/'.self::IMAGE_ROOT;
    }

    public static function calculatorMetaPath(): string
    {
        return SabCalculatorCatalogService::metaPath();
    }

    /**
     * Fetch rot.rocks catalog and prices, upsert local items/variants/values,
     * merge today's price-history points, and rewrite calculator meta.
     *
     * @return array{
     *     items: int,
     *     new_items: int,
     *     new_item_slugs: list<string>,
     *     current_values: int,
     *     values_changed: int,
     *     values_unchanged: int,
     *     observations: int,
     *     json_files: int,
     *     traits: int,
     *     new_traits: int,
     *     mutations_upserted: int,
     *     new_mutations: int,
     *     images_downloaded: int,
     *     remote_brainrots: int,
     *     remote_mutations: int,
     *     remote_traits: int,
     *     synced_at: string,
     *     duration_ms: int,
     *     meta_path: string,
     *     catalog_version: string,
     *     catalog_manifest_path: string,
     *     catalog_items: int,
     *     catalog_mutations: int,
     *     catalog_chunks: int,
     *     catalog_value_list_rows: int,
     *     catalog_bytes: int
     * }
     */
    public function refresh(?callable $onProgress = null): array
    {
        $this->onProgress = $onProgress;
        $this->ensureCliMemoryLimit();
        $startedAt = microtime(true);
        $this->imagesDownloaded = 0;
        $this->reportProgress('Starting SAB calculator refresh...');

        $site = SeoSite::query()->firstOrCreate(
            ['slug' => SabRenderService::SITE_SLUG],
            [
                'name' => 'SAB Exist Count',
                'base_url' => 'https://sabexistcount.com',
                'output_path' => '',
            ]
        );
        $game = SeoGame::query()->firstOrCreate(
            [
                'seo_site_id' => $site->id,
                'slug' => 'steal-a-brainrot',
            ],
            ['name' => 'Steal a Brainrot']
        );
        SeoValueSource::query()->updateOrCreate(
            ['slug' => self::SOURCE_SLUG],
            [
                'name' => 'Rot Rocks Calculator',
                'url' => self::BASE_URL.'/trading/calculator',
                'parser_type' => 'json_api',
                'priority' => 80,
                'is_primary_source' => false,
                'enabled' => true,
            ]
        );
        $source = SeoValueSource::query()->where('slug', self::SOURCE_SLUG)->firstOrFail();

        $this->reportProgress('Fetching catalog from rot.rocks...');
        $brainrots = $this->namedRows($this->fetchJson('/api/brainrots')['brainrots'] ?? []);
        $mutations = $this->namedRows($this->fetchJson('/api/mutations')['mutations'] ?? []);
        $traitsPayload = $this->fetchJson('/api/traits');
        $traits = $this->namedRows($traitsPayload['traits'] ?? []);
        $streakMultipliers = $traitsPayload['streakMultipliers'] ?? ['3' => 2, '6' => 3];
        $mutationById = collect($mutations)->keyBy('id');
        $previousTraitSlugs = $this->previousMetaTraitSlugs();

        $writer = app(SabPriceHistoryWriter::class);
        $today = now()->toDateString();
        $counts = [
            'items' => 0,
            'new_items' => 0,
            'new_item_slugs' => [],
            'current_values' => 0,
            'values_changed' => 0,
            'values_unchanged' => 0,
            'observations' => 0,
            'json_files' => 0,
            'traits' => count($traits),
            'new_traits' => 0,
            'mutations_upserted' => 0,
            'new_mutations' => 0,
            'images_downloaded' => 0,
            'remote_brainrots' => count($brainrots),
            'remote_mutations' => count($mutations),
            'remote_traits' => count($traits),
        ];
        $this->reportProgress(
            'Fetched remote catalog: brainrots='.$counts['remote_brainrots']
            .' mutations='.$counts['remote_mutations']
            .' traits='.$counts['remote_traits']
        );
        $total = $counts['remote_brainrots'];
        $this->reportProgress('Processing brainrots: 0/'.$total);

        $nativeRemoteSlugs = [];
        foreach ($brainrots as $candidateRow) {
            if (! is_array($candidateRow) || trim((string) ($candidateRow['name'] ?? '')) === '') {
                continue;
            }
            $candidateSlug = Str::slug((string) $candidateRow['name']);
            if ($candidateSlug !== '') {
                $nativeRemoteSlugs[$candidateSlug] = true;
            }
        }

        foreach ($brainrots as $row) {
            if (! is_array($row) || trim((string) ($row['name'] ?? '')) === '') {
                continue;
            }

            $rawSlug = Str::slug((string) $row['name']);
            if ($rawSlug === '') {
                continue;
            }
            $slug = SabCanonicalSlugs::canonicalSlug($rawSlug);
            if ($rawSlug !== $slug && isset($nativeRemoteSlugs[$slug])) {
                continue;
            }

            $existed = SeoItem::query()
                ->where('seo_game_id', $game->id)
                ->where('slug', $slug)
                ->exists();
            $item = $this->upsertItem($game, $row, $slug);
            if (! $existed) {
                $counts['new_items']++;
                if (count($counts['new_item_slugs']) < 20) {
                    $counts['new_item_slugs'][] = $slug;
                }
            }

            $todayPoints = [];
            $base = $this->upsertBaseVariant($item);
            if (isset($row['robuxValue']) && $row['robuxValue'] !== null && $row['robuxValue'] !== '') {
                $valueResult = $this->upsertCurrentValue($base, $source, $row['robuxValue'], $row['demand'] ?? null);
                if ($valueResult['observed']) {
                    $counts['observations']++;
                }
                if ($valueResult['changed']) {
                    $counts['values_changed']++;
                } else {
                    $counts['values_unchanged']++;
                }
                $counts['current_values']++;
                $todayPoints[$base->id] = (float) $row['robuxValue'];
            }

            foreach ((array) ($row['mutationValues'] ?? []) as $mutationValue) {
                if (! is_array($mutationValue)) {
                    continue;
                }
                $mutation = $mutationById->get($mutationValue['mutationId'] ?? '');
                $value = $mutationValue['robuxValue'] ?? null;
                if (! is_array($mutation) || $value === null || $value === '') {
                    continue;
                }
                $variant = $this->upsertMutationVariant($item, $mutation, $mutationValue);
                $counts['mutations_upserted']++;
                if ($variant->wasRecentlyCreated) {
                    $counts['new_mutations']++;
                }
                $valueResult = $this->upsertCurrentValue($variant, $source, $value, $mutationValue['demand'] ?? null);
                if ($valueResult['observed']) {
                    $counts['observations']++;
                }
                if ($valueResult['changed']) {
                    $counts['values_changed']++;
                } else {
                    $counts['values_unchanged']++;
                }
                $counts['current_values']++;
                $todayPoints[$variant->id] = (float) $value;
            }

            if ($todayPoints !== []) {
                $writer->mergeToday((string) $item->slug, $todayPoints, $today);
                $counts['json_files']++;
            }
            $counts['items']++;
            if ($counts['items'] % 50 === 0 || $counts['items'] === $total) {
                $this->reportProgress(
                    'Processing brainrots: '.$counts['items'].'/'.$total
                    .' (new so far: '.$counts['new_items'].')'
                );
            }
        }

        $this->reportProgress('Downloading missing catalog images...');
        $this->downloadMissingCatalogImages($mutations, $traits);
        $this->reportProgress('Images checked: downloaded='.$this->imagesDownloaded);
        $this->reportProgress('Writing calculator meta...');
        $syncedAt = now()->toIso8601String();
        $this->saveCalculatorMeta($traits, $mutations, $streakMultipliers, $syncedAt);
        $this->reportProgress('Meta written: '.self::calculatorMetaPath());
        $this->storeStreakMultipliers($site, $streakMultipliers);
        $this->reportProgress('Publishing calculator catalog...');
        $catalog = app(SabCalculatorCatalogService::class)->publish(
            $site,
            $game,
            $syncedAt,
            fn (string $message) => $this->reportProgress($message),
        );
        $this->reportProgress(
            'Catalog published: version='.$catalog['version']
            .' items='.$catalog['items']
            .' mutations='.$catalog['mutations']
            .' chunks='.$catalog['chunks']
        );
        foreach ($traits as $trait) {
            $slug = Str::slug((string) $trait['name']);
            if (! isset($previousTraitSlugs[$slug])) {
                $counts['new_traits']++;
            }
        }
        $counts['images_downloaded'] = $this->imagesDownloaded;
        $counts['synced_at'] = $syncedAt;
        $counts['duration_ms'] = (int) round((microtime(true) - $startedAt) * 1000);
        $counts['meta_path'] = self::calculatorMetaPath();
        $counts['catalog_version'] = $catalog['version'];
        $counts['catalog_manifest_path'] = $catalog['manifest_path'];
        $counts['catalog_items'] = $catalog['items'];
        $counts['catalog_mutations'] = $catalog['mutations'];
        $counts['catalog_chunks'] = $catalog['chunks'];
        $counts['catalog_value_list_rows'] = $catalog['value_list_rows'];
        $counts['catalog_bytes'] = $catalog['bytes'];
        SabValueChangesService::forgetCache($game->id);

        return $counts;
    }

    /**
     * Resolve local item slugs eligible for rot.rocks price-history backfill.
     *
     * @return list<string>
     */
    public function resolveBackfillSlugs(): array
    {
        $game = $this->resolveStealABrainrotGame();
        $remoteItems = $this->remoteItemsBySlug();

        return SeoItem::query()
            ->where('seo_game_id', $game->id)
            ->orderBy('slug')
            ->get(['id', 'slug', 'attributes_json'])
            ->filter(function (SeoItem $item) use ($remoteItems): bool {
                $rotId = trim((string) data_get($item->attributes_json, 'rot_rocks.rot_id'));

                return $rotId !== '' && $remoteItems->has($item->slug);
            })
            ->pluck('slug')
            ->values()
            ->all();
    }

    /**
     * Backfill rot.rocks price-history points into sab-price-history/{slug}.json.
     *
     * @param  list<string>  $slugs
     * @param  callable(string): void|null  $onProgress
     * @return array{
     *     written: int,
     *     skipped: int,
     *     items: list<array{slug: string, status: string, reason?: string, points?: int, latest?: float|int|null}>
     * }
     */
    public function backfillPriceHistory(array $slugs, int $sleepMs = 0, ?callable $onProgress = null): array
    {
        $this->onProgress = $onProgress;
        $slugs = array_values(array_filter(array_map(
            fn ($slug): string => trim((string) $slug),
            $slugs
        )));

        $this->reportBackfillProgress('Starting backfill ('.count($slugs).' slugs)...');
        $this->reportBackfillProgress('Fetching remote catalog...');

        $source = SeoValueSource::query()->where('slug', self::SOURCE_SLUG)->firstOrFail();
        $game = $this->resolveStealABrainrotGame();
        $remoteItems = $this->remoteItemsBySlug();
        $writer = app(SabPriceHistoryWriter::class);

        $written = 0;
        $skipped = 0;
        $itemResults = [];
        $total = count($slugs);
        $chunks = array_chunk($slugs, self::BACKFILL_CHUNK_SIZE);
        $batchCount = count($chunks);
        $processed = 0;

        foreach ($chunks as $batchIndex => $chunk) {
            $from = $processed + 1;
            $to = $processed + count($chunk);
            $this->reportBackfillProgress('Batch '.($batchIndex + 1).'/'.$batchCount.' (slugs '.$from.'–'.$to.')...');

            $items = SeoItem::query()
                ->where('seo_game_id', $game->id)
                ->whereIn('slug', $chunk)
                ->select(['id', 'slug', 'attributes_json'])
                ->with(['variants' => function ($query): void {
                    $query->where(function ($query): void {
                        $query->where('variant_key', 'base')
                            ->orWhere('variant_type', 'base');
                    })->select(['id', 'seo_item_id', 'variant_key', 'variant_type']);
                }])
                ->get()
                ->keyBy('slug');

            foreach ($chunk as $slug) {
                $processed++;
                $item = $items->get($slug);
                if (! $item) {
                    $skipped++;
                    $itemResults[] = ['slug' => $slug, 'status' => 'skipped', 'reason' => 'local_item_missing'];
                    $this->reportBackfillProgress('[skip] '.$slug.': local_item_missing');
                    $this->reportBackfillProgress('Processing '.$processed.'/'.$total);
                    continue;
                }

                $variant = $item->variants->firstWhere('variant_key', 'base')
                    ?? $item->variants->firstWhere('variant_type', 'base');
                if (! $variant) {
                    $skipped++;
                    $itemResults[] = ['slug' => $slug, 'status' => 'skipped', 'reason' => 'no_base_variant'];
                    $this->reportBackfillProgress('[skip] '.$slug.': no_base_variant');
                    $this->reportBackfillProgress('Processing '.$processed.'/'.$total);
                    continue;
                }

                $remote = $remoteItems->get($slug);
                $rotId = (string) (data_get($item->attributes_json, 'rot_rocks.rot_id') ?: (is_array($remote) ? ($remote['id'] ?? '') : ''));
                if ($rotId === '') {
                    $skipped++;
                    $itemResults[] = ['slug' => $slug, 'status' => 'skipped', 'reason' => 'no_rot_id'];
                    $this->reportBackfillProgress('[skip] '.$slug.': no_rot_id');
                    $this->reportBackfillProgress('Processing '.$processed.'/'.$total);
                    continue;
                }

                try {
                    $payload = $this->fetchJson('/api/brainrots/'.$rotId.'/price-history');
                } catch (\Throwable $e) {
                    $reason = 'fetch_failed: '.$e->getMessage();
                    $skipped++;
                    $itemResults[] = ['slug' => $slug, 'status' => 'skipped', 'reason' => $reason];
                    $this->reportBackfillProgress('[skip] '.$slug.': '.$reason);
                    $this->reportBackfillProgress('Processing '.$processed.'/'.$total);
                    continue;
                }
                if ($sleepMs > 0) {
                    usleep($sleepMs * 1000);
                }

                $history = is_array($payload['history'] ?? null) ? $payload['history'] : [];
                $points = [];
                foreach ($history as $row) {
                    if (! is_array($row) || ! isset($row['date'], $row['value']) || ! is_numeric($row['value'])) {
                        continue;
                    }
                    $points[] = [
                        'date' => (string) $row['date'],
                        'value' => (float) $row['value'],
                    ];
                }
                if ($points === []) {
                    $skipped++;
                    $itemResults[] = ['slug' => $slug, 'status' => 'skipped', 'reason' => 'empty_history'];
                    $this->reportBackfillProgress('[skip] '.$slug.': empty_history');
                    $this->reportBackfillProgress('Processing '.$processed.'/'.$total);
                    continue;
                }

                $writer->mergeHistory((string) $item->slug, (int) $variant->id, $points);
                $written++;

                $latestPrice = null;
                if (isset($payload['latestPrice']) && is_numeric($payload['latestPrice'])) {
                    $latestPrice = (float) $payload['latestPrice'];
                    $demand = isset($payload['demand']) ? (string) $payload['demand'] : '';
                    SeoItemCurrentValue::query()->updateOrCreate(
                        [
                            'seo_item_variant_id' => $variant->id,
                            'seo_value_source_id' => $source->id,
                        ],
                        [
                            'collected_at' => now(),
                            'changed_at' => now(),
                            'exist_count_raw' => '',
                            'value_raw' => (string) $latestPrice,
                            'value_normalized' => $latestPrice,
                            'currency' => 'ROBUX',
                            'demand' => $demand,
                            'confidence' => 90,
                            'source_payload_hash' => sha1(json_encode([$variant->id, $latestPrice, $demand, 'rot-rocks-price-history-current'])),
                        ]
                    );
                }

                $itemResults[] = [
                    'slug' => $slug,
                    'status' => 'ok',
                    'points' => count($points),
                    'latest' => $latestPrice,
                ];
                $latest = $latestPrice !== null ? ', latest='.$latestPrice : '';
                $this->reportBackfillProgress('[ok] '.$slug.': '.count($points).' points'.$latest);
                $this->reportBackfillProgress('Processing '.$processed.'/'.$total);
            }
        }

        SabValueChangesService::forgetCache();

        return [
            'written' => $written,
            'skipped' => $skipped,
            'items' => $itemResults,
        ];
    }

    /**
     * Save global traits/mutations definitions to the calculator data root.
     *
     * @param  list<array<string, mixed>>  $traits
     * @param  list<array<string, mixed>>  $mutations
     */
    public function saveCalculatorMeta(array $traits, array $mutations, mixed $streakMultipliers, ?string $syncedAt = null): void
    {
        $traitRows = [];
        foreach ($traits as $trait) {
            if (! is_array($trait) || trim((string) ($trait['name'] ?? '')) === '') {
                continue;
            }
            $slug = Str::slug((string) $trait['name']);
            $traitRows[] = [
                'id' => $trait['id'] ?? $slug,
                'name' => (string) $trait['name'],
                'multiplier' => (float) ($trait['multiplier'] ?? 1),
                'valueMultiplier' => (float) ($trait['valueMultiplier'] ?? 1),
                'image' => $this->existingCalculatorImage('traits', $slug, $trait['localImage'] ?? $trait['imageUrl'] ?? null),
            ];
        }
        usort($traitRows, fn (array $left, array $right): int => $right['multiplier'] <=> $left['multiplier']);

        $mutationRows = [];
        foreach ($mutations as $mutation) {
            if (! is_array($mutation) || trim((string) ($mutation['name'] ?? '')) === '') {
                continue;
            }
            $slug = Str::slug((string) $mutation['name']);
            $mutationRows[] = [
                'id' => $mutation['id'] ?? $slug,
                'name' => (string) $mutation['name'],
                'multiplier' => (float) ($mutation['multiplier'] ?? 1),
                'image' => $this->existingCalculatorImage('mutations', $slug, $mutation['localImage'] ?? $mutation['imageUrl'] ?? null),
            ];
        }

        $path = SabCalculatorCatalogService::metaPath();
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        file_put_contents($path, json_encode([
            'synced_at' => $syncedAt ?? now()->toIso8601String(),
            'traits' => $traitRows,
            'mutations' => $mutationRows,
            'streakMultipliers' => is_array($streakMultipliers) ? $streakMultipliers : ['3' => 2, '6' => 3],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function upsertItem(SeoGame $game, array $row, ?string $resolvedSlug = null): SeoItem
    {
        $name = trim((string) $row['name']);
        $rawSlug = Str::slug($name);
        $slug = $resolvedSlug ?? SabCanonicalSlugs::canonicalSlug($rawSlug);
        $normalizedRarity = SabCanonicalSlugs::normalizeStoredRarity((string) ($row['rarity'] ?? ''));
        $isUnlistedMisc = SabCanonicalSlugs::isUnlistedMiscOrShellSlug($slug)
            || SabCanonicalSlugs::isUnlistedMiscOrShellSlug($rawSlug);
        $sourceUrl = $row['localImage'] ?? $row['imageUrl'] ?? null;
        $image = $this->ensureCalculatorImage('brainrots', $slug, $sourceUrl);

        $item = SeoItem::query()->where('seo_game_id', $game->id)->where('slug', $slug)->first();
        $attributes = is_array($item?->attributes_json) ? $item->attributes_json : [];
        Arr::set($attributes, 'rot_rocks', [
            'rot_id' => $row['id'] ?? null,
            'name' => $name,
            'rarity' => $normalizedRarity,
            'base_income' => isset($row['baseIncome']) ? (float) $row['baseIncome'] : null,
            'base_price' => isset($row['robuxValue']) ? (float) $row['robuxValue'] : null,
            'robux_value' => $row['robuxValue'] ?? null,
            'base_cost' => isset($row['baseCost']) ? (float) $row['baseCost'] : null,
            'demand' => $row['demand'] ?? null,
            'trend' => $row['trend'] ?? null,
            'source_image_url' => is_string($sourceUrl) ? $sourceUrl : null,
            'calculator_image_url' => $image,
            'first_seen_at' => data_get($attributes, 'rot_rocks.first_seen_at') ?? now()->toIso8601String(),
        ]);

        if ($rawSlug !== '' && $rawSlug !== $slug) {
            $aliases = is_array($attributes['aliases'] ?? null) ? $attributes['aliases'] : [];
            if (! in_array($rawSlug, $aliases, true)) {
                $aliases[] = $rawSlug;
                $attributes['aliases'] = array_values($aliases);
            }
        }

        if ($item) {
            $existingRarity = SabCanonicalSlugs::normalizeStoredRarity($item->rarity);
            $updates = [
                'rarity' => $existingRarity !== '' ? $existingRarity : $normalizedRarity,
                'avg_coins_raw' => $item->avg_coins_raw ?: (string) ($row['baseIncome'] ?? ''),
                'attributes_json' => $attributes,
            ];
            if ($isUnlistedMisc) {
                $updates['is_listed'] = false;
                $updates['is_publish_html'] = false;
            }
            $item->fill($updates)->save();

            return $item;
        }

        return SeoItem::query()->create([
            'seo_game_id' => $game->id,
            'slug' => $slug,
            'name' => $name,
            'rarity' => $normalizedRarity,
            'description' => null,
            'summary' => null,
            'is_publish_html' => false,
            'is_listed' => ! $isUnlistedMisc,
            'avg_coins_raw' => (string) ($row['baseIncome'] ?? ''),
            'image_url' => is_string($sourceUrl) ? $sourceUrl : '',
            'local_image_url' => '',
            'attributes_json' => $attributes,
            'sort_order' => 0,
        ]);
    }

    private function upsertBaseVariant(SeoItem $item): SeoItemVariant
    {
        return SeoItemVariant::query()->updateOrCreate(
            [
                'seo_item_id' => $item->id,
                'variant_key' => 'base',
            ],
            [
                'variant_name' => 'Base',
                'variant_type' => 'base',
                'mutation' => '',
                'mutation_name' => '',
                'trait' => '',
                'trait_name' => '',
                'multiplier' => 1,
                'sort_order' => 0,
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $mutation
     * @param  array<string, mixed>  $value
     */
    private function upsertMutationVariant(SeoItem $item, array $mutation, array $value): SeoItemVariant
    {
        $name = (string) ($mutation['name'] ?? $value['mutationName'] ?? '');
        $slug = Str::slug($name);
        $sourceUrl = $mutation['localImage'] ?? $mutation['imageUrl'] ?? null;
        $image = $this->ensureCalculatorImage('mutations', $slug, $sourceUrl);

        return SeoItemVariant::query()->updateOrCreate(
            [
                'seo_item_id' => $item->id,
                'variant_key' => 'mutation-'.$slug,
            ],
            [
                'variant_name' => $name,
                'variant_type' => 'mutation',
                'mutation' => $name,
                'mutation_name' => $name,
                'trait' => '',
                'trait_name' => '',
                'multiplier' => (float) ($mutation['multiplier'] ?? $value['mutationMultiplier'] ?? 1),
                'sort_order' => 10,
                'attributes_json' => [
                    'rot_id' => $mutation['id'] ?? $value['mutationId'] ?? null,
                    'source_image_url' => is_string($sourceUrl) ? $sourceUrl : null,
                    'calculator_image_url' => $image,
                    'demand' => $value['demand'] ?? null,
                    'trend' => $value['trend'] ?? null,
                ],
            ]
        );
    }

    /**
     * @return array{observed: bool, changed: bool}
     */
    private function upsertCurrentValue(SeoItemVariant $variant, SeoValueSource $source, mixed $value, mixed $demand): array
    {
        if ($value === null || $value === '') {
            return ['observed' => false, 'changed' => false];
        }

        $hash = sha1(json_encode([$variant->id, $value, $demand]));
        $existing = SeoItemCurrentValue::query()
            ->where('seo_item_variant_id', $variant->id)
            ->where('seo_value_source_id', $source->id)
            ->first();
        $changed = $existing === null
            || round((float) $existing->value_normalized, 4) !== round((float) $value, 4);

        SeoItemCurrentValue::query()->updateOrCreate(
            [
                'seo_item_variant_id' => $variant->id,
                'seo_value_source_id' => $source->id,
            ],
            [
                'collected_at' => now(),
                'changed_at' => now(),
                'exist_count_raw' => '',
                'value_raw' => (string) $value,
                'value_normalized' => (float) $value,
                'currency' => 'ROBUX',
                'demand' => $demand ? (string) $demand : '',
                'confidence' => 80,
                'source_payload_hash' => $hash,
            ]
        );

        $recentExists = SeoItemObservation::query()
            ->where('seo_item_variant_id', $variant->id)
            ->where('seo_value_source_id', $source->id)
            ->where('observed_at', '>=', now()->subHours(12))
            ->where('source_payload_hash', $hash)
            ->exists();

        if ($recentExists) {
            return ['observed' => false, 'changed' => $changed];
        }

        $observation = new SeoItemObservation([
            'seo_item_variant_id' => $variant->id,
            'seo_value_source_id' => $source->id,
            'observed_at' => now(),
            'exist_count_raw' => '',
            'value_raw' => (string) $value,
            'value_normalized' => (float) $value,
            'currency' => 'ROBUX',
            'demand' => $demand ? (string) $demand : '',
            'confidence' => 80,
            'source_payload_hash' => $hash,
        ]);
        $observation->id = $this->nextObservationId();
        $observation->save();

        return ['observed' => true, 'changed' => $changed];
    }

    private function storeStreakMultipliers(SeoSite $site, mixed $streakMultipliers): void
    {
        $settings = $site->settings_json ?? [];
        if (! is_array($settings)) {
            $settings = [];
        }
        Arr::set($settings, 'sab_calculator.streak_multipliers', is_array($streakMultipliers) ? $streakMultipliers : ['3' => 2, '6' => 3]);
        $site->forceFill(['settings_json' => $settings])->save();
    }

    /**
     * @param  list<array<string, mixed>>  $mutations
     * @param  list<array<string, mixed>>  $traits
     */
    private function downloadMissingCatalogImages(array $mutations, array $traits): void
    {
        foreach ($mutations as $mutation) {
            if (! is_array($mutation) || trim((string) ($mutation['name'] ?? '')) === '') {
                continue;
            }
            $this->ensureCalculatorImage(
                'mutations',
                Str::slug((string) $mutation['name']),
                $mutation['localImage'] ?? $mutation['imageUrl'] ?? null,
            );
        }
        foreach ($traits as $trait) {
            if (! is_array($trait) || trim((string) ($trait['name'] ?? '')) === '') {
                continue;
            }
            $this->ensureCalculatorImage(
                'traits',
                Str::slug((string) $trait['name']),
                $trait['localImage'] ?? $trait['imageUrl'] ?? null,
            );
        }
    }

    public function storeCalculatorImage(string $type, string $slug, ?string $url): ?string
    {
        return $this->ensureCalculatorImage($type, $slug, $url);
    }

    private function ensureCalculatorImage(string $type, string $slug, mixed $url): ?string
    {
        $existing = $this->existingCalculatorImage($type, $slug, $url);
        if ($existing !== null) {
            return $existing;
        }

        return $this->downloadImage($url, $type, $slug, false);
    }

    private function existingCalculatorImage(string $type, string $slug, mixed $url): ?string
    {
        $url = is_string($url) ? trim($url) : '';
        if ($url === '') {
            return null;
        }

        foreach ($this->calculatorImageRelativePaths($url, $type, $slug) as $relative) {
            $absolute = public_path($relative);
            if ($this->isUsableCalculatorImage($absolute)) {
                return '/'.$relative;
            }
        }

        return null;
    }

    private function downloadImage(mixed $url, string $type, string $slug, bool $refreshImages): ?string
    {
        $url = is_string($url) ? trim($url) : '';
        if ($url === '') {
            return null;
        }

        $existing = $this->existingCalculatorImage($type, $slug, $url);
        if (! $refreshImages && $existing !== null) {
            return $existing;
        }

        $relative = $this->writableCalculatorImageRelativePath($url, $type, $slug);
        $absolute = public_path($relative);

        try {
            $response = Http::timeout(30)->get($url);
            if (! $response->successful() || $response->body() === '') {
                return $this->isUsableCalculatorImage($absolute) ? '/'.$relative : null;
            }
        } catch (\Throwable) {
            return $this->isUsableCalculatorImage($absolute) ? '/'.$relative : null;
        }

        if (! is_dir(dirname($absolute))) {
            mkdir(dirname($absolute), 0755, true);
        }
        file_put_contents($absolute, $response->body());
        if (! $this->isUsableCalculatorImage($absolute)) {
            @unlink($absolute);

            return null;
        }

        SabOptimizedImageService::optimizeSyncedCalculatorImage($absolute, $type, $slug);

        $this->imagesDownloaded++;

        return '/'.$relative;
    }

    private function isUsableCalculatorImage(string $absolute): bool
    {
        if (! is_file($absolute) || filesize($absolute) < 128) {
            return false;
        }

        return @getimagesize($absolute) !== false;
    }

    private function isGeoflowOwnedPath(string $absolute): bool
    {
        $cursor = dirname($absolute);
        for ($i = 0; $i < 8; $i++) {
            if (is_link($cursor)) {
                $target = (string) readlink($cursor);
                if (str_contains($target, 'geo-ant-design-pro')) {
                    return true;
                }
            }
            $parent = dirname($cursor);
            if ($parent === $cursor) {
                break;
            }
            $cursor = $parent;
        }

        $real = realpath(dirname($absolute));

        return is_string($real) && str_contains($real, 'geo-ant-design-pro');
    }

    /**
     * @return list<string>
     */
    private function calculatorImageRelativePaths(string $url, string $type, string $slug): array
    {
        $file = $type.'/'.$slug.'.'.$this->imageExtension($url);

        return [
            self::IMAGE_ROOT.'/'.$file,
            self::LOCAL_IMAGE_ROOT.'/'.$file,
        ];
    }

    private function writableCalculatorImageRelativePath(string $url, string $type, string $slug): string
    {
        $shared = self::IMAGE_ROOT.'/'.$type.'/'.$slug.'.'.$this->imageExtension($url);
        if (! $this->isGeoflowOwnedPath(public_path($shared))) {
            return $shared;
        }

        return self::LOCAL_IMAGE_ROOT.'/'.$type.'/'.$slug.'.'.$this->imageExtension($url);
    }

    private function imageExtension(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        $extension = strtolower(pathinfo((string) $path, PATHINFO_EXTENSION));

        return in_array($extension, ['webp', 'png', 'jpg', 'jpeg', 'gif'], true) ? $extension : 'png';
    }

    private function nextObservationId(): int
    {
        $this->nextObservationId ??= ((int) SeoItemObservation::query()->max('id')) + 1;

        return $this->nextObservationId++;
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @return list<array<string, mixed>>
     */
    private function namedRows(mixed $rows): array
    {
        return array_values(array_filter(
            is_array($rows) ? $rows : [],
            fn ($row): bool => is_array($row) && trim((string) ($row['name'] ?? '')) !== ''
        ));
    }

    /**
     * @return array<string, true>
     */
    private function previousMetaTraitSlugs(): array
    {
        $path = SabCalculatorCatalogService::metaReadPath();
        if (! is_readable($path)) {
            return [];
        }
        $meta = json_decode((string) file_get_contents($path), true);
        $slugs = [];
        foreach (is_array($meta) ? ($meta['traits'] ?? []) : [] as $trait) {
            if (! is_array($trait) || trim((string) ($trait['name'] ?? '')) === '') {
                continue;
            }
            $slugs[Str::slug((string) $trait['name'])] = true;
        }

        return $slugs;
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @return Collection<string, array<string, mixed>>
     */
    private function remoteItemsBySlug(): Collection
    {
        if ($this->remoteItemsBySlugCache instanceof Collection) {
            return $this->remoteItemsBySlugCache;
        }

        $remoteItems = [];
        $aliasCandidates = [];
        foreach ($this->namedRows($this->fetchJson('/api/brainrots')['brainrots'] ?? []) as $row) {
            $rawSlug = trim((string) ($row['slug'] ?? ''));
            $rawSlug = $rawSlug !== '' ? Str::slug($rawSlug) : Str::slug((string) $row['name']);
            if ($rawSlug === '') {
                continue;
            }
            $canonicalSlug = SabCanonicalSlugs::canonicalSlug($rawSlug);
            if ($canonicalSlug === $rawSlug) {
                $remoteItems[$rawSlug] = $row;
            } else {
                $aliasCandidates[$canonicalSlug] ??= $row;
            }
        }
        foreach ($aliasCandidates as $canonicalSlug => $row) {
            $remoteItems[$canonicalSlug] ??= $row;
        }

        return $this->remoteItemsBySlugCache = collect($remoteItems);
    }

    private function resolveStealABrainrotGame(): SeoGame
    {
        $site = SeoSite::query()->where('slug', SabRenderService::SITE_SLUG)->firstOrFail();

        return SeoGame::query()
            ->where('seo_site_id', $site->id)
            ->where('slug', 'steal-a-brainrot')
            ->firstOrFail();
    }

    private function reportProgress(string $message): void
    {
        if (is_callable($this->onProgress)) {
            ($this->onProgress)($message);
        }
        Log::info('seo.sab-calculator-refresh.progress', ['message' => $message]);
    }

    private function reportBackfillProgress(string $message): void
    {
        if (is_callable($this->onProgress)) {
            ($this->onProgress)($message);
        }
        Log::info('seo.sab-price-history-backfill.progress', ['message' => $message]);
    }

    private function fetchJson(string $path): array
    {
        $payload = Http::retry(3, 1000)
            ->timeout(30)
            ->acceptJson()
            ->get(self::BASE_URL.$path)
            ->throw()
            ->json();

        return is_array($payload) ? $payload : [];
    }

    private function ensureCliMemoryLimit(): void
    {
        if (PHP_SAPI !== 'cli') {
            return;
        }

        if ($this->memoryLimitBytes((string) ini_get('memory_limit')) < 512 * 1024 * 1024) {
            ini_set('memory_limit', '512M');
        }
    }

    private function memoryLimitBytes(string $value): int
    {
        $value = strtolower(trim($value));
        if ($value === '-1') {
            return PHP_INT_MAX;
        }
        $number = (int) $value;

        return $number * match (substr($value, -1)) {
            'g' => 1024 * 1024 * 1024,
            'm' => 1024 * 1024,
            'k' => 1024,
            default => 1,
        };
    }
}
