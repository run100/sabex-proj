<?php

namespace App\Services\Seo;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoItemVariant;
use App\Models\SeoSite;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SabWikiMissingItemsService
{
    public const API = 'https://stealabrainrot.fandom.com/api.php';

    public const CATEGORY = 'Category:Listed_Brainrots';

    public const LUCKY_BLOCKS_CATEGORY = 'Category:Lucky_Blocks';

    private const USER_AGENT = 'sabexistcount-wiki-missing/1.0';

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
            if ($slug === '' || isset($seenSlugs[$slug])) {
                $alreadyPresent++;
                $this->pause($delayMs);

                continue;
            }

            $incomeRaw = $this->cleanWiki($infobox['income'] ?? '');
            $costRaw = $this->cleanWiki($infobox['cost'] ?? '');
            $rarityRaw = $this->cleanWiki($infobox['rarity'] ?? '');
            $statusRaw = $this->cleanWiki($infobox['status'] ?? '');
            $releaseRaw = $this->cleanWiki($infobox['release'] ?? '');
            $obtainMethod = $this->extractObtainMethod($infobox, $wikitext);
            $income = $this->parseAmount($incomeRaw);
            $cost = $this->parseAmount($costRaw);
            $rarity = $this->rarityKey($rarityRaw);
            $isLuckyBlock = str_contains(strtolower($name), 'lucky block') || trim((string) ($infobox['waittime'] ?? '')) !== '';

            if ($income === null && $cost === null && ! $isLuckyBlock) {
                $skippedNoInfobox[] = $name;
                $this->progress($onProgress, '[skip] '.$name.' has TBA cost and income');
                $this->pause($delayMs);

                continue;
            }

            $wikiUrl = 'https://stealabrainrot.fandom.com/wiki/'.rawurlencode(str_replace(' ', '_', $name));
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

            $fandomAttrs = [
                'source_url' => $wikiUrl,
                'income_raw' => $incomeRaw,
                'cost_raw' => $costRaw,
                'rarity_raw' => $rarityRaw,
                'obtain_raw' => $obtainMethod ?? '',
                'status_raw' => $statusRaw,
                'release_raw' => $releaseRaw,
                'note' => 'Income and cost come from the Fandom infobox. Trade value is not from rot.rocks.',
            ];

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

            $payload = [
                'seo_game_id' => $game->id,
                'slug' => $slug,
                'name' => $name,
                'rarity' => $rarity,
                'description' => null,
                'summary' => null,
                'is_listed' => true,
                'is_publish_html' => $shouldPublishHtml,
                'avg_coins_raw' => $income !== null ? (string) $income : '',
                'image_url' => $imageUrl ?? '',
                'local_image_url' => $localImage !== null ? ltrim($localImage, '/') : '',
                'attributes_json' => $attributesJson,
                'sort_order' => 0,
            ];
            foreach ([
                'source_page_url' => $wikiUrl,
                'wiki_page_url' => $wikiUrl,
                'wiki_page_title' => $name,
                'wiki_page_id' => $page['pageid'] ?? null,
                'wiki_page_status' => 'found',
                'wiki_checked_at' => now(),
            ] as $column => $value) {
                if (Schema::hasColumn('seo_items', $column)) {
                    $payload[$column] = $value;
                }
            }

            try {
                $item = SeoItem::query()->create($payload);
                SeoItemVariant::query()->create([
                    'seo_item_id' => $item->id,
                    'variant_key' => 'base',
                    'variant_name' => 'Base',
                    'variant_type' => 'base',
                    'mutation' => '',
                    'mutation_name' => '',
                    'trait' => '',
                    'trait_name' => '',
                    'multiplier' => 1,
                    'sort_order' => 0,
                ]);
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
            return $slug;
        }

        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $normalized);
        $fallback = strtolower(is_string($ascii) ? $ascii : $normalized);
        $fallback = preg_replace('/[^a-z0-9]+/', '-', $fallback) ?? '';

        return trim($fallback, '-');
    }

    public function parseAmount(string $raw): ?int
    {
        $raw = trim($raw);
        if ($raw === '' || preg_match('/^(tba|n\/a|na|unknown|none|\?|-|—)$/iu', $raw) === 1) {
            return null;
        }
        $cleaned = preg_replace('/^(?:r\$|\$|usd)\s*/iu', '', $raw) ?? $raw;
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

        foreach (array_values(array_unique($candidates)) as $file) {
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
            if ($fromStatus !== '' && preg_match('/^(tba|n\/a|na|unknown|none|\?)$/iu', $fromStatus) !== 1) {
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
        $key = SabRenderService::canonicalRarityKey($raw);
        $known = [
            'brainrot god',
            'legendary',
            'mythic',
            'uncommon',
            'secret',
            'epic',
            'rare',
            'common',
            'og',
            'christmas',
            'festive',
            'spooky',
            'admin',
            'taco',
            'honey',
        ];

        return in_array($key, $known, true) ? $key : '';
    }

    private function cleanWiki(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5);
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
        $response = Http::withHeaders([
            'User-Agent' => self::USER_AGENT,
            'Accept' => 'application/json',
        ])->timeout($timeout)->get(self::API, $params + ['format' => 'json']);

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
