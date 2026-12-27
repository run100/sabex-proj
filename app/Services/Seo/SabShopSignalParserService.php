<?php

namespace App\Services\Seo;

use App\Models\SeoItem;
use App\Models\SeoItemAlias;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SabShopSignalParserService
{
    /**
     * Historical rename and typo mappings to prevent cross-shop alias drift.
     *
     * @var array<string, string>
     */
    public const BUILTIN_SLUG_ALIASES = [
        'rock-and-kevin' => 'bravestone-and-mouse',
        'jack-and-karen' => 'professor-and-ruby',
        'liril-laril' => 'lirili-larila',
        'cornetto-morsetto' => 'conetto-morsetto',
        'noo-my-examine' => 'noo-my-examen',
        'yess-my-examine' => 'yess-my-examen',
        'vampira-cappuccina' => 'vampira-cappucina',
        'trenoturbo-axolotrico-9000' => 'trenotubo-axolotrico-9000',
        'beluga-beluga' => 'belula-beluga',
        'ganganzelli-turlala' => 'ganganzelli-trulala',
        'brunito-mars' => 'brunito-marsito',
        'burguro-and-fryuro-outdated' => 'burguro-and-fryuro',
        'brr-es-teh-patapim' => 'brr-es-teh-patipum',
        'christmasmamat' => 'chrismasmamat',
        'kerkerkar-kurkur' => 'karkerkar-kurkur',
        'nooo-my-present' => 'noo-my-present',
        'ombrello-topolini' => 'ombrello-topolino',
        'piccionetta-macchina' => 'piccionetta-machina',
    ];

    /**
     * Game-level income multipliers used to normalize mutated item income hints back to base income.
     *
     * @var array<string, float>
     */
    public const MUTATION_GAME_INCOME_MULTIPLIERS = [
        'Default' => 1.00,
        'Gold' => 1.25,
        'Diamond' => 1.50,
        'Bloodrot' => 2.00,
        'Candy' => 4.00,
        'Lava' => 6.00,
        'Galaxy' => 7.00,
        'Yin Yang' => 7.50,
        'Radioactive' => 8.50,
        'Cursed' => 9.00,
        'Divine' => 10.00,
        'Rainbow' => 10.00,
        'Cyber' => 11.00,
        'Phantom' => 12.00,
        'Crystal' => 13.00,
        'Eclipse' => 13.50,
        'Hacker' => 14.00,
    ];

    /**
     * Foreign Roblox games that share item names (such as Kitsune or Jolly Narwhal) with SAB.
     *
     * @var list<string>
     */
    private const FOREIGN_GAME_MARKERS = [
        'grow a garden',
        'grow-a-garden',
        'pet simulator',
        'pet-simulator',
        'ps99',
        'huge jolly narwhal',
        'huge kitsune',
        'murder mystery',
        'murder-mystery-2',
        'toilet tower defense',
        'toilet-tower-defense',
        'adopt me',
        'adopt-me',
        'blox fruits',
        'blox-fruits',
        'anime defenders',
        'anime-defenders',
        'fisch',
    ];

    public static function defaultSeedPath(): string
    {
        return base_path('resources/seo/sab/shop-signals-seed.json');
    }

    /**
     * @param  iterable<SeoItem>  $knownItems
     * @return array<string, array{
     *     shops: list<array<string, mixed>>,
     *     mutations: array<string, list<array<string, mixed>>>,
     *     note: string
     * }>
     */
    public function loadSeedSignals(?string $path = null, iterable $knownItems = []): array
    {
        $seedPath = $path !== null && trim($path) !== '' ? $path : self::defaultSeedPath();
        if (! is_file($seedPath) || ! is_readable($seedPath)) {
            return [];
        }

        return $this->parseFile($seedPath, $knownItems)['grouped'];
    }

    /**
     * @param  iterable<SeoItem>  $knownItems
     * @return array{
     *     accepted: list<array<string, mixed>>,
     *     rejected: list<array{raw: mixed, reason: string}>,
     *     grouped: array<string, array{
     *         shops: list<array<string, mixed>>,
     *         mutations: array<string, list<array<string, mixed>>>,
     *         note: string
     *     }>
     * }
     */
    public function parseFile(string $path, iterable $knownItems = []): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new \InvalidArgumentException('Shop signals file is not readable: '.$path);
        }

        $content = (string) File::get($path);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $format = match ($ext) {
            'csv' => 'csv',
            'html', 'htm' => $this->detectHtmlShopFormat($content),
            default => 'json',
        };

        return $this->parsePayload($content, $format, $knownItems);
    }

    /**
     * @param  string|array<int|string, mixed>  $payload
     * @param  iterable<SeoItem>  $knownItems
     * @return array{
     *     accepted: list<array<string, mixed>>,
     *     rejected: list<array{raw: mixed, reason: string}>,
     *     grouped: array<string, array{
     *         shops: list<array<string, mixed>>,
     *         mutations: array<string, list<array<string, mixed>>>,
     *         note: string
     *     }>
     * }
     */
    public function parsePayload(string|array $payload, ?string $format = null, iterable $knownItems = []): array
    {
        $catalog = $this->buildItemCatalog($knownItems);

        if (is_array($payload)) {
            $rawRows = $this->normalizeArrayPayload($payload);

            return $this->validateAndGroup($rawRows, $catalog);
        }

        $trimmed = trim($payload);
        if ($trimmed === '') {
            return ['accepted' => [], 'rejected' => [], 'grouped' => []];
        }

        $resolvedFormat = $format ?? $this->detectStringFormat($trimmed);
        $rawRows = match ($resolvedFormat) {
            'csv' => $this->extractCsvRows($trimmed),
            'bloxboom_html' => $this->extractBloxBoomHtmlRows($trimmed),
            'lolga_html' => $this->extractLolgaHtmlRows($trimmed),
            default => $this->extractJsonRows($trimmed),
        };

        return $this->validateAndGroup($rawRows, $catalog);
    }

    public static function parseIncomeString(mixed $raw): ?float
    {
        if (is_int($raw) || is_float($raw)) {
            $val = (float) $raw;

            return $val > 0.0 ? $val : null;
        }

        $text = trim((string) $raw);
        if ($text === '') {
            return null;
        }

        if (preg_match('/\$?\s*([0-9]+(?:\.[0-9]+)?)\s*([KMBTkmbt])\s*(?:\/\s*s(?:ec)?)?\b/', $text, $m)) {
            $num = (float) $m[1];
            $mult = match (strtoupper($m[2])) {
                'K' => 1_000.0,
                'M' => 1_000_000.0,
                'B' => 1_000_000_000.0,
                'T' => 1_000_000_000_000.0,
                default => 1.0,
            };

            return $num * $mult;
        }

        if (preg_match('/^[0-9][0-9,]*(?:\.[0-9]+)?$/', $text)) {
            $num = (float) str_replace(',', '', $text);

            return $num > 0.0 ? $num : null;
        }

        return null;
    }

    public static function normalizeMutationName(?string $raw): string
    {
        $clean = trim((string) $raw);
        if ($clean === '') {
            return 'Default';
        }

        $lower = strtolower($clean);
        if (in_array($lower, ['default', 'base', 'normal', 'original', 'none'], true)) {
            return 'Default';
        }
        if ($lower === 'divine-pets') {
            return 'Divine';
        }
        if ($lower === 'galaxy-1') {
            return 'Galaxy';
        }

        foreach (array_keys(self::MUTATION_GAME_INCOME_MULTIPLIERS) as $canonical) {
            if (strtolower($canonical) === $lower || Str::slug($canonical) === Str::slug($clean)) {
                return $canonical;
            }
        }

        return $clean;
    }

    public function resolveCanonicalSlug(string $rawSlugOrName, array $catalog = []): string
    {
        $candidate = Str::slug(trim($rawSlugOrName));
        if ($candidate === '') {
            return '';
        }

        if (isset(self::BUILTIN_SLUG_ALIASES[$candidate])) {
            return self::BUILTIN_SLUG_ALIASES[$candidate];
        }

        if (isset($catalog['aliases'][$candidate])) {
            return $catalog['aliases'][$candidate];
        }

        return $candidate;
    }

    private function detectHtmlShopFormat(string $content): string
    {
        if (str_contains($content, '__next_f.push') || str_contains($content, 'bloxboom')) {
            return 'bloxboom_html';
        }

        return 'lolga_html';
    }

    private function detectStringFormat(string $trimmed): string
    {
        if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
            return 'json';
        }
        if (str_contains($trimmed, '<html') || str_contains($trimmed, '<script') || str_contains($trimmed, '<!DOCTYPE')) {
            return $this->detectHtmlShopFormat($trimmed);
        }

        return 'csv';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function extractJsonRows(string $json): array
    {
        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            throw new \InvalidArgumentException('Invalid JSON shop signals payload.');
        }

        return $this->normalizeArrayPayload($decoded);
    }

    /**
     * @param  array<int|string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private function normalizeArrayPayload(array $payload): array
    {
        if (isset($payload['signals']) && is_array($payload['signals'])) {
            return $this->normalizeArrayPayload($payload['signals']);
        }
        if (isset($payload['market_signals']) && is_array($payload['market_signals'])) {
            return $this->normalizeArrayPayload($payload['market_signals']);
        }

        $rows = [];
        foreach ($payload as $key => $entry) {
            if (! is_array($entry)) {
                continue;
            }

            if (isset($entry['shops']) && is_array($entry['shops'])) {
                $slugHint = is_string($key) && ! is_numeric($key)
                    ? $key
                    : (string) ($entry['item_slug'] ?? $entry['slug'] ?? $entry['alias_name'] ?? '');
                $note = (string) ($entry['note'] ?? '');
                foreach ($entry['shops'] as $shopRow) {
                    if (! is_array($shopRow)) {
                        continue;
                    }
                    $rows[] = array_merge($shopRow, [
                        'item_slug' => $shopRow['item_slug'] ?? $slugHint,
                        'note' => $shopRow['note'] ?? $note,
                    ]);
                }

                continue;
            }

            $rows[] = $entry;
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function extractCsvRows(string $csv): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($csv)) ?: [];
        $lines = array_values(array_filter($lines, static fn (string $line): bool => trim($line) !== ''));
        if (count($lines) < 2) {
            return [];
        }

        $headers = array_map(
            static fn ($col): string => strtolower(trim((string) $col)),
            str_getcsv((string) array_shift($lines))
        );

        $rows = [];
        foreach ($lines as $line) {
            $values = str_getcsv($line);
            $assoc = [];
            foreach ($headers as $idx => $header) {
                if ($header === '') {
                    continue;
                }
                $assoc[$header] = isset($values[$idx]) ? trim((string) $values[$idx]) : '';
            }
            if ($assoc !== []) {
                $rows[] = $assoc;
            }
        }

        return $rows;
    }

    /**
     * Parse BloxBoom Next.js RSC stream (`self.__next_f.push`) or inline SAB Shopify products JSON.
     *
     * @return list<array<string, mixed>>
     */
    private function extractBloxBoomHtmlRows(string $html): array
    {
        $streams = [];
        if (preg_match_all('/self\.__next_f\.push\(\[\d+,\s*("(?:[^"\\\\]|\\\\.)*")\]\)/s', $html, $matches)) {
            foreach ($matches[1] as $quoted) {
                $decoded = json_decode($quoted, true);
                if (is_string($decoded)) {
                    $streams[] = $decoded;
                }
            }
        }
        if ($streams === []) {
            $streams[] = $html;
        }

        $products = [];
        foreach ($streams as $chunk) {
            foreach ($this->extractSabArrayFromStream($chunk) as $product) {
                $products[] = $product;
            }
        }

        $rows = [];
        foreach ($products as $product) {
            if (! is_array($product)) {
                continue;
            }
            $collections = $this->bloxBoomCollectionTitles($product);
            $isSabCollection = (bool) ($product['_from_sab_key'] ?? false);
            $hasForeignCollection = false;
            foreach ($collections as $colTitle) {
                $colLow = strtolower($colTitle);
                if ($colLow === 'steal a brainrot') {
                    $isSabCollection = true;
                }
                if ($this->containsForeignGameMarker($colLow)) {
                    $hasForeignCollection = true;
                }
            }
            if (! $isSabCollection || $hasForeignCollection) {
                continue;
            }

            $title = trim((string) ($product['title'] ?? ''));
            if ($title === '' || preg_match('/\b(bundle|pack)\b|\+/i', $title)) {
                continue;
            }

            [$baseName, $mutation, $incomeHint] = $this->parseBloxBoomTitleAndCollections($title, $collections);
            $price = data_get($product, 'priceRange.minVariantPrice.amount')
                ?? data_get($product, 'variants.edges.0.node.price.amount');
            if (! is_numeric($price) || (float) $price <= 0) {
                continue;
            }
            $compareAt = data_get($product, 'compareAtPriceRange.minVariantPrice.amount');
            $available = (bool) ($product['availableForSale'] ?? data_get($product, 'variants.edges.0.node.availableForSale', true));

            $rows[] = [
                'shop' => 'bloxboom',
                'alias_name' => $baseName,
                'item_slug' => Str::slug($baseName),
                'mutation' => $mutation,
                'price_usd' => (float) $price,
                'compare_at_usd' => is_numeric($compareAt) ? (float) $compareAt : null,
                'in_stock' => $available,
                'income' => $incomeHint,
                'game' => 'steal-a-brainrot',
                'observed_at' => $product['updatedAt'] ?? null,
                'raw_title' => $title,
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function extractSabArrayFromStream(string $chunk): array
    {
        $found = [];

        $offset = 0;
        while (($pos = strpos($chunk, '"steal-a-brainrot":[', $offset)) !== false) {
            $arrayStart = $pos + strlen('"steal-a-brainrot":');
            $jsonSlice = $this->extractBalancedBrackets($chunk, $arrayStart, '[', ']');
            if ($jsonSlice !== null) {
                $decoded = json_decode($jsonSlice, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $prod) {
                        if (is_array($prod)) {
                            $prod['_from_sab_key'] = true;
                            $found[] = $prod;
                        }
                    }
                }
            }
            $offset = $arrayStart + 1;
        }

        if ($found !== []) {
            return $found;
        }

        $prodOffset = 0;
        while (($pPos = strpos($chunk, '"gid://shopify/Product/', $prodOffset)) !== false) {
            $objStart = strrpos(substr($chunk, 0, $pPos), '{');
            if ($objStart !== false) {
                $objSlice = $this->extractBalancedBrackets($chunk, $objStart, '{', '}');
                if ($objSlice !== null) {
                    $decoded = json_decode($objSlice, true);
                    if (is_array($decoded) && isset($decoded['title'])) {
                        $found[] = $decoded;
                    }
                }
            }
            $prodOffset = $pPos + 22;
        }

        return $found;
    }

    private function extractBalancedBrackets(string $text, int $start, string $openChar, string $closeChar): ?string
    {
        $len = strlen($text);
        if ($start < 0 || $start >= $len || $text[$start] !== $openChar) {
            return null;
        }

        $depth = 0;
        $inString = false;
        $escaped = false;

        for ($i = $start; $i < $len; $i++) {
            $ch = $text[$i];
            if ($inString) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($ch === '\\') {
                    $escaped = true;
                } elseif ($ch === '"') {
                    $inString = false;
                }

                continue;
            }

            if ($ch === '"') {
                $inString = true;
            } elseif ($ch === $openChar) {
                $depth++;
            } elseif ($ch === $closeChar) {
                $depth--;
                if ($depth === 0) {
                    return substr($text, $start, $i - $start + 1);
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $product
     * @return list<string>
     */
    private function bloxBoomCollectionTitles(array $product): array
    {
        $titles = [];
        $edges = data_get($product, 'collections.edges', []);
        if (! is_array($edges)) {
            return [];
        }
        foreach ($edges as $edge) {
            $title = trim((string) data_get($edge, 'node.title', ''));
            if ($title !== '') {
                $titles[] = $title;
            }
        }

        return $titles;
    }

    /**
     * @param  list<string>  $collections
     * @return array{0: string, 1: string, 2: ?float}
     */
    private function parseBloxBoomTitleAndCollections(string $title, array $collections): array
    {
        $working = trim($title);
        $incomeHint = null;

        if (preg_match('/\(\s*\$?\s*([0-9]+(?:\.[0-9]+)?\s*[KMBTkmbt]\s*\/\s*s)\s*\)/i', $working, $m)) {
            $incomeHint = self::parseIncomeString($m[1]);
            $working = trim(str_replace($m[0], '', $working));
        }

        $mutation = 'Default';
        foreach ($collections as $colTitle) {
            $normalized = self::normalizeMutationName($colTitle);
            if ($normalized !== 'Default' && isset(self::MUTATION_GAME_INCOME_MULTIPLIERS[$normalized])) {
                $mutation = $normalized;
                break;
            }
        }

        if (preg_match('/\(\s*([A-Za-z][A-Za-z\s\-]+)\s*\)$/', $working, $m)) {
            $candidateMut = self::normalizeMutationName($m[1]);
            if ($candidateMut === 'Default' || isset(self::MUTATION_GAME_INCOME_MULTIPLIERS[$candidateMut])) {
                $mutation = $candidateMut;
                $working = trim(substr($working, 0, -strlen($m[0])));
            }
        }

        return [trim($working), $mutation, $incomeHint];
    }

    /**
     * Parse LOLGA Schema.org Product + Offer / AggregateOffer JSON-LD blocks.
     *
     * @return list<array<string, mixed>>
     */
    private function extractLolgaHtmlRows(string $html): array
    {
        if (! preg_match_all('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $matches)) {
            return [];
        }

        $rows = [];
        foreach ($matches[1] as $rawJson) {
            $decoded = json_decode(trim($rawJson), true);
            if (! is_array($decoded)) {
                continue;
            }
            $nodes = isset($decoded['@type']) ? [$decoded] : (isset($decoded['@graph']) && is_array($decoded['@graph']) ? $decoded['@graph'] : $decoded);
            foreach ($nodes as $node) {
                if (! is_array($node)) {
                    continue;
                }
                $type = strtolower((string) ($node['@type'] ?? ''));
                if ($type !== 'product') {
                    continue;
                }

                $productName = trim((string) ($node['name'] ?? ''));
                $productUrl = trim((string) ($node['url'] ?? data_get($node, 'offers.url', '')));
                $category = trim((string) ($node['category'] ?? ''));
                $contextBlob = strtolower($productName.' '.$productUrl.' '.$category);
                if ($this->containsForeignGameMarker($contextBlob)) {
                    continue;
                }

                $offersBlock = $node['offers'] ?? null;
                if (! is_array($offersBlock)) {
                    continue;
                }

                $offerList = [];
                if (isset($offersBlock['offers']) && is_array($offersBlock['offers'])) {
                    $offerList = $offersBlock['offers'];
                } elseif (isset($offersBlock[0]) && is_array($offersBlock[0])) {
                    $offerList = $offersBlock;
                } else {
                    $offerList = [$offersBlock];
                }

                foreach ($offerList as $offer) {
                    if (! is_array($offer)) {
                        continue;
                    }
                    $price = $offer['price'] ?? $offer['lowPrice'] ?? null;
                    if (! is_numeric($price) || (float) $price <= 0) {
                        continue;
                    }
                    $availability = strtolower((string) ($offer['availability'] ?? 'InStock'));
                    $inStock = ! str_contains($availability, 'outofstock')
                        && ! str_contains($availability, 'soldout')
                        && ! str_contains($availability, 'discontinued');

                    $offerName = trim((string) ($offer['name'] ?? $productName));
                    [$baseName, $mutation, $incomeHint] = $this->parseLolgaOfferTitle($productName, $offerName);
                    if ($baseName === '') {
                        continue;
                    }

                    $rows[] = [
                        'shop' => 'lolga',
                        'alias_name' => $baseName,
                        'item_slug' => Str::slug($baseName),
                        'mutation' => $mutation,
                        'price_usd' => (float) $price,
                        'in_stock' => $inStock,
                        'income' => $incomeHint,
                        'game' => $productUrl !== '' ? $productUrl : $category,
                        'raw_title' => $offerName,
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * @return array{0: string, 1: string, 2: ?float}
     */
    private function parseLolgaOfferTitle(string $productName, string $offerName): array
    {
        $combined = trim($offerName !== '' ? $offerName : $productName);
        $combined = preg_replace('/\s*-\s*Steal\s+a\s+Brainrot.*$/i', '', $combined) ?? $combined;

        $incomeHint = null;
        if (! preg_match('/[0-9.]+\s*[KMBT]\s*\/\s*S\s*-\s*[0-9.]+\s*[KMBT]\s*\/\s*S/i', $combined)
            && preg_match('/\(?\$?\s*([0-9]+(?:\.[0-9]+)?\s*[KMBTkmbt]\s*\/\s*s)\)?/i', $combined, $m)) {
            $incomeHint = self::parseIncomeString($m[1]);
            $combined = trim(str_replace($m[0], '', $combined));
        } else {
            $combined = trim((string) preg_replace('/\(?[0-9.]+\s*[KMBT]\s*\/\s*S\s*-\s*[0-9.]+\s*[KMBT]\s*\/\s*S\)?/i', '', $combined));
        }

        $mutation = 'Default';
        foreach (array_keys(self::MUTATION_GAME_INCOME_MULTIPLIERS) as $canonicalMut) {
            if ($canonicalMut === 'Default') {
                continue;
            }
            $pattern = '/(?:\(\s*'.preg_quote($canonicalMut, '/').'\s*\)|\s+-\s+'.preg_quote($canonicalMut, '/').'$|\s+'.preg_quote($canonicalMut, '/').'$)/i';
            if (preg_match($pattern, $combined)) {
                $mutation = $canonicalMut;
                $combined = trim((string) preg_replace($pattern, '', $combined));
                break;
            }
        }

        $baseName = trim($combined, " \t\n\r\0\x0B-–—");
        if ($baseName === '' && $productName !== '') {
            $baseName = trim((string) preg_replace('/\s*-\s*Steal\s+a\s+Brainrot.*$/i', '', $productName));
        }

        return [$baseName, $mutation, $incomeHint];
    }

    /**
     * @param  iterable<SeoItem>  $knownItems
     * @return array{
     *     items: array<string, array{slug: string, base_income: ?float, is_dlc: bool, live_val: ?float}>,
     *     aliases: array<string, string>
     * }
     */
    private function buildItemCatalog(iterable $knownItems): array
    {
        $itemsMap = [];
        $aliasesMap = self::BUILTIN_SLUG_ALIASES;

        $itemsList = [];
        foreach ($knownItems as $item) {
            if ($item instanceof SeoItem) {
                $itemsList[] = $item;
            }
        }

        if ($itemsList === [] && Schema::hasTable('seo_items')) {
            $with = [];
            if (Schema::hasTable('seo_item_variants') && Schema::hasTable('seo_item_current_values')) {
                $with[] = 'variants.currentValues.source';
            }
            if (Schema::hasTable('seo_item_aliases')) {
                $with[] = 'aliases';
            }
            $itemsList = SeoItem::query()->with($with)->get()->all();
        }

        foreach ($itemsList as $item) {
            $slug = (string) $item->slug;
            $rot = is_array(data_get($item->attributes_json, 'rot_rocks')) ? data_get($item->attributes_json, 'rot_rocks') : [];
            $baseIncome = isset($rot['base_income']) && is_numeric($rot['base_income'])
                ? (float) $rot['base_income']
                : self::parseIncomeString($item->avg_coins_raw);
            $obtain = strtolower((string) (
                data_get($item->attributes_json, 'manual_update.obtain_method')
                ?: data_get($item->attributes_json, 'fandom.obtain_raw')
                ?: ''
            ));
            $isDlc = (bool) preg_match('/\b(dlc|merch|merchandise|plush)\b/i', $obtain);

            $liveVal = isset($rot['robux_value']) && is_numeric($rot['robux_value']) ? (float) $rot['robux_value'] : null;
            if ($item->relationLoaded('variants')) {
                $baseVar = $item->variants->firstWhere('variant_key', 'base')
                    ?? $item->variants->firstWhere('variant_type', 'base');
                if ($baseVar && $baseVar->relationLoaded('currentValues')) {
                    $cv = $baseVar->currentValues
                        ->filter(static fn ($v): bool => $v->value_normalized !== null && (float) $v->value_normalized > 0)
                        ->sortByDesc(static fn ($v): int => (int) ($v->source?->priority ?? 0))
                        ->first();
                    if ($cv !== null) {
                        $liveVal = (float) $cv->value_normalized;
                    }
                }
            }

            $itemsMap[$slug] = [
                'slug' => $slug,
                'base_income' => $baseIncome,
                'is_dlc' => $isDlc,
                'live_val' => $liveVal,
            ];

            $nameSlug = Str::slug((string) $item->name);
            if ($nameSlug !== '' && ! isset($aliasesMap[$nameSlug])) {
                $aliasesMap[$nameSlug] = $slug;
            }

            if ($item->relationLoaded('aliases')) {
                foreach ($item->aliases as $aliasRow) {
                    $aSlug = Str::slug((string) $aliasRow->alias_name);
                    if ($aSlug !== '') {
                        $aliasesMap[$aSlug] = $slug;
                    }
                }
            }
        }

        if ($itemsList !== [] && Schema::hasTable('seo_item_aliases')) {
            $slugById = [];
            foreach ($itemsList as $item) {
                $slugById[(int) $item->id] = (string) $item->slug;
            }
            foreach (SeoItemAlias::query()->get(['seo_item_id', 'alias_name']) as $aliasRow) {
                $targetSlug = $slugById[(int) $aliasRow->seo_item_id] ?? null;
                $aSlug = Str::slug((string) $aliasRow->alias_name);
                if ($targetSlug !== null && $aSlug !== '') {
                    $aliasesMap[$aSlug] = $targetSlug;
                }
            }
        }

        return [
            'items' => $itemsMap,
            'aliases' => $aliasesMap,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rawRows
     * @param  array{
     *     items: array<string, array{slug: string, base_income: ?float, is_dlc: bool, live_val: ?float}>,
     *     aliases: array<string, string>
     * }  $catalog
     * @return array{
     *     accepted: list<array<string, mixed>>,
     *     rejected: list<array{raw: mixed, reason: string}>,
     *     grouped: array<string, array{
     *         shops: list<array<string, mixed>>,
     *         mutations: array<string, list<array<string, mixed>>>,
     *         note: string
     *     }>
     * }
     */
    private function validateAndGroup(array $rawRows, array $catalog): array
    {
        $accepted = [];
        $rejected = [];
        $grouped = [];

        foreach ($rawRows as $raw) {
            if (! is_array($raw)) {
                $rejected[] = ['raw' => $raw, 'reason' => 'invalid_row_type'];

                continue;
            }

            $gameContext = strtolower(trim(implode(' ', array_filter([
                (string) ($raw['game'] ?? ''),
                (string) ($raw['game_scope'] ?? ''),
                (string) ($raw['url'] ?? ''),
                (string) ($raw['collection'] ?? ''),
                (string) ($raw['raw_title'] ?? ''),
                (string) ($raw['alias_name'] ?? ''),
            ]))));
            if ($this->containsForeignGameMarker($gameContext)) {
                $rejected[] = ['raw' => $raw, 'reason' => 'foreign_game_scope'];

                continue;
            }

            $rawIdentifier = trim((string) ($raw['item_slug'] ?? $raw['slug'] ?? $raw['alias_name'] ?? $raw['name'] ?? $raw['title'] ?? ''));
            $canonicalSlug = $this->resolveCanonicalSlug($rawIdentifier, $catalog);
            if ($canonicalSlug === '') {
                $rejected[] = ['raw' => $raw, 'reason' => 'missing_item_identifier'];

                continue;
            }

            if ($catalog['items'] !== [] && ! isset($catalog['items'][$canonicalSlug])) {
                $rejected[] = ['raw' => $raw, 'reason' => 'unknown_item_slug:'.$canonicalSlug];

                continue;
            }

            $rawUsd = $raw['usd'] ?? $raw['price_usd'] ?? $raw['floor_ask_usd'] ?? $raw['price'] ?? null;
            if (! is_numeric($rawUsd) || (float) $rawUsd <= 0.0) {
                $rejected[] = ['raw' => $raw, 'reason' => 'invalid_usd_price'];

                continue;
            }
            $usd = round((float) $rawUsd, 4);

            $mutation = self::normalizeMutationName((string) ($raw['mutation'] ?? 'Default'));
            $incomeHint = self::parseIncomeString($raw['income'] ?? $raw['income_hint'] ?? null);

            $knownMeta = $catalog['items'][$canonicalSlug] ?? null;
            if ($knownMeta !== null) {
                if ($incomeHint !== null && $knownMeta['base_income'] !== null && $knownMeta['base_income'] > 0.0) {
                    $mutIncomeMult = self::MUTATION_GAME_INCOME_MULTIPLIERS[$mutation] ?? 1.0;
                    $normalizedBaseHint = $incomeHint / max(1.0, $mutIncomeMult);
                    $relDiff = abs($normalizedBaseHint - $knownMeta['base_income']) / $knownMeta['base_income'];
                    if ($relDiff > 0.15) {
                        $rejected[] = ['raw' => $raw, 'reason' => 'income_mismatch'];

                        continue;
                    }
                }

                if ($mutation === 'Default' && $knownMeta['is_dlc'] && $usd < 20.0 && empty($raw['allow_low_dlc'])) {
                    $rejected[] = ['raw' => $raw, 'reason' => 'suspected_cross_game_low_price'];

                    continue;
                }

                if ($mutation === 'Default' && $knownMeta['live_val'] !== null && $knownMeta['live_val'] >= 5000.0 && ($usd * 100.0) < 0.08 * $knownMeta['live_val']) {
                    $rejected[] = ['raw' => $raw, 'reason' => 'extreme_low_outlier'];

                    continue;
                }
            }

            $shop = $this->normalizeShopKey((string) ($raw['shop'] ?? 'p2p'));
            $inStock = $this->parseBool($raw['in_stock'] ?? true, true);
            $stockCount = isset($raw['stock_count']) && $raw['stock_count'] !== ''
                ? (int) $raw['stock_count']
                : (isset($raw['active_offers_count']) && $raw['active_offers_count'] !== '' ? (int) $raw['active_offers_count'] : null);
            if ($stockCount !== null && $stockCount === 0 && ! array_key_exists('in_stock', $raw)) {
                $inStock = false;
            }

            $lowStock = $this->parseBool(
                $raw['low_stock'] ?? null,
                $stockCount !== null && $stockCount > 0 && $stockCount <= 2
            );
            $outDays = isset($raw['out_days']) && $raw['out_days'] !== ''
                ? max(0, (int) $raw['out_days'])
                : (! $inStock ? 1 : 0);
            $staleDays = isset($raw['stale_days']) && $raw['stale_days'] !== ''
                ? max(0, (int) $raw['stale_days'])
                : 0;
            $discountEff = isset($raw['discount_eff']) && $raw['discount_eff'] !== ''
                ? max(0.0, min(1.0, (float) $raw['discount_eff']))
                : 0.0;

            $sold24h = isset($raw['sold_count_24h']) && $raw['sold_count_24h'] !== ''
                ? max(0, (int) $raw['sold_count_24h'])
                : null;
            $sold7d = isset($raw['sold_7d']) && $raw['sold_7d'] !== ''
                ? max(0, (int) $raw['sold_7d'])
                : ($sold24h !== null ? $sold24h * 3 : 0);

            $compareAtUsd = isset($raw['compare_at_usd']) && is_numeric($raw['compare_at_usd'])
                ? round((float) $raw['compare_at_usd'], 4)
                : null;
            $note = trim((string) ($raw['note'] ?? ''));

            $normalized = [
                'item_slug' => $canonicalSlug,
                'alias_name' => trim((string) ($raw['alias_name'] ?? $rawIdentifier)),
                'mutation' => $mutation,
                'shop' => $shop,
                'usd' => $usd,
                'compare_at_usd' => $compareAtUsd,
                'in_stock' => $inStock,
                'out_days' => $outDays,
                'low_stock' => $lowStock,
                'stock_count' => $stockCount,
                'stale_days' => $staleDays,
                'discount_eff' => $discountEff,
                'sold_7d' => $sold7d,
                'sold_count_24h' => $sold24h,
                'income_hint' => $incomeHint,
                'observed_at' => isset($raw['observed_at']) && trim((string) $raw['observed_at']) !== ''
                    ? trim((string) $raw['observed_at'])
                    : null,
                'note' => $note,
            ];

            $accepted[] = $normalized;

            $grouped[$canonicalSlug] ??= [
                'shops' => [],
                'mutations' => [],
                'note' => '',
            ];
            if ($mutation === 'Default') {
                $grouped[$canonicalSlug]['shops'][] = $normalized;
                if ($note !== '' && $grouped[$canonicalSlug]['note'] === '') {
                    $grouped[$canonicalSlug]['note'] = $note;
                }
            } else {
                $grouped[$canonicalSlug]['mutations'][$mutation] ??= [];
                $grouped[$canonicalSlug]['mutations'][$mutation][] = $normalized;
            }
        }

        return [
            'accepted' => $accepted,
            'rejected' => $rejected,
            'grouped' => $grouped,
        ];
    }

    private function containsForeignGameMarker(string $lowerText): bool
    {
        if ($lowerText === '') {
            return false;
        }

        foreach (self::FOREIGN_GAME_MARKERS as $marker) {
            if (str_contains($lowerText, $marker)) {
                return true;
            }
        }

        return (bool) preg_match('/\b(mm2|ttd|gag)\b/i', $lowerText);
    }

    private function normalizeShopKey(string $shop): string
    {
        $clean = strtolower(trim($shop));
        if ($clean === '') {
            return 'p2p';
        }
        if (str_contains($clean, 'lolga')) {
            return 'lolga';
        }
        if (str_contains($clean, 'bloxboom')) {
            return 'bloxboom';
        }
        if (in_array($clean, ['eldorado', 'gameflip', 'starpets', 'funpay', 'p2p', 'own'], true)) {
            return $clean;
        }

        return $clean;
    }

    private function parseBool(mixed $raw, bool $default): bool
    {
        if (is_bool($raw)) {
            return $raw;
        }
        if ($raw === null || $raw === '') {
            return $default;
        }
        $str = strtolower(trim((string) $raw));
        if (in_array($str, ['1', 'true', 'yes', 'y', 'instock', 'in_stock'], true)) {
            return true;
        }
        if (in_array($str, ['0', 'false', 'no', 'n', 'outofstock', 'out_of_stock', 'soldout', 'sold_out'], true)) {
            return false;
        }

        return $default;
    }
}
