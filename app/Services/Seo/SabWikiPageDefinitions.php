<?php

namespace App\Services\Seo;

final class SabWikiPageDefinitions
{
    public const PAGE_ALL_BRAINROTS = 'wiki/all-brainrots';

    public const PAGE_WIKI_RITUALS = 'wiki/rituals';

    public const PAGE_WIKI_REBIRTHS = 'wiki/steal-a-brainrot-rebirth-list';

    public const PAGE_WIKI_ADMIN_ABUSE = 'wiki/admin-abuse';

    public const PAGE_WIKI_LUCKY_BLOCKS = 'wiki/all-lucky-blocks';

    public const PAGE_WIKI_FUSIONS = 'wiki/all-fusions';

    public const PAGE_WIKI_MUTATIONS = 'wiki/mutations';

    public const PAGE_WIKI_TRAITS = 'wiki/traits';

    public const PAGE_WIKI_TIER_LIST = 'wiki/tier-list';

    /**
     * Cloudflare Pages / Netlify `_redirects` rules. Trailing-slash URLs for
     * shipped pages must be hosted as 301s; Laravel .htaccess does not apply to the static mirror.
     *
     * @return list<string>
     */
    public static function staticRedirectRules(): array
    {
        $rules = [];
        foreach (['wiki', ...self::shippingPageSlugs()] as $slug) {
            $rules[] = '/'.$slug.'/ /'.$slug.' 301';
        }

        return $rules;
    }

    /** @var list<string> */
    public const RARITY_ORDER = [
        'common',
        'rare',
        'epic',
        'legendary',
        'mythic',
        'brainrot god',
        'secret',
        'og',
    ];

    /** @var array<string, string> */
    public const RARITY_PAGE_SLUGS = [
        'common' => 'wiki/all-common-brainrots',
        'rare' => 'wiki/all-rare-brainrots',
        'epic' => 'wiki/all-epic-brainrots',
        'legendary' => 'wiki/all-legendary-brainrots',
        'mythic' => 'wiki/all-mythic-brainrots',
        'brainrot god' => 'wiki/all-brainrot-god',
        'secret' => 'wiki/all-secret-brainrots',
        'og' => 'wiki/all-og-brainrots',
    ];

    /** @var array<string, string> */
    public const TOPIC_PAGE_SLUGS = [
        'lucky-blocks' => self::PAGE_WIKI_LUCKY_BLOCKS,
        'fusions' => self::PAGE_WIKI_FUSIONS,
        'rebirths' => self::PAGE_WIKI_REBIRTHS,
        'rituals' => self::PAGE_WIKI_RITUALS,
        'admin-abuse' => self::PAGE_WIKI_ADMIN_ABUSE,
        'mutations' => self::PAGE_WIKI_MUTATIONS,
        'traits' => self::PAGE_WIKI_TRAITS,
        'tier-list' => self::PAGE_WIKI_TIER_LIST,
    ];

    /** @var array<string, string> */
    public const SECTION_COPY = [
        'common' => 'Common Brainrots are the most accessible starting units and usually have the lowest in-game cost and income.',
        'rare' => 'Rare Brainrots are early-game units that appear less often and generally earn more than Common Brainrots.',
        'epic' => 'Epic Brainrots sit above the early tiers with stronger income and a higher in-game purchase cost.',
        'legendary' => 'Legendary Brainrots are harder to find and often mark the transition into higher-income collection goals.',
        'mythic' => 'Mythic Brainrots are high-tier units with stronger income and less frequent availability.',
        'brainrot god' => 'Brainrot God units are premium high-tier collectibles that can have limited or update-specific availability.',
        'secret' => 'Secret Brainrots cover a large group of event, machine, crafting, and limited-release collectibles.',
        'og' => 'OG Brainrots are among the rarest named tiers and should be checked carefully against current supply data.',
        'other' => 'Published items whose stored rarity is outside the eight standard tiers. They stay listed here instead of being dropped.',
    ];

    /**
     * @return list<string>
     */
    public static function rarityPageSlugs(): array
    {
        return array_values(self::RARITY_PAGE_SLUGS);
    }

    /**
     * @return list<string>
     */
    public static function catalogPageSlugs(): array
    {
        return [self::PAGE_ALL_BRAINROTS, ...self::rarityPageSlugs()];
    }

    /**
     * @return list<string>
     */
    public static function topicPageSlugs(): array
    {
        return array_values(self::TOPIC_PAGE_SLUGS);
    }

    /**
     * @return list<string>
     */
    public static function newPageSlugs(): array
    {
        return [...self::catalogPageSlugs(), ...self::topicPageSlugs()];
    }

    /**
     * Topic pages that ship this release. Other topic pages stay preview-only.
     *
     * @return list<string>
     */
    public static function shippingTopicPageSlugs(): array
    {
        return [
            self::PAGE_WIKI_TIER_LIST,
            self::PAGE_WIKI_REBIRTHS,
            self::PAGE_WIKI_ADMIN_ABUSE,
            self::PAGE_WIKI_MUTATIONS,
            self::PAGE_WIKI_TRAITS,
            self::PAGE_WIKI_FUSIONS,
            self::PAGE_WIKI_LUCKY_BLOCKS,
            self::PAGE_WIKI_RITUALS,
        ];
    }

    /**
     * Catalog pages plus the topic pages that ship this release.
     *
     * @return list<string>
     */
    public static function shippingPageSlugs(): array
    {
        return [...self::catalogPageSlugs(), ...self::shippingTopicPageSlugs()];
    }

    /**
     * Local preview topic pages. Routable, but not in sitemap, hub, or drawer.
     *
     * @return list<string>
     */
    public static function previewOnlyTopicPageSlugs(): array
    {
        return [];
    }

    /**
     * Pages that have a public /wiki/{slug} route.
     *
     * @return list<string>
     */
    public static function routablePageSlugs(): array
    {
        return [...self::shippingPageSlugs(), ...self::previewOnlyTopicPageSlugs()];
    }

    /**
     * @return list<string>
     */
    public static function nestedPreviewSlugs(): array
    {
        return array_values(array_unique(array_map(
            static fn (string $slug): string => basename($slug),
            self::routablePageSlugs()
        )));
    }

    public static function rarityKeyForPage(string $slug): ?string
    {
        $match = array_search($slug, self::RARITY_PAGE_SLUGS, true);

        return $match === false ? null : (string) $match;
    }

    public static function demandCssClass(?string $label): string
    {
        $key = strtolower(trim((string) $label));

        return match (true) {
            in_array($key, ['amazing', 'insane', 'high', 'booming'], true) => 'is-high',
            in_array($key, ['normal', 'medium'], true) => 'is-mid',
            $key === 'low' => 'is-low',
            $key === 'terrible' => 'is-bad',
            default => 'is-flat',
        };
    }

    public static function trendCssClass(?string $label): string
    {
        return match (strtolower(trim((string) $label))) {
            'rising' => 'is-up',
            'lowering' => 'is-down',
            default => 'is-flat',
        };
    }

    public static function rarityCssClass(?string $key): string
    {
        return match ($key) {
            'common' => 'brainrot-rarity-common',
            'rare' => 'brainrot-rarity-rare',
            'epic' => 'brainrot-rarity-epic',
            'legendary' => 'brainrot-rarity-legendary',
            'mythic' => 'brainrot-rarity-mythic',
            'brainrot god' => 'brainrot-rarity-brainrot-god',
            'secret' => 'brainrot-rarity-secret',
            'og' => 'brainrot-rarity-og',
            default => 'brainrot-rarity-default',
        };
    }

    public static function topicKeyForPage(string $slug): ?string
    {
        $match = array_search($slug, self::TOPIC_PAGE_SLUGS, true);

        return $match === false ? null : (string) $match;
    }

    /**
     * @return array{title: string, description: string, h1: string, lead: string, og_alt: string, faqs: list<array{question: string, answer: string}>}
     */
    public static function copy(string $pageKey, int $count, ?string $rarestName = null, ?string $rarestCount = null): array
    {
        $listed = number_format($count);
        $hub = [
            'title' => 'Steal a Brainrot Wiki (SAB Wiki) — Brainrots & Values',
            'description' => 'Explore the Steal a Brainrot Wiki (SAB Wiki): all '.$listed.' Brainrots, 19 Rebirths, mutations, traits, Lucky Blocks, Admin Abuse schedule, and trade values.',
            'h1' => 'Steal a Brainrot Wiki (SAB Wiki)',
            'lead' => 'Use this Steal a Brainrot Wiki to browse every Brainrot rarity, then open SAB Values, the SAB Calculator, or SAB Exist Count tools to compare trade value, income, and supply across '.$listed.' published Brainrots.',
            'og_alt' => 'Steal a Brainrot Wiki with SAB Values, Calculator, and Exist Count tools.',
            'faqs' => [
                [
                    'question' => 'What is Steal a Brainrot?',
                    'answer' => 'Steal a Brainrot is a Roblox experience where players collect Brainrots that generate income and build a collection. This independent Wiki focuses on stored catalog, value, and supply data.',
                ],
                [
                    'question' => 'What are SAB Values?',
                    'answer' => 'SAB Values are community trade-value references from this site. Open the SAB Values list to review current value, previous value, demand, and trend. They are not official Roblox prices or guaranteed trade outcomes.',
                ],
                [
                    'question' => 'How does the SAB Calculator work?',
                    'answer' => 'The SAB Calculator compares the items in Your Offer and You Receive using stored values, mutations, traits, and income, then returns a W/F/L reference. It does not guarantee that another player will accept a trade.',
                ],
                [
                    'question' => 'What is SAB Exist Count?',
                    'answer' => 'SAB Exist Count is the tracked number of copies of a Brainrot in player possession. A confirmed count is shown as a number, an estimate is labeled, and missing data is shown as Unknown.',
                ],
                [
                    'question' => 'What is the difference between Cost, Income, Exist Count, and Trade Value?',
                    'answer' => 'Cost is the in-game purchase or acquisition price, Income is the cash generated per second, Exist Count tracks supply, and Trade Value is a community market signal used when comparing offers.',
                ],
                [
                    'question' => 'How often are SAB Values and Exist Counts updated?',
                    'answer' => 'SAB Values and the SAB Exist Count List update when their stored sources refresh and confirmed data changes. The page date reflects actual stored updates rather than the page render time.',
                ],
                [
                    'question' => 'How can I find the rarest Brainrot?',
                    'answer' => $rarestName
                        ? 'Open the SAB Exist Count List and sort from the lowest confirmed count. '.$rarestName.' currently has the lowest confirmed count shown in this Wiki at '.$rarestCount.', but counts can change and estimates are not treated as confirmed totals.'
                        : 'Open the SAB Exist Count List and sort from the lowest confirmed count. There is not enough confirmed data to name one rarest Brainrot, and estimated ranges are not treated as confirmed totals.',
                ],
                [
                    'question' => 'Are SAB Values official Roblox prices?',
                    'answer' => 'No. SAB Values are independent community references for comparing trades. They are not official Roblox prices, guaranteed offers, or a promise that another player will accept a trade.',
                ],
            ],
        ];

        $pages = [
            'wiki' => $hub,
            self::PAGE_ALL_BRAINROTS => [
                'title' => 'All '.$listed.' Brainrots in Steal a Brainrot — Cost & Income',
                'description' => 'Full list of all '.$listed.' Steal a Brainrot Brainrots with base cost, income per second, exist count, rarity, and trade value. Search or sort any row.',
                'h1' => 'All Brainrots in Steal a Brainrot',
                'lead' => $listed.' published items with stored cost, income, exist count, and trade value. Search or sort any row. Missing values stay Unknown.',
                'og_alt' => 'Complete Steal a Brainrot catalog with cost, income, exist count, and trade value.',
                'faqs' => [
                    [
                        'question' => 'Does this page list every published Brainrot?',
                        'answer' => 'Yes. This catalog currently lists '.$listed.' published items that pass the SAB index rules. Open a rarity page when you only want one tier.',
                    ],
                    [
                        'question' => 'Why is a value shown as Unknown?',
                        'answer' => 'Unknown means the stored field is empty. This page does not invent a zero or an estimate for a missing cost, income, exist count, or trade value.',
                    ],
                ],
            ],
            self::RARITY_PAGE_SLUGS['og'] => [
                'title' => 'All '.$listed.' OG Brainrots in Steal a Brainrot — Cost & Value',
                'description' => 'There are '.$listed.' tracked OG Brainrots in Steal a Brainrot. Compare every OG Brainrot’s cost, income, exist count, and trade value in one sortable list.',
                'h1' => 'All OG Brainrots',
                'lead' => $listed.' published OG Brainrots. OG is the top named tier; exist count and trade value still have to be checked on the row.',
                'og_alt' => 'OG Brainrot list with exist count and trade value.',
                'faqs' => [
                    [
                        'question' => 'How many OG Brainrots are in Steal a Brainrot?',
                        'answer' => 'There are currently '.$listed.' published OG Brainrots from stored SAB data. The count is not a fixed lore number.',
                    ],
                    [
                        'question' => 'Does OG rarity prove a low Exist Count?',
                        'answer' => 'No. OG is a game label. Confirm the stored exist count and trade value before treating an OG item as scarce or expensive.',
                    ],
                ],
            ],
            self::RARITY_PAGE_SLUGS['secret'] => [
                'title' => 'All Secret Brainrots in SAB — Values & Exist Count List',
                'description' => $listed.' published Secret Brainrots in Steal a Brainrot with live trade values, exist count, income, and cost. Compare supply and rarity signals before trading.',
                'h1' => 'All Secret Brainrots',
                'lead' => $listed.' published Secret Brainrots. Secret often covers event or limited items; exist count and trade value still have to be checked on the row.',
                'og_alt' => 'Secret Brainrot list with exist count and trade value.',
                'faqs' => [
                    [
                        'question' => 'Are all Secret Brainrots rare in supply?',
                        'answer' => 'Not automatically. Secret is a rarity label. Use the stored exist count; an empty count stays Unknown.',
                    ],
                    [
                        'question' => 'Where do Secret Brainrots come from?',
                        'answer' => 'Stored obtain methods may mention events, machines, or limited drops. If obtain is empty, this page does not invent a route.',
                    ],
                ],
            ],
            self::RARITY_PAGE_SLUGS['brainrot god'] => [
                'title' => 'All Brainrot God Items in Steal a Brainrot | Exist Count',
                'description' => $listed.' published Brainrot God items with stored cost, income, exist count, and trade value. This tier sits below OG and is not “Godly”.',
                'h1' => 'All Brainrot God Brainrots',
                'lead' => $listed.' published Brainrot God items. This premium tier sits below OG; exist count and trade value still have to be checked on the row.',
                'og_alt' => 'Brainrot God list with exist count and trade value.',
                'faqs' => [
                    [
                        'question' => 'Is Brainrot God the same as OG?',
                        'answer' => 'No. Brainrot God sits below OG in the stored rarity order. Check each row’s exist count instead of assuming one tier is always scarcer.',
                    ],
                    [
                        'question' => 'Can Brainrot God items be update-specific?',
                        'answer' => 'Yes. Availability can be limited. This page only shows stored catalog fields, not a live spawn timer.',
                    ],
                ],
            ],
            self::RARITY_PAGE_SLUGS['mythic'] => [
                'title' => 'All Mythic Brainrots in Steal a Brainrot | Exist Count',
                'description' => $listed.' published Mythic Brainrots with stored cost, income, exist count, and trade value. Mythic sits above Legendary. Missing values stay Unknown.',
                'h1' => 'All Mythic Brainrots',
                'lead' => $listed.' published Mythic Brainrots. Mythic sits above Legendary; exist count and trade value still have to be checked on the row.',
                'og_alt' => 'Mythic Brainrot catalog with exist count and trade value.',
                'faqs' => [
                    [
                        'question' => 'Is Mythic more valuable than Legendary?',
                        'answer' => 'Not by label alone. Compare stored income and trade value. A missing trade value stays Unknown.',
                    ],
                    [
                        'question' => 'Why is an Exist Count labeled Estimate?',
                        'answer' => 'Estimate means the stored supply is a range, not a confirmed total. Confirmed counts have no Estimate badge.',
                    ],
                ],
            ],
            self::RARITY_PAGE_SLUGS['legendary'] => [
                'title' => 'All Legendary Brainrots in Steal a Brainrot | Exist Count',
                'description' => $listed.' published Legendary Brainrots with stored cost, income, exist count, and trade value. Legendary is a mid-high tier. Missing values stay Unknown.',
                'h1' => 'All Legendary Brainrots',
                'lead' => $listed.' published Legendary Brainrots. Legendary is a mid-high tier; exist count and trade value still have to be checked on the row.',
                'og_alt' => 'Legendary Brainrot list with exist count and trade value.',
                'faqs' => [
                    [
                        'question' => 'Does Legendary rarity set trade value?',
                        'answer' => 'No. Trade value is a separate market signal. A Legendary with Unknown trade value is not priced at zero.',
                    ],
                    [
                        'question' => 'How is this different from the full catalog?',
                        'answer' => 'This page only includes Legendary rows. Open All Brainrots to search every published tier.',
                    ],
                ],
            ],
            self::RARITY_PAGE_SLUGS['epic'] => [
                'title' => 'All Epic Brainrots in Steal a Brainrot | Cost & Exist Count',
                'description' => $listed.' published Epic Brainrots with stored cost, income, exist count, and trade value. Epic sits above Rare. Missing values stay Unknown.',
                'h1' => 'All Epic Brainrots',
                'lead' => $listed.' published Epic Brainrots. Epic sits above Rare; exist count and trade value still have to be checked on the row.',
                'og_alt' => 'Epic Brainrot list with cost and exist count.',
                'faqs' => [
                    [
                        'question' => 'Are Epic Brainrots mainly conveyor units?',
                        'answer' => 'Many are easier to find than later tiers, but this page only shows stored obtain methods. Empty obtain cells stay empty.',
                    ],
                    [
                        'question' => 'Can an Epic have a high trade value?',
                        'answer' => 'Yes, if the stored market signal says so. Rarity alone does not cap or guarantee trade value.',
                    ],
                ],
            ],
            self::RARITY_PAGE_SLUGS['rare'] => [
                'title' => 'All Rare Brainrots in SAB — Values, Income & Exist Count',
                'description' => $listed.' published Rare Brainrots in Steal a Brainrot with stored cost, income, exist count, and trade values. Compare early-game tiers before trading.',
                'h1' => 'All Rare Brainrots',
                'lead' => $listed.' published Rare Brainrots. Rare sits above Common; exist count and trade value still have to be checked on the row.',
                'og_alt' => 'Rare Brainrot list with cost and income.',
                'faqs' => [
                    [
                        'question' => 'Does Rare mean low Exist Count?',
                        'answer' => 'No. Rare is an early-game label. A high exist count can sit on this page next to Unknown supply.',
                    ],
                    [
                        'question' => 'Why include Cost and Income here?',
                        'answer' => 'Rare items are often compared as starters. Stored cost and income stay on the row so rarity is not the only signal.',
                    ],
                ],
            ],
            self::RARITY_PAGE_SLUGS['common'] => [
                'title' => 'All Common Brainrots in Steal a Brainrot | Cost & Income',
                'description' => $listed.' published Common Brainrots with stored cost, income, exist count, and trade value. Common is the starting tier. Missing values stay Unknown.',
                'h1' => 'All Common Brainrots',
                'lead' => $listed.' published Common Brainrots. Common is the starting tier; exist count and trade value still have to be checked on the row.',
                'og_alt' => 'Common Brainrot list with cost and income.',
                'faqs' => [
                    [
                        'question' => 'Are Common Brainrots only useful early?',
                        'answer' => 'They are the starting tier for cost and income, and some stored obtain notes later mention fusion or craft uses. This page does not invent recipes.',
                    ],
                    [
                        'question' => 'Why track Exist Count on Commons?',
                        'answer' => 'Supply still matters for trades and index completion. Missing counts stay Unknown instead of looking like zero copies.',
                    ],
                ],
            ],
            self::PAGE_WIKI_LUCKY_BLOCKS => [
                'title' => 'All Steal a Brainrot Lucky Blocks | Drops & Exist Count',
                'description' => 'Browse Steal a Brainrot Lucky Block items and Brainrots with a Lucky Block obtain path, plus cost, income, exist count, and trade values.',
                'h1' => 'All Lucky Blocks',
                'lead' => 'Browse tracked Lucky Block containers and Brainrots whose confirmed obtain method references a Lucky Block, alongside rarity, base income, exist counts, and community trade values. Unverified drop rates are never guessed.',
                'og_alt' => 'Lucky Block items and drops with exist count and trade values.',
                'faqs' => [
                    [
                        'question' => 'Does this page list every Lucky Block item?',
                        'answer' => 'This table shows every published Lucky Block container and Brainrot whose stored obtain path mentions a Lucky Block. Check individual item pages for verified cost, income, and source notes.',
                    ],
                    [
                        'question' => 'Does this page invent missing drop chances?',
                        'answer' => 'No. Only stored obtain paths and verified catalog fields are shown. When an official or confirmed drop rate is unavailable, it stays unlisted.',
                    ],
                    [
                        'question' => 'Are Lucky Block containers tradeable?',
                        'answer' => 'Some seasonal or event Lucky Blocks carry active community trade valuations, while others remain unpriced until reliable observations appear. Check the SAB Value List or calculator for current trade references.',
                    ],
                    [
                        'question' => 'Why is a Lucky Block also on a rarity page?',
                        'answer' => 'Rarity pages group items by stored rarity tier such as Secret or Brainrot God, while this page groups items by Lucky Block name or obtain path.',
                    ],
                    [
                        'question' => 'How do mutations affect Lucky Block drops?',
                        'answer' => 'Opened Brainrots can roll mutations that scale income from Gold (1.25x) up to Hacker (14x). Compare variants on the Mutations Wiki page or in the trading calculator.',
                    ],
                ],
            ],
            self::PAGE_WIKI_FUSIONS => [
                'title' => 'Steal a Brainrot Fusions & Machines — Craft & Fuse Guide',
                'description' => 'Browse Steal a Brainrot Brainrots obtained via Fuse Machine, Christmas Fuse, Bros Machine, and Craft Machine with exist counts, income, and trade values.',
                'h1' => 'Steal a Brainrot Fusions & Machines',
                'lead' => 'Compare Brainrots with a confirmed fuse, fusion, or crafting obtain path across the Fuse Machine, Christmas Fuse, Bros Machine, and Craft Machine, alongside current exist counts, base income, and community trade values.',
                'og_alt' => 'Steal a Brainrot fusion and craft Brainrots with exist counts and trade values.',
                'faqs' => [
                    [
                        'question' => 'Which machines produce fusion Brainrots in Steal a Brainrot?',
                        'answer' => 'Tracked fusion and crafting entries come from four confirmed systems: the regular Fuse Machine, seasonal Christmas Fuse, Bros Machine, and Craft Machine. Only items whose stored obtain method mentions fuse, fusion, or crafting appear in the table below.',
                    ],
                    [
                        'question' => 'Are fusion Brainrots tradeable for ROBUX value?',
                        'answer' => 'Many fusion Brainrots carry active community trade valuations, while newly released or unverified variants remain marked Unknown until reliable observations are recorded.',
                    ],
                    [
                        'question' => 'Why are exact ingredient recipes not listed for every row?',
                        'answer' => 'Exact recipes and seasonal drop odds change across updates, so only confirmed obtain paths and verified catalog stats are listed instead of copying unverified tables.',
                    ],
                    [
                        'question' => 'Can a fusion Brainrot also appear on a rarity page?',
                        'answer' => 'Yes. Rarity pages group items by tier such as Secret or Brainrot God, while this page groups items by a confirmed fuse or crafting acquisition path.',
                    ],
                    [
                        'question' => 'How do mutations affect fused Brainrots?',
                        'answer' => 'Mutations scale income from Gold (1.25x) up to Hacker (14x) and can change trade value substantially. Check the Mutations Wiki page or the trading calculator before trading fused copies.',
                    ],
                ],
            ],
            self::PAGE_WIKI_MUTATIONS => [
                'title' => 'Steal a Brainrot Mutations List — Multipliers & Values',
                'description' => 'All 17 Steal a Brainrot mutations ranked by income multiplier (1x to 14x) and trade value multiplier. Compare Gold, Diamond, Rainbow, Eclipse, and Hacker.',
                'h1' => 'Steal a Brainrot Mutations List',
                'lead' => 'Review all 17 Steal a Brainrot mutations side by side with both their in-game income multiplier and our trading calculator value multiplier. Use this table before accepting offers on mutated Brainrots.',
                'og_alt' => 'All 17 Steal a Brainrot mutations with income and trade value multipliers.',
                'faqs' => [
                    [
                        'question' => 'How many mutations are in Steal a Brainrot?',
                        'answer' => 'This reference tracks 17 mutations, from Default (1x) through Gold, Diamond, Bloodrot, Candy, Lava, Galaxy, Yin Yang, Radioactive, Cursed, Divine, Rainbow, Cyber, Phantom, Crystal, Eclipse, and Hacker (14x).',
                    ],
                    [
                        'question' => 'Which mutation has the highest income multiplier?',
                        'answer' => 'Hacker currently carries the highest tracked income multiplier at 14x base earnings, followed by Eclipse (13.5x), Crystal (13x), and Phantom (12x).',
                    ],
                    [
                        'question' => 'Why do income multiplier and trade value multiplier differ?',
                        'answer' => 'Income multiplier measures in-game cash per second, while trade value multiplier reflects community trading demand, event scarcity, and observed market prices. For example, Bloodrot yields 2x income but commands a higher trade premium because of limited availability.',
                    ],
                    [
                        'question' => 'How do mutations stack with traits?',
                        'answer' => 'Mutations multiply base income alongside additive trait bonuses. Use the effective income formula on this page or open the SAB Trading Calculator to test exact combinations.',
                    ],
                    [
                        'question' => 'Are mutation value multipliers official Roblox prices?',
                        'answer' => 'No. Trade value multipliers are independent community references derived from observed market data and calculator defaults, not official Roblox pricing.',
                    ],
                ],
            ],
            self::PAGE_WIKI_TRAITS => [
                'title' => 'Steal a Brainrot Traits List ({month}) — All Multipliers',
                'description' => 'Steal a Brainrot traits reference with income and trade value multipliers. Search and sort every tracked trait before trading or calculating W/F/L.',
                'h1' => 'Steal a Brainrot Traits List',
                'lead' => 'Search and sort every tracked Steal a Brainrot trait by in-game income multiplier and community trade value multiplier. Compare high-impact traits like Strawberry, Meowl, John Pork, and Skibidi before building a trade.',
                'og_alt' => 'Steal a Brainrot traits table with income and trade value multipliers.',
                'faqs' => [
                    [
                        'question' => 'What is the difference between traits and mutations?',
                        'answer' => 'A Brainrot carries one mutation tier such as Gold or Rainbow, while traits are additional event or special modifiers that stack extra earnings multipliers on top of base income.',
                    ],
                    [
                        'question' => 'Which trait has the highest income multiplier?',
                        'answer' => 'Check the sorted table above for the highest multiplier currently stored in our calculator metadata, led by Strawberry (9x), Meowl (8x), and John Pork (7.5x).',
                    ],
                    [
                        'question' => 'Can a Brainrot have negative or low-multiplier traits?',
                        'answer' => 'Yes. Sleepy lowers base income rate (0.5x) yet still carries a distinct collector trade multiplier in some swaps. Always inspect both columns before trading.',
                    ],
                    [
                        'question' => 'How does this page link to the trading calculator?',
                        'answer' => 'Every trait multiplier shown here reads directly from the same metadata file used by the SAB Trading Calculator so your income and W/F/L comparisons stay aligned.',
                    ],
                    [
                        'question' => 'Are event traits permanent after an event ends?',
                        'answer' => 'Traits already applied to a Brainrot remain on that copy until removed or lost during a steal or Rebirth consumption, though obtaining new copies depends on whether the event returns.',
                    ],
                ],
            ],
            self::PAGE_WIKI_REBIRTHS => [
                'title' => 'Steal a Brainrot (SAB) Rebirth List: 19 Requirements ({month})',
                'description' => 'Complete Steal a Brainrot (SAB) Rebirth 1–19 requirements and rewards: cash, required Brainrots, multipliers, floor unlocks, and max Rebirth tips. Updated {month}.',
                'h1' => 'Steal a Brainrot Rebirth List — All 19 Levels',
                'lead' => 'Check the cash, Brainrot, and rarity for Rebirth 1–19 before you reset. Compare the multiplier, starting cash, and floor unlocks, then use SAB Exist Count and SAB Values if the required copy is hard to replace.',
                'og_alt' => 'Steal a Brainrot Rebirth list with all 19 requirements and rewards.',
                'faqs' => [
                    [
                        'question' => 'How many Rebirths are in Steal a Brainrot?',
                        'answer' => 'There are currently 19 Rebirth levels. Older pages that stop at 15 or 16 are outdated. Requirements have changed before, so confirm the live in-game Rebirth menu before you reset.',
                    ],
                    [
                        'question' => 'What is the max Rebirth in Steal a Brainrot?',
                        'answer' => 'Rebirth 19 is the current maximum. It requires $30Qa and La Grande Combinasion in your base.',
                    ],
                    [
                        'question' => 'Is there a Rebirth 20 in Steal a Brainrot?',
                        'answer' => 'No Rebirth 20 is confirmed through Update 80 (December 2026). Later fall and Christmas updates added new Secret Brainrots, fusions, and Lucky Blocks, while Rebirth 19 remains the maximum listed level.',
                    ],
                    [
                        'question' => 'What do you need for Rebirth 19?',
                        'answer' => 'You need $30Qa and La Grande Combinasion parked in your base, not walking in from the Red Carpet.',
                    ],
                    [
                        'question' => 'What do you get from Rebirth 19?',
                        'answer' => 'Rebirth 19 gives x19 income, $250T starting cash, +1 base slot, +10 seconds of base lock time, and the Grief Shield (also listed on the Wiki as Grief Guard).',
                    ],
                    [
                        'question' => 'When do you unlock the second floor?',
                        'answer' => 'The second floor unlocks at Rebirth 2. That extra floor and slot are why most players reset as soon as the $1.5M and Brr Brr Patapim + Boneca Ambalabu check is ready.',
                    ],
                    [
                        'question' => 'When do you unlock the third floor?',
                        'answer' => 'The third floor unlocks at Rebirth 10, after $125B and Girafa Celestre. The extra floor is what lets the x9 multiplier hold more parked income.',
                    ],
                    [
                        'question' => 'What is the first Rebirth that needs a Secret?',
                        'answer' => 'Rebirth 16 is the first current level that requires a Secret: Los Tralaleritos plus $1Qa. For many players this is a harder gate than Rebirth 19’s cash line.',
                    ],
                    [
                        'question' => 'Do you lose your Brainrots when you Rebirth?',
                        'answer' => 'Since Update 66, Rebirth only consumes the specific required Brainrot(s) for your current Rebirth level and resets your cash to the new starting amount, while unrelated Brainrots already parked in your base are kept. However, a Brainrot still walking in from the Red Carpet can bounce back, and a copy mid-steal can disappear, so finish deliveries and check the confirmation screen before you press Rebirth.',
                    ],
                    [
                        'question' => 'When is the best time to Rebirth?',
                        'answer' => 'Early on, reset as soon as Rebirth 2 or 10 is ready so the extra floor starts working. From Rebirth 9, secure the named Brainrot before you finish the cash. From Rebirth 16, treat the Secret as the first requirement, not the last.',
                    ],
                    [
                        'question' => 'Should you move rare Brainrots to an alt before Rebirth?',
                        'answer' => 'After Update 66 changed Rebirth to deduct only the required material Brainrot(s) for that level, you no longer need to move unrelated parked Brainrots off your base. However, if your only copy of the required Brainrot has rare mutations, high-multiplier traits, or a low Exist Count, move that valuable copy to an alt and park a plain copy to be consumed. Check Exist Count and SAB Values first.',
                    ],
                ],
            ],
            self::PAGE_WIKI_RITUALS => [
                'title' => 'Steal a Brainrot Rituals — Confirmed Ritual Brainrots',
                'description' => 'Browse Steal a Brainrot Brainrots with a confirmed ritual obtain path, alongside rarity, base income, exist count, and community trade values.',
                'h1' => 'Steal a Brainrot Rituals',
                'lead' => 'Review Brainrots whose stored obtain method references an in-game ritual, along with rarity, income, exist counts, and community trade values. Unverified step-by-step instructions are omitted rather than guessed.',
                'og_alt' => 'Confirmed Steal a Brainrot ritual Brainrots with exist counts and trade values.',
                'faqs' => [
                    [
                        'question' => 'Which Brainrots appear on this Rituals page?',
                        'answer' => 'Only published Brainrots whose stored obtain path mentions a ritual appear in the catalog table below.',
                    ],
                    [
                        'question' => 'Why are some ritual steps not listed here?',
                        'answer' => 'Ritual requirements and formation rules change across game updates. Unverified community rumors are omitted until confirmed data is stored.',
                    ],
                    [
                        'question' => 'Are ritual Brainrots valuable in trades?',
                        'answer' => 'Value depends on supply, demand, and mutation tier rather than obtain method alone. Check each item page and the SAB Trading Calculator before trading.',
                    ],
                    [
                        'question' => 'Can ritual Brainrots carry traits and mutations?',
                        'answer' => 'Yes. Check the Mutations and Traits Wiki pages to compare how income multipliers and trade value multipliers stack.',
                    ],
                    [
                        'question' => 'Where can I check when ritual-friendly events happen?',
                        'answer' => 'Visit the Admin Abuse & Taco Tuesday Wiki page for confirmed developer-hosted event schedules and timezone conversions.',
                    ],
                ],
            ],
            self::PAGE_WIKI_TIER_LIST => [
                'title' => 'Steal a Brainrot Tier List ({month}) — Value & Income Tiers',
                'description' => 'Live Steal a Brainrot (SAB) tier list for {month}: S+ to C rankings split by community Robux trading value and base cash-per-second ($/s) income.',
                'h1' => 'Steal a Brainrot Tier List — Value & Income Rankings',
                'lead' => 'Compare live S+ through C Brainrot tiers across two data-backed tracks: player-to-player Robux trade value and base in-game cash per second ($/s). Every tier updates automatically from our stored catalog.',
                'og_alt' => 'Steal a Brainrot S+ to C tier list for trading value and base income.',
                'faqs' => [
                    [
                        'question' => 'What is the best Brainrot in Steal a Brainrot right now?',
                        'answer' => 'It depends on your goal: OGs and top Secrets like Headless Horseman and Plant Bros lead trading value and demand, while Strawberry Elephant ($750M/s), Meowl ($700M/s), Skibidi Toilet ($500M/s), and Krampus ($450M/s) lead base cash-per-second income.',
                    ],
                    [
                        'question' => 'Why does this Steal a Brainrot tier list have separate Value and Income rankings?',
                        'answer' => 'A Brainrot with limited supply or vaulted event scarcity can trade for tens of thousands of Robux even if its base $/s income is lower than newer fusion Secrets. Splitting Trading Value and Base Income prevents bad trades.',
                    ],
                    [
                        'question' => 'How do mutations and traits change a Brainrot tier?',
                        'answer' => 'High-tier mutations (such as Rainbow 10x or Hacker 14x) and stacked event traits multiply base income and trade value. An A-tier base Brainrot with top mutations can out-earn an unmutated S-tier copy.',
                    ],
                    [
                        'question' => 'How are the S+ through C tier brackets calculated?',
                        'answer' => 'Trading Value tiers group priced Brainrots from S+ (25,000+ ROBUX) down to C (<250 ROBUX), while Base Income tiers group verified earners from S+ ($300M+/s) down to C (<$1M/s) using live stored catalog data.',
                    ],
                    [
                        'question' => 'How often is the SAB tier list updated?',
                        'answer' => 'Rankings refresh automatically whenever our SAB Values catalog or verified Brainrot stats sync, so new Secret drops and market shifts appear without waiting for a manual rewrite.',
                    ],
                ],
            ],
            self::PAGE_WIKI_ADMIN_ABUSE => [
                'title' => 'Steal a Brainrot Admin Abuse Time Today ({month}) | SAB',
                'description' => 'What time is SAB Admin Abuse today? Live countdown, PST/EST converter, Taco Tuesday & Early Bird 1hr pre-drop schedule + verified drop supply ({month}).',
                'h1' => 'Steal a Brainrot Admin Abuse Time Today',
                'lead' => 'Check today\'s Steal a Brainrot Admin Abuse and Taco Tuesday schedule in PST, EST, UTC, and your local timezone, with live countdowns, Early Bird 1-hour pre-drop windows, and verified drop Exist Counts.',
                'og_alt' => 'Steal a Brainrot Admin Abuse time and Taco Tuesday event schedule.',
                'faqs' => [
                    [
                        'question' => 'What time is Admin Abuse in Steal a Brainrot today?',
                        'answer' => 'The current Admin Abuse card shows the next confirmed time in Eastern Time and your local browser time. If no reliable time is stored, it says Not confirmed.',
                    ],
                    [
                        'question' => 'When is the next Steal a Brainrot Admin Abuse?',
                        'answer' => 'Use the next Admin Abuse card for the stored recurring schedule and next occurrence. Past dates are rejected and never displayed as upcoming.',
                    ],
                    [
                        'question' => 'What time is Taco Tuesday in Steal a Brainrot?',
                        'answer' => 'Taco Tuesday is shown in Eastern Time with an automatic local-time conversion when a community schedule is confirmed. Otherwise the page says Not confirmed.',
                    ],
                    [
                        'question' => 'Is Taco Tuesday an Admin Abuse event?',
                        'answer' => 'Taco Tuesday is a separate recurring event that can overlap with Admin Abuse content. This page keeps both schedules in one place without treating them as the same event.',
                    ],
                    [
                        'question' => 'How long does Admin Abuse last?',
                        'answer' => 'The duration card uses the latest stored source range. Missing duration data stays Not confirmed.',
                    ],
                    [
                        'question' => 'What happens during Admin Abuse?',
                        'answer' => 'Only mechanics confirmed in the stored source are listed, such as luck changes, Lucky Blocks, limited machines, or rare Brainrot spawns. Unconfirmed claims are omitted.',
                    ],
                    [
                        'question' => 'Which Brainrots and Lucky Blocks can appear?',
                        'answer' => 'The related list only includes Brainrots whose stored obtain method matches Admin Abuse or a confirmed limited event. Open each product for its current rarity, Exist Count, and SAB Value.',
                    ],
                    [
                        'question' => 'Can the Admin Abuse or Taco Tuesday schedule change?',
                        'answer' => 'Yes. Events can be delayed, canceled, or moved. The page shows the source checked time and keeps an old successful schedule when a refresh fails instead of inventing a replacement.',
                    ],
                ],
            ],
        ];

        return $pages[$pageKey] ?? $hub;
    }
}
