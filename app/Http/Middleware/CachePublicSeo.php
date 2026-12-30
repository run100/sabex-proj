<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CachePublicSeo
{
    public const CDN_TTL = 14400;

    public const ADMIN_ABUSE_CDN_TTL = 300;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->getStatusCode() !== 200) {
            return $response;
        }

        $ttl = $request->is('wiki/admin-abuse') ? self::ADMIN_ABUSE_CDN_TTL : self::CDN_TTL;

        $response->headers->set('Cache-Control', 'public, max-age=60, s-maxage='.$ttl);
        $response->headers->set('Cloudflare-CDN-Cache-Control', 'max-age='.$ttl);
        $response->headers->set('Vary', 'Accept-Encoding');
        $response->headers->remove('Set-Cookie');

        return $response;
    }
}
