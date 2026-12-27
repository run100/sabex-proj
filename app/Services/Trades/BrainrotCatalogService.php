<?php

namespace App\Services\Trades;

use App\Exceptions\TradeException;
use App\Models\SeoItem;
use App\Models\SeoItemVariant;
use App\Services\Seo\SabCalculatorCatalogService;
use App\Services\Seo\SabCanonicalValueResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BrainrotCatalogService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function searchBrainrots(string $query, int $limit = 20): array
    {
        $query = trim($query);
        // SQLite requires an explicit ESCAPE clause for backslash, whereas MySQL uses backslash by default.
        $escapeClause = DB::connection()->getDriverName() === 'sqlite' ? " ESCAPE '\\'" : '';
        $items = SeoItem::query()
            ->where('is_listed', true)
            ->when($query !== '', function ($builder) use ($query, $escapeClause): void {
                $pattern = '%'.addcslashes($query, '%_\\').'%';
                $builder->where(function ($inner) use ($pattern, $escapeClause): void {
                    $inner->whereRaw('slug LIKE ?'.$escapeClause, [$pattern])
                        ->orWhereRaw('name LIKE ?'.$escapeClause, [$pattern])
                        ->orWhereRaw('display_name LIKE ?'.$escapeClause, [$pattern]);
                });
            })
            ->with([
                'variants' => function ($variantQuery): void {
                    $variantQuery->where(function ($inner): void {
                        $inner->where('variant_key', 'base')
                            ->orWhere('variant_type', 'base');
                    })->with('currentValues.source');
                },
            ])
            ->orderBy('name')
            ->limit(max(1, min($limit, 50)))
            ->get();

        return $items->map(fn (SeoItem $item) => $this->searchCardFromItem($item))->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function getBrainrot(int|string $idOrSlug): array
    {
        return $this->catalogRow($this->findItem($idOrSlug));
    }

    /**
     * @return array<string, mixed>
     */
    public function getTradeOptions(int|string $idOrSlug): array
    {
        $row = $this->getBrainrot($idOrSlug);

        return [
            'brainrot' => $this->searchCard($row),
            'mutations' => $row['mutations'],
            'traits' => $this->getTraits(),
            'exist_count' => $row['exist_count'],
            'demand' => $row['demand'],
            'current_value' => $row['robux_value'],
            'income' => $row['base_income'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getTraits(): array
    {
        $meta = $this->calculatorMeta();
        $traits = $meta['traits'] ?? [];

        return array_values(array_filter(array_map(function ($trait): ?array {
            if (! is_array($trait) || trim((string) ($trait['name'] ?? '')) === '') {
                return null;
            }

            return [
                'name' => (string) $trait['name'],
                'multiplier' => (float) ($trait['multiplier'] ?? 1),
                'valueMultiplier' => (float) ($trait['valueMultiplier'] ?? 1),
            ];
        }, is_array($traits) ? $traits : [])));
    }

    /**
     * @return array<string, float>
     */
    public function streakMultipliers(): array
    {
        $meta = $this->calculatorMeta();
        $raw = $meta['streakMultipliers'] ?? ['3' => 2, '6' => 3];
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $threshold => $multiplier) {
            $out[(string) $threshold] = (float) $multiplier;
        }

        return $out === [] ? ['3' => 2.0, '6' => 3.0] : $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function resolveTrait(string $name): array
    {
        $needle = mb_strtolower(trim($name));
        foreach ($this->getTraits() as $trait) {
            if (mb_strtolower((string) $trait['name']) === $needle) {
                return $trait;
            }
        }

        throw TradeException::invalid('INVALID_TRAIT', 'Unknown trait: '.$name);
    }

    /**
     * @param  array<string, mixed>  $catalog
     * @return array<string, mixed>
     */
    public function resolveMutation(array $catalog, ?int $variantId, ?string $mutationKey, ?string $mutationName): array
    {
        $mutations = is_array($catalog['mutations'] ?? null) ? $catalog['mutations'] : [];
        if ($variantId) {
            foreach ($mutations as $mutation) {
                if ((int) ($mutation['variant_id'] ?? 0) === $variantId) {
                    return $mutation;
                }
            }
            throw TradeException::invalid('INVALID_MUTATION', 'Unknown mutation for this Brainrot.');
        }

        $key = trim((string) $mutationKey);
        if ($key !== '') {
            foreach ($mutations as $mutation) {
                if ((string) ($mutation['id'] ?? '') === $key) {
                    return $mutation;
                }
            }
        }

        $name = trim((string) $mutationName);
        if ($name !== '') {
            foreach ($mutations as $mutation) {
                if (strcasecmp((string) ($mutation['name'] ?? ''), $name) === 0) {
                    return $mutation;
                }
            }
            throw TradeException::invalid('INVALID_MUTATION', 'Unknown mutation: '.$name);
        }

        return $mutations[0] ?? [
            'id' => 'base',
            'variant_id' => $catalog['base_variant_id'] ?? null,
            'name' => 'Default',
            'multiplier' => 1.0,
            'robux_value' => $catalog['robux_value'],
            'demand' => $catalog['demand'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function searchCardFromItem(SeoItem $item): array
    {
        $rot = data_get($item->attributes_json, 'rot_rocks', []);
        $baseVariant = SabCanonicalValueResolver::resolveBaseVariant($item);
        $baseCv = SabCanonicalValueResolver::resolveVariantCurrentValue($baseVariant);
        $robux = SabCanonicalValueResolver::resolveItemRobuxValue($item, $baseCv, true);
        $resolvedDemand = SabCanonicalValueResolver::resolveItemDemand($item, $baseCv);

        return [
            'id' => (int) $item->id,
            'slug' => (string) $item->slug,
            'name' => (string) (data_get($rot, 'name') ?: $item->display_name ?: $item->name),
            'image' => $this->imageForItem($item),
            'current_value' => $robux,
            'demand' => $resolvedDemand !== '' ? $resolvedDemand : null,
            'exist_count' => $item->total_exists,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function catalogRow(SeoItem $item): array
    {
        $item->loadMissing(['variants.currentValues.source']);
        $rot = data_get($item->attributes_json, 'rot_rocks', []);
        $baseVariant = SabCanonicalValueResolver::resolveBaseVariant($item);
        $baseCv = SabCanonicalValueResolver::resolveVariantCurrentValue($baseVariant);
        $robux = SabCanonicalValueResolver::resolveItemRobuxValue($item, $baseCv, true);
        $resolvedDemand = SabCanonicalValueResolver::resolveItemDemand($item, $baseCv);
        $demand = $resolvedDemand !== '' ? $resolvedDemand : null;
        $allowedMutationSlugs = $this->allowedMutationSlugs();

        $mutations = $item->variants
            ->filter(fn (SeoItemVariant $variant): bool => SabCanonicalValueResolver::isCatalogMutationVariant($variant, $allowedMutationSlugs))
            ->map(fn (SeoItemVariant $variant) => $this->mutationPayload($variant))
            ->values();

        $mutations->prepend([
            'id' => 'base',
            'variant_id' => $baseVariant?->id,
            'name' => 'Default',
            'multiplier' => 1.0,
            'robux_value' => $robux,
            'demand' => $demand,
            'image' => null,
        ]);

        return [
            'id' => (int) $item->id,
            'slug' => (string) $item->slug,
            'name' => (string) (data_get($rot, 'name') ?: $item->display_name ?: $item->name),
            'image' => $this->imageForItem($item),
            'base_income' => $this->baseIncome($item),
            'robux_value' => $robux,
            'demand' => $demand,
            'exist_count' => $item->total_exists,
            'base_variant_id' => $baseVariant?->id,
            'mutations' => $mutations->unique('name')->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function searchCard(array $row): array
    {
        return [
            'id' => $row['id'],
            'slug' => $row['slug'],
            'name' => $row['name'],
            'image' => $row['image'],
            'current_value' => $row['robux_value'],
            'demand' => $row['demand'],
            'exist_count' => $row['exist_count'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mutationPayload(SeoItemVariant $variant): array
    {
        $cv = SabCanonicalValueResolver::resolveVariantCurrentValue($variant);
        $value = $cv?->value_normalized !== null ? (float) $cv->value_normalized : null;
        $demandNorm = SabCanonicalValueResolver::normalizeDemand(
            $cv?->demand ?: data_get($variant->attributes_json, 'demand')
        );

        return [
            'id' => (string) $variant->variant_key,
            'variant_id' => (int) $variant->id,
            'name' => (string) ($variant->mutation_name ?: $variant->variant_name ?: $variant->variant_key),
            'multiplier' => (float) ($variant->multiplier ?? 1),
            'robux_value' => $value,
            'demand' => $demandNorm !== '' ? $demandNorm : null,
            'image' => data_get($variant->attributes_json, 'calculator_image_url'),
        ];
    }

    private function currentValue(?SeoItemVariant $variant): ?float
    {
        $value = SabCanonicalValueResolver::resolveVariantCurrentValue($variant)?->value_normalized;

        return $value !== null ? (float) $value : null;
    }

    private function currentDemand(?SeoItemVariant $variant): ?string
    {
        $demand = SabCanonicalValueResolver::normalizeDemand(
            SabCanonicalValueResolver::resolveVariantCurrentValue($variant)?->demand
        );

        return $demand !== '' ? $demand : null;
    }

    private function baseIncome(SeoItem $item): float
    {
        return SabCanonicalValueResolver::resolveItemBaseIncome($item);
    }

    /**
     * @return list<string>
     */
    private function allowedMutationSlugs(): array
    {
        $mutations = $this->calculatorMeta()['mutations'] ?? [];
        if (! is_array($mutations)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn ($entry): string => is_array($entry) ? Str::slug((string) ($entry['name'] ?? '')) : '',
            $mutations,
        )));
    }

    private function imageForItem(SeoItem $item): ?string
    {
        $saved = data_get($item->attributes_json, 'rot_rocks.calculator_image_url');
        if (is_string($saved) && trim($saved) !== '') {
            return $saved;
        }

        return $item->local_image_url ? '/'.ltrim((string) $item->local_image_url, '/') : ($item->image_url ?: null);
    }

    private function findItem(int|string $idOrSlug): SeoItem
    {
        $item = is_numeric($idOrSlug)
            ? SeoItem::query()->find((int) $idOrSlug)
            : SeoItem::query()->where('slug', (string) $idOrSlug)->first();

        if ($item === null) {
            throw TradeException::invalid('INVALID_BRAINROT', 'Unknown Brainrot.');
        }

        return $item;
    }

    /**
     * @return array<string, mixed>
     */
    private function calculatorMeta(): array
    {
        $path = SabCalculatorCatalogService::metaReadPath();
        if (! is_file($path)) {
            return ['traits' => [], 'streakMultipliers' => ['3' => 2, '6' => 3]];
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : ['traits' => [], 'streakMultipliers' => ['3' => 2, '6' => 3]];
    }
}
