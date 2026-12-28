<?php

namespace App\Services\Seo;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoSite;
use App\Models\TradeListing;
use App\Models\TradeUser;
use App\Support\SabCanonicalSlugs;
use App\Support\TradePaths;
use App\Support\TradeProfileAccess;
use App\Support\TradeSchema;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class SabSitemapBuilder
{
    public const SHARD_SIZE = 50000;

    private const CACHE_KEY_PREFIX = 'sab:sitemap:v1:';

    private const CACHE_KEYS_INDEX = 'sab:sitemap:v1:keys';

    public function __construct(
        private readonly SabRenderService $render,
    ) {}

    public static function forgetCache(): void
    {
        $keys = Cache::get(self::CACHE_KEYS_INDEX, []);
        if (is_array($keys)) {
            foreach ($keys as $key) {
                if (is_string($key) && $key !== '') {
                    Cache::forget($key);
                }
            }
        }
        Cache::forget(self::CACHE_KEYS_INDEX);
    }

    public function indexXml(): string
    {
        $origin = rtrim($this->render->publicWwwOrigin(), '/');

        return $this->rememberXml(
            self::CACHE_KEY_PREFIX.sha1($origin.':index'),
            function () use ($origin): string {
                $locs = [$origin.'/sitemaps/main.xml'];
                $tradingShards = $this->tradingShardCount();
                for ($i = 1; $i <= $tradingShards; $i++) {
                    $locs[] = $origin.'/sitemaps/trading-'.$i.'.xml';
                }
                $profileShards = $this->profileShardCount();
                for ($i = 1; $i <= $profileShards; $i++) {
                    $locs[] = $origin.'/sitemaps/profiles-'.$i.'.xml';
                }

                return $this->indexDocument($locs);
            },
        );
    }

    public function shardXml(string $name): string
    {
        if ($name !== 'main'
            && ! preg_match('/^trading-([1-9][0-9]*)$/', $name)
            && ! preg_match('/^profiles-([1-9][0-9]*)$/', $name)) {
            abort(404);
        }

        $origin = rtrim($this->render->publicWwwOrigin(), '/');

        return $this->rememberXml(
            self::CACHE_KEY_PREFIX.sha1($origin.':shard:'.$name),
            function () use ($name): string {
                if ($name === 'main') {
                    return $this->urlset($this->mainUrls());
                }
                if (preg_match('/^trading-([1-9][0-9]*)$/', $name, $m)) {
                    return $this->urlset($this->tradingUrls((int) $m[1]));
                }
                if (preg_match('/^profiles-([1-9][0-9]*)$/', $name, $m)) {
                    return $this->urlset($this->profileUrls((int) $m[1]));
                }

                abort(404);
            },
        );
    }

    /**
     * @param  callable(): string  $builder
     */
    private function rememberXml(string $cacheKey, callable $builder): string
    {
        $ttl = (int) config('sab.sitemap_cache_ttl', 14400);
        if ($ttl <= 0) {
            return $builder();
        }

        $cached = Cache::get($cacheKey);
        if (is_string($cached)) {
            return $cached;
        }

        $xml = $builder();
        Cache::put($cacheKey, $xml, $ttl);

        $keys = Cache::get(self::CACHE_KEYS_INDEX, []);
        $keys = is_array($keys) ? $keys : [];
        if (! in_array($cacheKey, $keys, true)) {
            $keys[] = $cacheKey;
            Cache::put(self::CACHE_KEYS_INDEX, $keys, max($ttl, 86400));
        }

        return $xml;
    }

    /**
     * @return list<array{path: string, body: string}>
     */
    public function staticFiles(): array
    {
        $files = [
            ['path' => 'sitemap.xml', 'body' => $this->indexXml()],
            ['path' => 'sitemaps/main.xml', 'body' => $this->urlset($this->mainUrls())],
        ];
        $tradingShards = $this->tradingShardCount();
        for ($i = 1; $i <= $tradingShards; $i++) {
            $files[] = ['path' => 'sitemaps/trading-'.$i.'.xml', 'body' => $this->urlset($this->tradingUrls($i))];
        }
        $profileShards = $this->profileShardCount();
        for ($i = 1; $i <= $profileShards; $i++) {
            $files[] = ['path' => 'sitemaps/profiles-'.$i.'.xml', 'body' => $this->urlset($this->profileUrls($i))];
        }

        return $files;
    }

    /**
     * @return list<array{loc: string, lastmod?: string, priority?: string}>
     */
    public function mainUrls(): array
    {
        $baseUrl = rtrim($this->render->publicWwwOrigin(), '/');
        $urls = [];
        try {
            $site = SeoSite::query()->where('slug', SabRenderService::SITE_SLUG)->first();
            $game = $site
                ? SeoGame::query()->where('seo_site_id', $site->id)->where('slug', SabRenderService::sitemapGameSlug())->first()
                : null;
            $items = $game ? $this->render->loadItemsForSitemap($game) : collect();
            $news = $site ? $this->render->loadPublishedNewsForSitemap($site) : collect();
            $staticPages = $site ? $this->render->loadPublishedStaticPagesForSitemap($site) : collect();
            $codesLastmod = null;
            try {
                $codesLastmod = $this->extractDateString($this->render->codesDataForSitemap()['verified_at'] ?? null);
            } catch (\Throwable) {
                $codesLastmod = null;
            }

            $en = SabRenderService::sitemapDefaultLocale();
            $renderableItems = $items->filter(
                fn (SeoItem $item): bool => SabRenderService::sitemapShouldRenderProduct($item)
                    && SabRenderService::sitemapShouldIndexProductSlug((string) $item->slug)
                    && ! SabCanonicalSlugs::isDuplicateAliasSlug((string) $item->slug)
                    && ! SabCanonicalSlugs::isUnlistedMiscOrShellSlug((string) $item->slug)
            );
            $latestItemLastmod = $renderableItems
                ->map(fn (SeoItem $item): ?string => $item->updated_at?->toDateString())
                ->filter()
                ->max();

            $calcLastmod = $this->extractDateString(SabCalculatorCatalogService::readManifest()['synced_at'] ?? null) ?? $latestItemLastmod;
            $existLastmod = $this->extractDateString(SabExistCountCatalogService::read()['generated_at'] ?? null) ?? $latestItemLastmod;
            $wikiLastmod = $this->extractDateString(SabWikiCatalogService::read()['generated_at'] ?? null) ?? $latestItemLastmod;
            $newsLastmod = optional($news->where('locale', $en)->sortByDesc('updated_at')->first())->updated_at?->toDateString();
            $homeCandidates = array_values(array_filter([$existLastmod, $calcLastmod, $wikiLastmod, $newsLastmod]));
            $homeLastmod = $homeCandidates !== [] ? max($homeCandidates) : null;

            $multilingualGroups = [
                ['path' => 'index.html', 'priority' => '1.0', 'lastmod' => $homeLastmod],
                ['path' => SabRenderService::PAGE_EXIST_COUNTS_LIST, 'priority' => '0.85', 'lastmod' => $existLastmod],
                ['path' => SabRenderService::PAGE_VALUE_LIST, 'priority' => '0.85', 'lastmod' => $calcLastmod],
                ['path' => SabRenderService::PAGE_TRADING_CALCULATOR, 'priority' => '0.85', 'lastmod' => $calcLastmod],
                ['path' => SabRenderService::PAGE_CODES, 'priority' => '0.9', 'lastmod' => $codesLastmod],
                ['path' => SabRenderService::gamesIndexPublicPath(), 'priority' => '0.75', 'lastmod' => null],
            ];
            foreach (array_keys(SabRenderService::gamesCatalog()) as $gameSlug) {
                $multilingualGroups[] = [
                    'path' => SabRenderService::gamePublicPath($gameSlug),
                    'priority' => '0.7',
                    'lastmod' => null,
                ];
            }

            foreach ($multilingualGroups as $group) {
                $alternates = [];
                foreach (SabRenderService::HOME_LOCALES as $altLocale) {
                    $alternates[] = [
                        'hreflang' => $altLocale === 'pt' ? 'pt-BR' : $altLocale,
                        'href' => $this->render->localePublicUrlForSitemap($baseUrl, $altLocale, $group['path']),
                    ];
                }
                $alternates[] = [
                    'hreflang' => 'x-default',
                    'href' => $this->render->localePublicUrlForSitemap($baseUrl, $en, $group['path']),
                ];

                foreach (SabRenderService::HOME_LOCALES as $locale) {
                    $entry = $this->urlEntry(
                        $this->render->localePublicUrlForSitemap($baseUrl, $locale, $group['path']),
                        $group['priority'],
                        $group['lastmod'],
                    );
                    $entry['alternates'] = $alternates;
                    $urls[] = $entry;
                }
            }

            $urls[] = ['loc' => $this->render->localePublicUrlForSitemap($baseUrl, $en, SabRenderService::PAGE_EXIST_COUNT_GALLERY), 'priority' => '0.8'];
            $urls[] = $this->urlEntry($this->render->localePublicUrlForSitemap($baseUrl, $en, SabRenderService::PAGE_VALUE_CHANGES), '0.85', $calcLastmod);
            $urls[] = $this->urlEntry($this->render->localePublicUrlForSitemap($baseUrl, $en, SabRenderService::PAGE_WIKI), '0.85', $wikiLastmod);
            foreach (SabWikiPageDefinitions::shippingPageSlugs() as $slug) {
                $urls[] = $this->urlEntry($this->render->localePublicUrlForSitemap($baseUrl, $en, $slug), '0.8', $wikiLastmod);
            }
            $urls[] = $this->urlEntry($this->render->localePublicUrlForSitemap($baseUrl, $en, 'news'), '0.75', $newsLastmod);

            foreach ($renderableItems as $item) {
                $urls[] = $this->urlEntry(
                    $this->render->localePublicUrlForSitemap($baseUrl, $en, 'products/'.SabCanonicalSlugs::canonicalSlug((string) $item->slug)),
                    '0.8',
                    $item->updated_at?->toDateString(),
                );
            }

            foreach ($news->where('locale', $en) as $article) {
                $row = [
                    'loc' => $this->render->localePublicUrlForSitemap($baseUrl, $en, 'news/'.$article->slug),
                    'priority' => '0.7',
                ];
                if ($article->updated_at) {
                    $row['lastmod'] = $article->updated_at->toDateString();
                }
                $urls[] = $row;
            }

            $legalSlugs = ['about-us', 'privacy-policy', 'terms-of-service'];
            $staticBySlug = $staticPages->keyBy('slug');
            foreach ($legalSlugs as $legalSlug) {
                $article = $staticBySlug->get($legalSlug);
                $row = [
                    'loc' => $this->render->localePublicUrlForSitemap($baseUrl, $en, $legalSlug),
                    'priority' => '0.5',
                ];
                if ($article?->updated_at) {
                    $row['lastmod'] = $article->updated_at->toDateString();
                }
                $urls[] = $row;
            }
        } catch (\Throwable) {
            $urls[] = ['loc' => $baseUrl, 'priority' => '1.0'];
        }

        foreach ([
            TradePaths::marketplace(),
            TradePaths::pending(),
            TradePaths::completed(),
        ] as $path) {
            $urls[] = ['loc' => $baseUrl.$path, 'priority' => '0.8'];
        }

        return $urls;
    }

    /**
     * @return list<array{loc: string, lastmod?: string, priority?: string}>
     */
    public function tradingUrls(int $shard): array
    {
        if (! TradeSchema::ready() || $shard < 1) {
            return [];
        }
        $origin = rtrim($this->render->publicWwwOrigin(), '/');
        $offset = ($shard - 1) * self::SHARD_SIZE;
        $rows = $this->indexableListingsQuery()
            ->orderBy('id')
            ->offset($offset)
            ->limit(self::SHARD_SIZE)
            ->get(['id', 'public_id', 'status', 'created_at', 'pending_at', 'completed_at']);

        return $rows->map(function (TradeListing $listing) use ($origin): array {
            $lastmod = match ($listing->status) {
                TradeListing::STATUS_PENDING, TradeListing::STATUS_PENDING_CONFIRMATION => optional($listing->pending_at)->toDateString()
                    ?: optional($listing->created_at)->toDateString(),
                TradeListing::STATUS_COMPLETED => optional($listing->completed_at)->toDateString()
                    ?: optional($listing->created_at)->toDateString(),
                default => optional($listing->created_at)->toDateString(),
            };
            $row = [
                'loc' => $origin.TradePaths::show($listing->public_id),
                'priority' => '0.6',
            ];
            if ($lastmod) {
                $row['lastmod'] = $lastmod;
            }

            return $row;
        })->all();
    }

    /**
     * @return list<array{loc: string, lastmod?: string, priority?: string}>
     */
    public function profileUrls(int $shard): array
    {
        if (! TradeSchema::ready() || $shard < 1) {
            return [];
        }
        $origin = rtrim($this->render->publicWwwOrigin(), '/');
        $offset = ($shard - 1) * self::SHARD_SIZE;

        return $this->eligibleProfilesQuery()
            ->orderBy('id')
            ->offset($offset)
            ->limit(self::SHARD_SIZE)
            ->get(['id', 'profile_id'])
            ->map(fn (TradeUser $user): array => [
                'loc' => $origin.$user->profilePath(),
                'priority' => '0.5',
            ])
            ->values()
            ->all();
    }

    private function tradingShardCount(): int
    {
        if (! TradeSchema::ready()) {
            return 0;
        }
        $count = $this->indexableListingsQuery()->count();

        return $count > 0 ? (int) ceil($count / self::SHARD_SIZE) : 0;
    }

    private function profileShardCount(): int
    {
        if (! TradeSchema::ready()) {
            return 0;
        }
        $eligible = $this->eligibleProfilesQuery()->count();

        return $eligible > 0 ? (int) ceil($eligible / self::SHARD_SIZE) : 0;
    }

    private function eligibleProfilesQuery()
    {
        $completedSql = '(select count(*) from seo_trade_listings as l_c where l_c.status = ? and (l_c.owner_user_id = seo_trade_users.id or l_c.counterparty_user_id = seo_trade_users.id))';
        $openSql = '(select count(*) from seo_trade_listings as l_o where l_o.status = ? and l_o.owner_user_id = seo_trade_users.id)';

        return TradeUser::query()
            ->where('account_status', TradeUser::STATUS_ACTIVE)
            ->where('profile_visibility', TradeUser::VISIBILITY_PUBLIC)
            ->where(function ($q): void {
                $q->where('moderation_status', '!=', TradeUser::MODERATION_RESTRICTED)
                    ->orWhereNull('moderation_status');
            })
            ->where(function ($q) use ($completedSql, $openSql): void {
                $q->whereRaw($completedSql.' >= 3', [TradeListing::STATUS_COMPLETED])
                    ->orWhereRaw('('.$completedSql.' + '.$openSql.') >= 5', [
                        TradeListing::STATUS_COMPLETED,
                        TradeListing::STATUS_OPEN,
                    ]);
            });
    }

    private function indexableListingsQuery()
    {
        return TradeListing::query()
            ->where(function ($q): void {
                $q->where(function ($open): void {
                    $open->where('status', TradeListing::STATUS_OPEN)
                        ->where(function ($exp): void {
                            $exp->whereNull('expires_at')
                                ->orWhere('expires_at', '>=', now());
                        });
                })->orWhereIn('status', [
                    TradeListing::STATUS_PENDING,
                    TradeListing::STATUS_PENDING_CONFIRMATION,
                    TradeListing::STATUS_COMPLETED,
                ]);
            })
            ->whereHas('owner', fn ($q) => TradeProfileAccess::constrainPublicIdentity($q))
            ->where(function ($q): void {
                $q->whereNull('counterparty_user_id')
                    ->orWhereHas('counterparty', fn ($inner) => TradeProfileAccess::constrainPublicIdentity($inner));
            });
    }

    /**
     * @return array{loc: string, lastmod?: string, priority?: string}
     */
    private function urlEntry(string $loc, string $priority, ?string $lastmod = null): array
    {
        $row = ['loc' => $loc];
        if ($lastmod !== null && $lastmod !== '') {
            $row['lastmod'] = $lastmod;
        }
        $row['priority'] = $priority;

        return $row;
    }

    private function extractDateString(mixed $timestamp): ?string
    {
        if (! is_string($timestamp) || trim($timestamp) === '') {
            return null;
        }
        $trimmed = trim($timestamp);
        if (preg_match('/^(\d{4}-\d{2}-\d{2})\b/', $trimmed, $m) === 1) {
            return $m[1];
        }
        try {
            return Carbon::parse($trimmed)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  list<string>  $locs
     */
    private function indexDocument(array $locs): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($locs as $loc) {
            $xml .= '  <sitemap><loc>'.htmlspecialchars($loc, ENT_XML1).'</loc></sitemap>'."\n";
        }
        $xml .= '</sitemapindex>';

        return $xml;
    }

    /**
     * @param  list<array{loc: string, lastmod?: string, priority?: string, alternates?: list<array{hreflang: string, href: string}>}>  $urls
     */
    private function urlset(array $urls): string
    {
        $hasAlternates = false;
        foreach ($urls as $u) {
            if (! empty($u['alternates'])) {
                $hasAlternates = true;
                break;
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= $hasAlternates
            ? '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n"
            : '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $u) {
            $xml .= "  <url>\n    <loc>".htmlspecialchars((string) $u['loc'], ENT_XML1)."</loc>\n";
            if (! empty($u['alternates'])) {
                foreach ($u['alternates'] as $alt) {
                    $hreflang = htmlspecialchars((string) $alt['hreflang'], ENT_XML1);
                    $href = htmlspecialchars((string) $alt['href'], ENT_XML1);
                    $xml .= "    <xhtml:link rel=\"alternate\" hreflang=\"{$hreflang}\" href=\"{$href}\" />\n";
                }
            }
            if (! empty($u['lastmod'])) {
                $xml .= '    <lastmod>'.$u['lastmod']."</lastmod>\n";
            }
            if (! empty($u['priority'])) {
                $xml .= '    <priority>'.$u['priority']."</priority>\n";
            }
            $xml .= "  </url>\n";
        }
        $xml .= '</urlset>';

        return $xml;
    }
}
