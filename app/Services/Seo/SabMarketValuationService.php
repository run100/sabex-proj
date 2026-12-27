<?php

namespace App\Services\Seo;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoItemCurrentValue;
use App\Models\SeoItemObservation;
use App\Models\SeoItemVariant;
use App\Models\SeoValueSource;
use App\Models\TradeListing;
use App\Models\TradeListingItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SabMarketValuationService
{
    public const SOURCE_MANUAL_OVERRIDE = 'manual-override';

    public const SOURCE_MARKET_MODEL = 'sabex-market-model';

    public const SOURCE_ROT_ROCKS = 'rot-rocks-calculator';

    public const SOURCE_MOONVALUES = 'moonvalues';

    public const PRIORITY_MANUAL_OVERRIDE = 100;

    public const PRIORITY_MARKET_MODEL = 90;

    public const PRIORITY_ROT_ROCKS = 80;

    public const VALUE_SOURCE_PRIORITY = [
        self::SOURCE_MANUAL_OVERRIDE,
        self::SOURCE_MARKET_MODEL,
        self::SOURCE_ROT_ROCKS,
        self::SOURCE_MOONVALUES,
    ];

    /**
     * Duplicate typo slugs, non-character gear/skins, and empty shell slugs excluded from valuation.
     *
     * @var list<string>
     */
    public const P0_EXCLUDED_SLUGS = [
        'liril-laril', 'cornetto-morsetto', 'noo-my-examine', 'yess-my-examine',
        'vampira-cappuccina', 'trenoturbo-axolotrico-9000', 'beluga-beluga',
        'ganganzelli-turlala', 'brunito-mars', 'burguro-and-fryuro-outdated',
        'brr-es-teh-patapim', 'christmasmamat', 'kerkerkar-kurkur',
        'nooo-my-present', 'ombrello-topolini', 'piccionetta-macchina',
        'flying-bee', 'bee-emperor-base', 'los-losers', 'noo-my-eggs-egg',
        'aura-farm-boat', 'chillin-clover', 'chillin-pickle', 'hokka-horloge',
        'ice-dragon', 'lostototocitos', 'smurf-cat', 'vampiro-quesadillo',
    ];

    /**
     * Empirically calibrated median Robux valuation multipliers across 3,390 catalog variants.
     *
     * @var array<string, float>
     */
    public const MUTATION_VALUE_MULTIPLIERS = [
        'Default' => 1.00,
        'Gold' => 1.10,
        'Diamond' => 1.20,
        'Cyber' => 3.98,
        'Yin Yang' => 4.20,
        'Rainbow' => 4.60,
        'Lava' => 4.65,
        'Radioactive' => 4.67,
        'Galaxy' => 5.16,
        'Candy' => 5.56,
        'Divine' => 5.76,
        'Cursed' => 6.00,
        'Phantom' => 6.30,
        'Crystal' => 6.65,
        'Bloodrot' => 6.71,
        'Eclipse' => 6.85,
        'Hacker' => 7.00,
    ];

    /**
     * Canonical 16 non-Default mutations matching storage/app/calc/sab/meta.json.
     *
     * @var list<array{name: string, slug: string, game_multiplier: float, image: string}>
     */
    public const STANDARD_MUTATIONS = [
        ['name' => 'Gold', 'slug' => 'gold', 'game_multiplier' => 1.25, 'image' => '/uploads/images/sab/calculator/mutations/gold.webp'],
        ['name' => 'Diamond', 'slug' => 'diamond', 'game_multiplier' => 1.50, 'image' => '/uploads/images/sab/calculator/mutations/diamond.webp'],
        ['name' => 'Bloodrot', 'slug' => 'bloodrot', 'game_multiplier' => 2.00, 'image' => '/uploads/images/sab/calculator/mutations/bloodrot.webp'],
        ['name' => 'Candy', 'slug' => 'candy', 'game_multiplier' => 4.00, 'image' => '/uploads/images/sab/calculator/mutations/candy.webp'],
        ['name' => 'Lava', 'slug' => 'lava', 'game_multiplier' => 6.00, 'image' => '/uploads/images/sab/calculator/mutations/lava.webp'],
        ['name' => 'Galaxy', 'slug' => 'galaxy', 'game_multiplier' => 7.00, 'image' => '/uploads/images/sab/calculator/mutations/galaxy.webp'],
        ['name' => 'Yin Yang', 'slug' => 'yin-yang', 'game_multiplier' => 7.50, 'image' => '/uploads/images/sab/calculator/mutations/yin-yang.webp'],
        ['name' => 'Radioactive', 'slug' => 'radioactive', 'game_multiplier' => 8.50, 'image' => '/uploads/images/sab/calculator/mutations/radioactive.webp'],
        ['name' => 'Cursed', 'slug' => 'cursed', 'game_multiplier' => 9.00, 'image' => '/uploads/images/sab/calculator/mutations/cursed.webp'],
        ['name' => 'Divine', 'slug' => 'divine', 'game_multiplier' => 10.00, 'image' => '/uploads/images/sab/calculator/mutations/divine.webp'],
        ['name' => 'Rainbow', 'slug' => 'rainbow', 'game_multiplier' => 10.00, 'image' => '/uploads/images/sab/calculator/mutations/rainbow.webp'],
        ['name' => 'Cyber', 'slug' => 'cyber', 'game_multiplier' => 11.00, 'image' => '/uploads/images/sab/calculator/mutations/cyber.webp'],
        ['name' => 'Phantom', 'slug' => 'phantom', 'game_multiplier' => 12.00, 'image' => '/uploads/images/sab/calculator/mutations/phantom.webp'],
        ['name' => 'Crystal', 'slug' => 'crystal', 'game_multiplier' => 13.00, 'image' => '/uploads/images/sab/calculator/mutations/crystal.png'],
        ['name' => 'Eclipse', 'slug' => 'eclipse', 'game_multiplier' => 13.50, 'image' => '/uploads/images/sab-calculator/mutations/eclipse.png'],
        ['name' => 'Hacker', 'slug' => 'hacker', 'game_multiplier' => 14.00, 'image' => '/uploads/images/sab-calculator/mutations/hacker.webp'],
    ];

    private ?int $nextObservationId = null;

    public function __construct(
        private readonly SabShopSignalParserService $signalParser,
        private readonly SabBloxUltraSyncService $bloxUltra,
        private readonly SabPriceHistoryWriter $historyWriter,
    ) {}

    public static function roundTick(float $v): int
    {
        if ($v <= 50.0) {
            return 50;
        }
        if ($v < 200.0) {
            return (int) round($v);
        }
        if ($v < 1000.0) {
            return (int) (round($v / 5.0) * 5);
        }
        if ($v < 10000.0) {
            return (int) (round($v / 25.0) * 25);
        }

        return (int) (round($v / 50.0) * 50);
    }

    public function shopUsdToRobux(string $shop, float $usd, float $floor = 50.0): float
    {
        $shopKey = strtolower(trim($shop));
        [$fee, $eta] = match ($shopKey) {
            'lolga' => [0.25, 0.98],
            'bloxboom' => [0.40, 0.85],
            default => [0.00, 1.00],
        };
        $eff = $shopKey === 'bloxboom' ? 0.90 * $usd : $usd;

        return max($floor, 100.0 * $eta * max(0.0, $eff - $fee));
    }

    /**
     * Separate Scarcity/Price-Pressure I_scarcity (drives Price & Trend) from Volume V_turn (drives Demand).
     * Abundant in-stock sales boost Demand without artificially inflating price above shop USD price.
     *
     * @param  list<array<string, mixed>>  $shops
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    public function evaluateShopSignal(array $shops, float $floor = 50.0): array
    {
        if ($shops === []) {
            return [0.0, 0.0, 0.0, 0.0];
        }

        $vals = [];
        $scarcityList = [];
        $turnList = [];

        foreach ($shops as $s) {
            $usd = (float) ($s['usd'] ?? $s['price_usd'] ?? 0.0);
            $vals[] = $this->shopUsdToRobux((string) ($s['shop'] ?? 'p2p'), $usd, $floor);
            $inStock = (bool) ($s['in_stock'] ?? true);
            $so = ! $inStock ? 1.0 : 0.0;
            $ls = ! empty($s['low_stock']) ? 1.0 : 0.0;
            $staleDays = (int) ($s['stale_days'] ?? 0);
            $st = $staleDays > 0 ? 1.0 : 0.0;
            $outDays = array_key_exists('out_days', $s) && $s['out_days'] !== null
                ? (int) $s['out_days']
                : ($so > 0.0 ? 1 : 0);
            $sold7d = (float) ($s['sold_7d'] ?? (isset($s['sold_count_24h']) ? ((float) $s['sold_count_24h']) * 3.0 : 0.0));
            $discountEff = max(0.0, min(1.0, (float) ($s['discount_eff'] ?? 0.0)));

            $scarcity = 0.55 * $so * min(1.0, $outDays / 3.0)
                + 0.30 * $ls
                + (($so > 0.0 || $ls > 0.0) ? 0.15 * tanh($sold7d / 5.0) : 0.0)
                - 0.40 * $st * min(1.0, $staleDays / 7.0)
                - 0.35 * $discountEff;

            $scarcityList[] = max(-1.0, min(1.0, $scarcity));
            $turnList[] = tanh($sold7d / 6.0);
        }

        $vPrice = self::median($vals);
        if (count($vals) >= 3 && $vPrice > 0.0) {
            $filteredVals = [];
            foreach ($shops as $idx => $s) {
                $val = $vals[$idx];
                $hasSupport = ! ((bool) ($s['in_stock'] ?? true))
                    || ! empty($s['low_stock'])
                    || ((int) ($s['sold_7d'] ?? 0)) > 0;
                if ($val > 2.5 * $vPrice && ! $hasSupport) {
                    continue;
                }
                $filteredVals[] = $val;
            }
            if ($filteredVals !== []) {
                $vPrice = self::median($filteredVals);
            }
        }

        $iScarcity = array_sum($scarcityList) / count($scarcityList);
        $vTurn = array_sum($turnList) / count($turnList);
        $vTier1 = $vPrice * (1.0 + 0.15 * $iScarcity);

        return [$vTier1, $vPrice, $iScarcity, $vTurn];
    }

    /**
     * Tier-4 fundamental valuation (official Robux circulation discount + exist-count/income regression).
     *
     * @return array{0: float, 1: string}
     */
    public function tier4Fundamental(
        float $inc,
        ?int $exists,
        ?float $robuxOfficial,
        ?int $limStock,
        string $rarity,
        string $obtain,
        string $status,
        string $slug,
    ): array {
        $rar = strtolower(trim($rarity));
        $floor = $rar === 'og' ? 15000.0 : 50.0;
        $obtLow = strtolower($obtain);
        $isUnob = str_contains(strtolower($status), 'unobtainable')
            || str_contains($obtLow, 'unobtainable')
            || str_contains($obtLow, 'removed');
        $isDlc = str_contains($obtLow, 'dlc') || str_contains($obtLow, 'merch');
        $isBros = str_contains($obtLow, 'bros machine')
            || str_contains($obtLow, 'craft')
            || str_contains($obtLow, 'haunted fuse');
        $isLucky = str_contains($obtLow, 'lucky block');

        if (str_contains($slug, 'lucky-block')) {
            $lbVal = match (true) {
                str_contains($slug, 'star-') || str_contains($slug, 'festive-') => 150.0,
                str_contains($slug, 'skull-') || str_contains($slug, 'spooky-') || str_contains($slug, 'leprechaun-') => 120.0,
                str_contains($slug, 'admin-') || str_contains($slug, 'los-lucky') => 110.0,
                str_contains($slug, 'brainrot-god-') => 80.0,
                default => 50.0,
            };

            return [$lbVal, 'Tier-4 盲盒容器基准 (对齐 secret-lucky-block 100 R$)'];
        }

        $effExists = $exists ?? $limStock;

        $vOfficial = null;
        if ($robuxOfficial !== null && $robuxOfficial > 0.0) {
            $capRef = $effExists ?? ($isUnob ? 4000 : 12000);
            $disc = min(0.85, pow(250.0 / max(250.0, (float) $capRef), 0.68));
            $vOfficial = max($floor, $robuxOfficial * $disc * ($isUnob ? 1.15 : 1.0));
        }

        if ($effExists !== null && $effExists > 0) {
            $rarScale = in_array($rar, ['secret', 'og'], true) ? 1.0 : 0.06;
            $vCurve = $rarScale * pow(10, 4.919) * pow((float) $effExists, -0.537) * pow(max(1e6, $inc) / 5e7, 0.25);
        } else {
            $m = $inc / 1e6;
            if ($m < 25.0) {
                $vCurve = 50.0;
            } elseif ($m < 100.0) {
                $vCurve = 50.0 + 180.0 * pow(($m - 25.0) / 75.0, 1.35);
            } elseif ($m < 200.0) {
                $vCurve = 250.0 + 1050.0 * pow(($m - 100.0) / 100.0, 1.45);
            } else {
                $vCurve = 1400.0 + 5800.0 * pow(min(300.0, $m - 200.0) / 200.0, 1.25);
            }
        }

        $mult = 1.0;
        if ($isUnob) {
            $mult *= 1.25;
        }
        if ($isDlc) {
            $mult *= 2.20;
        } elseif ($isBros && $isUnob) {
            $mult *= 1.30;
        } elseif ($isLucky && str_contains($obtLow, '0.')) {
            $mult *= 1.45;
        }

        $vFund = max($floor, $vCurve * $mult);
        if ($isDlc) {
            $vFund = max(250.0, $vFund);
        }
        if (! in_array($rar, ['secret', 'og'], true) && $vOfficial === null) {
            $vFund = min(350.0, $vFund);
        }

        if ($vOfficial !== null) {
            $vFinal = sqrt($vOfficial * max($vOfficial * 0.5, $vFund));
            $basis = sprintf('Tier-4 官售折现(%s R$)+基本面', number_format($robuxOfficial));
        } else {
            $vFinal = $vFund;
            $basis = $effExists
                ? sprintf('Tier-4 存世量稀缺回归(ex=%s)', number_format($effExists))
                : 'Tier-4 同档收益×获取稀缺回归';
        }

        return [max($floor, $vFinal), $basis];
    }

    /**
     * Multi-day trajectory simulator for sell-out / stale-inventory smoothing verification.
     *
     * @param  array<int, array<string, mixed>>  $dailySignals
     * @return list<array<string, mixed>>
     */
    public function simulateTrajectory(float $startVal, array $dailySignals, float $floor = 50.0): array
    {
        $history = [0 => $startVal];
        $vPrev = $startVal;
        $dSmooth = 50.0;
        $rows = [];
        $days = array_keys($dailySignals);
        sort($days);

        foreach ($days as $day) {
            $s = $dailySignals[$day];
            $shops = isset($s['shops']) && is_array($s['shops']) ? $s['shops'] : [$s];
            [$vTier1, , $iScarcity, $vTurn] = $this->evaluateShopSignal($shops, $floor);
            $w1 = isset($s['w1']) ? (float) $s['w1'] : min(0.65, 0.35 + 0.15 * count($shops));
            $w3 = 0.30;
            $vTarget = exp(($w1 * log($vTier1) + $w3 * log($vPrev)) / ($w1 + $w3));
            $g = ($vTarget - $vPrev) / $vPrev;
            $alpha = 0.35 * min(1.0, $w1);
            $maxDay = $w1 >= 0.60 ? 0.05 : 0.03;

            if ($w1 < 0.15 || abs($g) <= 0.015 || (abs($iScarcity) < 0.05 && abs($g) <= 0.05)) {
                $step = 0.0;
                $vNext = (int) round($vPrev);
            } else {
                $step = max(-$maxDay, min($maxDay, $alpha * $g));
                $vAnchor7d = (float) $history[max(0, $day - 7)];
                $vNext = self::roundTick(max(0.90 * $vAnchor7d, min(1.10 * $vAnchor7d, $vPrev * (1.0 + $step))));
            }
            $history[$day] = $vNext;

            $dRaw = max(0.0, min(100.0, 48.0 + 24.0 * $vTurn + 22.0 * $iScarcity + 12.0 * ((float) ($s['b_trade'] ?? 0.0))));
            $dSmooth = 0.70 * $dRaw + 0.30 * $dSmooth;
            $demand = match (true) {
                $dSmooth >= 75.0 => 'AMAZING',
                $dSmooth >= 59.0 => 'HIGH',
                $dSmooth >= 40.0 => 'NORMAL',
                $dSmooth >= 24.0 => 'LOW',
                default => 'TERRIBLE',
            };
            $tMom = 0.50 * $g + 0.35 * $iScarcity;
            $trend = ($w1 >= 0.15 && $tMom >= 0.03)
                ? 'RISING'
                : (($w1 >= 0.15 && $tMom <= -0.03) ? 'LOWERING' : 'STABLE');

            $rows[] = [
                'day' => $day,
                'val' => $vNext,
                'day_pct' => round((($vNext - $vPrev) / $vPrev) * 100.0, 2),
                'cum_pct' => round((($vNext - $startVal) / $startVal) * 100.0, 2),
                'i_scarcity' => round($iScarcity, 3),
                'demand' => $demand,
                'trend' => $trend,
            ];
            $vPrev = (float) $vNext;
        }

        return $rows;
    }

    /**
     * Run full or slug-scoped 4-tier market valuation and standard 16-mutation backfill.
     *
     * @param  array{
     *     dry_run?: bool,
     *     day0_lock?: bool,
     *     slugs?: list<string>,
     *     signals_file?: ?string,
     *     signals_override?: ?array<string, mixed>,
     *     fetch_bloxultra?: bool,
     *     date?: ?string,
     *     on_progress?: ?callable(string): void
     * }  $options
     * @return array{
     *     dry_run: bool,
     *     date: string,
     *     existing_priced_count: int,
     *     existing_changed_count: int,
     *     new_priced_count: int,
     *     new_shop_calibrated_count: int,
     *     new_fundamental_estimated_count: int,
     *     skipped_non_tradeable_count: int,
     *     mutations_backfilled_count: int,
     *     current_values_upserted: int,
     *     observations_created: int,
     *     history_files_updated: int,
     *     bloxultra_matched: int,
     *     existing_results: list<array<string, mixed>>,
     *     new_results: list<array<string, mixed>>,
     *     skipped_non_tradeable: list<array<string, mixed>>
     * }
     */
    public function valuate(array $options = []): array
    {
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $day0Lock = (bool) ($options['day0_lock'] ?? false);
        $onlySlugs = array_values(array_filter(array_map(
            static fn ($s): string => strtolower(trim((string) $s)),
            (array) ($options['slugs'] ?? [])
        )));
        $signalsFile = isset($options['signals_file']) && trim((string) $options['signals_file']) !== ''
            ? trim((string) $options['signals_file'])
            : null;
        $fetchBloxUltra = (bool) ($options['fetch_bloxultra'] ?? false);
        $today = isset($options['date']) && trim((string) $options['date']) !== ''
            ? Carbon::parse((string) $options['date'])->toDateString()
            : Carbon::now()->toDateString();
        $onProgress = $options['on_progress'] ?? null;

        $game = SeoGame::query()->where('slug', 'steal-a-brainrot')->first();
        $itemQuery = SeoItem::query()
            ->when($game !== null, static fn ($q) => $q->where('seo_game_id', $game->id))
            ->where('is_listed', true)
            ->when($onlySlugs !== [], static fn ($q) => $q->whereIn('slug', $onlySlugs))
            ->with(['variants.currentValues.source']);

        if (Schema::hasTable('seo_item_aliases')) {
            $itemQuery->with('aliases');
        }

        $items = $itemQuery->get();

        $groupedSignals = is_array($options['signals_override'] ?? null)
            ? $options['signals_override']
            : $this->signalParser->loadSeedSignals($signalsFile, $items);

        $bloxUltraEstimates = [];
        if ($fetchBloxUltra) {
            $this->report($onProgress, 'Fetching BloxUltra Tier-3 catalog...');
            $remote = $this->bloxUltra->fetchRemoteCatalog();
            if ($remote['ok']) {
                $anchors = $this->collectAnchorBaselines($items);
                $bloxUltraEstimates = $this->bloxUltra->calibrateVpToRobux($remote['items'], $anchors);
                $this->report($onProgress, 'BloxUltra calibrated: '.count($bloxUltraEstimates).' items.');
            } else {
                $this->report($onProgress, 'BloxUltra unavailable (degraded gracefully): '.($remote['error'] ?? 'offline'));
            }
        }

        $sources = $dryRun ? ['market' => null, 'manual' => null] : $this->ensureValuationSources();
        $standardMutations = $this->resolveStandardMutations();
        $tradeMetricsByItemId = $this->collectTradeMetrics($items->pluck('id')->all());

        $existingResults = [];
        $newResults = [];
        $skippedNonTradeable = [];
        $mutationsBackfilled = 0;
        $currentValuesUpserted = 0;
        $observationsCreated = 0;
        $historyFilesUpdated = 0;
        $bloxUltraMatched = 0;

        foreach ($items as $item) {
            if (in_array((string) $item->slug, self::P0_EXCLUDED_SLUGS, true)) {
                continue;
            }

            $storedShopSignals = data_get($item->attributes_json, 'shop_signals.shops');
            $sig = $groupedSignals[$item->slug] ?? null;
            if ($sig === null && is_array($storedShopSignals) && $storedShopSignals !== []) {
                $sig = [
                    'shops' => $storedShopSignals,
                    'mutations' => is_array(data_get($item->attributes_json, 'shop_signals.mutations'))
                        ? data_get($item->attributes_json, 'shop_signals.mutations')
                        : [],
                    'note' => (string) data_get($item->attributes_json, 'shop_signals.note', '后台导入商城信号'),
                ];
            }

            $tradeMetric = $tradeMetricsByItemId[(int) $item->id] ?? ['b_trade' => 0.0, 'w2' => 0.0];
            $itemResult = $this->valuateSingleItem(
                $item,
                $sig,
                $tradeMetric,
                $bloxUltraEstimates[(string) $item->slug] ?? null,
                $standardMutations,
                $sources['market'],
                $today,
                $dryRun,
                $day0Lock,
            );

            $mutationsBackfilled += $itemResult['mutations_backfilled'];
            $currentValuesUpserted += $itemResult['current_values_upserted'];
            $observationsCreated += $itemResult['observations_created'];
            if ($itemResult['history_updated']) {
                $historyFilesUpdated++;
            }
            if ($itemResult['used_bloxultra']) {
                $bloxUltraMatched++;
            }

            if ($itemResult['bucket'] === 'existing') {
                $existingResults[] = $itemResult['row'];
            } elseif ($itemResult['bucket'] === 'new') {
                $newResults[] = $itemResult['row'];
            } elseif ($itemResult['bucket'] === 'skipped' && $itemResult['row'] !== null) {
                $skippedNonTradeable[] = $itemResult['row'];
            }
        }

        usort($newResults, static fn (array $a, array $b): int => ($b['val'] <=> $a['val']) ?: ($b['inc'] <=> $a['inc']));

        return [
            'dry_run' => $dryRun,
            'date' => $today,
            'existing_priced_count' => count($existingResults),
            'existing_changed_count' => count(array_filter($existingResults, static fn (array $r): bool => $r['day1_val'] !== $r['live_val'])),
            'new_priced_count' => count($newResults),
            'new_shop_calibrated_count' => count(array_filter($newResults, static fn (array $r): bool => $r['mode'] === 'shop_calibrated')),
            'new_fundamental_estimated_count' => count(array_filter($newResults, static fn (array $r): bool => $r['mode'] !== 'shop_calibrated')),
            'skipped_non_tradeable_count' => count($skippedNonTradeable),
            'mutations_backfilled_count' => $mutationsBackfilled,
            'current_values_upserted' => $currentValuesUpserted,
            'observations_created' => $observationsCreated,
            'history_files_updated' => $historyFilesUpdated,
            'bloxultra_matched' => $bloxUltraMatched,
            'existing_results' => $existingResults,
            'new_results' => $newResults,
            'skipped_non_tradeable' => $skippedNonTradeable,
        ];
    }

    /**
     * Parse and apply shop/P2P market signals for matched items (Admin single-item or bulk import).
     *
     * @param  string|array<int|string, mixed>  $rawSignals
     * @return array{
     *     items_updated: int,
     *     signals_accepted: int,
     *     signals_rejected: int,
     *     rejected_reasons: list<string>,
     *     items: list<array<string, mixed>>
     * }
     */
    public function importSignals(
        string|array $rawSignals,
        ?string $format = null,
        bool $dryRun = false,
        bool $day0Lock = false,
        ?string $date = null,
    ): array {
        $parsed = $this->signalParser->parsePayload($rawSignals, $format);
        $rejectedReasons = array_values(array_unique(array_map(
            static fn (array $r): string => (string) $r['reason'],
            $parsed['rejected']
        )));

        if ($parsed['grouped'] === []) {
            return [
                'items_updated' => 0,
                'signals_accepted' => count($parsed['accepted']),
                'signals_rejected' => count($parsed['rejected']),
                'rejected_reasons' => $rejectedReasons,
                'items' => [],
            ];
        }

        $targetSlugs = array_keys($parsed['grouped']);
        $today = $date ?? Carbon::now()->toDateString();

        $runner = function () use ($parsed, $targetSlugs, $dryRun, $day0Lock, $today): array {
            if (! $dryRun) {
                $itemsBySlug = SeoItem::query()->whereIn('slug', $targetSlugs)->get()->keyBy('slug');
                foreach ($parsed['grouped'] as $slug => $group) {
                    $item = $itemsBySlug->get($slug);
                    if (! $item) {
                        continue;
                    }
                    $attrs = is_array($item->attributes_json) ? $item->attributes_json : [];
                    $attrs['shop_signals'] = [
                        'shops' => $group['shops'],
                        'mutations' => $group['mutations'],
                        'note' => $group['note'] !== '' ? $group['note'] : '后台商城快照导入',
                        'updated_at' => Carbon::now()->toIso8601String(),
                    ];
                    $item->attributes_json = $attrs;
                    $item->save();
                }
            }

            return $this->valuate([
                'dry_run' => $dryRun,
                'day0_lock' => $day0Lock,
                'slugs' => $targetSlugs,
                'signals_override' => $parsed['grouped'],
                'date' => $today,
            ]);
        };

        $valuation = $dryRun ? $runner() : DB::transaction($runner);
        $combinedItems = array_merge($valuation['existing_results'], $valuation['new_results']);

        return [
            'items_updated' => count($combinedItems),
            'signals_accepted' => count($parsed['accepted']),
            'signals_rejected' => count($parsed['rejected']),
            'rejected_reasons' => $rejectedReasons,
            'items' => $combinedItems,
        ];
    }

    /**
     * Apply or clear highest-priority manual override (`manual-override`, priority=100) on an item.
     *
     * @param  array{
     *     clear?: bool,
     *     robux_value?: float|int|string|null,
     *     demand?: ?string,
     *     trend?: ?string,
     *     note?: ?string,
     *     mutations?: array<string, float|int|string|null>
     * }  $payload
     */
    public function applyManualValuation(SeoItem $item, array $payload, ?string $date = null): SeoItem
    {
        $today = $date ?? Carbon::now()->toDateString();

        return DB::transaction(function () use ($item, $payload, $today): SeoItem {
            $sources = $this->ensureValuationSources();
            $manualSource = $sources['manual'];
            $marketSource = $sources['market'];
            $item->load('variants.currentValues.source');

            $attrs = is_array($item->attributes_json) ? $item->attributes_json : [];

            if (! empty($payload['clear'])) {
                $variantIds = $item->variants->pluck('id')->all();
                if ($variantIds !== []) {
                    SeoItemCurrentValue::query()
                        ->whereIn('seo_item_variant_id', $variantIds)
                        ->where('seo_value_source_id', $manualSource->id)
                        ->delete();
                }
                unset($attrs['manual_valuation']);
                $item->attributes_json = $attrs;
                $item->save();

                $item->load('variants.currentValues.source');
                $baseVar = $item->variants->firstWhere('variant_key', 'base')
                    ?? $item->variants->firstWhere('variant_type', 'base');
                $fallbackCv = $this->resolveHighestPriorityCurrentValue($baseVar);
                if ($baseVar !== null && $fallbackCv !== null && $fallbackCv->value_normalized !== null) {
                    $this->historyWriter->mergeToday((string) $item->slug, [
                        $baseVar->id => (float) $fallbackCv->value_normalized,
                    ], $today);
                }

                return $item->fresh();
            }

            $baseVariant = $this->ensureBaseVariant($item);
            $existingManual = is_array($attrs['manual_valuation'] ?? null) ? $attrs['manual_valuation'] : [];
            $robuxValue = isset($payload['robux_value']) && is_numeric($payload['robux_value'])
                ? round((float) $payload['robux_value'], 4)
                : (isset($existingManual['robux_value']) && is_numeric($existingManual['robux_value'])
                    ? (float) $existingManual['robux_value']
                    : null);
            $demand = isset($payload['demand']) && trim((string) $payload['demand']) !== ''
                ? strtoupper(trim((string) $payload['demand']))
                : (string) ($existingManual['demand'] ?? 'NORMAL');
            $trend = isset($payload['trend']) && trim((string) $payload['trend']) !== ''
                ? strtoupper(trim((string) $payload['trend']))
                : (string) ($existingManual['trend'] ?? 'STABLE');
            $note = array_key_exists('note', $payload)
                ? trim((string) ($payload['note'] ?? ''))
                : (string) ($existingManual['note'] ?? '');

            $todayPoints = [];
            if ($robuxValue !== null && $robuxValue > 0.0) {
                $this->persistVariantValuation(
                    $baseVariant,
                    $manualSource,
                    $robuxValue,
                    $demand,
                    100,
                    ['mode' => 'manual_override', 'note' => $note]
                );
                $todayPoints[$baseVariant->id] = $robuxValue;
            }

            $standardMutations = $this->resolveStandardMutations();
            $standardBySlug = [];
            foreach ($standardMutations as $stdMut) {
                $standardBySlug[$stdMut['slug']] = $stdMut;
            }

            $explicitMutations = is_array($payload['mutations'] ?? null) ? $payload['mutations'] : [];
            $manuallySetSlugs = [];
            foreach ($explicitMutations as $mutKey => $mutPrice) {
                if (! is_numeric($mutPrice) || (float) $mutPrice <= 0.0) {
                    continue;
                }
                $canonicalName = SabShopSignalParserService::normalizeMutationName((string) $mutKey);
                if ($canonicalName === 'Default') {
                    continue;
                }
                $mutSlug = Str::slug($canonicalName);
                $meta = $standardBySlug[$mutSlug] ?? [
                    'name' => $canonicalName,
                    'slug' => $mutSlug,
                    'game_multiplier' => SabShopSignalParserService::MUTATION_GAME_INCOME_MULTIPLIERS[$canonicalName] ?? 1.0,
                    'image' => null,
                ];
                $mutVariant = $this->ensureStandardMutationVariant($item, $meta, self::SOURCE_MANUAL_OVERRIDE, $demand, $trend);
                $this->persistVariantValuation(
                    $mutVariant,
                    $manualSource,
                    round((float) $mutPrice, 4),
                    $demand,
                    100,
                    ['mode' => 'manual_override', 'mutation' => $meta['name']]
                );
                $todayPoints[$mutVariant->id] = round((float) $mutPrice, 4);
                $manuallySetSlugs[$mutSlug] = true;
            }

            if ($robuxValue !== null && $robuxValue > 0.0) {
                $item->load('variants.currentValues.source');
                foreach ($standardMutations as $meta) {
                    if (isset($manuallySetSlugs[$meta['slug']])) {
                        continue;
                    }
                    $existingVar = $item->variants->firstWhere('variant_key', 'mutation-'.$meta['slug']);
                    if ($this->variantHasProtectedValue($existingVar, [self::SOURCE_MANUAL_OVERRIDE, self::SOURCE_ROT_ROCKS])) {
                        continue;
                    }
                    $mutVariant = $this->ensureStandardMutationVariant($item, $meta, self::SOURCE_MARKET_MODEL, $demand, $trend);
                    $derivedVal = (float) self::roundTick($robuxValue * $meta['value_multiplier']);
                    $this->persistVariantValuation(
                        $mutVariant,
                        $marketSource,
                        $derivedVal,
                        $demand,
                        88,
                        ['mode' => 'derived_from_manual_base', 'multiplier' => $meta['value_multiplier']]
                    );
                    $todayPoints[$mutVariant->id] = $derivedVal;
                }
            }

            $attrs['manual_valuation'] = array_filter([
                'robux_value' => $robuxValue,
                'demand' => $demand,
                'trend' => $trend,
                'note' => $note,
                'updated_at' => Carbon::now()->toIso8601String(),
            ], static fn ($v): bool => $v !== null && $v !== '');
            $item->attributes_json = $attrs;
            $item->save();

            if ($todayPoints !== []) {
                $this->historyWriter->mergeToday((string) $item->slug, $todayPoints, $today);
            }

            return $item->fresh();
        });
    }

    /**
     * @return array{market: SeoValueSource, manual: SeoValueSource}
     */
    public function ensureValuationSources(): array
    {
        $manual = SeoValueSource::query()->updateOrCreate(
            ['slug' => self::SOURCE_MANUAL_OVERRIDE],
            [
                'name' => 'Manual Valuation Override',
                'url' => 'https://sabexistcount.com',
                'parser_type' => 'manual',
                'priority' => self::PRIORITY_MANUAL_OVERRIDE,
                'is_primary_source' => true,
                'enabled' => true,
            ]
        );

        $market = SeoValueSource::query()->updateOrCreate(
            ['slug' => self::SOURCE_MARKET_MODEL],
            [
                'name' => 'SAB Market Valuation Model',
                'url' => 'https://sabexistcount.com/value-list',
                'parser_type' => 'market_model',
                'priority' => self::PRIORITY_MARKET_MODEL,
                'is_primary_source' => false,
                'enabled' => true,
            ]
        );

        return [
            'market' => $market,
            'manual' => $manual,
        ];
    }

    /**
     * @return list<array{name: string, slug: string, game_multiplier: float, value_multiplier: float, image: ?string}>
     */
    public function resolveStandardMutations(): array
    {
        $bySlug = [];
        foreach (self::STANDARD_MUTATIONS as $row) {
            $bySlug[$row['slug']] = [
                'name' => $row['name'],
                'slug' => $row['slug'],
                'game_multiplier' => $row['game_multiplier'],
                'value_multiplier' => self::MUTATION_VALUE_MULTIPLIERS[$row['name']] ?? 1.0,
                'image' => $row['image'],
            ];
        }

        $metaCandidates = [
            SabCalculatorCatalogService::metaReadPath(),
            storage_path('app/calc/sab/meta.json'),
        ];
        foreach ($metaCandidates as $path) {
            if (! is_file($path) || ! is_readable($path)) {
                continue;
            }
            $decoded = json_decode((string) File::get($path), true);
            $mutations = is_array($decoded['mutations'] ?? null) ? $decoded['mutations'] : [];
            if ($mutations === []) {
                continue;
            }

            foreach ($mutations as $mut) {
                if (! is_array($mut)) {
                    continue;
                }
                $name = trim((string) ($mut['name'] ?? ''));
                $slug = Str::slug($name);
                if ($slug === '' || $slug === 'default' || ! isset($bySlug[$slug])) {
                    continue;
                }
                if (isset($mut['multiplier']) && is_numeric($mut['multiplier'])) {
                    $bySlug[$slug]['game_multiplier'] = (float) $mut['multiplier'];
                }
                if (! empty($mut['image']) && is_string($mut['image'])) {
                    $bySlug[$slug]['image'] = $mut['image'];
                }
            }

            break;
        }

        return array_values($bySlug);
    }

    /**
     * @param  ?array{shops: list<array<string, mixed>>, mutations?: array<string, list<array<string, mixed>>>, note?: string}  $sig
     * @param  array{b_trade: float, w2: float}  $tradeMetric
     * @param  list<array{name: string, slug: string, game_multiplier: float, value_multiplier: float, image: ?string}>  $standardMutations
     * @return array{
     *     bucket: 'existing'|'new'|'skipped',
     *     row: ?array<string, mixed>,
     *     mutations_backfilled: int,
     *     current_values_upserted: int,
     *     observations_created: int,
     *     history_updated: bool,
     *     used_bloxultra: bool
     * }
     */
    private function valuateSingleItem(
        SeoItem $item,
        ?array $sig,
        array $tradeMetric,
        ?float $bloxUltraEstimate,
        array $standardMutations,
        ?SeoValueSource $marketSource,
        string $today,
        bool $dryRun,
        bool $day0Lock,
    ): array {
        $attrs = is_array($item->attributes_json) ? $item->attributes_json : [];
        $rot = is_array($attrs['rot_rocks'] ?? null) ? $attrs['rot_rocks'] : [];
        $existingMarketMeta = is_array($attrs['market_model'] ?? null) ? $attrs['market_model'] : [];

        $baseVar = $item->variants->firstWhere('variant_key', 'base')
            ?? $item->variants->firstWhere('variant_type', 'base');
        $manualCv = $baseVar?->currentValues->first(
            static fn (SeoItemCurrentValue $v): bool => $v->source?->slug === self::SOURCE_MANUAL_OVERRIDE
                && ($v->source?->enabled ?? true)
                && $v->value_normalized !== null
                && (float) $v->value_normalized > 0.0
        );
        $marketCv = $baseVar?->currentValues->first(
            static fn (SeoItemCurrentValue $v): bool => $v->source?->slug === self::SOURCE_MARKET_MODEL
                && ($v->source?->enabled ?? true)
                && $v->value_normalized !== null
                && (float) $v->value_normalized > 0.0
        );
        $rotCv = $baseVar?->currentValues->first(
            static fn (SeoItemCurrentValue $v): bool => $v->source?->slug === self::SOURCE_ROT_ROCKS
                && ($v->source?->enabled ?? true)
                && $v->value_normalized !== null
                && (float) $v->value_normalized > 0.0
        );

        $rotLiveVal = $rotCv !== null
            ? (float) $rotCv->value_normalized
            : (isset($rot['robux_value']) && is_numeric($rot['robux_value']) && (float) $rot['robux_value'] > 0.0
                ? (float) $rot['robux_value']
                : null);

        $wasSameDayColdStart = (($existingMarketMeta['day_anchor_date'] ?? null) === $today)
            && (($existingMarketMeta['day_open_value'] ?? null) === null)
            && $rotLiveVal === null
            && $manualCv === null;

        $liveVal = null;
        if ($manualCv !== null) {
            $liveVal = (float) $manualCv->value_normalized;
        } elseif (! $wasSameDayColdStart && $marketCv !== null) {
            $sameDayOpen = ($existingMarketMeta['day_anchor_date'] ?? null) === $today
                && isset($existingMarketMeta['day_open_value'])
                && is_numeric($existingMarketMeta['day_open_value'])
                ? (float) $existingMarketMeta['day_open_value']
                : null;
            $liveVal = $sameDayOpen ?? (float) $marketCv->value_normalized;
        } elseif ($rotLiveVal !== null) {
            $liveVal = $rotLiveVal;
        }

        $rarRaw = trim((string) $item->rarity);
        $rarLow = strtolower($rarRaw);
        $floor = $rarLow === 'og' ? 15000.0 : 50.0;
        $inc = $this->extractItemBaseIncome($item, $rot, $existingMarketMeta);
        $obtain = (string) (
            data_get($attrs, 'manual_update.obtain_method')
            ?: data_get($attrs, 'fandom.obtain_raw')
            ?: ''
        );
        $status = (string) data_get($attrs, 'fandom.status_raw', '');
        $robuxCostRaw = data_get($attrs, 'fandom.robux_cost');
        $robuxCost = $robuxCostRaw !== null && is_numeric($robuxCostRaw)
            ? (float) $robuxCostRaw
            : self::parseRobuxFromObtain($obtain);
        $limStockRaw = data_get($attrs, 'fandom.limited_stock');
        $limStock = $limStockRaw !== null && is_numeric($limStockRaw)
            ? (int) $limStockRaw
            : self::parseSerialCapFromObtain($obtain);

        $shops = is_array($sig['shops'] ?? null) ? $sig['shops'] : [];
        $vTier1 = null;
        $iScarcity = 0.0;
        $vTurn = 0.0;
        $w1 = 0.0;
        if ($shops !== []) {
            [$vTier1, , $iScarcity, $vTurn] = $this->evaluateShopSignal($shops, $floor);
            $w1 = min(0.65, 0.35 + 0.15 * count($shops));
        }

        $w2 = $tradeMetric['w2'];
        $bTrade = $tradeMetric['b_trade'];

        if ($liveVal !== null && $liveVal > 0.0) {
            $day0 = (int) round($liveVal);
            $day1 = $day0;
            $deltaPct = 0.0;
            $liveDemand = strtoupper((string) (
                $manualCv?->demand
                ?: $marketCv?->demand
                ?: $rotCv?->demand
                ?: ($rot['demand'] ?? 'NORMAL')
            ));
            $liveTrend = strtoupper((string) (
                data_get($attrs, 'manual_valuation.trend')
                ?: ($existingMarketMeta['trend'] ?? null)
                ?: ($rot['trend'] ?? 'STABLE')
            ));
            $newDemand = $liveDemand;
            $newTrend = $shops !== [] ? 'STABLE' : $liveTrend;
            $wActive = $w1 + $w2;

            if ($manualCv === null && $wActive >= 0.15) {
                $w3 = 0.35;
                $vTier2 = $liveVal * (1.0 + 0.10 * $bTrade);
                $numLog = ($vTier1 !== null ? $w1 * log($vTier1) : 0.0)
                    + ($w2 > 0.0 ? $w2 * log($vTier2) : 0.0)
                    + $w3 * log($liveVal);
                $denWeight = ($vTier1 !== null ? $w1 : 0.0) + $w2 + $w3;
                $vTarget = exp($numLog / $denWeight);
                $g = ($vTarget - $liveVal) / $liveVal;
                $alpha = 0.35 * min(1.0, $wActive);
                $maxDay = $wActive >= 0.60 ? 0.05 : 0.03;

                if (! $day0Lock && abs($g) > 0.015 && (abs($iScarcity) >= 0.05 || abs($g) > 0.05)) {
                    $step = max(-$maxDay, min($maxDay, $alpha * $g));
                    $vAnchor7d = $this->resolveSevenDayAnchor($item, $baseVar?->id, $liveVal, $existingMarketMeta, $today);
                    $clamped = max(0.90 * $vAnchor7d, min(1.10 * $vAnchor7d, $liveVal * (1.0 + $step)));
                    $day1 = self::roundTick($clamped);
                    $deltaPct = (($day1 - $day0) / $day0) * 100.0;
                }

                $dScore = max(0.0, min(100.0, 48.0 + 24.0 * $vTurn + 22.0 * $iScarcity + 12.0 * $bTrade));
                if (isset($existingMarketMeta['demand_score']) && is_numeric($existingMarketMeta['demand_score'])) {
                    $dScore = 0.70 * $dScore + 0.30 * (float) $existingMarketMeta['demand_score'];
                }
                $newDemand = self::classifyExistingDemand($dScore);

                $tMom = 0.50 * $g + 0.35 * $iScarcity;
                $newTrend = $tMom >= 0.03 ? 'RISING' : ($tMom <= -0.03 ? 'LOWERING' : 'STABLE');
            }

            $shouldWriteBaseMarketCv = $manualCv === null && ($wActive >= 0.15 || $marketCv !== null);
            $persistStats = $this->syncItemAndMutations(
                $item,
                $baseVar,
                $marketSource,
                (float) $day1,
                $liveVal,
                $inc,
                $newDemand,
                $newTrend,
                $shops !== [] ? 'shop_calibrated' : 'baseline_locked',
                (string) ($sig['note'] ?? '无外部异动信号 -> 0.0% 变动'),
                $shouldWriteBaseMarketCv,
                is_array($sig['mutations'] ?? null) ? $sig['mutations'] : [],
                $standardMutations,
                $today,
                $dryRun,
            );

            return [
                'bucket' => 'existing',
                'row' => [
                    'slug' => (string) $item->slug,
                    'name' => (string) $item->name,
                    'rarity' => $rarLow === 'og' ? 'OG' : ucfirst($rarRaw),
                    'live_val' => $day0,
                    'day0_val' => $day0,
                    'day1_val' => $day1,
                    'delta_pct' => round($deltaPct, 2),
                    'live_demand' => $liveDemand,
                    'new_demand' => $newDemand,
                    'live_trend' => $liveTrend,
                    'new_trend' => $newTrend,
                    'has_signal' => $shops !== [],
                    'mutations_backfilled' => $persistStats['mutations_backfilled'],
                    'note' => (string) ($sig['note'] ?? '无外部异动信号 -> 0.0% 变动'),
                ],
                'mutations_backfilled' => $persistStats['mutations_backfilled'],
                'current_values_upserted' => $persistStats['current_values_upserted'],
                'observations_created' => $persistStats['observations_created'],
                'history_updated' => $persistStats['history_updated'],
                'used_bloxultra' => false,
            ];
        }

        $isScrapped = str_contains(strtolower($status), 'scrapped')
            || str_contains(strtolower($status), 'removed')
            || str_contains(strtolower($obtain), 'display to be turned');
        $isLuckyBlock = str_contains((string) $item->slug, 'lucky-block');
        $isZeroIncUnknown = ! $isLuckyBlock && $inc <= 0.0 && $shops === [];
        $isTradeableTier = in_array($rarLow, ['secret', 'og'], true)
            || $isLuckyBlock
            || $shops !== []
            || str_contains(strtolower($obtain), 'dlc')
            || str_contains(strtolower($obtain), 'merch')
            || ($robuxCost !== null && $robuxCost >= 299.0 && $inc > 0.0);

        if ($isScrapped || $isZeroIncUnknown || ! $isTradeableTier) {
            $skipRow = null;
            if (in_array($rarLow, ['secret', 'og', 'admin', 'festive', 'christmas', 'spooky'], true)) {
                $skipRow = [
                    'slug' => (string) $item->slug,
                    'name' => (string) $item->name,
                    'rarity' => $rarRaw,
                    'reason' => $isScrapped
                        ? '已废弃/移除/展示词条 (Scrapped/Removed)'
                        : '无每秒收益的未开启彩蛋/特殊物件 (暂不计入交易估值)',
                ];
            }

            return [
                'bucket' => 'skipped',
                'row' => $skipRow,
                'mutations_backfilled' => 0,
                'current_values_upserted' => 0,
                'observations_created' => 0,
                'history_updated' => false,
                'used_bloxultra' => false,
            ];
        }

        [$vTier4, $t4Basis] = $this->tier4Fundamental(
            $inc,
            $item->total_exists,
            $robuxCost,
            $limStock,
            $rarRaw,
            $obtain,
            $status,
            (string) $item->slug,
        );

        $usedBloxUltra = false;
        if ($vTier1 !== null) {
            $vRaw = exp(0.88 * log($vTier1) + 0.12 * log($vTier4));
            $val = self::roundTick($vRaw);
            $dScore = max(0.0, min(100.0, 46.0 + 26.0 * $vTurn + 22.0 * $iScarcity + 10.0 * $bTrade));
            $basis = 'Tier-1 商城实盘: '.((string) ($sig['note'] ?? '外部实盘校准'));
            $mode = 'shop_calibrated';
        } elseif ($bloxUltraEstimate !== null && $bloxUltraEstimate > 0.0 && ! $isLuckyBlock) {
            $vBlend = exp(0.15 * log($bloxUltraEstimate) + 0.85 * log($vTier4));
            if (! in_array($rarLow, ['secret', 'og'], true) && $robuxCost === null) {
                $vBlend = min(350.0, $vBlend);
            }
            $val = self::roundTick(max($floor, $vBlend));
            $isNewDec = $this->isDecemberEventObtain($obtain);
            $dScore = 38.0 + ($inc >= 150_000_000 ? 18.0 : ($inc >= 50_000_000 ? 8.0 : -6.0)) + ($isNewDec ? 8.0 : 0.0);
            $iScarcity = 0.0;
            $basis = $t4Basis.' + BloxUltra VP辅助校准';
            $mode = 'fundamental_estimated';
            $usedBloxUltra = true;
        } else {
            $val = self::roundTick($vTier4);
            $isNewDec = $this->isDecemberEventObtain($obtain);
            $dScore = 38.0 + ($inc >= 150_000_000 ? 18.0 : ($inc >= 50_000_000 ? 8.0 : -6.0)) + ($isNewDec ? 8.0 : 0.0);
            $iScarcity = 0.0;
            $basis = $t4Basis;
            $mode = 'fundamental_estimated';
        }

        $demand = match (true) {
            $dScore >= 75.0 => 'AMAZING',
            $dScore >= 58.0 => 'HIGH',
            $dScore >= 40.0 => 'NORMAL',
            $dScore >= 24.0 => 'LOW',
            default => 'TERRIBLE',
        };
        $trend = match (true) {
            $iScarcity >= 0.18 => 'RISING',
            $iScarcity <= -0.10 => 'LOWERING',
            default => 'STABLE',
        };

        $persistStats = $this->syncItemAndMutations(
            $item,
            $baseVar,
            $marketSource,
            (float) $val,
            null,
            $inc,
            $demand,
            $trend,
            $mode,
            $basis,
            true,
            is_array($sig['mutations'] ?? null) ? $sig['mutations'] : [],
            $standardMutations,
            $today,
            $dryRun,
        );

        return [
            'bucket' => 'new',
            'row' => [
                'slug' => (string) $item->slug,
                'name' => (string) $item->name,
                'rarity' => $rarLow === 'og'
                    ? 'OG'
                    : ($isLuckyBlock ? 'Lucky Block' : ($rarLow === 'brainrot god' ? 'Brainrot God' : 'Secret')),
                'inc' => $inc,
                'exists' => $item->total_exists,
                'robux_cost' => $robuxCost,
                'lim_stock' => $limStock,
                'val' => $val,
                'gold_val' => self::roundTick($val * self::MUTATION_VALUE_MULTIPLIERS['Gold']),
                'diamond_val' => self::roundTick($val * self::MUTATION_VALUE_MULTIPLIERS['Diamond']),
                'rainbow_val' => self::roundTick($val * self::MUTATION_VALUE_MULTIPLIERS['Rainbow']),
                'hacker_val' => self::roundTick($val * self::MUTATION_VALUE_MULTIPLIERS['Hacker']),
                'demand' => $demand,
                'trend' => $trend,
                'mode' => $mode,
                'basis' => $basis,
                'mutations_backfilled' => $persistStats['mutations_backfilled'],
            ],
            'mutations_backfilled' => $persistStats['mutations_backfilled'],
            'current_values_upserted' => $persistStats['current_values_upserted'],
            'observations_created' => $persistStats['observations_created'],
            'history_updated' => $persistStats['history_updated'],
            'used_bloxultra' => $usedBloxUltra,
        ];
    }

    /**
     * Persist base market valuation (when applicable) and backfill any missing standard 16 mutations
     * while leaving existing rot-rocks-calculator and manual-override mutation prices untouched.
     *
     * @param  array<string, list<array<string, mixed>>>  $mutationShopSignals
     * @param  list<array{name: string, slug: string, game_multiplier: float, value_multiplier: float, image: ?string}>  $standardMutations
     * @return array{
     *     mutations_backfilled: int,
     *     current_values_upserted: int,
     *     observations_created: int,
     *     history_updated: bool
     * }
     */
    private function syncItemAndMutations(
        SeoItem $item,
        ?SeoItemVariant $baseVar,
        ?SeoValueSource $marketSource,
        float $effectiveBaseVal,
        ?float $dayOpenVal,
        float $baseIncome,
        string $demand,
        string $trend,
        string $mode,
        string $basis,
        bool $writeBaseMarketCv,
        array $mutationShopSignals,
        array $standardMutations,
        string $today,
        bool $dryRun,
    ): array {
        $mutationsBackfilled = 0;
        $currentValuesUpserted = 0;
        $observationsCreated = 0;
        $todayPoints = [];

        $variantsByKey = $item->variants->keyBy('variant_key');

        if ($writeBaseMarketCv) {
            if ($dryRun) {
                $currentValuesUpserted++;
                $observationsCreated++;
            } elseif ($marketSource !== null) {
                $ensuredBase = $baseVar ?? $this->ensureBaseVariant($item);
                $res = $this->persistVariantValuation(
                    $ensuredBase,
                    $marketSource,
                    $effectiveBaseVal,
                    $demand,
                    90,
                    ['mode' => $mode, 'basis' => $basis, 'trend' => $trend]
                );
                $currentValuesUpserted++;
                if ($res['observed']) {
                    $observationsCreated++;
                }
                $todayPoints[$ensuredBase->id] = $effectiveBaseVal;
            }
        }

        $rarFloor = strtolower(trim((string) $item->rarity)) === 'og' ? 15000.0 : 50.0;

        foreach ($standardMutations as $meta) {
            $variantKey = 'mutation-'.$meta['slug'];
            $existingVar = $variantsByKey->get($variantKey);
            $mutSignals = $mutationShopSignals[$meta['name']] ?? [];

            // Preserve existing manual-override always; preserve rot-rocks-calculator unless explicit shop signal targets this mutation.
            if ($this->variantHasProtectedValue($existingVar, [self::SOURCE_MANUAL_OVERRIDE])) {
                continue;
            }
            if ($mutSignals === [] && $this->variantHasProtectedValue($existingVar, [self::SOURCE_ROT_ROCKS])) {
                continue;
            }

            if ($mutSignals !== []) {
                [$vMutTier1] = $this->evaluateShopSignal($mutSignals, $rarFloor);
                $mutVal = (float) self::roundTick($vMutTier1);
            } else {
                $mutVal = (float) self::roundTick($effectiveBaseVal * $meta['value_multiplier']);
            }

            $hadMarketValue = $this->variantHasProtectedValue($existingVar, [self::SOURCE_MARKET_MODEL]);
            if (! $hadMarketValue) {
                $mutationsBackfilled++;
            }

            if ($dryRun) {
                $currentValuesUpserted++;
                $observationsCreated++;

                continue;
            }

            if ($marketSource === null) {
                continue;
            }

            $mutVariant = $this->ensureStandardMutationVariant($item, $meta, self::SOURCE_MARKET_MODEL, $demand, $trend);
            $res = $this->persistVariantValuation(
                $mutVariant,
                $marketSource,
                $mutVal,
                $demand,
                $mutSignals !== [] ? 92 : 85,
                [
                    'mode' => $mutSignals !== [] ? 'mutation_shop_calibrated' : 'standard_multiplier_derived',
                    'multiplier' => $meta['value_multiplier'],
                ]
            );
            $currentValuesUpserted++;
            if ($res['observed']) {
                $observationsCreated++;
            }
            $todayPoints[$mutVariant->id] = $mutVal;
        }

        if (! $dryRun && ($writeBaseMarketCv || $mutationsBackfilled > 0)) {
            $attrs = is_array($item->attributes_json) ? $item->attributes_json : [];
            $existingMarket = is_array($attrs['market_model'] ?? null) ? $attrs['market_model'] : [];
            $historyMap = is_array($existingMarket['history'] ?? null) ? $existingMarket['history'] : [];
            if ($dayOpenVal !== null && $historyMap === []) {
                $yesterday = Carbon::parse($today)->subDay()->toDateString();
                $historyMap[$yesterday] = (float) round($dayOpenVal);
            }
            $historyMap[$today] = $effectiveBaseVal;
            ksort($historyMap);
            if (count($historyMap) > 14) {
                $historyMap = array_slice($historyMap, -14, null, true);
            }

            if ($writeBaseMarketCv) {
                $attrs['market_model'] = [
                    'robux_value' => (int) round($effectiveBaseVal),
                    'base_income' => $baseIncome > 0.0 ? $baseIncome : null,
                    'demand' => $demand,
                    'trend' => $trend,
                    'mode' => $mode,
                    'basis' => $basis,
                    'day_anchor_date' => $today,
                    'day_open_value' => $dayOpenVal !== null ? (int) round($dayOpenVal) : null,
                    'history' => $historyMap,
                    'updated_at' => Carbon::now()->toIso8601String(),
                ];

                $item->attributes_json = $attrs;
                $this->clearStalePendingObservationCopy($item);
                $item->save();
            }
        }

        if (! $dryRun && $effectiveBaseVal > 0.0 && ! $writeBaseMarketCv) {
            if ($this->clearStalePendingObservationCopy($item)) {
                $item->save();
            }
        }

        $historyUpdated = false;
        if (! $dryRun && $todayPoints !== []) {
            $this->historyWriter->mergeToday((string) $item->slug, $todayPoints, $today);
            $historyUpdated = true;
        }

        return [
            'mutations_backfilled' => $mutationsBackfilled,
            'current_values_upserted' => $currentValuesUpserted,
            'observations_created' => $observationsCreated,
            'history_updated' => $historyUpdated,
        ];
    }

    private function clearStalePendingObservationCopy(SeoItem $item): bool
    {
        $changed = false;
        $attrs = is_array($item->attributes_json) ? $item->attributes_json : [];
        $fandomNote = (string) ($attrs['fandom']['note'] ?? '');
        if ($fandomNote !== '' && stripos($fandomNote, 'pending market observation') !== false) {
            $attrs['fandom']['note'] = 'Income and cost verified from Fandom infobox.';
            $item->attributes_json = $attrs;
            $changed = true;
        }

        $description = (string) ($item->description ?? '');
        if ($description !== '' && stripos($description, 'pending market observation') !== false) {
            $cleaned = preg_replace(
                '/\s*[^.!?\n]*\bpending\s+market\s+observation\.?/i',
                '',
                $description
            );
            if (is_string($cleaned)) {
                $cleaned = trim((string) preg_replace('/\s{2,}/', ' ', $cleaned));
                if ($cleaned !== $description) {
                    $item->description = $cleaned;
                    $changed = true;
                }
            }
        }

        return $changed;
    }

    /**
     * @param  list<string>  $sourceSlugs
     */
    private function variantHasProtectedValue(?SeoItemVariant $variant, array $sourceSlugs): bool
    {
        if ($variant === null || ! $variant->relationLoaded('currentValues')) {
            return false;
        }

        return $variant->currentValues->contains(
            static fn (SeoItemCurrentValue $cv): bool => in_array((string) ($cv->source?->slug ?? ''), $sourceSlugs, true)
                && ($cv->source?->enabled ?? true)
                && $cv->value_normalized !== null
                && (float) $cv->value_normalized > 0.0
        );
    }

    private function ensureBaseVariant(SeoItem $item): SeoItemVariant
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
     * @param  array{name: string, slug: string, game_multiplier: float, value_multiplier?: float, image: ?string}  $meta
     */
    private function ensureStandardMutationVariant(
        SeoItem $item,
        array $meta,
        string $catalogSource,
        string $demand,
        string $trend,
    ): SeoItemVariant {
        $variantKey = 'mutation-'.$meta['slug'];
        $existing = SeoItemVariant::query()
            ->where('seo_item_id', $item->id)
            ->where('variant_key', $variantKey)
            ->first();

        $attrs = is_array($existing?->attributes_json) ? $existing->attributes_json : [];
        if (trim((string) ($attrs['rot_id'] ?? '')) === '') {
            $attrs['catalog_source'] = $catalogSource;
        }
        if (empty($attrs['calculator_image_url']) && ! empty($meta['image'])) {
            $attrs['calculator_image_url'] = $meta['image'];
        }
        $attrs['demand'] = $demand;
        $attrs['trend'] = $trend;
        if (isset($meta['value_multiplier'])) {
            $attrs['value_multiplier'] = $meta['value_multiplier'];
        }

        if ($existing !== null) {
            $existing->fill([
                'variant_name' => $existing->variant_name ?: $meta['name'],
                'variant_type' => 'mutation',
                'mutation' => $existing->mutation ?: $meta['name'],
                'mutation_name' => $existing->mutation_name ?: $meta['name'],
                'trait' => '',
                'trait_name' => '',
                'multiplier' => $existing->multiplier !== null && (float) $existing->multiplier > 0
                    ? (float) $existing->multiplier
                    : $meta['game_multiplier'],
                'sort_order' => $existing->sort_order ?: 10,
                'attributes_json' => $attrs,
            ])->save();

            return $existing;
        }

        return SeoItemVariant::query()->create([
            'seo_item_id' => $item->id,
            'variant_key' => $variantKey,
            'variant_name' => $meta['name'],
            'variant_type' => 'mutation',
            'mutation' => $meta['name'],
            'mutation_name' => $meta['name'],
            'trait' => '',
            'trait_name' => '',
            'multiplier' => $meta['game_multiplier'],
            'sort_order' => 10,
            'attributes_json' => $attrs,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payloadJson
     * @return array{observed: bool, changed: bool}
     */
    private function persistVariantValuation(
        SeoItemVariant $variant,
        SeoValueSource $source,
        float $value,
        string $demand,
        int $confidence,
        array $payloadJson = [],
    ): array {
        $now = Carbon::now();
        $hash = sha1((string) json_encode([$variant->id, $source->slug, round($value, 4), $demand]));
        $existing = SeoItemCurrentValue::query()
            ->where('seo_item_variant_id', $variant->id)
            ->where('seo_value_source_id', $source->id)
            ->first();

        $changed = $existing === null
            || round((float) $existing->value_normalized, 4) !== round($value, 4)
            || (string) ($existing->demand ?? '') !== $demand;

        $cvAttributes = [
            'collected_at' => $now,
            'changed_at' => $changed ? $now : ($existing?->changed_at ?? $now),
            'exist_count_raw' => '',
            'value_raw' => (string) (round($value, 4) == (int) round($value) ? (int) round($value) : round($value, 4)),
            'value_normalized' => round($value, 4),
            'currency' => 'ROBUX',
            'demand' => $demand,
            'confidence' => $confidence,
            'source_payload_hash' => $hash,
        ];

        $currentValue = SeoItemCurrentValue::query()->updateOrCreate(
            [
                'seo_item_variant_id' => $variant->id,
                'seo_value_source_id' => $source->id,
            ],
            $cvAttributes
        );

        $recentExists = SeoItemObservation::query()
            ->where('seo_item_variant_id', $variant->id)
            ->where('seo_value_source_id', $source->id)
            ->where('observed_at', '>=', $now->copy()->subHours(12))
            ->where('source_payload_hash', $hash)
            ->exists();

        if ($recentExists) {
            return ['observed' => false, 'changed' => $changed];
        }

        $obsData = [
            'seo_item_variant_id' => $variant->id,
            'seo_value_source_id' => $source->id,
            'observed_at' => $now,
            'exist_count_raw' => '',
            'value_raw' => $cvAttributes['value_raw'],
            'value_normalized' => round($value, 4),
            'currency' => 'ROBUX',
            'demand' => $demand,
            'confidence' => $confidence,
            'source_payload_hash' => $hash,
        ];
        if ($payloadJson !== [] && Schema::hasColumn('seo_item_observations', 'source_payload_json')) {
            $obsData['source_payload_json'] = $payloadJson;
        }

        $observation = new SeoItemObservation($obsData);
        $observation->id = $this->nextObservationId();
        $observation->save();

        if (Schema::hasColumn('seo_item_current_values', 'last_observation_id')) {
            $currentValue->forceFill(['last_observation_id' => $observation->id])->save();
        }

        return ['observed' => true, 'changed' => $changed];
    }

    private function resolveSevenDayAnchor(
        SeoItem $item,
        ?int $baseVariantId,
        float $fallbackLiveVal,
        array $existingMarketMeta,
        string $today,
    ): float {
        $cutoffDate = Carbon::parse($today)->subDays(7)->toDateString();
        $candidates = [];

        if (is_array($existingMarketMeta['history'] ?? null)) {
            foreach ($existingMarketMeta['history'] as $d => $val) {
                if (is_string($d) && is_numeric($val) && (float) $val > 0.0 && $d < $today) {
                    $candidates[$d] = (float) $val;
                }
            }
        }

        if ($baseVariantId !== null) {
            $fileHistory = $this->historyWriter->read((string) $item->slug);
            $series = $fileHistory['variants'][(string) $baseVariantId] ?? [];
            foreach ($series as $point) {
                $d = (string) ($point['date'] ?? '');
                $val = $point['value'] ?? null;
                if ($d !== '' && $d < $today && is_numeric($val) && (float) $val > 0.0 && ! isset($candidates[$d])) {
                    $candidates[$d] = (float) $val;
                }
            }
        }

        if ($candidates === []) {
            return $fallbackLiveVal;
        }

        ksort($candidates);
        $atOrBeforeCutoff = null;
        $earliestWithinWindow = null;
        foreach ($candidates as $d => $val) {
            if ($d <= $cutoffDate) {
                $atOrBeforeCutoff = $val;
            } elseif ($earliestWithinWindow === null) {
                $earliestWithinWindow = $val;
            }
        }

        return $atOrBeforeCutoff ?? $earliestWithinWindow ?? $fallbackLiveVal;
    }

    private function resolveHighestPriorityCurrentValue(?SeoItemVariant $variant): ?SeoItemCurrentValue
    {
        if ($variant === null || ! $variant->relationLoaded('currentValues')) {
            return null;
        }

        $priorityOrder = array_flip(self::VALUE_SOURCE_PRIORITY);

        return $variant->currentValues
            ->filter(static fn (SeoItemCurrentValue $cv): bool => ($cv->source?->enabled ?? true)
                && $cv->value_normalized !== null
                && (float) $cv->value_normalized > 0.0)
            ->sortBy(static function (SeoItemCurrentValue $cv) use ($priorityOrder): int {
                $slug = (string) ($cv->source?->slug ?? '');

                return $priorityOrder[$slug] ?? 999;
            })
            ->first();
    }

    /**
     * @param  iterable<SeoItem>  $items
     * @return array<string, float>
     */
    private function collectAnchorBaselines(iterable $items): array
    {
        $anchors = [];
        foreach ($items as $item) {
            $baseVar = $item->variants->firstWhere('variant_key', 'base')
                ?? $item->variants->firstWhere('variant_type', 'base');
            $cv = $this->resolveHighestPriorityCurrentValue($baseVar);
            if ($cv !== null && $cv->value_normalized !== null && (float) $cv->value_normalized > 0.0) {
                $anchors[(string) $item->slug] = (float) $cv->value_normalized;
            }
        }

        return $anchors;
    }

    /**
     * Tier-2 on-site `/trading` demand/supply Bayesian shrinkage metrics (cold-start safe).
     *
     * @param  list<int>  $itemIds
     * @return array<int, array{b_trade: float, w2: float}>
     */
    private function collectTradeMetrics(array $itemIds): array
    {
        if ($itemIds === []
            || ! Schema::hasTable('seo_trade_listings')
            || ! Schema::hasTable('seo_trade_listing_items')) {
            return [];
        }

        $since = Carbon::now()->subDays(14);
        $rows = DB::table('seo_trade_listing_items as li')
            ->join('seo_trade_listings as l', 'l.id', '=', 'li.listing_id')
            ->whereIn('li.seo_item_id', $itemIds)
            ->whereIn('l.status', [
                TradeListing::STATUS_OPEN,
                TradeListing::STATUS_PENDING,
                TradeListing::STATUS_PENDING_CONFIRMATION,
                TradeListing::STATUS_COMPLETED,
            ])
            ->where('l.created_at', '>=', $since)
            ->get(['li.seo_item_id', 'li.side', 'l.owner_user_id', 'l.status', 'l.id']);

        if ($rows->isEmpty()) {
            return [];
        }

        $grouped = [];
        foreach ($rows as $r) {
            $id = (int) $r->seo_item_id;
            $grouped[$id] ??= ['look_users' => [], 'offer_users' => [], 'completed_listings' => []];
            if ($r->side === TradeListingItem::SIDE_LOOKING && $r->owner_user_id !== null) {
                $grouped[$id]['look_users'][(int) $r->owner_user_id] = true;
            } elseif ($r->side === TradeListingItem::SIDE_OFFERING && $r->owner_user_id !== null) {
                $grouped[$id]['offer_users'][(int) $r->owner_user_id] = true;
            }
            if ($r->status === TradeListing::STATUS_COMPLETED) {
                $grouped[$id]['completed_listings'][(int) $r->id] = true;
            }
        }

        $metrics = [];
        foreach ($grouped as $itemId => $stat) {
            $uLook = count($stat['look_users']);
            $uOffer = count($stat['offer_users']);
            $nComp = count($stat['completed_listings']);
            $bTrade = ($uLook + 2 * $nComp - $uOffer) / ($uLook + 2 * $nComp + $uOffer + 6.0);
            $w2 = 0.20 * max(0.0, ($uLook + $uOffer - 2.0)) / ($uLook + $uOffer + 8.0);
            $metrics[$itemId] = [
                'b_trade' => $bTrade,
                'w2' => $w2,
            ];
        }

        return $metrics;
    }

    /**
     * @param  array<string, mixed>  $rot
     * @param  array<string, mixed>  $marketMeta
     */
    private function extractItemBaseIncome(SeoItem $item, array $rot, array $marketMeta): float
    {
        if (isset($rot['base_income']) && is_numeric($rot['base_income'])) {
            return (float) $rot['base_income'];
        }
        if (isset($marketMeta['base_income']) && is_numeric($marketMeta['base_income'])) {
            return (float) $marketMeta['base_income'];
        }

        $parsed = SabShopSignalParserService::parseIncomeString($item->avg_coins_raw);
        if ($parsed !== null) {
            return $parsed;
        }

        $digits = preg_replace('/[^0-9.]/', '', (string) $item->avg_coins_raw);

        return is_numeric($digits) ? (float) $digits : 0.0;
    }

    private function isDecemberEventObtain(string $obtain): bool
    {
        $low = strtolower($obtain);

        return str_contains($low, 'christmas')
            || str_contains($low, 'star lucky')
            || str_contains($low, 'santa')
            || str_contains($low, 'candy cane');
    }

    private static function classifyExistingDemand(float $dScore): string
    {
        return match (true) {
            $dScore >= 76.0 => 'AMAZING',
            $dScore >= 60.0 => 'HIGH',
            $dScore >= 40.0 => 'NORMAL',
            $dScore >= 24.0 => 'LOW',
            default => 'TERRIBLE',
        };
    }

    private static function parseRobuxFromObtain(string $obtain): ?float
    {
        if (preg_match('/([0-9][0-9,]*)\s*Robux/i', $obtain, $m)) {
            return (float) str_replace(',', '', $m[1]);
        }

        return null;
    }

    private static function parseSerialCapFromObtain(string $obtain): ?int
    {
        if (preg_match('/Limited\s+([0-9][0-9,]*)\s*(?:Stock|Serial)/i', $obtain, $m)) {
            return (int) str_replace(',', '', $m[1]);
        }

        return null;
    }

    /**
     * @param  list<float>  $arr
     */
    private static function median(array $arr): float
    {
        if ($arr === []) {
            return 0.0;
        }
        sort($arr);
        $n = count($arr);
        $mid = (int) floor(($n - 1) / 2);

        return ($n % 2 === 1)
            ? (float) $arr[$mid]
            : (((float) $arr[$mid] + (float) $arr[$mid + 1]) / 2.0);
    }

    private function nextObservationId(): int
    {
        $this->nextObservationId ??= ((int) SeoItemObservation::query()->max('id')) + 1;

        return $this->nextObservationId++;
    }

    /**
     * @param  ?callable(string): void  $onProgress
     */
    private function report(?callable $onProgress, string $message): void
    {
        if (is_callable($onProgress)) {
            $onProgress($message);
        }
    }
}
