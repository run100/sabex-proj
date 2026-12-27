<?php

namespace App\Http\Middleware;

use App\Support\SabHost;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePublicHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (SabHost::isAdmin($request->getHost())) {
            abort(404);
        }

        return $next($request);
    }
}
