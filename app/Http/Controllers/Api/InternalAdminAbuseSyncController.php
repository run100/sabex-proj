<?php

namespace App\Http\Controllers\Api;

use App\Models\SeoGame;
use App\Services\Seo\SabSitemapBuilder;
use App\Services\Seo\SabSiteContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

class InternalAdminAbuseSyncController
{
    public function __invoke(Request $request): JsonResponse
    {
        $expected = trim((string) config('sab.admin_abuse_sync_token', ''));
        if ($expected === '') {
            return response()->json([
                'ok' => false,
                'error' => 'Sync token not configured',
            ], 503);
        }

        $provided = $this->extractToken($request);
        if ($provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json([
                'ok' => false,
                'error' => 'Unauthorized',
            ], 401);
        }

        $payload = $request->json()->all();
        $hasSnapshot = array_key_exists('schedule_snapshot', $payload);
        $hasEntries = array_key_exists('entries', $payload);

        if (! $hasSnapshot && ! $hasEntries) {
            return response()->json([
                'ok' => false,
                'error' => 'Provide schedule_snapshot and/or entries.',
            ], 422);
        }

        $snapshot = null;
        if ($hasSnapshot) {
            if (! is_array($payload['schedule_snapshot'])
                || (! is_array($payload['schedule_snapshot']['admin_abuse'] ?? null)
                    && ! is_array($payload['schedule_snapshot']['taco_tuesday'] ?? null))) {
                return response()->json([
                    'ok' => false,
                    'error' => 'Invalid schedule_snapshot payload.',
                ], 422);
            }
            $snapshot = $payload['schedule_snapshot'];
        }

        $entries = null;
        if ($hasEntries) {
            if (! is_array($payload['entries'])) {
                return response()->json([
                    'ok' => false,
                    'error' => 'entries must be an array.',
                ], 422);
            }
            foreach ($payload['entries'] as $entry) {
                if (! is_array($entry)
                    || trim((string) ($entry['id'] ?? '')) === ''
                    || trim((string) ($entry['title'] ?? '')) === '') {
                    return response()->json([
                        'ok' => false,
                        'error' => 'Each entry must be an object with non-empty id and title.',
                    ], 422);
                }
            }
            $entries = array_values($payload['entries']);
        }

        $verifiedAt = null;
        if (array_key_exists('verified_at', $payload) && $payload['verified_at'] !== null) {
            $verifiedRaw = trim((string) $payload['verified_at']);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $verifiedRaw) !== 1) {
                return response()->json([
                    'ok' => false,
                    'error' => 'verified_at must be YYYY-MM-DD.',
                ], 422);
            }
            $verifiedAt = $verifiedRaw;
        }

        $hasSpecialWindow = array_key_exists('special_window', $payload);
        $specialWindow = null;
        if ($hasSpecialWindow) {
            if ($payload['special_window'] !== null && ! is_array($payload['special_window'])) {
                return response()->json([
                    'ok' => false,
                    'error' => 'special_window must be an object or null.',
                ], 422);
            }
            $specialWindow = $payload['special_window'];
        }

        $clearManual = filter_var($payload['clear_manual'] ?? false, FILTER_VALIDATE_BOOL);

        $game = SeoGame::query()->where('slug', SabSiteContext::GAME_SLUG)->firstOrFail();
        $scheduleUpdated = false;
        $sourceCheckedAt = null;

        if ($snapshot !== null) {
            $settings = is_array($game->settings_json) ? $game->settings_json : [];
            $existing = is_array($settings['sab_wiki']['admin_abuse'] ?? null)
                ? $settings['sab_wiki']['admin_abuse']
                : [];

            $merged = array_merge($existing, $snapshot);
            $merged['last_error'] = null;
            if (! $clearManual && is_array($existing['manual'] ?? null)) {
                $merged['manual'] = $existing['manual'];
            }
            if ($clearManual) {
                unset($merged['manual'], $merged['manual_confirmed'], $merged['confirmed'], $merged['manual_override']);
            }

            $settings['sab_wiki']['admin_abuse'] = $merged;
            $game->forceFill(['settings_json' => $settings])->save();
            $scheduleUpdated = true;
            $sourceCheckedAt = isset($merged['source_checked_at']) ? (string) $merged['source_checked_at'] : null;
        }

        $configuredPath = trim((string) config('sab.admin_abuse_updates_path', ''));
        $filePath = $configuredPath !== ''
            ? $configuredPath
            : resource_path('seo/sab/admin-abuse-updates.json');

        $fileData = [
            'verified_at' => $verifiedAt,
            'special_window' => null,
            'entries' => [],
        ];
        if (File::isFile($filePath)) {
            $decoded = json_decode((string) File::get($filePath), true);
            if (is_array($decoded)) {
                $fileData = array_merge($fileData, $decoded);
            }
        }

        if ($verifiedAt !== null) {
            $fileData['verified_at'] = $verifiedAt;
        }
        if ($hasSpecialWindow) {
            $fileData['special_window'] = $specialWindow;
        }
        if ($entries !== null) {
            $fileData['entries'] = $entries;
        }
        if ($snapshot !== null) {
            $cleanSnapshot = $snapshot;
            $cleanSnapshot['last_error'] = null;
            $fileData['schedule_snapshot'] = $cleanSnapshot;
        }

        File::ensureDirectoryExists(dirname($filePath));
        $encoded = json_encode($fileData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            return response()->json([
                'ok' => false,
                'error' => 'Failed to encode updates JSON.',
            ], 500);
        }
        File::put($filePath, $encoded."\n");

        SabSitemapBuilder::forgetCache();

        return response()->json([
            'ok' => true,
            'schedule_updated' => $scheduleUpdated,
            'entries_count' => is_array($fileData['entries'] ?? null) ? count($fileData['entries']) : 0,
            'source_checked_at' => $sourceCheckedAt,
        ]);
    }

    private function extractToken(Request $request): string
    {
        $bearer = trim((string) $request->bearerToken());
        if ($bearer !== '') {
            return $bearer;
        }

        return trim((string) $request->header('X-Sync-Token', ''));
    }
}
