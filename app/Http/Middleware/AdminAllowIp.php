<?php

namespace App\Http\Middleware;

use App\Support\AccessLogService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

class AdminAllowIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $rawAllowed = config('sab.admin_allow_ips', []);
        $allowed = is_array($rawAllowed)
            ? array_values(array_filter(array_map(
                static fn (mixed $item): string => is_string($item) ? trim($item) : '',
                $rawAllowed
            )))
            : [];
        $ip = (string) (AccessLogService::ip($request) ?? '');

        if (
            $ip === ''
            || filter_var($ip, FILTER_VALIDATE_IP) === false
            || $allowed === []
            || ! IpUtils::checkIp($ip, $allowed)
        ) {
            if ($request->expectsJson()) {
                abort(403);
            }

            return response()->view('admin.denied', [], 403);
        }

        return $next($request);
    }
}
