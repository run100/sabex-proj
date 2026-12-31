<?php

namespace App\Http\Middleware;

use App\Services\Seo\SabRenderService;
use App\Support\SabCanonicalSlugs;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectTrailingSlash
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }

        $rawServerUri = $request->server->get('REQUEST_URI');
        $uri = is_string($rawServerUri) && $rawServerUri !== ''
            ? $rawServerUri
            : (string) $request->getRequestUri();
        $qPos = strpos($uri, '?');
        $rawPath = $qPos === false ? $uri : substr($uri, 0, $qPos);
        $query = $qPos === false ? '' : substr($uri, $qPos + 1);

        if ($rawPath !== '' && strpbrk($rawPath, "%\"'") !== false && preg_match('/(%22|%27|["\'])/i', $rawPath) === 1) {
            $decodedPath = rawurldecode($rawPath);
            if (preg_match('#^/(?:[a-z]{2}/)?["\']*/?products/([^/]+?)/?$#i', $decodedPath, $matches) === 1) {
                $candidate = trim($matches[1], "\"' \t\r\n");
                $candidate = strtolower((string) preg_replace('/\.html$/i', '', $candidate));
                $canonical = $candidate !== '' ? SabCanonicalSlugs::canonicalSlug($candidate) : '';

                if ($canonical !== '' && app(SabRenderService::class)->hasPublishedProductSlug($canonical)) {
                    $target = $request->getSchemeAndHttpHost().'/products/'.$canonical.($query !== '' ? '?'.$query : '');

                    return redirect()->to($target, 301);
                }

                abort(404);
            }
        }

        if ($rawPath === '' || $rawPath === '/' || ! str_ends_with($rawPath, '/')) {
            return $next($request);
        }

        $trimmed = rtrim($rawPath, '/');
        if ($trimmed === '') {
            return $next($request);
        }

        $target = $request->getSchemeAndHttpHost().$trimmed.($query !== '' ? '?'.$query : '');

        return redirect()->to($target, 301);
    }
}
