<?php

namespace Tests\Feature;

use App\Models\SeoGame;
use App\Models\SeoItem;
use App\Models\SeoItemCurrentValue;
use App\Models\SeoItemVariant;
use App\Models\SeoSite;
use App\Services\Seo\SabRenderService;
use App\Services\Seo\SabWikiMissingItemsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SabWikiMissingItemsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createSeoTables();
    }

    public function test_inserts_missing_infobox_items_and_skips_existing_or_empty_pages(): void
    {
        $site = SeoSite::query()->create([
            'slug' => SabRenderService::SITE_SLUG,
            'name' => 'SAB',
        ]);
        $game = SeoGame::query()->create([
            'seo_site_id' => $site->id,
            'slug' => 'steal-a-brainrot',
            'name' => 'Steal a Brainrot',
        ]);
        SeoItem::query()->create([
            'seo_game_id' => $game->id,
            'slug' => 'smore-serat',
            'name' => "S'more Serat",
            'is_listed' => true,
            'is_publish_html' => true,
        ]);
        SeoItem::query()->create([
            'seo_game_id' => $game->id,
            'slug' => 'toro-espanolo',
            'name' => 'Toro Español',
            'is_listed' => true,
            'is_publish_html' => true,
        ]);

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            if (($query['list'] ?? '') === 'categorymembers') {
                return Http::response([
                    'query' => [
                        'categorymembers' => [
                            ['title' => 'Spooketti Tualetti'],
                            ['title' => 'Lucky Blocks'],
                            ['title' => "S'more Serat"],
                            ['title' => 'Toro Españolo'],
                            ['title' => 'Skull Lucky Block'],
                        ],
                    ],
                ]);
            }

            $page = (string) ($query['page'] ?? '');
            if ($page === 'Spooketti Tualetti') {
                return Http::response([
                    'parse' => [
                        'title' => 'Spooketti Tualetti',
                        'pageid' => 32477,
                        'wikitext' => [
                            '*' => "{{Brainrot Infobox|image1=<gallery>\nohno.png|In Game\n</gallery>|income=77.5M|cost=TBA|rarity=Secret}}\n",
                        ],
                    ],
                ]);
            }
            if ($page === 'Skull Lucky Block') {
                return Http::response([
                    'parse' => [
                        'title' => 'Skull Lucky Block',
                        'pageid' => 88,
                        'wikitext' => [
                            '*' => "{{Brainrot Infobox|rarity=Skull|cost=500M|income=TBA}}\n",
                        ],
                    ],
                ]);
            }
            if ($page === 'Lucky Blocks') {
                return Http::response([
                    'parse' => [
                        'title' => 'Lucky Blocks',
                        'pageid' => 9,
                        'wikitext' => ['*' => "== Overview ==\nLucky block index.\n"],
                    ],
                ]);
            }

            return Http::response(['error' => ['info' => 'unexpected page '.$page]], 404);
        });

        $this->artisan('seo:sab-wiki-missing-items --delay-ms=0 --skip-catalogs')
            ->expectsOutputToContain('[insert] Spooketti Tualetti')
            ->expectsOutputToContain('[skip] Lucky Blocks has no Brainrot Infobox')
            ->expectsOutput('Inserted: 2')
            ->assertSuccessful();

        $this->assertSame(4, SeoItem::query()->count());
        $created = SeoItem::query()->where('slug', 'spooketti-tualetti')->first();
        $this->assertNotNull($created);
        $this->assertSame('Spooketti Tualetti', $created->name);
        $this->assertSame('Secret', $created->rarity);
        $this->assertSame('77500000', $created->avg_coins_raw);
        $this->assertTrue((bool) $created->is_listed);
        $this->assertTrue((bool) $created->is_publish_html);
        $this->assertSame(77500000, data_get($created->attributes_json, 'rot_rocks.base_income'));
        $this->assertNull(data_get($created->attributes_json, 'rot_rocks.base_cost'));
        $this->assertNull(data_get($created->attributes_json, 'rot_rocks.robux_value'));
        $this->assertSame('77.5M', data_get($created->attributes_json, 'fandom.income_raw'));
        $this->assertSame('TBA', data_get($created->attributes_json, 'fandom.cost_raw'));
        $this->assertNull($created->total_exists);
        $this->assertTrue(
            SeoItemVariant::query()->where('seo_item_id', $created->id)->where('variant_key', 'base')->exists()
        );
        $this->assertSame(0, SeoItemCurrentValue::query()->count());
        $this->assertNull(SeoItem::query()->where('slug', 'lucky-blocks')->first());
        $this->assertNull(SeoItem::query()->where('slug', 'toro-espanolo')->where('name', 'Toro Españolo')->first());
        $this->assertSame(1, SeoItem::query()->where('slug', 'smore-serat')->count());
        $skull = SeoItem::query()->where('slug', 'skull-lucky-block')->first();
        $this->assertNotNull($skull);
        $this->assertSame('', $skull->rarity);
        $this->assertSame('', $skull->avg_coins_raw);
        $this->assertSame(500000000, data_get($skull->attributes_json, 'rot_rocks.base_cost'));

        $this->artisan('seo:sab-wiki-missing-items --delay-ms=0 --skip-catalogs')
            ->expectsOutput('Inserted: 0')
            ->assertSuccessful();

        $this->assertSame(4, SeoItem::query()->count());
    }

    public function test_parse_amount_reads_k_m_and_b_and_leaves_tba_empty(): void
    {
        $service = app(SabWikiMissingItemsService::class);

        $this->assertSame(300000, $service->parseAmount('300K'));
        $this->assertSame(77500000, $service->parseAmount('77.5M'));
        $this->assertSame(25500000000, $service->parseAmount('25.5B'));
        $this->assertNull($service->parseAmount('TBA'));
        $this->assertNull($service->parseAmount(''));
        $this->assertSame(
            $service->foldName("S'more Serat"),
            $service->foldName('Smore Serat')
        );
        $this->assertSame(1, levenshtein(
            $service->foldName('Toro Español'),
            $service->foldName('Toro Españolo')
        ));
        $this->assertNull($service->parseAmount('R$ 499'));
        $this->assertNull($service->parseAmount('7,999 Robux'));
    }

    public function test_backfill_populates_missing_fields_preserves_robux_value_and_upgrades_verified_listed_items(): void
    {
        $site = SeoSite::query()->create([
            'slug' => SabRenderService::SITE_SLUG,
            'name' => 'SAB',
        ]);
        $game = SeoGame::query()->create([
            'seo_site_id' => $site->id,
            'slug' => 'steal-a-brainrot',
            'name' => 'Steal a Brainrot',
        ]);

        $valued = SeoItem::query()->create([
            'seo_game_id' => $game->id,
            'slug' => 'fishino-clownino',
            'name' => 'Fishino Clownino',
            'rarity' => 'secret',
            'is_listed' => true,
            'is_publish_html' => true,
            'attributes_json' => [
                'rot_rocks' => [
                    'name' => 'Fishino Clownino',
                    'robux_value' => 1250,
                    'demand' => 'HIGH',
                    'trend' => 'RISING',
                    'base_income' => 120000000,
                ],
            ],
        ]);

        $unpublishedSummer = SeoItem::query()->create([
            'seo_game_id' => $game->id,
            'slug' => 'craburger',
            'name' => 'Craburger',
            'rarity' => 'secret',
            'is_listed' => true,
            'is_publish_html' => false,
            'attributes_json' => [
                'rot_rocks' => [
                    'name' => 'Craburger',
                    'base_income' => 45000000,
                ],
            ],
        ]);

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            if (($query['list'] ?? '') === 'categorymembers') {
                $cat = (string) ($query['cmtitle'] ?? '');
                if ($cat === SabWikiMissingItemsService::CATEGORY) {
                    return Http::response([
                        'query' => [
                            'categorymembers' => [
                                ['title' => 'Fishino Clownino'],
                                ['title' => 'Craburger'],
                                ['title' => 'Narwhal Bros'],
                                ['title' => 'Spyder Jockey'],
                            ],
                        ],
                    ]);
                }

                return Http::response(['query' => ['categorymembers' => []]]);
            }

            if (($query['prop'] ?? '') === 'revisions|categories') {
                return Http::response([
                    'query' => [
                        'pages' => [
                            '101' => [
                                'pageid' => 101,
                                'title' => 'Fishino Clownino',
                                'categories' => [['title' => 'Category:Listed_Brainrots']],
                                'revisions' => [[
                                    'slots' => ['main' => ['*' => "{{Brainrot Infobox|income=155M|cost=90B|rarity=Secret|status=Obtainable (Fishing Event)}}\n== Overview ==\nFishino Clownino wears a brightly striped circus collar and clown nose underwater.\n== Trivia ==\n* Fishino Clownino received an income buff from 120M to 155M per second.\n"]],
                                ]],
                            ],
                            '102' => [
                                'pageid' => 102,
                                'title' => 'Craburger',
                                'categories' => [['title' => 'Category:Listed_Brainrots']],
                                'revisions' => [[
                                    'slots' => ['main' => ['*' => "{{Brainrot Infobox|income=45M|cost=18B|rarity=Secret|obtained=Summer Event|release=Update 58}}\n== Overview ==\nCraburger resembles a tropical crab tucked inside a sesame burger bun.\n"]],
                                ]],
                            ],
                            '103' => [
                                'pageid' => 103,
                                'title' => 'Narwhal Bros',
                                'categories' => [['title' => 'Category:Listed_Brainrots']],
                                'revisions' => [[
                                    'slots' => ['main' => ['*' => "{{Brainrot Infobox|income=400M|cost=400B|rarity=Secret|status=Obtainable ([[Christmas Fuse]])}}\n"]],
                                ]],
                            ],
                            '104' => [
                                'pageid' => 104,
                                'title' => 'Spyder Jockey',
                                'categories' => [['title' => 'Category:Upcoming_Brainrots']],
                                'revisions' => [[
                                    'slots' => ['main' => ['*' => "{{Brainrot Infobox|income=TBA|cost=TBA|rarity=Secret|status=Upcoming}}\n"]],
                                ]],
                            ],
                        ],
                    ],
                ]);
            }

            if (($query['prop'] ?? '') === 'imageinfo') {
                return Http::response(['query' => ['pages' => []]]);
            }

            return Http::response(['error' => ['info' => 'unexpected']], 404);
        });

        $this->artisan('seo:sab-wiki-backfill --skip-catalogs')
            ->assertSuccessful();

        $valued->refresh();
        $this->assertSame(1250, data_get($valued->attributes_json, 'rot_rocks.robux_value'));
        $this->assertSame('HIGH', data_get($valued->attributes_json, 'rot_rocks.demand'));
        $this->assertSame(90000000000, data_get($valued->attributes_json, 'rot_rocks.base_cost'));
        $this->assertSame(155000000, data_get($valued->attributes_json, 'rot_rocks.base_income'));
        $this->assertSame('Fishing Event', data_get($valued->attributes_json, 'manual_update.obtain_method'));
        $this->assertNotEmpty($valued->summary);
        $this->assertNotEmpty($valued->description);
        $this->assertNotEmpty(data_get($valued->attributes_json, 'wiki_trivia.trivia'));

        $unpublishedSummer->refresh();
        $this->assertTrue((bool) $unpublishedSummer->is_publish_html);
        $this->assertSame(18000000000, data_get($unpublishedSummer->attributes_json, 'rot_rocks.base_cost'));
        $this->assertStringContainsString('Community ROBUX trade valuation is currently pending market observation.', (string) $unpublishedSummer->description);

        $narwhal = SeoItem::query()->where('slug', 'narwhal-bros')->first();
        $this->assertNotNull($narwhal);
        $this->assertTrue((bool) $narwhal->is_publish_html);
        $this->assertSame(400000000000, data_get($narwhal->attributes_json, 'rot_rocks.base_cost'));
        $this->assertSame(400000000, data_get($narwhal->attributes_json, 'rot_rocks.base_income'));
        $this->assertSame('Christmas Fuse', data_get($narwhal->attributes_json, 'manual_update.obtain_method'));
        $this->assertStringContainsString('$400B', (string) $narwhal->summary);

        $this->assertNull(SeoItem::query()->where('slug', 'spyder-jockey')->first());
    }

    private function createSeoTables(): void
    {
        if (config('database.default') !== 'sqlite') {
            throw new \RuntimeException('Refusing to rebuild SEO tables outside the sqlite test database.');
        }

        Schema::dropIfExists('seo_item_current_values');
        Schema::dropIfExists('seo_item_variants');
        Schema::dropIfExists('seo_items');
        Schema::dropIfExists('seo_games');
        Schema::dropIfExists('seo_sites');

        Schema::create('seo_sites', function (Blueprint $table): void {
            $table->id();
            $table->string('slug');
            $table->string('name')->nullable();
            $table->json('settings_json')->nullable();
            $table->timestamps();
        });
        Schema::create('seo_games', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seo_site_id')->nullable();
            $table->string('slug');
            $table->string('name')->nullable();
            $table->timestamps();
        });
        Schema::create('seo_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seo_game_id');
            $table->string('slug');
            $table->string('name');
            $table->string('rarity')->nullable();
            $table->text('description')->nullable();
            $table->text('summary')->nullable();
            $table->boolean('is_listed')->default(false);
            $table->boolean('is_publish_html')->default(false);
            $table->unsignedBigInteger('total_exists')->nullable();
            $table->string('avg_coins_raw')->nullable();
            $table->text('image_url')->nullable();
            $table->text('local_image_url')->nullable();
            $table->string('source_page_url')->nullable();
            $table->string('wiki_page_url')->nullable();
            $table->string('wiki_page_title')->nullable();
            $table->unsignedBigInteger('wiki_page_id')->nullable();
            $table->string('wiki_page_status')->nullable();
            $table->timestamp('wiki_checked_at')->nullable();
            $table->json('attributes_json')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
        Schema::create('seo_item_variants', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seo_item_id');
            $table->string('variant_key');
            $table->string('variant_name')->nullable();
            $table->string('variant_type')->nullable();
            $table->string('mutation')->nullable();
            $table->string('mutation_name')->nullable();
            $table->string('trait')->nullable();
            $table->string('trait_name')->nullable();
            $table->decimal('multiplier', 12, 4)->nullable();
            $table->integer('sort_order')->default(0);
            $table->json('attributes_json')->nullable();
            $table->timestamps();
        });
        Schema::create('seo_item_current_values', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seo_item_variant_id');
            $table->unsignedBigInteger('seo_value_source_id');
            $table->decimal('value_normalized', 16, 4)->nullable();
            $table->timestamps();
        });
    }
}
