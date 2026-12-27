<?php

namespace Tests\Feature;

use App\Models\SeoGame;
use App\Models\SeoSite;
use App\Services\Seo\SabRenderService;
use Tests\Concerns\CreatesSabWikiTables;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use CreatesSabWikiTables;

    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        config(['sab.hosts.www' => 'www.sabex.lab']);
        $this->createSeoTables();
        $site = SeoSite::query()->create([
            'slug' => SabRenderService::SITE_SLUG,
            'name' => 'SAB',
            'domain' => 'sabexistcount.com',
            'base_url' => 'https://sabexistcount.com',
            'output_path' => '',
            'settings_json' => [],
        ]);
        SeoGame::query()->create([
            'seo_site_id' => $site->id,
            'slug' => 'steal-a-brainrot',
            'name' => 'Steal a Brainrot',
        ]);

        $response = $this->get('http://www.sabex.lab/');

        $response->assertStatus(200);
    }
}
