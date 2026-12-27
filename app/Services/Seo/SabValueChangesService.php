<?php

namespace App\Services\Seo;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoSite;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SabValueChangesService
{
    public const GAME_SLUG = 'steal-a-brainrot';

    public const SOURCE_SLUG = SabRotCalculatorSyncService::SOURCE_SLUG;

    /** @var list<int> */
    public const ALLOWED_DAY_WINDOWS = [1, 7, 14, 30];

    private const CACHE_TTL_SECONDS = 900;

    private const DAILY_JSON_CACHE_TTL_SECONDS = 7200;

    private const CACHE_KEY_PREFIX = 'sab:value-changes:v1:';

    /** @var array<string, list<array<string, mixed>>> */
    private array $windowRowsCache = [];

    /** @var array<string, ?Carbon> */
    private array $latestObservedCache = [];

    private ?SeoGame $resolvedGame = null;

    private bool $gameResolved = false;

    private ?bool $observationsTableExists = null;

    public static function forgetCache(?int $gameId = null): void
    {
        app()->forgetInstance(self::class);

        try {
            if ($gameId === null) {
                $site = SeoSite::query()->where('slug', SabRenderService::SITE_SLUG)->first();
                $gameId = $site
                    ? SeoGame::query()
                        ->where('seo_site_id', $site->id)
                        ->where('slug', self::GAME_SLUG)
                        ->value('id')
                    : null;
            }
        } catch (\Throwable) {
            return;
        }

        if ($gameId === null) {
            return;
        }

        $today = Carbon::now()->toDateString();
        Cache::forget(self::CACHE_KEY_PREFIX.'daily-json:'.$gameId.':'.$today);
        foreach (self::ALLOWED_DAY_WINDOWS as $days) {
            Cache::forget(self::CACHE_KEY_PREFIX.'window:'.$gameId.':'.$days.':'.$today);
            Cache::forget(self::CACHE_KEY_PREFIX.'latest:'.$gameId.':'.$days.':'.$today);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function changes(int $days = 7, ?string $direction = null, string $sort = 'recent', int $limit = 200): array
    {
        if (! $this->observationsTableExists()) {
            return [];
        }

        $game = $this->resolveGame();
        if ($game === null) {
            return [];
        }

        $days = $this->normalizeDays($days);
        $direction = $this->normalizeDirection($direction);
        $sort = $this->normalizeSort($sort);
        $rows = $this->baseChangesForWindow($game, $days);

        if ($direction === 'up') {
            $rows = array_values(array_filter(
                $rows,
                static fn (array $row): bool => ($row['delta'] ?? null) !== null && (float) $row['delta'] > 0.0,
            ));
        } elseif ($direction === 'down') {
            $rows = array_values(array_filter(
                $rows,
                static fn (array $row): bool => ($row['delta'] ?? null) !== null && (float) $row['delta'] < 0.0,
            ));
        }

        if ($sort === 'biggest') {
            usort($rows, static function (array $left, array $right): int {
                $cmp = abs((float) ($right['delta'] ?? 0)) <=> abs((float) ($left['delta'] ?? 0));
                if ($cmp !== 0) {
                    return $cmp;
                }

                return strcmp((string) ($right['observedAt'] ?? ''), (string) ($left['observedAt'] ?? ''));
            });
        }

        return array_slice($rows, 0, max(1, $limit));
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    public function topMoverSummaries(int $days = 7, int $limit = 10): array
    {
        $limit = max(1, $limit);
        $poolSize = max($limit * 5, 50);

        $gainerCandidates = $this->dedupeRowsBySlug(
            $this->changes($days, 'up', 'biggest', $poolSize),
            fn (array $a, array $b): int => ((float) ($a['delta'] ?? 0)) <=> ((float) ($b['delta'] ?? 0)),
        );

        $loserCandidates = $this->dedupeRowsBySlug(
            $this->changes($days, 'down', 'biggest', $poolSize),
            fn (array $a, array $b): int => ((float) ($a['deltaDrop'] ?? 0)) <=> ((float) ($b['deltaDrop'] ?? 0)),
        );

        $gainerBySlug = collect($gainerCandidates)->keyBy('itemSlug');
        $loserBySlug = collect($loserCandidates)->keyBy('itemSlug');

        foreach ($gainerBySlug->keys()->intersect($loserBySlug->keys()) as $slug) {
            $gainer = $gainerBySlug->get($slug);
            $loser = $loserBySlug->get($slug);
            if ($gainer === null || $loser === null) {
                continue;
            }

            $gainPct = abs((float) ($gainer['deltaPct'] ?? 0));
            $lossPct = abs((float) ($loser['deltaPct'] ?? 0));

            if ($gainPct >= $lossPct) {
                $loserBySlug->forget($slug);
            } else {
                $gainerBySlug->forget($slug);
            }
        }

        $topGainers = $gainerBySlug
            ->sortByDesc(fn (array $row): float => (float) ($row['delta'] ?? 0))
            ->take($limit)
            ->values()
            ->all();

        $topLosers = $loserBySlug
            ->sortByDesc(fn (array $row): float => (float) ($row['deltaDrop'] ?? 0))
            ->take($limit)
            ->values()
            ->all();

        return [$topGainers, $topLosers];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function topLosers(int $days = 7, int $limit = 10): array
    {
        return $this->topMoverSummaries($days, $limit)[1];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function topGainers(int $days = 7, int $limit = 10): array
    {
        return $this->topMoverSummaries($days, $limit)[0];
    }

    public function latestObservedAt(int $days = 7): ?Carbon
    {
        if (! $this->observationsTableExists()) {
            return null;
        }

        $game = $this->resolveGame();
        if ($game === null) {
            return null;
        }

        $days = $this->normalizeDays($days);
        $cacheKey = self::CACHE_KEY_PREFIX.'latest:'.$game->id.':'.$days.':'.Carbon::now()->toDateString();
        if (array_key_exists($cacheKey, $this->latestObservedCache)) {
            return $this->latestObservedCache[$cacheKey];
        }

        $stored = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($game, $days): string {
            $since = Carbon::now()->subDays($days)->startOfDay();
            $latest = DB::table('seo_item_observations as observation')
                ->join('seo_item_variants as variant', 'variant.id', '=', 'observation.seo_item_variant_id')
                ->join('seo_items as item', 'item.id', '=', 'variant.seo_item_id')
                ->join('seo_value_sources as source', 'source.id', '=', 'observation.seo_value_source_id')
                ->where('item.seo_game_id', $game->id)
                ->where('item.is_listed', true)
                ->where('variant.variant_key', 'base')
                ->whereIn('source.slug', SabCanonicalValueResolver::VALUE_SOURCE_PRIORITY)
                ->where('source.enabled', true)
                ->whereNotNull('observation.value_normalized')
                ->where('observation.observed_at', '>=', $since)
                ->max('observation.observed_at');

            return $latest ? (string) $latest : '';
        });

        $parsed = $stored !== '' ? Carbon::parse($stored) : null;
        $this->latestObservedCache[$cacheKey] = $parsed;

        return $parsed;
    }

    public function normalizeDays(int $days): int
    {
        return in_array($days, self::ALLOWED_DAY_WINDOWS, true) ? $days : 7;
    }

    public function normalizeDirection(?string $direction): ?string
    {
        return in_array($direction, ['up', 'down'], true) ? $direction : null;
    }

    public function normalizeSort(string $sort): string
    {
        return $sort === 'biggest' ? 'biggest' : 'recent';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function baseChangesForWindow(SeoGame $game, int $days): array
    {
        $dayBucket = Carbon::now()->toDateString();
        $cacheKey = self::CACHE_KEY_PREFIX.'window:'.$game->id.':'.$days.':'.$dayBucket;
        if (array_key_exists($cacheKey, $this->windowRowsCache)) {
            return $this->windowRowsCache[$cacheKey];
        }

        $rows = Cache::remember(
            $cacheKey,
            self::CACHE_TTL_SECONDS,
            fn (): array => $days === 1
                ? $this->loadDailyJsonChanges($game, $dayBucket)
                : $this->loadObservationWindowChanges($game, $days),
        );

        $this->windowRowsCache[$cacheKey] = $rows;

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadObservationWindowChanges(SeoGame $game, int $days): array
    {
        $since = Carbon::now()->subDays($days)->startOfDay();

        $ranked = DB::table('seo_item_observations as observation')
            ->join('seo_item_variants as variant', 'variant.id', '=', 'observation.seo_item_variant_id')
            ->join('seo_items as item', 'item.id', '=', 'variant.seo_item_id')
            ->join('seo_value_sources as source', 'source.id', '=', 'observation.seo_value_source_id')
            ->where('item.seo_game_id', $game->id)
            ->where('item.is_listed', true)
            ->where('variant.variant_key', 'base')
            ->whereIn('source.slug', SabCanonicalValueResolver::VALUE_SOURCE_PRIORITY)
            ->where('source.enabled', true)
            ->whereNotNull('observation.value_normalized')
            ->where('observation.observed_at', '>=', $since)
            ->select([
                'observation.id',
                'observation.observed_at',
                'observation.value_raw',
                'observation.value_normalized',
                'observation.demand',
                'source.name as source_name',
                'item.slug as item_slug',
                'item.name as item_name',
                'item.display_name as item_display_name',
                'item.rarity as item_rarity',
            ])
            ->selectRaw('lag(observation.value_raw) over (partition by observation.seo_item_variant_id order by observation.observed_at, observation.id) as before_raw')
            ->selectRaw('lag(observation.value_normalized) over (partition by observation.seo_item_variant_id order by observation.observed_at, observation.id) as before_normalized')
            ->selectRaw('lag(observation.demand) over (partition by observation.seo_item_variant_id order by observation.observed_at, observation.id) as before_demand');

        return DB::query()->fromSub($ranked, 'ranked')
            ->whereNotNull('before_normalized')
            ->where(function ($builder): void {
                $builder->whereColumn('before_normalized', '!=', 'value_normalized')
                    ->orWhereRaw("coalesce(before_demand, '') <> coalesce(demand, '')");
            })
            ->orderByDesc('observed_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (object $row): array => $this->mapRow($row))
            ->all();
    }

    private function observationsTableExists(): bool
    {
        if ($this->observationsTableExists === true) {
            return true;
        }
        if ($this->observationsTableExists === false && ! app()->runningUnitTests()) {
            return false;
        }

        return $this->observationsTableExists = Schema::hasTable('seo_item_observations');
    }

    private function resolveGame(): ?SeoGame
    {
        if ($this->resolvedGame !== null) {
            return $this->resolvedGame;
        }
        if ($this->gameResolved && ! app()->runningUnitTests()) {
            return null;
        }

        $this->gameResolved = true;
        $site = SeoSite::query()->where('slug', SabRenderService::SITE_SLUG)->first();
        if ($site === null) {
            return null;
        }

        return $this->resolvedGame = SeoGame::query()
            ->where('seo_site_id', $site->id)
            ->where('slug', self::GAME_SLUG)
            ->first();
    }

    /**
     * Today's movers from sab-price-history JSON: today vs the previous dated point.
     *
     * @return list<array<string, mixed>>
     */
    private function loadDailyJsonChanges(SeoGame $game, ?string $dayBucket = null): array
    {
        $today = $dayBucket ?? Carbon::now()->toDateString();
        $cacheKey = self::CACHE_KEY_PREFIX.'daily-json:'.$game->id.':'.$today;

        return Cache::remember(
            $cacheKey,
            self::DAILY_JSON_CACHE_TTL_SECONDS,
            function () use ($game, $today): array {
                $writer = app(SabPriceHistoryWriter::class);
                $rows = [];

                $items = SeoItem::query()
                    ->where('seo_game_id', $game->id)
                    ->where('is_listed', true)
                    ->with(['variants' => fn ($query) => $query->where('variant_key', 'base')])
                    ->get(['id', 'slug', 'name', 'display_name', 'rarity']);

                foreach ($items as $item) {
                    $base = $item->variants->first();
                    if ($base === null) {
                        continue;
                    }
                    $series = $writer->read((string) $item->slug)['variants'][(string) $base->id] ?? [];
                    $points = [];
                    foreach (is_array($series) ? $series : [] as $point) {
                        if (! is_array($point) || ! isset($point['date'], $point['value']) || ! is_numeric($point['value'])) {
                            continue;
                        }
                        $points[] = [
                            'date' => (string) $point['date'],
                            'value' => (float) $point['value'],
                        ];
                    }
                    usort($points, fn (array $a, array $b): int => strcmp($a['date'], $b['date']));

                    $after = null;
                    $before = null;
                    foreach ($points as $point) {
                        if ($point['date'] === $today) {
                            $after = $point;
                            continue;
                        }
                        if ($point['date'] < $today) {
                            $before = $point;
                        }
                    }
                    if ($after === null || $before === null) {
                        continue;
                    }
                    if (round($after['value'], 4) === round($before['value'], 4)) {
                        continue;
                    }

                    $rows[] = $this->mapChangeFromValues(
                        $item,
                        $before['value'],
                        $after['value'],
                        Carbon::parse($after['date'])->toIso8601String(),
                    );
                }

                usort($rows, static fn (array $left, array $right): int => strcmp((string) ($right['observedAt'] ?? ''), (string) ($left['observedAt'] ?? '')));

                return $rows;
            },
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function mapChangeFromValues(SeoItem $item, float $beforeNum, float $afterNum, string $observedAt): array
    {
        $delta = round($afterNum - $beforeNum, 4);
        $deltaDrop = $afterNum < $beforeNum ? round($beforeNum - $afterNum, 4) : 0.0;
        $deltaPct = $beforeNum != 0.0 ? round(($delta / $beforeNum) * 100, 1) : null;

        return [
            'itemName' => trim((string) ($item->display_name ?? '')) ?: (string) $item->name,
            'itemSlug' => (string) $item->slug,
            'itemRarity' => (string) ($item->rarity ?? ''),
            'sourceLabel' => 'SAB Value Tracker',
            'observedAt' => $observedAt,
            'observedLabel' => Carbon::parse($observedAt)->format('M j, Y'),
            'beforeValue' => $beforeNum,
            'afterValue' => $afterNum,
            'before' => $this->formatValueLabel((string) $beforeNum, $beforeNum),
            'after' => $this->formatValueLabel((string) $afterNum, $afterNum),
            'delta' => $delta,
            'deltaDrop' => $deltaDrop,
            'deltaLabel' => $this->formatDeltaLabel($delta),
            'deltaPct' => $deltaPct,
            'deltaPctLabel' => $deltaPct === null ? '—' : (($deltaPct > 0 ? '+' : '').$deltaPct.'%'),
            'demandBefore' => '',
            'demandAfter' => '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapRow(object $row): array
    {
        $beforeNum = is_numeric($row->before_normalized) ? (float) $row->before_normalized : null;
        $afterNum = is_numeric($row->value_normalized) ? (float) $row->value_normalized : null;
        $delta = ($beforeNum !== null && $afterNum !== null) ? round($afterNum - $beforeNum, 4) : null;
        $deltaDrop = ($beforeNum !== null && $afterNum !== null && $afterNum < $beforeNum)
            ? round($beforeNum - $afterNum, 4)
            : 0.0;
        $deltaPct = ($beforeNum !== null && $beforeNum != 0.0 && $delta !== null)
            ? round(($delta / $beforeNum) * 100, 1)
            : null;
        $observedAt = Carbon::parse($row->observed_at)->toIso8601String();

        return [
            'itemName' => trim((string) ($row->item_display_name ?? '')) ?: (string) $row->item_name,
            'itemSlug' => (string) $row->item_slug,
            'itemRarity' => (string) ($row->item_rarity ?? ''),
            'sourceLabel' => trim((string) ($row->source_name ?? '')) ?: 'SAB Value Tracker',
            'observedAt' => $observedAt,
            'observedLabel' => Carbon::parse($row->observed_at)->format('M j, Y'),
            'beforeValue' => $beforeNum,
            'afterValue' => $afterNum,
            'before' => $this->formatValueLabel($row->before_raw, $beforeNum),
            'after' => $this->formatValueLabel($row->value_raw, $afterNum),
            'delta' => $delta,
            'deltaDrop' => $deltaDrop,
            'deltaLabel' => $this->formatDeltaLabel($delta),
            'deltaPct' => $deltaPct,
            'deltaPctLabel' => $deltaPct === null ? '—' : (($deltaPct > 0 ? '+' : '') . $deltaPct . '%'),
            'demandBefore' => (string) ($row->before_demand ?? ''),
            'demandAfter' => (string) ($row->demand ?? ''),
        ];
    }

    private function formatValueLabel(mixed $raw, ?float $normalized): string
    {
        $text = trim((string) $raw);
        if ($text !== '') {
            return $text;
        }

        return $normalized !== null ? number_format($normalized) : '—';
    }

    private function formatDeltaLabel(?float $delta): string
    {
        if ($delta === null || $delta == 0.0) {
            return '—';
        }

        return ($delta > 0 ? '+' : '') . rtrim(rtrim(number_format($delta, 2, '.', ''), '0'), '.');
    }

    /**
     * Keep one row per item slug, preferring the row that wins the comparator.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  callable(array<string, mixed>, array<string, mixed>): int  $prefer
     * @return list<array<string, mixed>>
     */
    private function dedupeRowsBySlug(array $rows, callable $prefer): array
    {
        $bySlug = [];

        foreach ($rows as $row) {
            $slug = (string) ($row['itemSlug'] ?? '');
            if ($slug === '') {
                continue;
            }

            if (! array_key_exists($slug, $bySlug) || $prefer($row, $bySlug[$slug]) > 0) {
                $bySlug[$slug] = $row;
            }
        }

        return array_values($bySlug);
    }
}
