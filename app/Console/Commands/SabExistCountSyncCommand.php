<?php

namespace App\Console\Commands;

use App\Services\Seo\SabExistCountSyncService;
use App\Services\Seo\SabSitemapBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class SabExistCountSyncCommand extends Command
{
    protected $signature = 'seo:sab-exist-count-sync
        {--dry-run : Fetch and preview exist count changes without writing to DB}
        {--timeout=25 : HTTP timeout in seconds for Fandom MediaWiki API}
        {--from-json= : Load pre-fetched Fandom payload from a local JSON file instead of calling the API}
        {--skip-catalogs : Do not rebuild exist-count, wiki, or calculator catalogs}';

    protected $description = 'Sync SAB exist counts (and mutation/trait counts) from Fandom Exist_Counts and Module:Existing/*';

    public function handle(SabExistCountSyncService $sync): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $timeout = max(5, (int) $this->option('timeout'));
        $fromJson = trim((string) ($this->option('from-json') ?? ''));
        $payloadOverride = null;

        if ($fromJson !== '') {
            if (! is_file($fromJson) || ! is_readable($fromJson)) {
                $this->error('JSON payload file not readable: '.$fromJson);

                return self::FAILURE;
            }
            $decoded = json_decode((string) File::get($fromJson), true);
            if (! is_array($decoded)) {
                $this->error('Invalid JSON payload in: '.$fromJson);

                return self::FAILURE;
            }
            $payloadOverride = $decoded;
        }

        try {
            $result = $sync->sync(
                $dryRun,
                $timeout,
                $payloadOverride,
                fn (string $msg) => $this->line($msg),
            );
        } catch (\Throwable $e) {
            Log::error('seo.sab-exist-count-sync', ['error' => $e->getMessage()]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info($dryRun ? 'SAB exist count sync dry-run completed.' : 'SAB exist count sync completed.');
        $this->line('Fandom Exist_Counts: rows='.$result['fandom_page_rows'].' updated_at='.($result['page_updated_at'] ?? '-'));
        $this->line('Fandom Module:Existing/*: rows='.$result['fandom_module_rows'].' updated_at='.($result['module_updated_at'] ?? '-'));
        $this->line('Matched items: '.$result['matched_items'].' | Unmatched: '.$result['unmatched_count']);
        $this->line('total_exists newly populated: '.$result['total_exists_newly_populated'].' | updated: '.$result['total_exists_updated'].' | canonical_changed: '.$result['canonical_changed']);
        $this->line('rarest mutation/trait updated: '.$result['rarest_updated'].' | variant_counts_updated: '.$result['variant_counts_updated'].' | observations: '.$result['observations_created']);

        if ($result['sample_changes'] !== []) {
            $this->line('Sample changes:');
            foreach (array_slice($result['sample_changes'], 0, 12) as $c) {
                $this->line(sprintf('  - %s: %s -> %s (%s)', $c['slug'], $c['old'] ?? 'null', $c['new'] ?? 'null', $c['src']));
            }
        }
        if ($result['unmatched_names'] !== []) {
            $this->line('Unmatched sample (first 15): '.implode(', ', array_slice($result['unmatched_names'], 0, 15)));
        }

        if ($dryRun || (bool) $this->option('skip-catalogs')) {
            return self::SUCCESS;
        }

        $this->call('seo:sab-exist-count-refresh');
        $this->call('seo:sab-wiki-catalog');
        $this->call('seo:sab-calculator-catalog');
        SabSitemapBuilder::forgetCache();

        return self::SUCCESS;
    }
}
