<?php

namespace Tests\Unit;

use App\Services\Seo\SabCanonicalExistCountService;
use App\Services\Seo\SabExistCountSyncService;
use App\Services\Seo\SabRenderService;
use App\Models\SeoItem;
use App\Models\SeoSite;
use Illuminate\Support\Collection;
use ReflectionMethod;
use Tests\TestCase;

class SabExistCountSyncServiceTest extends TestCase
{
    public function test_parse_exist_counts_wikitext_extracts_valid_rows(): void
    {
        $wikitext = <<<'WT'
=== Known Exists ===
{| class="fandom-table sortable"
!Image of Brainrot:
!Name:
!Rarity:
!Total Exists:
!Obtain Method:
|-
|[[File:New Noobini Pizzanini.png|thumb|]]
|[[Noobini Pizzanini]]
|{{Common}}
|447,809,092
|This is obtained from the [[Red Carpet]].
|-
|[[File:Avocadorilla.png|thumb]]
|[[Avocadorilla Page|Avocadorilla]]
|'''{{Mythic}}'''
|906,446
|This was obtained from the [[Fuse Machine]].
|-
|[[File:Unknown.png|thumb]]
|[[Unknown Item]]
|{{Secret}}
|N/A
|Event
|}
WT;

        $rows = SabExistCountSyncService::parseExistCountsWikitext($wikitext);
        $this->assertCount(2, $rows);
        $this->assertSame('Noobini Pizzanini', $rows[0]['name']);
        $this->assertSame(447809092, $rows[0]['count']);
        $this->assertSame('Avocadorilla', $rows[1]['name']);
        $this->assertSame(906446, $rows[1]['count']);
    }

    public function test_parse_existing_module_lua_handles_comments_nested_tables_and_traits(): void
    {
        $lua = <<<'LUA'
--[[
default = 0,
gold = 0,
]]
local OG = {
    -- comment line
    ["Skibidi Toilet"] = {
        exists = 4624,
        mutations = {
            default = 2525,
            gold = 1139,
            yin_yang = 18,
            crystal = 1,
        };
        traits = {
            Aura_Shades = 1,
        };
    },
    ["John Pork"] = {
        exists = 511,
        mutations = {
            default = 468,
            diamond = 69,
        },
    },
}
return OG
LUA;

        $rows = SabExistCountSyncService::parseExistingModuleLua($lua);
        $this->assertCount(2, $rows);
        $this->assertSame('Skibidi Toilet', $rows[0]['name']);
        $this->assertSame(4624, $rows[0]['count']);
        $this->assertSame(18, $rows[0]['mutations']['yin_yang']);
        $this->assertSame(1, $rows[0]['mutations']['crystal']);
        $this->assertSame(1, $rows[0]['traits']['Aura_Shades']);
        $this->assertSame('John Pork', $rows[1]['name']);
        $this->assertSame(511, $rows[1]['count']);
        $this->assertSame([], $rows[1]['traits']);
    }

    public function test_source_priority_prefers_fandom_exist_counts_over_modules_and_eldorado(): void
    {
        $priority = SabCanonicalExistCountService::SOURCE_PRIORITY;
        $this->assertLessThan(
            array_search('fandom-existing-modules', $priority, true),
            array_search('fandom-exist-counts', $priority, true),
        );
        $this->assertLessThan(
            array_search('eldorado', $priority, true),
            array_search('fandom-existing-modules', $priority, true),
        );
    }

    public function test_apply_site_copy_overrides_ignores_stale_override_missing_month_placeholder(): void
    {
        $service = app(SabRenderService::class);
        $method = new ReflectionMethod($service, 'applySiteCopyOverrides');

        $site = new SeoSite([
            'settings_json' => [
                'sab_copy' => [
                    'exist_counts_list' => [
                        'meta_title' => 'Old Title Without Month Placeholder',
                    ],
                ],
            ],
        ]);
        $defaults = [
            'exist_counts_list_meta_title' => 'Steal a Brainrot Exist Count List ({month}) | SAB Brainrots',
        ];

        $result = $method->invoke($service, $defaults, $site);
        $this->assertSame($defaults['exist_counts_list_meta_title'], $result['exist_counts_list_meta_title']);
    }

    public function test_fandom_typo_aliases_match_canonical_items(): void
    {
        $service = app(SabExistCountSyncService::class);
        $buildLookup = new ReflectionMethod($service, 'buildItemLookup');
        $matchItem = new ReflectionMethod($service, 'matchItem');

        $scorpino = new SeoItem(['slug' => 'scorpino-coasterino', 'name' => 'Scorpino Coasterino']);
        $foxini = new SeoItem(['slug' => 'foxini-lanternini', 'name' => 'Foxini Lanternini']);
        $lookup = $buildLookup->invoke($service, new Collection([$scorpino, $foxini]));

        $this->assertSame($scorpino, $matchItem->invoke($service, 'Scorpino Coasternio', $lookup));
        $this->assertSame($foxini, $matchItem->invoke($service, 'Foxini Lanterini', $lookup));
    }
}
