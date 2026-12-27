<?php

namespace App\Http\Middleware;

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
