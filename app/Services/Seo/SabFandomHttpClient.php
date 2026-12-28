<?php

namespace App\Services\Seo;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class SabFandomHttpClient
{
    /**
     * Fetch a MediaWiki JSON API endpoint directly first, falling back to
     * ScraperAPI (standard, then premium) when direct requests fail and
     * SCRAPER_API_KEY is configured.
     *
     * @param  array<string, scalar|null>  $query
     * @param  array<string, string>  $headers
     */
    public function getJson(
        string $endpoint,
        array $query = [],
        int $timeoutSeconds = 30,
        array $headers = [],
        int $directRetries = 0,
        int $directRetrySleepMs = 500,
    ): Response {
        $timeoutSeconds = max(5, min(120, $timeoutSeconds));
        $directException = null;
        $directResponse = null;

        try {
            $request = Http::acceptJson()->timeout($timeoutSeconds);
            if ($headers !== []) {
                $request = $request->withHeaders($headers);
            }
            if ($directRetries > 0) {
                $request = $request->retry($directRetries, $directRetrySleepMs, throw: false);
            }
            $directResponse = $request->get($endpoint, $query);
            if ($directResponse->successful()) {
                return $directResponse;
            }
        } catch (\Throwable $e) {
            $directException = $e;
        }

        $apiKey = trim((string) config('services.scraper_api.key', ''));
        if ($apiKey === '') {
            if ($directResponse instanceof Response) {
                return $directResponse;
            }
            throw $directException ?? new \RuntimeException('Fandom API request failed.');
        }

        return $this->fetchViaScraperApi($endpoint, $query, $timeoutSeconds, $apiKey, $directResponse, $directException);
    }

    /**
     * @param  array<string, scalar|null>  $query
     */
    private function fetchViaScraperApi(
        string $endpoint,
        array $query,
        int $timeoutSeconds,
        string $apiKey,
        ?Response $directResponse,
        ?\Throwable $directException,
    ): Response {
        $scraperEndpoint = rtrim(
            (string) config('services.scraper_api.url', 'https://api.scraperapi.com'),
            '?&'
        );
        $scraperTimeout = max($timeoutSeconds, (int) config('services.scraper_api.timeout', 75));
        $filteredQuery = array_filter($query, static fn ($value): bool => $value !== null);
        $targetUrl = $endpoint.($filteredQuery !== [] ? '?'.http_build_query($filteredQuery, '', '&', PHP_QUERY_RFC3986) : '');

        $attempts = [
            ['label' => 'standard', 'premium' => false],
            ['label' => 'premium', 'premium' => true],
        ];
        $failures = [];
        if ($directResponse instanceof Response) {
            $failures[] = 'direct: HTTP '.$directResponse->status();
        } elseif ($directException !== null) {
            $failures[] = 'direct: '.$this->redactApiKey($directException->getMessage(), $apiKey);
        }

        foreach ($attempts as $attempt) {
            $scraperQuery = [
                'api_key' => $apiKey,
                'url' => $targetUrl,
            ];
            if ($attempt['premium']) {
                $scraperQuery['premium'] = 'true';
            }

            try {
                $response = Http::acceptJson()
                    ->timeout($scraperTimeout)
                    ->get($scraperEndpoint, $scraperQuery);
            } catch (\Throwable $e) {
                $failures[] = $attempt['label'].': '.$this->redactApiKey($e->getMessage(), $apiKey);
                continue;
            }

            $status = $response->status();
            $json = $response->json();
            if ($status === 200 && is_array($json)) {
                Log::info('SAB Fandom API fetched via ScraperAPI', [
                    'attempt' => $attempt['label'],
                    'target_url' => $targetUrl,
                    'sa_credit_cost' => $response->header('sa-credit-cost') ?: null,
                ]);

                return $response;
            }

            $reason = $status === 200 ? 'non-JSON body' : 'HTTP '.$status;
            $failures[] = $attempt['label'].': '.$reason;
        }

        $summary = $this->redactApiKey(implode('; ', $failures), $apiKey);
        Log::warning('SAB Fandom API failed on direct and ScraperAPI', [
            'target_url' => $targetUrl,
            'failures' => $summary,
        ]);

        throw new \RuntimeException('Fandom API request failed ('.$summary.')');
    }

    private function redactApiKey(string $message, string $apiKey): string
    {
        $redacted = preg_replace('/api_key=[^&\s]+/i', 'api_key=[REDACTED]', $message) ?? $message;
        if ($apiKey !== '') {
            $redacted = str_replace($apiKey, '[REDACTED]', $redacted);
        }

        return $redacted;
    }
}
