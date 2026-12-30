<?php

namespace App\Services\Seo;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoItemCurrentValue;
use App\Models\SeoItemObservation;
use App\Models\SeoItemVariant;
use App\Models\SeoSite;
use App\Models\SeoValueSource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SabExistCountSyncService
{
    public const FANDOM_API = 'https://stealabrainrot.fandom.com/api.php';

    public const SOURCE_FANDOM_PAGE = 'fandom-exist-counts';

    public const SOURCE_FANDOM_MODULES = 'fandom-existing-modules';

    /** @var list<string> */
    public const EXISTING_MODULES = [
        'Module:Existing/Common',
        'Module:Existing/Rare',
        'Module:Existing/Epic',
        'Module:Existing/Legendary',
        'Module:Existing/Mythic',
        'Module:Existing/Brainrot God',
        'Module:Existing/Secret',
        'Module:Existing/OG',
    ];

    private const USER_AGENT = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    private ?int $nextObservationId = null;

    public function __construct(
        private readonly SabCanonicalExistCountService $canonical,
        private readonly ?SabFandomHttpClient $fandomHttp = null,
    ) {}

    /**
     * Parse the `=== Known Exists ===` table inside Fandom's `Exist_Counts` wikitext.
     *
     * @return list<array{name: string, raw: string, count: int}>
     */
    public static function parseExistCountsWikitext(string $wikitext): array
    {
        $rows = [];
        $seen = [];
        $parts = explode('|-', $wikitext);

        foreach (array_slice($parts, 1) as $block) {
            preg_match_all('/^\|(?![+}-])(.*)$/m', $block, $matches);
            $cells = array_values(array_map('trim', $matches[1] ?? []));
            if (count($cells) < 4) {
                continue;
            }

            // Standard rows: [Image, Name, Rarity, Total Exists, Obtain Method]
            $nameCell = $cells[1];
            $countCell = $cells[3];
            $name = '';
            if (preg_match('/\[\[([^|\]]+)(?:\|([^\]]+))?\]\]/', $nameCell, $nm) === 1) {
                $name = trim(($nm[2] ?? '') !== '' ? $nm[2] : $nm[1]);
                if ($name === '') {
                    $name = trim($nm[1]);
                }
            } else {
                $name = trim(strip_tags(str_replace("'''", '', $nameCell)));
            }

            $cleanRaw = trim((string) preg_replace('/\s+/', ' ', strip_tags(str_replace("'''", '', $countCell))));
            $count = self::parsePositiveInt($cleanRaw);
            if ($name === '' || $count === null || str_starts_with(strtolower($name), 'file:')) {
                continue;
            }

            $key = self::normalizeKey($name);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $rows[] = [
                'name' => $name,
                'raw' => $cleanRaw,
                'count' => $count,
            ];
        }

        return $rows;
    }

    /**
     * Parse Fandom `Module:Existing/<Rarity>` Lua tables into structured item/mutation/trait counts.
     *
     * @return list<array{name: string, count: int, mutations: array<string, int>, traits: array<string, int>}>
     */
    public static function parseExistingModuleLua(string $lua): array
    {
        $clean = (string) preg_replace('/--\[\[.*?\]\]/s', '', $lua);
        $clean = (string) preg_replace('/--[^\r\n]*/', '', $clean);

        $rows = [];
        $len = strlen($clean);
        $offset = 0;

        while (preg_match('/\[\s*(["\'])(.*?)\1\s*\]\s*=\s*\{/s', $clean, $m, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $name = trim($m[2][0]);
            $openPos = $m[0][1] + strlen($m[0][0]) - 1;
            $closePos = self::findMatchingBrace($clean, $openPos);
            if ($closePos === null) {
                $offset = $openPos + 1;
                continue;
            }

            $block = substr($clean, $openPos + 1, $closePos - $openPos - 1);
            $offset = $closePos + 1;

            if ($name === '' || preg_match('/\bexists\s*=\s*([0-9][0-9_,]*)/i', $block, $em) !== 1) {
                continue;
            }

            $exists = self::parsePositiveInt(str_replace('_', '', $em[1]));
            if ($exists === null) {
                continue;
            }

            $mutations = self::extractLuaSubTableCounts($block, 'mutations');
            $traits = self::extractLuaSubTableCounts($block, 'traits');

            $rows[] = [
                'name' => $name,
                'count' => $exists,
                'mutations' => $mutations,
                'traits' => $traits,
            ];
        }

        return $rows;
    }

    public static function parsePositiveInt(string $raw): ?int
    {
        $s = trim(str_replace([',', ' ', '~', '+'], '', $raw));
        if ($s === '' || preg_match('/^([0-9]+(?:\.[0-9]+)?)([kKmMbB])?$/', $s, $m) !== 1) {
            return null;
        }

        $num = (float) $m[1];
        $suffix = strtolower($m[2] ?? '');
        $mult = match ($suffix) {
            'k' => 1_000,
            'm' => 1_000_000,
            'b' => 1_000_000_000,
            default => 1,
        };

        $value = (int) round($num * $mult);

        return $value > 0 ? $value : null;
    }

    /**
     * Fetch live Fandom `Exist_Counts` and all `Module:Existing/*` Lua sources via MediaWiki API.
     *
     * @return array{
     *     page_updated_at: ?string,
     *     page_rows: list<array{name: string, raw: string, count: int}>,
     *     module_updated_at: ?string,
     *     module_rows: list<array{name: string, count: int, mutations: array<string, int>, traits: array<string, int>}>
     * }
     */
    public function fetchFromFandom(int $timeout = 25, ?callable $onProgress = null): array
    {
        $this->notify($onProgress, 'Fetching Fandom Exist_Counts page...');
        $pageData = $this->fetchMediaWikiPages(['Exist Counts'], $timeout);
        $pageEntry = $pageData['Exist Counts'] ?? $pageData['Exist_Counts'] ?? reset($pageData) ?: null;
        $pageRows = is_array($pageEntry) ? self::parseExistCountsWikitext((string) $pageEntry['content']) : [];
        $pageUpdatedAt = is_array($pageEntry) ? ($pageEntry['timestamp'] ?? null) : null;

        $this->notify($onProgress, 'Fetching '.count(self::EXISTING_MODULES).' Fandom Module:Existing/* Lua tables...');
        $moduleData = $this->fetchMediaWikiPages(self::EXISTING_MODULES, $timeout);
        $moduleRows = [];
        $latestModuleTs = null;
        foreach (self::EXISTING_MODULES as $modTitle) {
            $entry = $moduleData[$modTitle] ?? null;
            if (! is_array($entry)) {
                continue;
            }
            $ts = $entry['timestamp'] ?? null;
            if (is_string($ts) && ($latestModuleTs === null || $ts > $latestModuleTs)) {
                $latestModuleTs = $ts;
            }
            foreach (self::parseExistingModuleLua((string) $entry['content']) as $row) {
                $moduleRows[] = $row;
            }
        }

        return [
            'page_updated_at' => $pageUpdatedAt,
            'page_rows' => $pageRows,
            'module_updated_at' => $latestModuleTs,
            'module_rows' => $moduleRows,
        ];
    }

    /**
     * Synchronize exist counts from live Fandom API (or pre-fetched JSON payload) into MySQL.
     *
     * @param  array<string, mixed>|null  $payloadOverride
     * @return array<string, mixed>
     */
    public function sync(
        bool $dryRun = false,
        int $timeout = 25,
        ?array $payloadOverride = null,
        ?callable $onProgress = null,
    ): array {
        $site = SeoSite::query()->where('slug', SabRenderService::SITE_SLUG)->firstOrFail();
        $game = SeoGame::query()
            ->where('seo_site_id', $site->id)
            ->where('slug', SabSiteContext::GAME_SLUG)
            ->firstOrFail();

        $payload = $payloadOverride ?? $this->fetchFromFandom($timeout, $onProgress);
        $pageRows = array_values($payload['page_rows'] ?? []);
        $moduleRows = array_values($payload['module_rows'] ?? []);
        $pageUpdatedAt = self::parseTimestamp($payload['page_updated_at'] ?? null);
        $moduleUpdatedAt = self::parseTimestamp($payload['module_updated_at'] ?? null);

        $items = SeoItem::query()
            ->where('seo_game_id', $game->id)
            ->with(['variants.currentValues.source'])
            ->get();

        $lookup = $this->buildItemLookup($items);

        $pageSource = null;
        $moduleSource = null;
        if (! $dryRun) {
            $pageSource = SeoValueSource::query()->updateOrCreate(
                ['slug' => self::SOURCE_FANDOM_PAGE],
                [
                    'name' => 'Steal a Brainrot Fandom Wiki — Exist Counts',
                    'url' => 'https://stealabrainrot.fandom.com/wiki/Exist_Counts',
                    'parser_type' => 'mediawiki_table',
                    'priority' => 95,
                    'is_primary_source' => true,
                    'enabled' => true,
                ]
            );
            $moduleSource = SeoValueSource::query()->updateOrCreate(
                ['slug' => self::SOURCE_FANDOM_MODULES],
                [
                    'name' => 'Steal a Brainrot Fandom Wiki — Module:Existing/*',
                    'url' => 'https://stealabrainrot.fandom.com/wiki/Module:Existing',
                    'parser_type' => 'mediawiki_lua',
                    'priority' => 90,
                    'is_primary_source' => false,
                    'enabled' => true,
                ]
            );
        }

        $matchedItemIds = [];
        $unmatched = [];
        $newlyPopulated = 0;
        $updated = 0;
        $rarestUpdated = 0;
        $variantCountsUpdated = 0;
        $observationsCreated = 0;
        $sampleChanges = [];

        $collectedAt = now();

        // 1. Apply Module:Existing/* (broader coverage + mutation/trait breakdowns)
        foreach ($moduleRows as $row) {
            $item = $this->matchItem($row['name'], $lookup);
            if ($item === null) {
                $unmatched[$row['name']] = 'module';
                continue;
            }
            $matchedItemIds[(int) $item->id] = true;

            if (! $dryRun && $moduleSource !== null) {
                $baseVariant = $this->ensureBaseVariant($item);
                $changed = $this->upsertExistCurrentValue(
                    $baseVariant,
                    $moduleSource,
                    (string) $row['count'],
                    (int) $row['count'],
                    $collectedAt,
                    $moduleUpdatedAt,
                    ['source' => self::SOURCE_FANDOM_MODULES, 'name' => $row['name']],
                    $observationsCreated,
                );
                if ($changed) {
                    $variantCountsUpdated++;
                }

                // Update matching mutation variants if present
                if ($row['mutations'] !== []) {
                    $mutVariantsByKey = $item->variants->keyBy(fn (SeoItemVariant $v): string => self::normalizeKey((string) $v->variant_key));
                    foreach ($row['mutations'] as $mutKey => $mutCount) {
                        $normMut = self::normalizeKey($mutKey);
                        $variant = $mutVariantsByKey->get($normMut);
                        if ($variant instanceof SeoItemVariant && $variant->variant_key !== 'base') {
                            $this->upsertExistCurrentValue(
                                $variant,
                                $moduleSource,
                                (string) $mutCount,
                                (int) $mutCount,
                                $collectedAt,
                                $moduleUpdatedAt,
                                ['source' => self::SOURCE_FANDOM_MODULES, 'mutation' => $mutKey],
                                $observationsCreated,
                            );
                        }
                    }
                }

                // Update rarest non-default mutation and rarest trait on seo_items
                $itemUpdates = [];
                $rarestMut = self::findRarestEntry($row['mutations'], ['default', 'normal', 'base']);
                if ($rarestMut !== null) {
                    $mutLabel = self::formatLabel($rarestMut['key']);
                    if ($item->rarest_mutation_name !== $mutLabel || (int) ($item->rarest_mutation_count ?? 0) !== $rarestMut['count']) {
                        $itemUpdates['rarest_mutation_name'] = $mutLabel;
                        $itemUpdates['rarest_mutation_count'] = $rarestMut['count'];
                    }
                }
                $rarestTrait = self::findRarestEntry($row['traits'], []);
                if ($rarestTrait !== null) {
                    $traitLabel = self::formatLabel($rarestTrait['key']);
                    if ($item->rarest_trait_name !== $traitLabel || (int) ($item->rarest_trait_count ?? 0) !== $rarestTrait['count']) {
                        $itemUpdates['rarest_trait_name'] = $traitLabel;
                        $itemUpdates['rarest_trait_count'] = $rarestTrait['count'];
                    }
                }
                if ($itemUpdates !== []) {
                    $item->forceFill($itemUpdates)->save();
                    $rarestUpdated++;
                }
            } else {
                $old = $item->total_exists !== null ? (int) $item->total_exists : null;
                if ($old === null || $old === 0) {
                    $newlyPopulated++;
                    if (count($sampleChanges) < 15) {
                        $sampleChanges[] = ['slug' => $item->slug, 'old' => $old, 'new' => $row['count'], 'src' => 'module'];
                    }
                } elseif ($old !== (int) $row['count']) {
                    $updated++;
                    if (count($sampleChanges) < 15) {
                        $sampleChanges[] = ['slug' => $item->slug, 'old' => $old, 'new' => $row['count'], 'src' => 'module'];
                    }
                }
            }
        }

        // 2. Apply Exist_Counts page (fresher 2026-12-06 totals take priority)
        $seenPageItemIds = [];
        foreach ($pageRows as $row) {
            $item = $this->matchItem($row['name'], $lookup);
            if ($item === null) {
                $unmatched[$row['name']] = 'page';
                continue;
            }
            $matchedItemIds[(int) $item->id] = true;
            $seenPageItemIds[(int) $item->id] = true;

            if (! $dryRun && $pageSource !== null) {
                $baseVariant = $this->ensureBaseVariant($item);
                $this->upsertExistCurrentValue(
                    $baseVariant,
                    $pageSource,
                    $row['raw'],
                    (int) $row['count'],
                    $collectedAt,
                    $pageUpdatedAt,
                    ['source' => self::SOURCE_FANDOM_PAGE, 'name' => $row['name']],
                    $observationsCreated,
                );
            } else {
                $old = $item->total_exists !== null ? (int) $item->total_exists : null;
                if ($old !== (int) $row['count'] && count($sampleChanges) < 25) {
                    $sampleChanges[] = ['slug' => $item->slug, 'old' => $old, 'new' => $row['count'], 'src' => 'page'];
                }
            }
        }

        // 3. Recompute canonical total_exists using updated priority
        $canonicalChanged = 0;
        if (! $dryRun && $matchedItemIds !== []) {
            $beforeMap = SeoItem::query()
                ->whereIn('id', array_keys($matchedItemIds))
                ->pluck('total_exists', 'id');

            $canonicalChanged = $this->canonical->syncItemsByIds(array_keys($matchedItemIds));

            $afterMap = SeoItem::query()
                ->whereIn('id', array_keys($matchedItemIds))
                ->pluck('total_exists', 'id');

            foreach ($matchedItemIds as $itemId => $_) {
                $old = $beforeMap->get($itemId);
                $new = $afterMap->get($itemId);
                if ($old === $new) {
                    continue;
                }
                if ($old === null || (int) $old === 0) {
                    $newlyPopulated++;
                } else {
                    $updated++;
                }
                if (count($sampleChanges) < 15) {
                    $itemModel = $items->firstWhere('id', $itemId);
                    $sampleChanges[] = [
                        'slug' => $itemModel?->slug ?? (string) $itemId,
                        'old' => $old !== null ? (int) $old : null,
                        'new' => $new !== null ? (int) $new : null,
                        'src' => isset($seenPageItemIds[$itemId]) ? 'page' : 'module',
                    ];
                }
            }
        }

        return [
            'dry_run' => $dryRun,
            'page_updated_at' => $payload['page_updated_at'] ?? null,
            'module_updated_at' => $payload['module_updated_at'] ?? null,
            'fandom_page_rows' => count($pageRows),
            'fandom_module_rows' => count($moduleRows),
            'matched_items' => count($matchedItemIds),
            'unmatched_count' => count($unmatched),
            'unmatched_names' => array_keys($unmatched),
            'canonical_changed' => $canonicalChanged,
            'total_exists_newly_populated' => $newlyPopulated,
            'total_exists_updated' => $updated,
            'rarest_updated' => $rarestUpdated,
            'variant_counts_updated' => $variantCountsUpdated,
            'observations_created' => $observationsCreated,
            'sample_changes' => $sampleChanges,
        ];
    }

    /**
     * @param  list<string>  $titles
     * @return array<string, array{timestamp: ?string, content: string}>
     */
    private function fetchMediaWikiPages(array $titles, int $timeout): array
    {
        $client = $this->fandomHttp ?? app(SabFandomHttpClient::class);
        $response = $client->getJson(
            self::FANDOM_API,
            [
                'action' => 'query',
                'titles' => implode('|', $titles),
                'prop' => 'revisions',
                'rvprop' => 'timestamp|content',
                'rvslots' => 'main',
                'format' => 'json',
            ],
            $timeout,
            ['User-Agent' => self::USER_AGENT],
        );

        if (! $response->successful()) {
            throw new \RuntimeException('Fandom API request failed with HTTP '.$response->status());
        }

        $pages = $response->json('query.pages', []);
        $out = [];
        foreach (is_array($pages) ? $pages : [] as $page) {
            if (! is_array($page)) {
                continue;
            }
            $title = (string) ($page['title'] ?? '');
            $rev = $page['revisions'][0] ?? null;
            if ($title === '' || ! is_array($rev)) {
                continue;
            }
            $content = (string) ($rev['slots']['main']['*'] ?? $rev['*'] ?? '');
            if ($content === '') {
                continue;
            }
            $out[$title] = [
                'timestamp' => isset($rev['timestamp']) ? (string) $rev['timestamp'] : null,
                'content' => $content,
            ];
        }

        return $out;
    }

    private function ensureBaseVariant(SeoItem $item): SeoItemVariant
    {
        $existing = $item->variants->firstWhere('variant_key', 'base');
        if ($existing instanceof SeoItemVariant) {
            return $existing;
        }

        $variant = SeoItemVariant::query()->firstOrCreate(
            ['seo_item_id' => $item->id, 'variant_key' => 'base'],
            ['variant_type' => 'base', 'variant_label' => 'Base', 'is_default' => true]
        );
        $variant->setRelation('currentValues', collect());
        $item->variants->push($variant);

        return $variant;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function upsertExistCurrentValue(
        SeoItemVariant $variant,
        SeoValueSource $source,
        string $raw,
        int $normalized,
        Carbon $collectedAt,
        ?Carbon $sourceUpdatedAt,
        array $meta,
        int &$observationsCreated,
    ): bool {
        $existing = SeoItemCurrentValue::query()
            ->where('seo_item_variant_id', $variant->id)
            ->where('seo_value_source_id', $source->id)
            ->first();

        $oldCount = $existing?->exist_count_normalized !== null ? (int) $existing->exist_count_normalized : null;
        $changed = $oldCount !== $normalized;
        $hash = hash('sha256', json_encode($meta + ['exist_count_normalized' => $normalized], JSON_UNESCAPED_UNICODE));

        if ($changed) {
            $obs = new SeoItemObservation([
                'seo_item_variant_id' => $variant->id,
                'seo_value_source_id' => $source->id,
                'observed_at' => $collectedAt,
                'source_updated_at' => $sourceUpdatedAt,
                'exist_count_raw' => $raw,
                'exist_count_normalized' => $normalized,
                'source_payload_hash' => $hash,
                'source_payload_json' => $meta,
            ]);
            $obs->id = $this->nextObservationId();
            $obs->save();
            $observationsCreated++;

            if ($existing !== null) {
                $existing->forceFill([
                    'collected_at' => $collectedAt,
                    'changed_at' => $collectedAt,
                    'source_updated_at' => $sourceUpdatedAt,
                    'exist_count_raw' => $raw,
                    'exist_count_normalized' => $normalized,
                    'source_payload_hash' => $hash,
                    'last_observation_id' => $obs->id,
                ])->save();
            } else {
                SeoItemCurrentValue::query()->create([
                    'seo_item_variant_id' => $variant->id,
                    'seo_value_source_id' => $source->id,
                    'collected_at' => $collectedAt,
                    'changed_at' => $collectedAt,
                    'source_updated_at' => $sourceUpdatedAt,
                    'exist_count_raw' => $raw,
                    'exist_count_normalized' => $normalized,
                    'source_payload_hash' => $hash,
                    'last_observation_id' => $obs->id,
                ]);
            }

            return true;
        }

        if ($existing !== null) {
            $existing->forceFill([
                'collected_at' => $collectedAt,
                'source_updated_at' => $sourceUpdatedAt,
                'exist_count_raw' => $raw,
            ])->save();
        }

        return false;
    }

    /**
     * @param  Collection<int, SeoItem>  $items
     * @return array{by_slug: array<string, SeoItem>, by_alnum: array<string, SeoItem>}
     */
    private function buildItemLookup(Collection $items): array
    {
        $bySlug = [];
        $byAlnum = [];
        foreach ($items as $item) {
            $slug = strtolower(trim((string) $item->slug));
            if ($slug !== '') {
                $bySlug[$slug] = $item;
                $byAlnum[self::normalizeKey($slug)] = $item;
            }
            foreach ([$item->name, $item->display_name] as $candidate) {
                $clean = trim((string) preg_replace('/[^\p{L}\p{N}\s-]+/u', '', (string) $candidate));
                if ($clean === '') {
                    continue;
                }
                $s = Str::slug($clean);
                if ($s !== '' && ! isset($bySlug[$s])) {
                    $bySlug[$s] = $item;
                }
                $k = self::normalizeKey($clean);
                if ($k !== '' && ! isset($byAlnum[$k])) {
                    $byAlnum[$k] = $item;
                }
            }
        }

        return ['by_slug' => $bySlug, 'by_alnum' => $byAlnum];
    }

    /**
     * @param  array{by_slug: array<string, SeoItem>, by_alnum: array<string, SeoItem>}  $lookup
     */
    /** Fandom Exist_Counts typo aliases mapped to canonical seo_items slugs. */
    private const FANDOM_SLUG_ALIASES = [
        'scorpino-coasternio' => 'scorpino-coasterino',
        'foxini-lanterini' => 'foxini-lanternini',
    ];

    private function matchItem(string $rawName, array $lookup): ?SeoItem
    {
        $clean = trim((string) preg_replace('/[^\p{L}\p{N}\s-]+/u', '', $rawName));
        if ($clean === '') {
            return null;
        }
        $slug = Str::slug($clean);
        if ($slug !== '' && isset(self::FANDOM_SLUG_ALIASES[$slug])) {
            $slug = self::FANDOM_SLUG_ALIASES[$slug];
        }
        if ($slug !== '' && isset($lookup['by_slug'][$slug])) {
            return $lookup['by_slug'][$slug];
        }
        $alnum = self::normalizeKey($clean);

        return $alnum !== '' ? ($lookup['by_alnum'][$alnum] ?? null) : null;
    }

    private static function findMatchingBrace(string $text, int $openPos): ?int
    {
        $len = strlen($text);
        $depth = 0;
        for ($i = $openPos; $i < $len; $i++) {
            $ch = $text[$i];
            if ($ch === '{') {
                $depth++;
            } elseif ($ch === '}') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, int>
     */
    private static function extractLuaSubTableCounts(string $block, string $key): array
    {
        if (preg_match('/\b'.preg_quote($key, '/').'\s*=\s*\{/i', $block, $m, PREG_OFFSET_CAPTURE) !== 1) {
            return [];
        }
        $openPos = $m[0][1] + strlen($m[0][0]) - 1;
        $closePos = self::findMatchingBrace($block, $openPos);
        if ($closePos === null) {
            return [];
        }

        $inner = substr($block, $openPos + 1, $closePos - $openPos - 1);
        $out = [];
        if (preg_match_all('/(?:\[\s*["\']([^"\']+)["\']\s*\]|([A-Za-z0-9_]+))\s*=\s*([0-9][0-9_,]*)/', $inner, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $row) {
                $k = trim($row[1] !== '' ? $row[1] : $row[2]);
                $val = self::parsePositiveInt(str_replace('_', '', $row[3]));
                if ($k !== '' && $val !== null) {
                    $out[$k] = $val;
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<string, int>  $counts
     * @param  list<string>  $excludeKeys
     * @return array{key: string, count: int}|null
     */
    private static function findRarestEntry(array $counts, array $excludeKeys): ?array
    {
        $excluded = array_fill_keys(array_map('strtolower', $excludeKeys), true);
        $best = null;
        foreach ($counts as $k => $v) {
            if ($v <= 0 || isset($excluded[strtolower($k)])) {
                continue;
            }
            if ($best === null || $v < $best['count']) {
                $best = ['key' => (string) $k, 'count' => (int) $v];
            }
        }

        return $best;
    }

    private static function normalizeKey(string $value): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', strtolower($value));
    }

    private static function formatLabel(string $rawKey): string
    {
        $words = str_replace(['_', '-'], ' ', trim($rawKey));

        return Str::title((string) preg_replace('/\s+/', ' ', $words));
    }

    private static function parseTimestamp(mixed $raw): ?Carbon
    {
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }
        try {
            return Carbon::parse($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    private function nextObservationId(): int
    {
        $this->nextObservationId ??= ((int) SeoItemObservation::query()->max('id')) + 1;

        return $this->nextObservationId++;
    }

    private function notify(?callable $cb, string $message): void
    {
        if ($cb !== null) {
            $cb($message);
        }
    }
}
