<?php

namespace App\Console\Commands;

use App\Services\Seo\SabMarketValuationService;
use App\Services\Seo\SabSitemapBuilder;
use App\Services\Seo\SabValueChangesService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SabMarketValuationCommand extends Command
{
    protected $signature = 'seo:sab-market-valuate
        {--dry-run : Preview market valuations and standard 16-mutation backfills without writing to DB}
        {--day0-lock : Lock all existing priced items at 0.0% base price change}
        {--slug=* : Restrict valuation to specific item slug(s)}
        {--signals-file= : Custom JSON/CSV/HTML shop signals file (defaults to resources/seo/sab/shop-signals-seed.json)}
        {--fetch-bloxultra : Fetch optional Tier-3 BloxUltra public catalog with Hampel filtering}
        {--skip-catalogs : Do not rebuild calculator, wiki, or exist-count catalogs after valuation}';

    protected $description = 'Run the 4-tier SAB sales-driven market valuation model and backfill standard 16 mutations';

    public function handle(SabMarketValuationService $valuation): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $day0Lock = (bool) $this->option('day0-lock');
        $slugs = array_values(array_filter(array_map(
            static fn ($s): string => trim((string) $s),
            (array) $this->option('slug')
        )));
        $signalsFile = trim((string) ($this->option('signals-file') ?? ''));
        $fetchBloxUltra = (bool) $this->option('fetch-bloxultra');

        try {
            $result = $valuation->valuate([
                'dry_run' => $dryRun,
                'day0_lock' => $day0Lock,
                'slugs' => $slugs,
                'signals_file' => $signalsFile !== '' ? $signalsFile : null,
                'fetch_bloxultra' => $fetchBloxUltra,
                'on_progress' => fn (string $msg) => $this->line($msg),
            ]);
        } catch (\Throwable $e) {
            Log::error('seo.sab-market-valuate', ['error' => $e->getMessage()]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info($dryRun ? 'SAB market valuation dry-run completed.' : 'SAB market valuation completed.');
        $this->line(sprintf(
            'Existing priced: %d (changed: %d) | Newly priced: %d (shop: %d, fundamental: %d) | Skipped non-tradeable: %d',
            $result['existing_priced_count'],
            $result['existing_changed_count'],
            $result['new_priced_count'],
            $result['new_shop_calibrated_count'],
            $result['new_fundamental_estimated_count'],
            $result['skipped_non_tradeable_count'],
        ));
        $this->line(sprintf(
            'Standard mutations backfilled: %d | Current values upserted: %d | Observations: %d | History files: %d',
            $result['mutations_backfilled_count'],
            $result['current_values_upserted'],
            $result['observations_created'],
            $result['history_files_updated'],
        ));

        foreach (array_slice(array_values(array_filter($result['existing_results'], static fn (array $r): bool => $r['has_signal'])), 0, 10) as $row) {
            $this->line(sprintf(
                '  [existing] %-24s %6d -> %6d (%+5.2f%%) demand=%-7s trend=%-8s',
                $row['slug'],
                $row['live_val'],
                $row['day1_val'],
                $row['delta_pct'],
                $row['new_demand'],
                $row['new_trend'],
            ));
        }

        foreach (array_slice($result['new_results'], 0, 15) as $row) {
            $this->line(sprintf(
                '  [new]      %-24s base=%6d rb=%7d demand=%-7s trend=%-8s (%s)',
                $row['slug'],
                $row['val'],
                $row['rainbow_val'],
                $row['demand'],
                $row['trend'],
                $row['mode'],
            ));
        }

        if ($dryRun || (bool) $this->option('skip-catalogs')) {
            return self::SUCCESS;
        }

        SabValueChangesService::forgetCache();
        $this->call('seo:sab-calculator-catalog');
        $this->call('seo:sab-wiki-catalog');
        $this->call('seo:sab-exist-count-refresh');
        SabSitemapBuilder::forgetCache();

        return self::SUCCESS;
    }
}
