<?php

namespace App\Services\Seo;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoItemVariant;
use App\Models\SeoSite;
use App\Support\SabCanonicalSlugs;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SabWikiMissingItemsService
{
    public const API = 'https://stealabrainrot.fandom.com/api.php';

    public const CATEGORY = 'Category:Listed_Brainrots';

    public const LUCKY_BLOCKS_CATEGORY = 'Category:Lucky_Blocks';

    private const USER_AGENT = 'sabexistcount-wiki-missing/1.1';

    public function __construct(
        private readonly ?SabFandomHttpClient $fandomHttp = null,
    ) {}

    /** @var list<string> */
    private const EXCLUDED_CATEGORIES = [
        'upcoming',
        'upcoming brainrots',
        'removed brainrots',
        'removed content',
        'hoaxes',
        'non-cannon brainrots',
        'non-brainrot page',
    ];

    /** @var list<string> */
    private const PLACEHOLDER_IMAGES = [
        'unknownbrainrot.png',
        'unknown.png',
        'placeholder.png',
    ];

    /** @var list<string> */
    private const NEVER_AUTO_PUBLISH_SLUGS = [
        'los-losers',
        'liril-laril',
        'lirili-larila',
        'sir-mangus',
    ];

    /**
     * Curated high-precision copy overrides for key holiday releases where stock caps / Robux prices
     * live outside standard Infobox fields.
     *
     * @var array<string, array{obtain_method: string, summary: string, description: string, robux_cost?: int, limited_stock?: int}>
     */
    private const CURATED_ITEM_OVERRIDES = [
        'narwhal-bros' => [
            'obtain_method' => 'Christmas Fuse',
            'summary' => 'Narwhal Bros is a Christmas Fuse Secret Brainrot ($400B cost, $400M/s base income) matching Dragon Frostini’s $400M/s holiday output tier just behind Krampus ($450M/s).',
            'description' => 'Introduced during the December 2026 Christmas event in Steal a Brainrot, Narwhal Bros is a dual-narwhal Secret Brainrot rolled exclusively through the snow-globe Christmas Fuse machine. Carrying a verified $400B base cost and $400M/s base cash generation (1,000-second / 16.7-minute payback), Narwhal Bros ties the 500-cap serialized Dragon Frostini ($400M/s) as the second-highest-earning Christmas Secret behind Krampus ($450M/s), outpacing Ice Fishing’s Jolly Narwhal ($230M/s) and Digi Narwhal ($200M/s). Because rolling high-tier Christmas Fuse outcomes consumes four high-income Secret inputs per attempt, global minting remains constrained by fuse material supply. Community ROBUX trade valuation is currently pending market observation.',
        ],
        'santatron' => [
            'obtain_method' => 'Krampus Merchant (7,999 Robux, Limited 2,500 Stock)',
            'robux_cost' => 7999,
            'limited_stock' => 2500,
            'summary' => 'Santatron is a limited-quantity Christmas Secret Brainrot ($205B cost, $205M/s base income) sold at the Krampus Merchant for 7,999 Robux with a 2,500 global stock cap.',
            'description' => 'Released during the December 2026 Christmas event in Steal a Brainrot, Santatron is a festive robotic Santa reskin of Bumbatron sold through the Krampus Merchant as a limited-quantity exclusive (7,999 Robux, capped at 2,500 copies worldwide). At base, Santatron generates $205M/s against a $205B in-game base cost—matching Cabin Bros’ exact stat profile with a 1,000-second (16.7-minute) payback cycle. Once its fixed Krampus Merchant stock sells out, new copies cannot be minted from standard Red Carpet spawns, leaving player-to-player trading and base steals as the primary circulation paths. Community ROBUX trade valuation is currently pending market observation.',
        ],
        'hydra-reindeer' => [
            'obtain_method' => 'Krampus Merchant (4,999 Robux, Limited 3,500 Stock)',
            'robux_cost' => 4999,
            'limited_stock' => 3500,
            'summary' => 'Hydra Reindeer is a limited-stock Christmas Secret Brainrot ($180B cost, $180M/s base income) released via the Krampus Merchant for 4,999 Robux (3,500 stock cap).',
            'description' => 'Added during the December 2026 Christmas event in Steal a Brainrot, Hydra Reindeer is a three-headed holiday reindeer Secret Brainrot—serving as the festive reskin in the Cerberus, Hydra Bunny ($185M/s), and Hydra Serpent ($220M/s) lineage. Distributed through the Krampus Merchant for 4,999 Robux under a limited global stock cap of 3,500 units, Hydra Reindeer produces $180M/s in base income against a $180B base cost (1,000-second / 16.7-minute payback). With primary merchant stock capped, secondary trading determines circulating availability. Community ROBUX trade valuation is currently pending market observation.',
        ],
        'noelito-spinito' => [
            'obtain_method' => 'Krampus Merchant (1,299 Robux, Limited 15,000 Stock)',
            'robux_cost' => 1299,
            'limited_stock' => 15000,
            'summary' => 'Noelito Spinito is a limited-quantity Christmas Secret reskin of Lavadorito Spinito ($13.5B cost, $57.5M/s base income) sold at the Krampus Merchant for 1,299 Robux (15,000 cap).',
            'description' => 'Released during the December 2026 Christmas event in Steal a Brainrot, Noelito Spinito is a holiday-decorated washing-machine Secret Brainrot and the festive reskin of Lavadorito Spinito. Sold at the Krampus Merchant for 1,299 Robux with a limited global stock of 15,000 units, Noelito Spinito generates $57.5M/s in base cash output against a $13.5B in-game base cost—delivering a fast 235-second (3.9-minute) payback cycle. Its lower Robux entry point gives it wider initial distribution than Hydra Reindeer or Santatron while remaining supply-capped once merchant stock clears. Community ROBUX trade valuation is currently pending market observation.',
        ],
    ];

    /**
     * Insert Listed Brainrots that are not already on this site.
     *
     * @param  callable(string): void|null  $onProgress
     * @return array{
     *     dry_run: bool,
     *     wiki_titles: int,
     *     already_present: int,
     *     skipped_no_infobox: list<string>,
     *     inserted: list<array{slug: string, name: string, rarity: string, income: int|null, cost: int|null}>,
     *     errors: list<string>
     * }
     */
    public function sync(
        bool $dryRun = false,
        int $timeout = 30,
        int $limit = 0,
        int $delayMs = 250,
        ?callable $onProgress = null,
        bool $includeLuckyBlocks = false,
    ): array {
        $game = $this->game();
        $present = $this->presentKeys($game);
        $titles = $this->categoryTitles($timeout, $includeLuckyBlocks);
        $this->progress($onProgress, 'Wiki category: '.count($titles).' titles. Local names: '.count($present['names']).'.');

        $inserted = [];
        $skippedNoInfobox = [];
        $alreadyPresent = 0;
        $errors = [];
        $seenSlugs = $present['slugs'];
        $candidates = 0;

        foreach ($titles as $title) {
            $title = trim($title);
            if ($title === '' || str_ends_with($title, '/Gallery')) {
                continue;
            }
            $candidateSlug = $this->slugify($title);
            if ($candidateSlug !== '' && SabCanonicalSlugs::isUnlistedMiscOrShellSlug($candidateSlug)) {
                continue;
            }
            if ($this->matchesPresent($title, $present['folded']) || ($candidateSlug !== '' && isset($seenSlugs[$candidateSlug]))) {
                $alreadyPresent++;

                continue;
            }
            $candidates++;
            if ($limit > 0 && $candidates > $limit) {
                break;
            }

            try {
                $page = $this->parsePage($title, $timeout);
            } catch (\Throwable $e) {
                $errors[] = $title.': '.$e->getMessage();
                $this->progress($onProgress, '[error] '.$title.': '.$e->getMessage());
                $this->pause($delayMs);

                continue;
            }

            $name = trim((string) ($page['title'] ?? $title));
            if ($this->matchesPresent($name, $present['folded'])) {
                $alreadyPresent++;
                $this->pause($delayMs);

                continue;
            }

            $wikitext = (string) ($page['wikitext'] ?? '');
            $infobox = $this->infoboxFields($wikitext);
            if ($infobox === null) {
                $skippedNoInfobox[] = $name;
                $this->progress($onProgress, '[skip] '.$name.' has no Brainrot Infobox');
                $this->pause($delayMs);

                continue;
            }

            if ($this->shouldExcludeItem($wikitext, $infobox, $page['categories'] ?? [])) {
                $skippedNoInfobox[] = $name;
                $this->progress($onProgress, '[skip] '.$name.' is upcoming, scrapped, or unverified');
                $this->pause($delayMs);

                continue;
            }

            $slug = $this->slugify($name);
            if ($slug === '' || isset($seenSlugs[$slug]) || SabCanonicalSlugs::isUnlistedMiscOrShellSlug($slug)) {
                $alreadyPresent++;
                $this->pause($delayMs);

                continue;
            }

            $parsedFields = $this->extractPageStats($name, $slug, $wikitext, $infobox);
            $income = $parsedFields['income'];
            $cost = $parsedFields['cost'];
            $rarity = $parsedFields['rarity'];
            $isLuckyBlock = $parsedFields['is_lucky_block'];

            if ($income === null && $cost === null && ! $isLuckyBlock) {
                $skippedNoInfobox[] = $name;
                $this->progress($onProgress, '[skip] '.$name.' has TBA cost and income');
                $this->pause($delayMs);

                continue;
            }

            $imageUrl = $this->imageUrl($infobox, $timeout, $name);
            $shouldPublishHtml = ($income !== null || $cost !== null || $isLuckyBlock)
                && ($rarity !== '' || $cost !== null);

            $row = [
                'slug' => $slug,
                'name' => $name,
                'rarity' => $rarity,
                'income' => $income,
                'cost' => $cost,
            ];

            if ($dryRun) {
                $inserted[] = $row;
                $seenSlugs[$slug] = true;
                $present['folded'][] = $this->foldName($name);
                $this->progress($onProgress, '[dry-run] '.$name.' rarity='.($rarity !== '' ? $rarity : '-').' income='.($income ?? '-'));
                $this->pause($delayMs);

                continue;
            }

            $localImage = $imageUrl !== null
                ? app(SabRotCalculatorSyncService::class)->storeCalculatorImage('brainrots', $slug, $imageUrl)
                : null;

            $payload = $this->buildNewItemPayload(
                $game,
                $name,
                $slug,
                $page['pageid'] ?? null,
                $wikitext,
                $parsedFields,
                $imageUrl,
                $localImage,
                $shouldPublishHtml,
            );

            try {
                $item = SeoItem::query()->create($payload);
                SeoItemVariant::query()->firstOrCreate(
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
            } catch (\Throwable $e) {
                $errors[] = $name.': '.$e->getMessage();
                $this->progress($onProgress, '[error] '.$name.': '.$e->getMessage());
                $this->pause($delayMs);

                continue;
            }

            $inserted[] = $row;
            $seenSlugs[$slug] = true;
            $present['folded'][] = $this->foldName($name);
            $this->progress($onProgress, '[insert] '.$name.' slug='.$slug.' income='.($income ?? '-'));
            $this->pause($delayMs);
        }

        return [
            'dry_run' => $dryRun,
            'wiki_titles' => count($titles),
            'already_present' => $alreadyPresent,
            'skipped_no_infobox' => $skippedNoInfobox,
            'inserted' => $inserted,
            'errors' => $errors,
        ];
    }

    /**
     * Full batched Fandom sync + historical backfill for both missing items and all existing seo_items.
     *
     * @param  list<string>  $onlySlugs
     * @param  callable(string): void|null  $onProgress
     * @return array{
     *     dry_run: bool,
     *     wiki_titles: int,
     *     inserted: list<string>,
     *     updated: int,
     *     cost_backfilled: int,
     *     income_updated: int,
     *     obtain_backfilled: int,
     *     summary_backfilled: int,
     *     description_backfilled: int,
     *     trivia_backfilled: int,
     *     images_downloaded: int,
     *     images_linked: int,
     *     published_upgraded: list<string>,
     *     errors: list<string>
     * }
     */
    public function syncAndBackfill(
        bool $dryRun = false,
        int $timeout = 30,
        array $onlySlugs = [],
        ?callable $onProgress = null,
    ): array {
        $game = $this->game();
        $onlySet = $onlySlugs !== [] ? array_fill_keys($onlySlugs, true) : null;

        $categoryTitles = $this->categoryTitles($timeout, true);
        $existingItems = SeoItem::query()
            ->where('seo_game_id', $game->id)
            ->with('variants.currentValues')
            ->get();

        $bySlug = [];
        $byFolded = [];
        $extraTitles = [];
        foreach ($existingItems as $item) {
            $bySlug[$item->slug] = $item;
            if (SabCanonicalSlugs::isDuplicateAliasSlug((string) $item->slug)) {
                continue;
            }
            $foldName = $this->foldName((string) $item->name);
            if ($foldName !== '' && ! isset($byFolded[$foldName])) {
                $byFolded[$foldName] = $item;
            }
            $foldSlug = $this->foldName((string) $item->slug);
            if ($foldSlug !== '' && ! isset($byFolded[$foldSlug])) {
                $byFolded[$foldSlug] = $item;
            }
            $wikiTitle = trim((string) ($item->wiki_page_title ?: $item->name));
            $wikiTitleClean = trim(preg_replace('/[^\x20-\x7E\x{00A0}-\x{024F}]+/u', '', $wikiTitle) ?? $wikiTitle);
            if ($wikiTitleClean !== '') {
                $extraTitles[] = $wikiTitleClean;
            }
        }

        $allLookupTitles = [];
        $seenTitle = [];
        foreach ([...$categoryTitles, ...$extraTitles] as $t) {
            $t = trim($t);
            if ($t === '' || str_ends_with($t, '/Gallery') || isset($seenTitle[$t])) {
                continue;
            }
            $seenTitle[$t] = true;
            if ($onlySet !== null) {
                $candSlug = $this->slugify($t);
                $matchedExisting = $bySlug[$candSlug] ?? ($byFolded[$this->foldName($t)] ?? null);
                $targetSlug = $matchedExisting?->slug ?? $candSlug;
                if (! isset($onlySet[$targetSlug])) {
                    continue;
                }
            }
            $allLookupTitles[] = $t;
        }

        $this->progress($onProgress, 'Fetching '.count($allLookupTitles).' Fandom titles in batches of 50...');
        $fetchedPages = $this->fetchPagesBatch($allLookupTitles, $timeout);
        $this->progress($onProgress, 'Fetched '.count($fetchedPages).' resolved Fandom pages.');

        // Collect all primary image files needed for new items or items missing local images on disk.
        $pendingImageFiles = [];
        $pageWork = [];

        foreach ($fetchedPages as $page) {
            $name = trim((string) $page['title']);
            $wikitext = (string) $page['wikitext'];
            $categories = $page['categories'];
            $infobox = $this->infoboxFields($wikitext);
            if ($infobox === null) {
                continue;
            }

            $slug = $this->slugify($name);
            $matchedItem = $bySlug[$slug] ?? null;
            if ($matchedItem === null) {
                $matchedItem = $byFolded[$this->foldName($name)] ?? null;
            }
            if ($matchedItem === null) {
                foreach ($page['aliases'] as $alias) {
                    $aliasSlug = $this->slugify($alias);
                    $matchedItem = $bySlug[$aliasSlug] ?? ($byFolded[$this->foldName($alias)] ?? null);
                    if ($matchedItem !== null) {
                        break;
                    }
                }
            }

            if ($onlySet !== null) {
                $effectiveSlug = $matchedItem?->slug ?? $slug;
                if (! isset($onlySet[$effectiveSlug])) {
                    continue;
                }
            }

            $isExcluded = $this->shouldExcludeItem($wikitext, $infobox, $categories);
            if ($matchedItem === null && ($isExcluded || SabCanonicalSlugs::isUnlistedMiscOrShellSlug($slug))) {
                continue;
            }

            $effectiveSlug = $matchedItem?->slug ?? $slug;
            $parsedFields = $this->extractPageStats($name, $effectiveSlug, $wikitext, $infobox);
            if ($matchedItem === null && $parsedFields['income'] === null && $parsedFields['cost'] === null && ! $parsedFields['is_lucky_block']) {
                continue;
            }

            $needsRemoteImage = $matchedItem === null || ! $this->hasValidDiskImage($matchedItem);
            $imageCandidates = $needsRemoteImage ? $this->extractImageFileCandidates($infobox, $name) : [];
            foreach ($imageCandidates as $candFile) {
                $pendingImageFiles[$candFile] = true;
            }

            $pageWork[$effectiveSlug] = [
                'item' => $matchedItem,
                'name' => $name,
                'slug' => $effectiveSlug,
                'pageid' => $page['pageid'],
                'wikitext' => $wikitext,
                'categories' => $categories,
                'infobox' => $infobox,
                'parsed' => $parsedFields,
                'is_excluded' => $isExcluded,
                'image_candidates' => $imageCandidates,
            ];
        }

        $resolvedFileUrls = $pendingImageFiles !== []
            ? $this->fetchImageUrlsBatch(array_keys($pendingImageFiles), $timeout)
            : [];

        $stats = [
            'dry_run' => $dryRun,
            'wiki_titles' => count($allLookupTitles),
            'inserted' => [],
            'updated' => 0,
            'cost_backfilled' => 0,
            'income_updated' => 0,
            'obtain_backfilled' => 0,
            'summary_backfilled' => 0,
            'description_backfilled' => 0,
            'trivia_backfilled' => 0,
            'images_downloaded' => 0,
            'images_linked' => 0,
            'published_upgraded' => [],
            'errors' => [],
        ];

        foreach ($pageWork as $work) {
            /** @var SeoItem|null $existing */
            $existing = $work['item'];
            $name = $work['name'];
            $slug = $work['slug'];
            $wikitext = $work['wikitext'];
            $parsed = $work['parsed'];

            $remoteImageUrl = null;
            foreach ($work['image_candidates'] as $cand) {
                $normCand = strtolower(str_replace('_', ' ', preg_replace('/^file:/i', '', $cand) ?? $cand));
                if (isset($resolvedFileUrls[$normCand])) {
                    $remoteImageUrl = $resolvedFileUrls[$normCand];
                    break;
                }
            }

            if ($existing === null) {
                if ($slug === '' || isset($bySlug[$slug])) {
                    continue;
                }
                $shouldPublishHtml = ($parsed['income'] !== null || $parsed['cost'] !== null || $parsed['is_lucky_block'])
                    && ($parsed['rarity'] !== '' || $parsed['cost'] !== null);

                if ($dryRun) {
                    $stats['inserted'][] = $slug;
                    $this->progress($onProgress, '[dry-run:insert] '.$name.' ('.$slug.')');

                    continue;
                }

                try {
                    $localImage = $remoteImageUrl !== null
                        ? app(SabRotCalculatorSyncService::class)->storeCalculatorImage('brainrots', $slug, $remoteImageUrl)
                        : null;
                    if ($localImage !== null) {
                        $stats['images_downloaded']++;
                    }
                    $payload = $this->buildNewItemPayload(
                        $game,
                        $name,
                        $slug,
                        $work['pageid'],
                        $wikitext,
                        $parsed,
                        $remoteImageUrl,
                        $localImage,
                        $shouldPublishHtml,
                    );
                    $created = SeoItem::query()->create($payload);
                    SeoItemVariant::query()->firstOrCreate(
                        [
                            'seo_item_id' => $created->id,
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
                    $bySlug[$slug] = $created;
                    $stats['inserted'][] = $slug;
                    $this->progress($onProgress, '[insert] '.$name.' ('.$slug.') cost='.($parsed['cost'] ?? '-').' income='.($parsed['income'] ?? '-'));
                } catch (\Throwable $e) {
                    $stats['errors'][] = $slug.': '.$e->getMessage();
                    $this->progress($onProgress, '[error] '.$slug.': '.$e->getMessage());
                }

                continue;
            }

            // Backfill existing SeoItem
            try {
                $changed = $this->applyBackfillToExistingItem(
                    $existing,
                    $name,
                    $work['pageid'],
                    $wikitext,
                    $parsed,
                    $work['is_excluded'],
                    $remoteImageUrl,
                    $dryRun,
                    $stats,
                );
                if ($changed) {
                    $stats['updated']++;
                }
            } catch (\Throwable $e) {
                $stats['errors'][] = $existing->slug.': '.$e->getMessage();
                $this->progress($onProgress, '[error] '.$existing->slug.': '.$e->getMessage());
            }
        }

        // Also link any existing items not matched on Fandom whose local_image_url is empty while calculator_image_url exists on disk.
        foreach ($existingItems as $item) {
            if ($onlySet !== null && ! isset($onlySet[$item->slug])) {
                continue;
            }
            $localCol = ltrim((string) ($item->local_image_url ?? ''), '/');
            if ($localCol === '') {
                $calcImg = ltrim((string) data_get($item->attributes_json, 'rot_rocks.calculator_image_url', ''), '/');
                if ($calcImg !== '' && is_file(public_path($calcImg))) {
                    $stats['images_linked']++;
                    if (! $dryRun) {
                        $item->local_image_url = $calcImg;
                        $item->save();
                    }
                }
            }
        }

        return $stats;
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @param  array<string, mixed>  $stats
     */
    private function applyBackfillToExistingItem(
        SeoItem $item,
        string $wikiTitle,
        ?int $pageId,
        string $wikitext,
        array $parsed,
        bool $isExcluded,
        ?string $remoteImageUrl,
        bool $dryRun,
        array &$stats,
    ): bool {
        $dirty = false;
        $attrs = is_array($item->attributes_json) ? $item->attributes_json : [];
        $rot = is_array($attrs['rot_rocks'] ?? null) ? $attrs['rot_rocks'] : [];
        $fandom = is_array($attrs['fandom'] ?? null) ? $attrs['fandom'] : [];
        $manual = is_array($attrs['manual_update'] ?? null) ? $attrs['manual_update'] : [];
        $wikiTrivia = is_array($attrs['wiki_trivia'] ?? null) ? $attrs['wiki_trivia'] : [];

        $checkedAtIso = now()->toIso8601String();
        $wikiUrl = 'https://stealabrainrot.fandom.com/wiki/'.rawurlencode(str_replace(' ', '_', $wikiTitle));

        $hasRobuxValuation = $this->itemHasTrackedRobuxValue($item, $rot);
        $override = self::CURATED_ITEM_OVERRIDES[$item->slug] ?? null;

        // 1. Cost backfill / calibration
        if ($parsed['cost'] !== null) {
            $oldCost = isset($rot['base_cost']) && is_numeric($rot['base_cost']) ? (int) round((float) $rot['base_cost']) : null;
            if ($oldCost !== $parsed['cost']) {
                if ($oldCost === null) {
                    $stats['cost_backfilled']++;
                }
                $rot['base_cost'] = $parsed['cost'];
                $dirty = true;
            }
        }

        // 2. Income calibration (updates buffed/rebalanced items & missing incomes)
        if ($parsed['income'] !== null) {
            $oldIncome = isset($rot['base_income']) && is_numeric($rot['base_income']) ? (int) round((float) $rot['base_income']) : null;
            if ($oldIncome !== $parsed['income']) {
                $stats['income_updated']++;
                $rot['base_income'] = $parsed['income'];
                if ($oldIncome !== null && trim((string) $item->rot_rocks_description_html) !== '') {
                    // Prevent stale scraped rot_rocks_description_html from contradicting newly buffed base_income
                    $item->rot_rocks_description_html = null;
                }
                $dirty = true;
            }
        }

        // 3. Rarity backfill when missing + normalize existing lowercase rarity values
        $normalizedExistingRarity = SabCanonicalSlugs::normalizeStoredRarity($item->rarity);
        if ($normalizedExistingRarity === '' && $parsed['rarity'] !== '') {
            $item->rarity = $parsed['rarity'];
            $rot['rarity'] = $parsed['rarity'];
            $dirty = true;
        } elseif ($normalizedExistingRarity !== '' && $normalizedExistingRarity !== (string) $item->rarity) {
            $item->rarity = $normalizedExistingRarity;
            $dirty = true;
        }
        if (isset($rot['rarity']) && is_string($rot['rarity']) && $rot['rarity'] !== '') {
            $normalizedRotRarity = SabCanonicalSlugs::normalizeStoredRarity($rot['rarity']);
            if ($normalizedRotRarity !== $rot['rarity']) {
                $rot['rarity'] = $normalizedRotRarity;
                $dirty = true;
            }
        }

        // 4. Obtain method backfill (preserve existing manual_update.obtain_method)
        $obtainCandidate = $override['obtain_method'] ?? $parsed['obtain_method'];
        if ($obtainCandidate !== null && $obtainCandidate !== '' && trim((string) ($manual['obtain_method'] ?? '')) === '') {
            $manual['obtain_method'] = $obtainCandidate;
            $manual['checked_at'] = $checkedAtIso;
            $stats['obtain_backfilled']++;
            $dirty = true;
        }

        // 5. Fandom metadata envelope
        $newFandom = array_filter([
            'source_url' => $wikiUrl,
            'income_raw' => $parsed['income_raw'],
            'cost_raw' => $parsed['cost_raw'],
            'rarity_raw' => $parsed['rarity_raw'],
            'obtain_raw' => $obtainCandidate ?? '',
            'status_raw' => $parsed['status_raw'],
            'release_raw' => $parsed['release_raw'],
            'robux_cost' => $override['robux_cost'] ?? $parsed['robux_cost'],
            'limited_stock' => $override['limited_stock'] ?? $parsed['limited_stock'],
            'verified_at' => $checkedAtIso,
            'note' => $hasRobuxValuation
                ? 'Income and cost verified from Fandom infobox.'
                : 'Income and cost verified from Fandom infobox. Community trade value is pending market observation.',
        ], static fn ($v) => $v !== null);

        if (($fandom['source_url'] ?? null) !== $wikiUrl
            || ($fandom['cost_raw'] ?? null) !== $parsed['cost_raw']
            || ($fandom['income_raw'] ?? null) !== $parsed['income_raw']
            || ($fandom['obtain_raw'] ?? null) !== ($obtainCandidate ?? '')) {
            $fandom = array_merge($fandom, $newFandom);
            $dirty = true;
        }

        // 6. Wiki trivia backfill (up to 3 clean items if missing)
        $existingTriviaList = is_array($wikiTrivia['trivia'] ?? null) ? array_filter($wikiTrivia['trivia']) : [];
        if ($existingTriviaList === []) {
            $extractedTrivia = $this->extractWikiTrivia($wikitext);
            if ($extractedTrivia !== []) {
                $wikiTrivia['trivia'] = $extractedTrivia;
                $stats['trivia_backfilled']++;
                $dirty = true;
            }
        }

        // 7. Image link or download
        $localImgCol = ltrim((string) ($item->local_image_url ?? ''), '/');
        $calcImgAttr = ltrim((string) ($rot['calculator_image_url'] ?? ''), '/');
        if ($localImgCol === '' && $calcImgAttr !== '' && is_file(public_path($calcImgAttr))) {
            $item->local_image_url = $calcImgAttr;
            $stats['images_linked']++;
            $dirty = true;
        } elseif (! $this->hasValidDiskImage($item) && $remoteImageUrl !== null) {
            $stats['images_downloaded']++;
            if (! $dryRun) {
                $downloaded = app(SabRotCalculatorSyncService::class)->storeCalculatorImage('brainrots', $item->slug, $remoteImageUrl);
                if ($downloaded !== null) {
                    $item->local_image_url = ltrim($downloaded, '/');
                    $rot['calculator_image_url'] = '/'.ltrim($downloaded, '/');
                    if (trim((string) $item->image_url) === '') {
                        $item->image_url = $remoteImageUrl;
                    }
                    $dirty = true;
                }
            } else {
                $dirty = true;
            }
        }

        // 8. Upgrade verified released Summer/Autumn listed items from is_publish_html=0 -> 1
        if (! $item->is_publish_html
            && (bool) $item->is_listed
            && ! $isExcluded
            && ! in_array($item->slug, self::NEVER_AUTO_PUBLISH_SLUGS, true)
            && ! SabCanonicalSlugs::isDuplicateAliasSlug($item->slug)
            && ! SabCanonicalSlugs::isUnlistedMiscOrShellSlug($item->slug)
            && SabRenderService::productPublicSlug($item->slug) === $item->slug) {
            $probe = clone $item;
            $probe->is_publish_html = true;
            $hasStats = ($rot['base_income'] ?? null) !== null
                || ($rot['base_cost'] ?? null) !== null
                || $parsed['is_lucky_block'];
            if (SabRenderService::shouldLinkProduct($probe) && $hasStats) {
                $item->is_publish_html = true;
                $stats['published_upgraded'][] = $item->slug;
                $dirty = true;
            }
        }

        // 9. Summary & Description backfill following previous completeness rules
        $effectiveRarity = trim((string) ($item->rarity ?: $parsed['rarity']));
        $effectiveCost = isset($rot['base_cost']) && is_numeric($rot['base_cost']) ? (int) round((float) $rot['base_cost']) : null;
        $effectiveIncome = isset($rot['base_income']) && is_numeric($rot['base_income']) ? (int) round((float) $rot['base_income']) : null;
        $effectiveObtain = trim((string) ($manual['obtain_method'] ?? $obtainCandidate ?? ''));

        if (trim((string) $item->summary) === '' && ($item->is_publish_html || $override !== null)) {
            $item->summary = $override['summary'] ?? $this->buildFactualSummary(
                (string) $item->name,
                $effectiveRarity,
                $effectiveCost,
                $effectiveIncome,
                $effectiveObtain,
                $parsed['release_raw'],
                $parsed['is_lucky_block'],
            );
            $stats['summary_backfilled']++;
            $dirty = true;
        }

        if (trim((string) $item->description) === '' && ($item->is_publish_html || $override !== null)) {
            $item->description = $override['description'] ?? $this->buildFactualDescription(
                (string) $item->name,
                $effectiveRarity,
                $effectiveCost,
                $effectiveIncome,
                $effectiveObtain,
                $parsed['release_raw'],
                $parsed['status_raw'],
                $parsed['robux_cost'],
                $parsed['limited_stock'],
                $wikitext,
                $hasRobuxValuation,
                $parsed['is_lucky_block'],
            );
            $stats['description_backfilled']++;
            $dirty = true;
        }

        if (! $dirty) {
            return false;
        }

        if ($dryRun) {
            return true;
        }

        $attrs['rot_rocks'] = $rot;
        $attrs['fandom'] = $fandom;
        if ($manual !== []) {
            $attrs['manual_update'] = $manual;
        }
        if ($wikiTrivia !== []) {
            $attrs['wiki_trivia'] = $wikiTrivia;
        }
        $item->attributes_json = $attrs;

        $safePageId = ($pageId !== null && ! SeoItem::query()
            ->where('seo_game_id', $item->seo_game_id)
            ->where('wiki_page_id', $pageId)
            ->where('id', '!=', $item->id)
            ->exists()) ? $pageId : null;

        foreach ([
            'source_page_url' => $wikiUrl,
            'wiki_page_url' => $wikiUrl,
            'wiki_page_title' => $wikiTitle,
            'wiki_page_id' => $safePageId,
            'wiki_page_status' => 'found',
            'wiki_checked_at' => now(),
        ] as $column => $value) {
            if (Schema::hasColumn('seo_items', $column) && $value !== null) {
                $item->{$column} = $value;
            }
        }

        $item->save();

        SeoItemVariant::query()->firstOrCreate(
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

        return true;
    }

    /**
     * @param  array<string, mixed>  $parsedFields
     * @return array<string, mixed>
     */
    private function buildNewItemPayload(
        SeoGame $game,
        string $name,
        string $slug,
        ?int $pageId,
        string $wikitext,
        array $parsedFields,
        ?string $imageUrl,
        ?string $localImage,
        bool $shouldPublishHtml,
    ): array {
        $override = self::CURATED_ITEM_OVERRIDES[$slug] ?? null;
        $income = $parsedFields['income'];
        $cost = $parsedFields['cost'];
        $rarity = $parsedFields['rarity'];
        $obtainMethod = $override['obtain_method'] ?? $parsedFields['obtain_method'];
        $robuxCost = $override['robux_cost'] ?? $parsedFields['robux_cost'];
        $limitedStock = $override['limited_stock'] ?? $parsedFields['limited_stock'];
        $wikiUrl = 'https://stealabrainrot.fandom.com/wiki/'.rawurlencode(str_replace(' ', '_', $name));
        $checkedAtIso = now()->toIso8601String();

        $rot = [
            'name' => $name,
            'rarity' => $rarity,
            'source_image_url' => $imageUrl,
            'calculator_image_url' => $localImage,
            'first_seen_at' => $checkedAtIso,
        ];
        if ($income !== null) {
            $rot['base_income'] = $income;
        }
        if ($cost !== null) {
            $rot['base_cost'] = $cost;
        }

        $fandomAttrs = array_filter([
            'source_url' => $wikiUrl,
            'income_raw' => $parsedFields['income_raw'],
            'cost_raw' => $parsedFields['cost_raw'],
            'rarity_raw' => $parsedFields['rarity_raw'],
            'obtain_raw' => $obtainMethod ?? '',
            'status_raw' => $parsedFields['status_raw'],
            'release_raw' => $parsedFields['release_raw'],
            'robux_cost' => $robuxCost,
            'limited_stock' => $limitedStock,
            'verified_at' => $checkedAtIso,
            'note' => 'Income and cost verified from Fandom infobox. Community trade value is pending market observation.',
        ], static fn ($v) => $v !== null);

        $attributesJson = [
            'rot_rocks' => $rot,
            'fandom' => $fandomAttrs,
        ];
        if ($obtainMethod !== null && $obtainMethod !== '') {
            $attributesJson['manual_update'] = [
                'obtain_method' => $obtainMethod,
                'checked_at' => $checkedAtIso,
            ];
        }
        $trivia = $this->extractWikiTrivia($wikitext);
        if ($trivia !== []) {
            $attributesJson['wiki_trivia'] = ['trivia' => $trivia];
        }

        $summary = $override['summary'] ?? $this->buildFactualSummary(
            $name,
            $rarity,
            $cost,
            $income,
            (string) ($obtainMethod ?? ''),
            $parsedFields['release_raw'],
            $parsedFields['is_lucky_block'],
        );

        $description = $override['description'] ?? $this->buildFactualDescription(
            $name,
            $rarity,
            $cost,
            $income,
            (string) ($obtainMethod ?? ''),
            $parsedFields['release_raw'],
            $parsedFields['status_raw'],
            $robuxCost,
            $limitedStock,
            $wikitext,
            false,
            $parsedFields['is_lucky_block'],
        );

        $payload = [
            'seo_game_id' => $game->id,
            'slug' => $slug,
            'name' => $name,
            'rarity' => $rarity,
            'description' => $description,
            'summary' => $summary,
            'is_listed' => true,
            'is_publish_html' => $shouldPublishHtml,
            'avg_coins_raw' => $income !== null ? (string) $income : '',
            'image_url' => $imageUrl ?? '',
            'local_image_url' => $localImage !== null ? ltrim($localImage, '/') : '',
            'attributes_json' => $attributesJson,
            'sort_order' => 0,
        ];

        $safeNewPageId = ($pageId !== null && ! SeoItem::query()
            ->where('seo_game_id', $game->id)
            ->where('wiki_page_id', $pageId)
            ->exists()) ? $pageId : null;

        foreach ([
            'is_tradable' => true,
            'source_page_url' => $wikiUrl,
            'wiki_page_url' => $wikiUrl,
            'wiki_page_title' => $name,
            'wiki_page_id' => $safeNewPageId,
            'wiki_page_status' => 'found',
            'wiki_checked_at' => now(),
        ] as $column => $value) {
            if (Schema::hasColumn('seo_items', $column)) {
                $payload[$column] = $value;
            }
        }

        return $payload;
    }

    /**
     * @param  array<string, string>  $infobox
     * @return array{
     *     income_raw: string,
     *     cost_raw: string,
     *     rarity_raw: string,
     *     status_raw: string,
     *     release_raw: string,
     *     obtain_method: string|null,
     *     income: int|null,
     *     cost: int|null,
     *     robux_cost: int|null,
     *     limited_stock: int|null,
     *     rarity: string,
     *     is_lucky_block: bool
     * }
     */
    private function extractPageStats(string $name, string $slug, string $wikitext, array $infobox): array
    {
        $rawCostField = (string) ($infobox['cost'] ?? '');
        $rawIncomeField = (string) ($infobox['income'] ?? '');
        $incomeRaw = $this->cleanWiki($rawIncomeField);
        $costRaw = $this->cleanWiki($rawCostField);
        $rarityRaw = $this->cleanWiki($infobox['rarity'] ?? '');
        $statusRaw = $this->cleanWiki($infobox['status'] ?? '');
        $releaseRaw = $this->cleanWiki($infobox['release'] ?? '');

        $isRobuxCostField = $this->looksLikeRobuxPrice($rawCostField);
        $cost = $isRobuxCostField ? null : $this->parseAmount($costRaw);
        $income = $this->looksLikeRobuxPrice($rawIncomeField) ? null : $this->parseAmount($incomeRaw);
        $robuxCost = $this->extractRobuxCost($rawCostField, $wikitext);
        $limitedStock = $this->extractLimitedStock($wikitext);

        $obtainMethod = $this->extractObtainMethod($infobox, $wikitext);
        if ($obtainMethod !== null && $robuxCost !== null && stripos($obtainMethod, 'robux') === false) {
            $obtainMethod .= ' ('.number_format($robuxCost).' Robux'
                .($limitedStock !== null ? ', Limited '.number_format($limitedStock).' Stock' : '').')';
        }

        $rarity = $this->rarityKey($rarityRaw);
        $isLuckyBlock = str_contains(strtolower($name), 'lucky block')
            || str_contains($slug, 'lucky-block')
            || trim((string) ($infobox['waittime'] ?? '')) !== '';

        return [
            'income_raw' => $incomeRaw,
            'cost_raw' => $costRaw,
            'rarity_raw' => $rarityRaw,
            'status_raw' => $statusRaw,
            'release_raw' => $releaseRaw,
            'obtain_method' => $obtainMethod,
            'income' => $income,
            'cost' => $cost,
            'robux_cost' => $robuxCost,
            'limited_stock' => $limitedStock,
            'rarity' => $rarity,
            'is_lucky_block' => $isLuckyBlock,
        ];
    }

    private function looksLikeRobuxPrice(string $raw): bool
    {
        return preg_match('/(?:\bR\$|\{\{\s*R\$\s*\||robux)/iu', $raw) === 1;
    }

    private function extractRobuxCost(string $rawCostField, string $wikitext): ?int
    {
        foreach ([$rawCostField, $wikitext] as $source) {
            if (preg_match('/\{\{\s*R\$\s*\|\s*([0-9,]+)\s*\}\}/iu', $source, $m) === 1
                || preg_match('/\bR\$\s*([0-9,]+)\b/iu', $source, $m) === 1
                || preg_match('/\b([0-9,]{2,6})\s*Robux\b/iu', $source, $m) === 1) {
                $val = (int) str_replace(',', '', $m[1]);
                if ($val > 0 && $val <= 1_000_000) {
                    return $val;
                }
            }
        }

        return null;
    }

    private function extractLimitedStock(string $wikitext): ?int
    {
        if (preg_match('/\b(?:limited\s+stock\s+of|stock\s+of|capped\s+at|only)\s+([0-9,]{2,7})\s+(?:units|copies|stock|exist)\b/iu', $wikitext, $m) === 1) {
            $val = (int) str_replace(',', '', $m[1]);
            if ($val >= 10 && $val <= 5_000_000) {
                return $val;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $rot
     */
    private function itemHasTrackedRobuxValue(SeoItem $item, array $rot): bool
    {
        $rotVal = $rot['robux_value'] ?? null;
        if ($rotVal !== null && $rotVal !== '' && is_numeric($rotVal) && (float) $rotVal > 0) {
            return true;
        }
        if ($item->relationLoaded('variants')) {
            foreach ($item->variants as $variant) {
                if ($variant->relationLoaded('currentValues')) {
                    foreach ($variant->currentValues as $cv) {
                        if ($cv->value_normalized !== null && (float) $cv->value_normalized > 0) {
                            return true;
                        }
                    }
                }
            }
        }

        return false;
    }

    private function hasValidDiskImage(SeoItem $item): bool
    {
        $candidates = [
            ltrim((string) ($item->local_image_url ?? ''), '/'),
            ltrim((string) data_get($item->attributes_json, 'rot_rocks.calculator_image_url', ''), '/'),
        ];
        foreach ($candidates as $rel) {
            if ($rel !== '' && is_file(public_path($rel))) {
                return true;
            }
        }

        return false;
    }

    public function buildFactualSummary(
        string $name,
        string $rarity,
        ?int $cost,
        ?int $income,
        string $obtainMethod,
        string $releaseRaw,
        bool $isLuckyBlock,
    ): string {
        $cleanName = trim(preg_replace('/[^\x20-\x7E\x{00A0}-\x{024F}]+/u', '', $name) ?? $name) ?: $name;
        $rarityLabel = $rarity !== '' ? SabCanonicalSlugs::normalizeStoredRarity($rarity) : ($isLuckyBlock ? 'Event' : 'Listed');
        $costFmt = SabRenderService::formatItemGameMoney($cost, false);
        $incFmt = SabRenderService::formatItemGameMoney($income, true);

        $statBits = [];
        if ($costFmt !== null) {
            $statBits[] = $costFmt.' cost';
        }
        if ($incFmt !== null) {
            $statBits[] = $incFmt.' base income';
        } elseif ($isLuckyBlock) {
            $statBits[] = 'instant-open lootbox';
        }
        $statClause = $statBits !== [] ? ' ('.implode(', ', $statBits).')' : '';

        $releaseClean = ($releaseRaw !== '' && preg_match('/^(unknown|tba|n\/a|-|\?)$/iu', $releaseRaw) !== 1)
            ? ' from '.$releaseRaw
            : '';
        $obtainClause = $obtainMethod !== ''
            ? ' obtainable via '.$obtainMethod
            : ' tracked in Steal a Brainrot';

        return rtrim($cleanName.' is a '.$rarityLabel.($isLuckyBlock ? ' Lucky Block' : ' Brainrot').$releaseClean.$statClause.$obtainClause, '.').'.';
    }

    public function buildFactualDescription(
        string $name,
        string $rarity,
        ?int $cost,
        ?int $income,
        string $obtainMethod,
        string $releaseRaw,
        string $statusRaw,
        ?int $robuxCost,
        ?int $limitedStock,
        string $wikitext,
        bool $hasRobuxValuation,
        bool $isLuckyBlock,
    ): string {
        $cleanName = trim(preg_replace('/[^\x20-\x7E\x{00A0}-\x{024F}]+/u', '', $name) ?? $name) ?: $name;
        $rarityLabel = $rarity !== '' ? SabCanonicalSlugs::normalizeStoredRarity($rarity) : ($isLuckyBlock ? 'Special' : 'Listed');
        $costFmt = SabRenderService::formatItemGameMoney($cost, false);
        $incFmt = SabRenderService::formatItemGameMoney($income, true);

        $sentences = [];

        $releaseClean = ($releaseRaw !== '' && preg_match('/^(unknown|tba|n\/a|-|\?)$/iu', $releaseRaw) !== 1)
            ? 'introduced in '.$releaseRaw
            : 'featured in the Roblox experience Steal a Brainrot';

        if ($isLuckyBlock) {
            $lead = $cleanName.' is a '.$rarityLabel.' Lucky Block '.$releaseClean;
            if ($costFmt !== null) {
                $lead .= ' with a verified in-game base cost of '.$costFmt;
            }
            $sentences[] = $lead.', functioning as a stealable and openable lootbox that rolls one Brainrot from its dedicated drop pool rather than generating passive cash directly.';
        } else {
            $lead = $cleanName.' is a '.$rarityLabel.' rarity Brainrot '.$releaseClean;
            if ($incFmt !== null && $costFmt !== null) {
                $paybackSec = ($cost !== null && $income !== null && $income > 0) ? (int) round($cost / $income) : null;
                $paybackClause = '';
                if ($paybackSec !== null && $paybackSec > 0) {
                    $paybackMin = round($paybackSec / 60, 1);
                    $paybackClause = ' ('.number_format($paybackSec).'-second / '.$paybackMin.'-minute base payback cycle before mutation or trait multipliers)';
                }
                $lead .= ' that generates '.$incFmt.' in base passive income against a '.$costFmt.' in-game base cost'.$paybackClause.'.';
            } elseif ($incFmt !== null) {
                $lead .= ' with a verified base passive income of '.$incFmt.' before mutation or trait multipliers are applied.';
            } elseif ($costFmt !== null) {
                $lead .= ' carrying a verified in-game base cost of '.$costFmt.'.';
            } else {
                $lead .= ' tracked with verified Steal a Brainrot Wiki catalog metadata.';
            }
            $sentences[] = $lead;
        }

        if ($obtainMethod !== '') {
            $obtSentence = 'In-game acquisition is documented via '.$obtainMethod;
            if ($robuxCost !== null && stripos($obtainMethod, 'robux') === false) {
                $obtSentence .= ' at '.number_format($robuxCost).' Robux';
            }
            if ($limitedStock !== null && stripos($obtainMethod, (string) number_format($limitedStock)) === false) {
                $obtSentence .= ' with a limited global stock cap of '.number_format($limitedStock).' units';
            }
            if ($statusRaw !== '' && preg_match('/unobtainable|out of stock|vaulted|removed/iu', $statusRaw) === 1) {
                $obtSentence .= ', and its current availability status is marked as '.$statusRaw.', making secondary player trades the primary source for collectors.';
            } else {
                $obtSentence .= '.';
            }
            $sentences[] = $obtSentence;
        } elseif ($statusRaw !== '' && preg_match('/^(unknown|tba|-|\?)$/iu', $statusRaw) !== 1) {
            $sentences[] = 'Its documented in-game availability status on the Steal a Brainrot Wiki is currently listed as '.$statusRaw.'.';
        }

        $wikiExtract = $this->extractCleanOverviewSentence($wikitext, $cleanName);
        if ($wikiExtract !== null) {
            $sentences[] = $wikiExtract;
        } else {
            $sentences[] = 'Stacking a high-tier Mutation alongside multiple event or Admin Abuse Traits scales '.$cleanName.'’s effective output and collector demand above its unmutated base floor.';
        }

        if ($hasRobuxValuation) {
            $sentences[] = 'In-game cost and passive income figures are verified against the Steal a Brainrot Wiki, while player-to-player ROBUX trade valuation is tracked separately from live market observations.';
        } else {
            $sentences[] = 'Community ROBUX trade valuation is currently pending market observation.';
        }

        return implode(' ', $sentences);
    }

    private function extractCleanOverviewSentence(string $wikitext, string $cleanName): ?string
    {
        foreach (['Appearance', 'Overview'] as $section) {
            if (preg_match('/==\s*'.$section.'\s*==\s*(.*?)(?:\n==|\z)/is', $wikitext, $m) === 1) {
                $body = $m[1];
                $body = preg_replace('/\{\{Obtainment.*?\}\}/is', ' ', $body) ?? $body;
                $body = preg_replace('/\[\[\s*(?:File|Image|Category)\s*:[^\]]+\]\]/iu', ' ', $body) ?? $body;
                $body = str_replace('{{PageName}}', $cleanName, $body);
                $body = strip_tags($this->cleanWiki($body));
                $body = trim(preg_replace('/\s+/u', ' ', $body) ?? $body);
                if ($body === '') {
                    continue;
                }
                $parts = preg_split('/(?<=[.!?])\s+/u', $body) ?: [];
                foreach ($parts as $sentence) {
                    $sentence = trim($sentence);
                    $len = strlen($sentence);
                    if ($len >= 45 && $len <= 220
                        && ! str_contains($sentence, '{{')
                        && ! str_contains($sentence, '[[')
                        && ! str_contains($sentence, '|')
                        && preg_match('/(?:generates|makes|costs)\s+\$?[0-9]/i', $sentence) !== 1
                        && preg_match('/is a (?:[a-z ]+ )?brainrot that was released/i', $sentence) !== 1) {
                        return rtrim($sentence, '.').'.';
                    }
                }
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function extractWikiTrivia(string $wikitext): array
    {
        if (preg_match('/==\s*Trivia\s*==\s*(.*?)(?:\n==|\z)/is', $wikitext, $m) !== 1) {
            return [];
        }
        $lines = preg_split('/\r?\n/', $m[1]) ?: [];
        $trivia = [];
        foreach ($lines as $line) {
            $trim = trim($line);
            if (! str_starts_with($trim, '*') || str_starts_with($trim, '**')) {
                continue;
            }
            $raw = ltrim($trim, "* \t");
            $raw = preg_replace('/\[\[\s*(?:File|Image|Category)\s*:[^\]]+\]\]/iu', '', $raw) ?? $raw;
            $raw = preg_replace('/<ref[^>]*>.*?<\/ref>/is', '', $raw) ?? $raw;
            $clean = trim(strip_tags($this->cleanWiki($raw)));
            if (strlen($clean) < 28 || strlen($clean) > 280) {
                continue;
            }
            if (str_contains($clean, '{{') || str_contains($clean, '[[') || str_contains($clean, 'http')) {
                continue;
            }
            if (preg_match('/\b(?:wikian|user:|stub|gallery|audio|sound)\b/iu', $clean) === 1) {
                continue;
            }
            $trivia[] = rtrim($clean, '.').'.';
            if (count($trivia) >= 3) {
                break;
            }
        }

        return $trivia;
    }

    /**
     * @param  list<string>  $titles
     * @return list<array{title: string, pageid: int|null, wikitext: string, categories: list<string>, aliases: list<string>}>
     */
    private function fetchPagesBatch(array $titles, int $timeout): array
    {
        $results = [];
        foreach (array_chunk($titles, 50) as $chunk) {
            $data = $this->api([
                'action' => 'query',
                'prop' => 'revisions|categories',
                'rvprop' => 'content',
                'rvslots' => 'main',
                'cllimit' => 'max',
                'redirects' => '1',
                'titles' => implode('|', $chunk),
            ], $timeout);

            $aliasMap = [];
            foreach ($data['query']['normalized'] ?? [] as $norm) {
                $from = (string) ($norm['from'] ?? '');
                $to = (string) ($norm['to'] ?? '');
                if ($from !== '' && $to !== '') {
                    $aliasMap[$to][] = $from;
                }
            }
            foreach ($data['query']['redirects'] ?? [] as $red) {
                $from = (string) ($red['from'] ?? '');
                $to = (string) ($red['to'] ?? '');
                if ($from !== '' && $to !== '') {
                    $aliasMap[$to][] = $from;
                    foreach ($aliasMap[$from] ?? [] as $orig) {
                        $aliasMap[$to][] = $orig;
                    }
                }
            }

            foreach ($data['query']['pages'] ?? [] as $page) {
                if (! is_array($page) || isset($page['missing'])) {
                    continue;
                }
                $title = trim((string) ($page['title'] ?? ''));
                if ($title === '') {
                    continue;
                }
                $rev = $page['revisions'][0] ?? [];
                $wikitext = (string) ($rev['slots']['main']['*'] ?? ($rev['*'] ?? ''));
                if ($wikitext === '') {
                    continue;
                }
                $cats = [];
                foreach ($page['categories'] ?? [] as $cat) {
                    $catTitle = trim(preg_replace('/^Category:/i', '', (string) ($cat['title'] ?? '')) ?? '');
                    if ($catTitle !== '') {
                        $cats[] = str_replace('_', ' ', $catTitle);
                    }
                }
                $results[] = [
                    'title' => $title,
                    'pageid' => isset($page['pageid']) ? (int) $page['pageid'] : null,
                    'wikitext' => $wikitext,
                    'categories' => $cats,
                    'aliases' => array_values(array_unique($aliasMap[$title] ?? [])),
                ];
            }
        }

        return $results;
    }

    /**
     * @param  list<string>  $files
     * @return array<string, string>
     */
    private function fetchImageUrlsBatch(array $files, int $timeout): array
    {
        $map = [];
        $prefixed = array_map(
            static fn (string $f): string => str_starts_with(strtolower($f), 'file:') ? $f : 'File:'.$f,
            array_values(array_unique($files))
        );

        foreach (array_chunk($prefixed, 50) as $chunk) {
            try {
                $data = $this->api([
                    'action' => 'query',
                    'prop' => 'imageinfo',
                    'iiprop' => 'url',
                    'redirects' => '1',
                    'titles' => implode('|', $chunk),
                ], $timeout);
            } catch (\Throwable) {
                continue;
            }

            $aliasToResolved = [];
            foreach ($data['query']['normalized'] ?? [] as $n) {
                $aliasToResolved[(string) ($n['to'] ?? '')][] = (string) ($n['from'] ?? '');
            }
            foreach ($data['query']['redirects'] ?? [] as $r) {
                $aliasToResolved[(string) ($r['to'] ?? '')][] = (string) ($r['from'] ?? '');
            }

            foreach ($data['query']['pages'] ?? [] as $page) {
                $url = $page['imageinfo'][0]['url'] ?? null;
                if (! is_string($url) || $url === '') {
                    continue;
                }
                $pTitle = (string) ($page['title'] ?? '');
                $allNames = [$pTitle, ...($aliasToResolved[$pTitle] ?? [])];
                foreach ($allNames as $nm) {
                    $clean = strtolower(str_replace('_', ' ', preg_replace('/^file:/i', '', trim($nm)) ?? ''));
                    if ($clean !== '') {
                        $map[$clean] = $url;
                    }
                }
            }
        }

        return $map;
    }

    /**
     * @param  array<string, string>  $fields
     * @return list<string>
     */
    private function extractImageFileCandidates(array $fields, string $pageTitle = ''): array
    {
        $candidates = [];
        $raw = $fields['image1'] ?? $fields['image'] ?? '';
        if ($raw !== '' && preg_match('/([A-Za-z0-9][^|\n\]<>]*?\.(?:png|jpe?g|gif|webp))/i', $raw, $match) === 1) {
            $primary = trim($match[1]);
            if (! $this->isPlaceholderImage($primary)) {
                $candidates[] = $primary;
                $dedupExt = preg_replace('/\.(png|jpe?g|gif|webp)\.\1$/i', '.$1', $primary);
                if (is_string($dedupExt) && $dedupExt !== $primary) {
                    $candidates[] = $dedupExt;
                }
            }
        }
        $galleryImage = trim((string) ($fields['_gallery_image'] ?? ''));
        if ($galleryImage !== '' && ! $this->isPlaceholderImage($galleryImage)) {
            $candidates[] = $galleryImage;
        }
        if ($candidates !== [] && trim($pageTitle) !== '') {
            $candidates[] = trim($pageTitle).'.png';
        }

        return array_values(array_unique($candidates));
    }

    private function game(): SeoGame
    {
        $site = SeoSite::query()->where('slug', SabRenderService::SITE_SLUG)->firstOrFail();

        return SeoGame::query()
            ->where('seo_site_id', $site->id)
            ->where('slug', SabSiteContext::GAME_SLUG)
            ->firstOrFail();
    }

    /**
     * @return array{names: list<string>, slugs: array<string, true>, folded: list<string>}
     */
    private function presentKeys(SeoGame $game): array
    {
        $rows = SeoItem::query()->where('seo_game_id', $game->id)->get(['name', 'slug']);
        $folded = [];
        $slugs = [];
        $names = [];
        foreach ($rows as $row) {
            $name = trim((string) $row->name);
            $slug = trim((string) $row->slug);
            if ($name !== '') {
                $names[] = $name;
                $key = $this->foldName($name);
                if ($key !== '') {
                    $folded[] = $key;
                }
            }
            if ($slug !== '') {
                $slugs[$slug] = true;
            }
        }

        return ['names' => $names, 'slugs' => $slugs, 'folded' => $folded];
    }

    /**
     * @param  list<string>  $folded
     */
    private function matchesPresent(string $name, array $folded): bool
    {
        $key = $this->foldName($name);
        if ($key === '') {
            return false;
        }

        return in_array($key, $folded, true);
    }

    public function foldName(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = str_replace(["'", '’', '`', '´'], '', $name);
        if (class_exists(\Normalizer::class)) {
            $decomposed = \Normalizer::normalize($name, \Normalizer::FORM_D);
            if (is_string($decomposed)) {
                $stripped = preg_replace('/\p{Mn}+/u', '', $decomposed);
                if (is_string($stripped)) {
                    $name = $stripped;
                }
            }
        }
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
        if (is_string($ascii) && $ascii !== '') {
            $name = strtolower($ascii);
        }

        return preg_replace('/[^a-z0-9]+/', '', $name) ?? '';
    }

    public function slugify(string $name): string
    {
        $normalized = str_replace(["'", '’', '`', '´'], '', trim($name));
        $slug = Str::slug($normalized);
        if ($slug !== '') {
            return SabCanonicalSlugs::canonicalSlug($slug);
        }

        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $normalized);
        $fallback = strtolower(is_string($ascii) ? $ascii : $normalized);
        $fallback = preg_replace('/[^a-z0-9]+/', '-', $fallback) ?? '';

        return SabCanonicalSlugs::canonicalSlug(trim($fallback, '-'));
    }

    public function parseAmount(string $raw): ?int
    {
        $raw = trim($raw);
        if ($raw === '' || preg_match('/^(tba|n\/a|na|unknown|none|\?|-|—)$/iu', $raw) === 1) {
            return null;
        }
        if ($this->looksLikeRobuxPrice($raw)) {
            return null;
        }
        $cleaned = preg_replace('/^(?:\$|usd)\s*/iu', '', $raw) ?? $raw;
        $cleaned = preg_replace('/\s*(?:\/s|per\s*sec(?:ond)?)\s*$/iu', '', $cleaned) ?? $cleaned;
        $compact = strtoupper(str_replace([',', ' '], '', trim($cleaned)));
        if (preg_match('/^([0-9]+(?:\.[0-9]+)?)(QI|QA|T|B|M|K)?\+?$/', $compact, $match) !== 1) {
            return null;
        }
        $number = (float) $match[1];
        $multiplier = match ($match[2] ?? '') {
            'K' => 1_000,
            'M' => 1_000_000,
            'B' => 1_000_000_000,
            'T' => 1_000_000_000_000,
            'QA' => 1_000_000_000_000_000,
            'QI' => 1_000_000_000_000_000_000,
            default => 1,
        };
        $value = (int) round($number * $multiplier);

        return $value > 0 ? $value : null;
    }

    /**
     * @return list<string>
     */
    private function categoryTitles(int $timeout, bool $includeLuckyBlocks = false): array
    {
        $categories = [self::CATEGORY];
        if ($includeLuckyBlocks) {
            $categories[] = self::LUCKY_BLOCKS_CATEGORY;
        }

        $titles = [];
        $seen = [];
        foreach ($categories as $category) {
            $continue = null;
            do {
                $params = [
                    'action' => 'query',
                    'list' => 'categorymembers',
                    'cmtitle' => $category,
                    'cmlimit' => '500',
                    'cmtype' => 'page',
                    'cmprop' => 'title',
                ];
                if ($continue !== null) {
                    $params['cmcontinue'] = $continue;
                }
                $data = $this->api($params, $timeout);
                foreach ($data['query']['categorymembers'] ?? [] as $member) {
                    $title = trim((string) ($member['title'] ?? ''));
                    if ($title !== '' && ! isset($seen[$title])) {
                        $seen[$title] = true;
                        $titles[] = $title;
                    }
                }
                $continue = $data['continue']['cmcontinue'] ?? null;
            } while (is_string($continue) && $continue !== '');
        }

        return $titles;
    }

    /**
     * @return array{title: string, pageid: int|null, wikitext: string, categories: list<string>}
     */
    private function parsePage(string $title, int $timeout): array
    {
        $data = $this->api([
            'action' => 'parse',
            'page' => $title,
            'prop' => 'wikitext|categories',
            'redirects' => '1',
        ], $timeout);
        $parsed = is_array($data['parse'] ?? null) ? $data['parse'] : [];
        $categories = [];
        foreach ($parsed['categories'] ?? [] as $cat) {
            $catName = is_array($cat) ? trim(str_replace('_', ' ', (string) ($cat['*'] ?? ''))) : '';
            if ($catName !== '') {
                $categories[] = $catName;
            }
        }

        return [
            'title' => (string) ($parsed['title'] ?? $title),
            'pageid' => isset($parsed['pageid']) ? (int) $parsed['pageid'] : null,
            'wikitext' => (string) ($parsed['wikitext']['*'] ?? ''),
            'categories' => $categories,
        ];
    }

    /**
     * @return array<string, string>|null
     */
    private function infoboxFields(string $wikitext): ?array
    {
        if (! str_contains(strtolower($wikitext), 'brainrot infobox')) {
            return null;
        }
        $inner = $this->infoboxInner($wikitext);
        if ($inner === null) {
            return null;
        }

        $fields = [];
        if (preg_match('/<gallery[^>]*>(.*?)<\/gallery>/is', $inner, $galleryMatch) === 1
            && preg_match('/([A-Za-z0-9][^|\n\]<>]*?\.(?:png|jpe?g|gif|webp))/i', $galleryMatch[1], $firstGalleryFile) === 1) {
            $fields['_gallery_image'] = trim($firstGalleryFile[1]);
        }

        $inner = preg_replace('/<gallery[^>]*>.*?<\/gallery>/is', '', $inner) ?? $inner;
        if (preg_match_all('/\|\s*([a-zA-Z0-9_\- ]+)\s*=\s*/', $inner, $matches, PREG_OFFSET_CAPTURE) < 1) {
            return $fields;
        }
        $starts = $matches[0];
        $keys = $matches[1];
        foreach ($keys as $index => $keyMatch) {
            $key = strtolower(str_replace([' ', '-'], '_', trim($keyMatch[0])));
            $valueStart = $starts[$index][1] + strlen($starts[$index][0]);
            $valueEnd = isset($starts[$index + 1]) ? $starts[$index + 1][1] : strlen($inner);
            $fields[$key] = trim(substr($inner, $valueStart, $valueEnd - $valueStart));
        }

        return $fields;
    }

    private function infoboxInner(string $wikitext): ?string
    {
        $needle = 'brainrot infobox';
        $pos = stripos($wikitext, $needle);
        if ($pos === false) {
            return null;
        }
        $head = substr($wikitext, 0, $pos + strlen($needle));
        $start = strrpos($head, '{{');
        if ($start === false) {
            return null;
        }

        return $this->balancedInner($wikitext, $start);
    }

    private function balancedInner(string $wikitext, int $start): ?string
    {
        $depth = 0;
        $length = strlen($wikitext);
        for ($i = $start; $i < $length - 1; $i++) {
            $pair = substr($wikitext, $i, 2);
            if ($pair === '{{') {
                $depth++;
                $i++;

                continue;
            }
            if ($pair === '}}') {
                $depth--;
                $i++;
                if ($depth === 0) {
                    return substr($wikitext, $start + 2, $i - 1 - ($start + 2));
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $fields
     */
    private function imageUrl(array $fields, int $timeout, string $pageTitle = ''): ?string
    {
        $candidates = $this->extractImageFileCandidates($fields, $pageTitle);

        foreach ($candidates as $file) {
            $title = str_starts_with(strtolower($file), 'file:') ? $file : 'File:'.$file;
            try {
                $data = $this->api([
                    'action' => 'query',
                    'titles' => $title,
                    'prop' => 'imageinfo',
                    'iiprop' => 'url',
                ], $timeout);
            } catch (\Throwable) {
                continue;
            }
            foreach ($data['query']['pages'] ?? [] as $page) {
                $url = $page['imageinfo'][0]['url'] ?? null;
                if (is_string($url) && $url !== '') {
                    return $url;
                }
            }
        }

        return null;
    }

    private function isPlaceholderImage(string $filename): bool
    {
        $base = strtolower(basename(str_replace('\\', '/', trim($filename))));
        $base = preg_replace('/^file:/i', '', $base) ?? $base;

        return in_array($base, self::PLACEHOLDER_IMAGES, true);
    }

    /**
     * @param  array<string, string>  $infobox
     * @param  list<string>  $categories
     */
    private function shouldExcludeItem(string $wikitext, array $infobox, array $categories): bool
    {
        foreach ($categories as $cat) {
            if (in_array(strtolower(trim($cat)), self::EXCLUDED_CATEGORIES, true)) {
                return true;
            }
        }

        if (preg_match('/\[\[\s*Category\s*:\s*(Upcoming(?:\s+Brainrots)?|Removed\s+(?:Brainrots|Content)|Hoaxes|Non-Cannon\s+Brainrots|Non-Brainrot\s+page)\s*(?:\||\])/iu', $wikitext) === 1) {
            return true;
        }

        $status = strtolower($this->cleanWiki($infobox['status'] ?? $infobox['in_game_status'] ?? ''));
        if ($status !== '' && preg_match('/\b(upcoming|scrapped|removed)\b/', $status) === 1) {
            return true;
        }

        if (preg_match('/\{\{\s*(?:Upcoming|Obtainment\s*\|\s*Upcoming\s*=)/iu', $wikitext) === 1) {
            return true;
        }

        return false;
    }

    /**
     * @param  array<string, string>  $infobox
     */
    private function extractObtainMethod(array $infobox, string $wikitext): ?string
    {
        $direct = $this->cleanWiki($infobox['obtained'] ?? $infobox['obtain'] ?? '');
        if ($direct !== '' && preg_match('/^(tba|n\/a|na|unknown|none|\?|-|—)$/iu', $direct) !== 1) {
            return $direct;
        }

        $statusRaw = $infobox['status'] ?? '';
        if ($statusRaw !== '' && preg_match('/\(([^()]+)\)/', $this->cleanWiki($statusRaw), $statusMatch) === 1) {
            $fromStatus = trim($statusMatch[1]);
            if ($fromStatus !== '' && preg_match('/^(tba|n\/a|na|unknown|none|\?|out of stock)$/iu', $fromStatus) !== 1) {
                return $fromStatus;
            }
        }

        if (preg_match('/\{\{\s*Obtainment\s*\|[^}]*?\bObtainment\s*=\s*([^|}]+)/is', $wikitext, $obMatch) === 1) {
            $rawBody = preg_replace('/^[#*:\s]+/m', '', $obMatch[1]) ?? $obMatch[1];
            $lines = array_values(array_filter(array_map(
                fn (string $line): string => trim($this->cleanWiki($line)),
                preg_split('/\r?\n/', $rawBody) ?: []
            )));
            if ($lines !== []) {
                $joined = implode('; ', array_slice($lines, 0, 2));
                $joined = preg_replace('/^(?:from\s+the\s+|from\s+|getting\s+from\s+|obtained\s+from\s+the\s+|obtained\s+from\s+)/iu', '', $joined) ?? $joined;
                $joined = rtrim(trim($joined), '.');
                if ($joined !== '' && strlen($joined) <= 180) {
                    return $joined;
                }
            }
        }

        return null;
    }

    private function rarityKey(string $raw): string
    {
        return SabCanonicalSlugs::normalizeWikiRarity($raw);
    }

    private function cleanWiki(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5);
        $value = preg_replace("/'{2,5}/", '', $value) ?? $value;
        $value = preg_replace('/\{\{\s*R\$\s*\|\s*([0-9,]+)\s*\}\}/iu', '$1 Robux', $value) ?? $value;
        $value = preg_replace('/\{\{\s*\$\/s\s*\|\s*([^|}]+)\s*\}\}/iu', '$$1/s', $value) ?? $value;
        $value = preg_replace('/\{\{\s*\$\s*\|\s*([^|}]+)\s*\}\}/iu', '$$1', $value) ?? $value;
        $value = preg_replace('/\[\[(?:[^\]|]*\|)?([^\]]*)\]\]/u', '$1', $value) ?? $value;
        $value = preg_replace('/\{\{[^{}]*\|([^|}]+)\}\}/u', '$1', $value) ?? $value;
        $value = preg_replace('/\{\{[^{}]+\}\}/u', ' ', $value) ?? $value;
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);

        return $value;
    }

    /**
     * @param  array<string, scalar|null>  $params
     * @return array<string, mixed>
     */
    private function api(array $params, int $timeout): array
    {
        $client = $this->fandomHttp ?? app(SabFandomHttpClient::class);
        $response = $client->getJson(
            self::API,
            $params + ['format' => 'json'],
            $timeout,
            [
                'User-Agent' => self::USER_AGENT,
                'Accept' => 'application/json',
            ],
        );

        if (! $response->successful()) {
            throw new \RuntimeException('Fandom HTTP '.$response->status());
        }
        $data = $response->json();
        if (! is_array($data)) {
            throw new \RuntimeException('Fandom returned a non-JSON body');
        }
        if (isset($data['error']['info'])) {
            throw new \RuntimeException((string) $data['error']['info']);
        }

        return $data;
    }

    private function pause(int $delayMs): void
    {
        if ($delayMs > 0) {
            usleep($delayMs * 1000);
        }
    }

    /**
     * @param  callable(string): void|null  $onProgress
     */
    private function progress(?callable $onProgress, string $message): void
    {
        if ($onProgress !== null) {
            $onProgress($message);
        }
    }
}
