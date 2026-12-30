<?php

namespace App\Http\Controllers\Api;

use App\Models\SeoNewsArticle;
use App\Models\SeoSite;
use App\Services\Seo\HtmlSanitizerService;
use App\Services\Seo\SabRenderService;
use App\Services\Seo\SabSitemapBuilder;
use App\Services\Seo\SabSiteContext;
use App\Services\Seo\SabWikiCatalogService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class InternalNewsSyncController
{
    public function __invoke(
        Request $request,
        HtmlSanitizerService $sanitizer,
        SabWikiCatalogService $wikiCatalog,
    ): JsonResponse {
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
        $slug = Str::slug((string) ($payload['slug'] ?? ''));
        $title = trim((string) ($payload['title'] ?? ''));
        $locale = trim((string) ($payload['locale'] ?? SabRenderService::DEFAULT_LOCALE));
        $status = trim((string) ($payload['status'] ?? 'published'));

        if ($slug === '' || $title === '' || ! in_array($status, ['draft', 'published'], true)) {
            return response()->json([
                'ok' => false,
                'error' => 'Payload requires valid non-empty slug, title, and status (draft|published).',
            ], 422);
        }

        $type = (int) ($payload['type'] ?? SeoNewsArticle::TYPE_NEWS);
        if (! in_array($type, [SeoNewsArticle::TYPE_STATIC_PAGE, SeoNewsArticle::TYPE_NEWS], true)) {
            return response()->json([
                'ok' => false,
                'error' => 'Invalid article type.',
            ], 422);
        }

        $coverImageUrl = trim((string) ($payload['cover_image_url'] ?? ''));
        if ($coverImageUrl !== '' && ! $this->isValidCoverUrl($coverImageUrl)) {
            return response()->json([
                'ok' => false,
                'error' => 'Invalid cover_image_url.',
            ], 422);
        }

        $isSystemLog = filter_var($payload['is_system_log'] ?? false, FILTER_VALIDATE_BOOL);
        $rawBody = (string) ($payload['body_html'] ?? '');
        $sanitizedBody = $isSystemLog
            ? $sanitizer->sanitize($rawBody, HtmlSanitizerService::PROFILE_SYSTEM_LOG)
            : $sanitizer->sanitize($rawBody);

        if (trim($rawBody) !== '' && trim($sanitizedBody) === '') {
            return response()->json([
                'ok' => false,
                'error' => 'Sanitized body_html became empty.',
            ], 422);
        }

        try {
            $publishedAt = ! empty($payload['published_at'])
                ? Carbon::parse((string) $payload['published_at'], 'UTC')
                : now('UTC');
        } catch (\Throwable) {
            return response()->json([
                'ok' => false,
                'error' => 'Invalid published_at datetime.',
            ], 422);
        }

        $site = SeoSite::query()->where('slug', SabRenderService::SITE_SLUG)->firstOrFail();

        $article = SeoNewsArticle::query()->updateOrCreate(
            [
                'seo_site_id' => $site->id,
                'locale' => $locale,
                'slug' => $slug,
            ],
            [
                'type' => $type,
                'title' => $title,
                'excerpt' => trim((string) ($payload['excerpt'] ?? '')),
                'cover_image_url' => $coverImageUrl,
                'body_html' => $sanitizedBody,
                'status' => $status,
                'published_at' => $publishedAt,
                'meta_title' => mb_substr(trim((string) ($payload['meta_title'] ?? '')), 0, 255),
                'meta_description' => mb_substr(trim((string) ($payload['meta_description'] ?? '')), 0, 255),
                'sort_order' => (int) ($payload['sort_order'] ?? 10),
                'is_system_log' => $isSystemLog,
            ],
        );

        SabSitemapBuilder::forgetCache();
        Cache::forget('sab:wiki:published_news:v1:'.$site->id);

        $wikiCatalogUpdated = false;
        if (! filter_var($payload['skip_wiki_catalog'] ?? false, FILTER_VALIDATE_BOOL) && ! app()->runningUnitTests()) {
            $game = $site->games()->where('slug', SabSiteContext::GAME_SLUG)->first();
            if ($game !== null) {
                try {
                    $wikiCatalog->publish($game);
                    $wikiCatalogUpdated = true;
                } catch (\Throwable) {
                    $wikiCatalogUpdated = false;
                }
            }
        }

        return response()->json([
            'ok' => true,
            'id' => $article->id,
            'slug' => $article->slug,
            'status' => $article->status,
            'sort_order' => (int) $article->sort_order,
            'wiki_catalog_updated' => $wikiCatalogUpdated,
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

    private function isValidCoverUrl(string $url): bool
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            return false;
        }
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return true;
        }

        return preg_match('#^https://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
}
