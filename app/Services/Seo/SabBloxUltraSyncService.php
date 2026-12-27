<?php

namespace App\Services\Seo;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SabBloxUltraSyncService
{
    public const ENDPOINT = 'https://bloxultra.com/api/values/steal-a-brainrot';

    private const MAD_SCALE = 1.4826;

    /**
     * Fetch BloxUltra public value list once with graceful offline/network degradation.
     *
     * @return array{
     *     ok: bool,
     *     updated_at: ?string,
     *     items: array<string, array{slug: string, name: string, rarity: string, income: ?float, vp: float}>,
     *     error: ?string
     * }
     */
    public function fetchRemoteCatalog(int $timeoutSeconds = 12): array
    {
        try {
            $response = Http::timeout(max(3, $timeoutSeconds))
                ->acceptJson()
                ->get(self::ENDPOINT);

            if (! $response->successful()) {
                $message = 'HTTP '.$response->status();
                Log::warning('seo.sab-bloxultra.fetch_failed', ['error' => $message]);

                return [
                    'ok' => false,
                    'updated_at' => null,
                    'items' => [],
                    'error' => $message,
                ];
            }

            $payload = $response->json();
            if (! is_array($payload)) {
                return [
                    'ok' => false,
                    'updated_at' => null,
                    'items' => [],
                    'error' => 'Invalid JSON payload',
                ];
            }

            return $this->parseCatalogPayload($payload);
        } catch (\Throwable $e) {
            Log::warning('seo.sab-bloxultra.offline_degraded', ['error' => $e->getMessage()]);

            return [
                'ok' => false,
                'updated_at' => null,
                'items' => [],
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * @param  array<int|string, mixed>  $payload
     * @return array{
     *     ok: bool,
     *     updated_at: ?string,
     *     items: array<string, array{slug: string, name: string, rarity: string, income: ?float, vp: float}>,
     *     error: ?string
     * }
     */
    public function parseCatalogPayload(array $payload): array
    {
        $updatedAt = isset($payload['updatedAt']) ? (string) $payload['updatedAt'] : null;
        $rawList = $payload['items'] ?? $payload['values'] ?? $payload['data'] ?? $payload;
        if (! is_array($rawList)) {
            return [
                'ok' => false,
                'updated_at' => $updatedAt,
                'items' => [],
                'error' => 'Empty BloxUltra items list',
            ];
        }

        $items = [];
        foreach ($rawList as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            $rawSlug = trim((string) ($row['slug'] ?? $name));
            $slug = Str::slug($rawSlug);
            if ($slug === '') {
                continue;
            }
            $slug = SabShopSignalParserService::BUILTIN_SLUG_ALIASES[$slug] ?? $slug;

            $vp = $row['value'] ?? $row['vp'] ?? null;
            if (! is_numeric($vp) || (float) $vp <= 0.0) {
                continue;
            }

            $items[$slug] = [
                'slug' => $slug,
                'name' => $name !== '' ? $name : $slug,
                'rarity' => trim((string) ($row['rarity'] ?? '')),
                'income' => SabShopSignalParserService::parseIncomeString($row['income'] ?? null),
                'vp' => (float) $vp,
            ];
        }

        return [
            'ok' => $items !== [],
            'updated_at' => $updatedAt,
            'items' => $items,
            'error' => $items === [] ? 'No valid VP entries parsed' : null,
        ];
    }

    /**
     * Fit log-space VP -> Robux curve on overlapping anchor items after Hampel MAD outlier rejection.
     *
     * @param  array<string, array{vp: float, ...}>  $bloxUltraItems
     * @param  array<string, float>  $anchorRobuxBySlug
     * @return array<string, float>
     */
    public function calibrateVpToRobux(array $bloxUltraItems, array $anchorRobuxBySlug): array
    {
        if ($bloxUltraItems === []) {
            return [];
        }

        $pairs = [];
        $logRatios = [];
        foreach ($anchorRobuxBySlug as $slug => $robux) {
            if ($robux <= 0.0 || ! isset($bloxUltraItems[$slug])) {
                continue;
            }
            $vp = (float) ($bloxUltraItems[$slug]['vp'] ?? 0.0);
            if ($vp <= 0.0) {
                continue;
            }
            $pairs[$slug] = ['ln_vp' => log($vp), 'ln_robux' => log($robux)];
            $logRatios[$slug] = log($robux) - log($vp);
        }

        [$intercept, $slope] = $this->fitHampelLogCurve($pairs, $logRatios);

        $estimates = [];
        foreach ($bloxUltraItems as $slug => $row) {
            $vp = (float) ($row['vp'] ?? 0.0);
            if ($vp <= 0.0) {
                continue;
            }
            $estimates[$slug] = max(50.0, exp($intercept + $slope * log($vp)));
        }

        return $estimates;
    }

    /**
     * Hampel outlier clamp on a numeric series using median and MAD.
     *
     * @param  list<float>  $series
     * @return list<float>
     */
    public function hampelFilterSeries(array $series, float $sigmaThreshold = 3.0): array
    {
        if (count($series) < 3) {
            return $series;
        }

        $med = self::median($series);
        $absDevs = array_map(static fn (float $x): float => abs($x - $med), $series);
        $mad = self::median($absDevs);
        $scale = self::MAD_SCALE * $mad;
        if ($scale <= 1e-9) {
            return $series;
        }

        $filtered = [];
        foreach ($series as $x) {
            if (abs($x - $med) > $sigmaThreshold * $scale) {
                $filtered[] = $med;
            } else {
                $filtered[] = $x;
            }
        }

        return $filtered;
    }

    /**
     * Reject unconfirmed single-listing depletion jumps (>50% in one day without Tier-1 shop confirmation).
     */
    public function rejectImpulseJump(
        float $candidateValue,
        ?float $previousValue,
        bool $hasShopConfirmation = false,
        float $maxUnconfirmedJump = 0.50,
    ): float {
        if ($previousValue === null || $previousValue <= 0.0 || $hasShopConfirmation) {
            return $candidateValue;
        }

        $relJump = abs($candidateValue - $previousValue) / $previousValue;
        if ($relJump > $maxUnconfirmedJump) {
            return $previousValue;
        }

        return $candidateValue;
    }

    /**
     * @param  array<string, array{ln_vp: float, ln_robux: float}>  $pairs
     * @param  array<string, float>  $logRatios
     * @return array{0: float, 1: float}
     */
    private function fitHampelLogCurve(array $pairs, array $logRatios): array
    {
        if (count($pairs) < 3) {
            // Default prior calibrated from #32/#33 SAB anchor table (~100 VP ≈ 20,000 R$, 7 VP ≈ 200 R$)
            return [2.75, 1.55];
        }

        $ratioValues = array_values($logRatios);
        $medRatio = self::median($ratioValues);
        $mad = self::median(array_map(static fn (float $r): float => abs($r - $medRatio), $ratioValues));
        $cutoff = max(0.35, 3.0 * self::MAD_SCALE * $mad);

        $inliers = [];
        foreach ($pairs as $slug => $pt) {
            if (abs($logRatios[$slug] - $medRatio) <= $cutoff) {
                $inliers[] = $pt;
            }
        }
        if (count($inliers) < 3) {
            $inliers = array_values($pairs);
        }

        $n = count($inliers);
        $meanX = array_sum(array_column($inliers, 'ln_vp')) / $n;
        $meanY = array_sum(array_column($inliers, 'ln_robux')) / $n;

        $num = 0.0;
        $den = 0.0;
        foreach ($inliers as $pt) {
            $dx = $pt['ln_vp'] - $meanX;
            $num += $dx * ($pt['ln_robux'] - $meanY);
            $den += $dx * $dx;
        }

        if ($den <= 1e-6) {
            return [$medRatio, 1.0];
        }

        $slope = max(0.60, min(2.20, $num / $den));
        $intercept = $meanY - $slope * $meanX;

        return [$intercept, $slope];
    }

    /**
     * @param  list<float>  $values
     */
    private static function median(array $values): float
    {
        if ($values === []) {
            return 0.0;
        }
        sort($values);
        $n = count($values);
        $mid = (int) floor(($n - 1) / 2);

        return ($n % 2 === 1)
            ? (float) $values[$mid]
            : (((float) $values[$mid] + (float) $values[$mid + 1]) / 2.0);
    }
}
