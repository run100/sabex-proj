<?php

namespace App\Services\Seo;

use App\Models\SeoItem;
use App\Models\SeoItemCurrentValue;
use App\Models\SeoItemVariant;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class SabCanonicalValueResolver
{
    /** @var list<string> */
    public const VALUE_SOURCE_PRIORITY = [
        'manual-override',
        'sabex-market-model',
        'rot-rocks-calculator',
        'moonvalues',
    ];

    /**
     * Standard 16 non-Default mutations from calculator meta catalog.
     * Kept inline so new Fandom items without rot.rocks rot_id pass mutation admission
     * even when meta.json is absent or minimal in test environments, while blocking
     * mis-tagged trait rows (e.g. strawberry-elephant trait rows stored as variant_type=mutation).
     *
     * @var list<string>
     */
    public const STANDARD_MUTATION_SLUGS = [
        'gold',
        'diamond',
        'bloodrot',
        'candy',
        'lava',
        'galaxy',
        'yin-yang',
        'radioactive',
        'cursed',
        'divine',
        'rainbow',
        'cyber',
        'phantom',
        'crystal',
        'eclipse',
        'hacker',
    ];

    /** @var list<string> */
    public const TRUSTED_CATALOG_SOURCES = [
        'sabex-market-model',
        'manual-override',
    ];

    /** @var list<string> */
    private const EMPTY_PLACEHOLDERS = [
        '-',
        '—',
        'N/A',
        'NA',
        'NONE',
        'NULL',
        'UNKNOWN',
    ];

    private static ?string $metaCacheKey = null;

    /** @var list<string>|null */
    private static ?array $metaMutationSlugsCache = null;

    public static function resolveBaseVariant(SeoItem $item): ?SeoItemVariant
    {
        return $item->variants->firstWhere('variant_key', 'base')
            ?? $item->variants->firstWhere('variant_type', 'base');
    }

    public static function resolveVariantCurrentValue(?SeoItemVariant $variant): ?SeoItemCurrentValue
    {
        if ($variant === null) {
            return null;
        }

        $currentValues = $variant->currentValues;
        if ($currentValues->isEmpty()) {
            return null;
        }

        $sorted = $currentValues
            ->sortByDesc(static fn (SeoItemCurrentValue $cv): int => (($cv->changed_at ?? $cv->collected_at)?->timestamp ?? 0))
            ->values();

        foreach (self::VALUE_SOURCE_PRIORITY as $prioritySlug) {
            $matched = $sorted->first(static function (SeoItemCurrentValue $cv) use ($prioritySlug): bool {
                $source = $cv->source;
                if ($source === null || ! (bool) $source->enabled || (string) $source->slug !== $prioritySlug) {
                    return false;
                }

                return $cv->value_normalized !== null
                    && is_numeric($cv->value_normalized)
                    && (float) $cv->value_normalized > 0;
            });

            if ($matched instanceof SeoItemCurrentValue) {
                return $matched;
            }
        }

        // Fallback to newest non-null value only from non-disabled sources.
        $enabledNonNull = $sorted->filter(static function (SeoItemCurrentValue $cv): bool {
            if ($cv->source !== null && ! (bool) $cv->source->enabled) {
                return false;
            }

            return $cv->value_normalized !== null && is_numeric($cv->value_normalized);
        });

        return $enabledNonNull->first(static fn (SeoItemCurrentValue $cv): bool => (float) $cv->value_normalized > 0)
            ?? $enabledNonNull->first();
    }

    public static function resolveItemRobuxValue(
        SeoItem $item,
        ?SeoItemCurrentValue $resolvedCv = null,
        bool $cvAlreadyResolved = false,
    ): ?float {
        $cv = $cvAlreadyResolved
            ? $resolvedCv
            : ($resolvedCv ?? self::resolveVariantCurrentValue(self::resolveBaseVariant($item)));

        if ($cv !== null && $cv->value_normalized !== null && is_numeric($cv->value_normalized) && (float) $cv->value_normalized > 0) {
            return (float) $cv->value_normalized;
        }

        $manualCleared = (bool) data_get($item->attributes_json, 'manual_valuation.clear', false);
        $candidates = [
            $manualCleared ? null : data_get($item->attributes_json, 'manual_valuation.robux_value'),
            data_get($item->attributes_json, 'market_model.robux_value'),
            data_get($item->attributes_json, 'rot_rocks.robux_value'),
        ];

        foreach ($candidates as $raw) {
            if ($raw !== null && $raw !== '' && is_numeric($raw) && (float) $raw > 0) {
                return (float) $raw;
            }
        }

        return null;
    }

    public static function resolveItemDemand(SeoItem $item, ?SeoItemCurrentValue $resolvedCv = null): string
    {
        $cv = $resolvedCv;
        if ($cv === null && $item->relationLoaded('variants')) {
            $cv = self::resolveVariantCurrentValue(self::resolveBaseVariant($item));
        }

        $manualCleared = (bool) data_get($item->attributes_json, 'manual_valuation.clear', false);
        $candidates = [
            $cv?->demand,
            $manualCleared ? null : data_get($item->attributes_json, 'manual_valuation.demand'),
            data_get($item->attributes_json, 'market_model.demand'),
            data_get($item->attributes_json, 'rot_rocks.demand'),
        ];

        foreach ($candidates as $candidate) {
            $normalized = self::normalizeDemand($candidate);
            if ($normalized !== '') {
                return $normalized;
            }
        }

        return '';
    }

    public static function resolveItemTrend(SeoItem $item): string
    {
        $manualCleared = (bool) data_get($item->attributes_json, 'manual_valuation.clear', false);
        $candidates = [
            $manualCleared ? null : data_get($item->attributes_json, 'manual_valuation.trend'),
            data_get($item->attributes_json, 'market_model.trend'),
            $item->trend_label,
            data_get($item->attributes_json, 'rot_rocks.trend'),
        ];

        foreach ($candidates as $candidate) {
            $normalized = self::normalizeTrend($candidate);
            if ($normalized !== '') {
                return $normalized;
            }
        }

        return '';
    }

    /**
     * @param  list<string>  $allowedMutationSlugs
     */
    public static function isCatalogMutationVariant(SeoItemVariant $variant, array $allowedMutationSlugs = []): bool
    {
        if ((string) ($variant->variant_type ?? '') !== 'mutation') {
            return false;
        }

        $variantKey = trim((string) ($variant->variant_key ?? ''));
        if ($variantKey === 'mutation-default' || str_ends_with($variantKey, '-1-trait')) {
            return false;
        }

        if (trim((string) ($variant->trait_name ?? '')) !== '') {
            return false;
        }

        $mutationName = trim((string) ($variant->mutation_name ?? ''));
        $variantName = trim((string) ($variant->variant_name ?? ''));
        $displayName = $mutationName !== '' ? $mutationName : $variantName;

        if (strcasecmp($displayName, 'Default') === 0) {
            return false;
        }

        foreach ([$mutationName, $variantName] as $candidateName) {
            if ($candidateName !== '' && preg_match('/(\+\s*\d+\s*Traits?|\b\d+\s+Traits?)$/i', $candidateName) === 1) {
                return false;
            }
        }

        if (trim((string) data_get($variant->attributes_json, 'rot_id')) !== '') {
            return true;
        }

        $catalogSource = trim((string) data_get($variant->attributes_json, 'catalog_source'));
        if (in_array($catalogSource, self::TRUSTED_CATALOG_SOURCES, true)) {
            return true;
        }

        $whitelist = self::allowedMutationSlugSet($allowedMutationSlugs);
        $nameSlug = Str::slug($displayName);
        if ($nameSlug === '' && str_starts_with($variantKey, 'mutation-')) {
            $nameSlug = Str::slug(substr($variantKey, strlen('mutation-')));
        }

        return $nameSlug !== '' && $nameSlug !== 'default' && isset($whitelist[$nameSlug]);
    }

    public static function resolveItemBaseIncome(SeoItem $item): float
    {
        foreach ([
            data_get($item->attributes_json, 'rot_rocks.base_income'),
            data_get($item->attributes_json, 'market_model.base_income'),
            $item->avg_coins_raw,
        ] as $raw) {
            $parsed = self::parseCompactNumber($raw);
            if ($parsed > 0) {
                return $parsed;
            }
        }

        return 0.0;
    }

    public static function parseCompactNumber(mixed $raw): float
    {
        if (is_int($raw) || is_float($raw)) {
            return (float) $raw;
        }

        $text = trim((string) $raw);
        if ($text === '') {
            return 0.0;
        }

        $clean = str_replace(',', '', $text);
        if (is_numeric($clean)) {
            return (float) $clean;
        }

        // Negative lookahead prevents unit letters inside words like "500 tokens" from matching "T".
        if (preg_match('/([0-9]+(?:\.[0-9]+)?)\s*(qi|qa|t|b|m|k)(?![a-z])/i', $clean, $matches) === 1) {
            $multiplier = match (strtolower($matches[2])) {
                'k' => 1_000.0,
                'm' => 1_000_000.0,
                'b' => 1_000_000_000.0,
                't' => 1_000_000_000_000.0,
                'qa' => 1_000_000_000_000_000.0,
                'qi' => 1_000_000_000_000_000_000.0,
                default => 1.0,
            };

            return (float) $matches[1] * $multiplier;
        }

        if (preg_match('/([0-9]+(?:\.[0-9]+)?)/', $clean, $matches) === 1) {
            return (float) $matches[1];
        }

        return 0.0;
    }

    public static function hasTrackedValuationSource(SeoItem $item): bool
    {
        $manualCleared = (bool) data_get($item->attributes_json, 'manual_valuation.clear', false);
        if ((! $manualCleared && data_get($item->attributes_json, 'manual_valuation') !== null)
            || data_get($item->attributes_json, 'market_model') !== null
            || data_get($item->attributes_json, 'rot_rocks') !== null) {
            return true;
        }

        return $item->variants->contains(static function (SeoItemVariant $variant): bool {
            return $variant->currentValues->contains(static function (SeoItemCurrentValue $value): bool {
                $source = $value->source;

                return $source !== null
                    && (bool) $source->enabled
                    && in_array((string) $source->slug, self::VALUE_SOURCE_PRIORITY, true);
            });
        });
    }

    public static function normalizeDemand(mixed $raw): string
    {
        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return '';
        }

        $upper = strtoupper((string) preg_replace('/[\s_\-]+/', ' ', $trimmed));
        if (in_array($upper, self::EMPTY_PLACEHOLDERS, true)) {
            return '';
        }

        return match ($upper) {
            'TERRIBLE', 'VERY LOW' => 'TERRIBLE',
            'LOW' => 'LOW',
            'NORMAL', 'MEDIUM', 'MODERATE', 'AVERAGE' => 'NORMAL',
            'HIGH' => 'HIGH',
            'AMAZING', 'VERY HIGH', 'EXTREME' => 'AMAZING',
            default => $upper,
        };
    }

    public static function normalizeTrend(mixed $raw): string
    {
        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return '';
        }

        $upper = strtoupper((string) preg_replace('/[\s_\-]+/', ' ', $trimmed));
        if (in_array($upper, self::EMPTY_PLACEHOLDERS, true)) {
            return '';
        }

        return match ($upper) {
            'RISING', 'UP', 'INCREASING', 'GAINING' => 'RISING',
            'STABLE', 'FLAT', 'STEADY', 'UNCHANGED', 'NORMAL' => 'STABLE',
            'LOWERING', 'FALLING', 'DROPPING', 'DECREASING', 'DOWN', 'DECLINING' => 'LOWERING',
            default => $upper,
        };
    }

    /**
     * @param  list<string>  $extraSlugs
     * @return array<string, true>
     */
    private static function allowedMutationSlugSet(array $extraSlugs): array
    {
        $set = [];
        foreach (self::STANDARD_MUTATION_SLUGS as $slug) {
            $set[$slug] = true;
        }

        $dynamicSlugs = $extraSlugs !== [] ? $extraSlugs : self::metaMutationSlugs();
        foreach ($dynamicSlugs as $raw) {
            $slug = Str::slug((string) $raw);
            if ($slug !== '' && $slug !== 'default') {
                $set[$slug] = true;
            }
        }

        return $set;
    }

    /**
     * @return list<string>
     */
    private static function metaMutationSlugs(): array
    {
        $path = SabCalculatorCatalogService::metaReadPath();
        if (! is_file($path)) {
            return [];
        }

        $useStaticCache = ! app()->runningUnitTests();
        $cacheKey = $useStaticCache ? ($path.'|'.(int) @filemtime($path).'|'.(int) @filesize($path)) : null;
        if ($useStaticCache && self::$metaCacheKey === $cacheKey && self::$metaMutationSlugsCache !== null) {
            return self::$metaMutationSlugsCache;
        }

        $decoded = json_decode((string) File::get($path), true);
        $mutations = is_array($decoded['mutations'] ?? null) ? $decoded['mutations'] : [];
        $slugs = [];
        foreach ($mutations as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $slug = Str::slug((string) ($entry['name'] ?? ''));
            if ($slug !== '' && $slug !== 'default') {
                $slugs[] = $slug;
            }
        }

        $slugs = array_values(array_unique($slugs));
        if ($useStaticCache && $cacheKey !== null) {
            self::$metaCacheKey = $cacheKey;
            self::$metaMutationSlugsCache = $slugs;
        }

        return $slugs;
    }
}
