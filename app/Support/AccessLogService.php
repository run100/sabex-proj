<?php

namespace App\Support;

use App\Models\AccessLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\IpUtils;

class AccessLogService
{
    public static function ip(?Request $request = null): ?string
    {
        $req = $request ?? request();
        if (! $req instanceof Request) {
            return null;
        }

        $remoteAddr = trim((string) $req->server->get('REMOTE_ADDR', ''));
        if (
            filter_var(config('sab.trust_cf_connecting_ip', false), FILTER_VALIDATE_BOOL)
            && self::isTrustedProxy($remoteAddr, config('sab.trusted_proxies', []))
        ) {
            $cf = trim((string) $req->headers->get('CF-Connecting-IP', ''));
            if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP) !== false) {
                return mb_substr($cf, 0, 45);
            }
        }

        $ip = $req->ip();

        return $ip ? mb_substr($ip, 0, 45) : null;
    }

    public static function userAgent(?Request $request = null): ?string
    {
        $agent = ($request ?? request())?->userAgent();
        if ($agent === null) {
            return null;
        }

        $cleaned = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $agent));

        return $cleaned !== '' ? mb_substr($cleaned, 0, 500) : null;
    }

    private static function isTrustedProxy(string $remoteAddr, mixed $trustedProxies): bool
    {
        if ($remoteAddr === '' || filter_var($remoteAddr, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        if (is_string($trustedProxies)) {
            $trustedProxies = explode(',', $trustedProxies);
        }

        if (! is_array($trustedProxies)) {
            return false;
        }

        $proxies = array_values(array_filter(
            array_map(static fn (mixed $item): string => is_string($item) ? trim($item) : '', $trustedProxies),
            static fn (string $item): bool => $item !== ''
        ));

        if ($proxies === []) {
            return false;
        }

        if (in_array('*', $proxies, true) || in_array('**', $proxies, true)) {
            return true;
        }

        return IpUtils::checkIp($remoteAddr, $proxies);
    }

    /**
     * @param  array<string, string|null>  $columns
     * @return array<string, string>
     */
    public static function attrs(string $table, array $columns): array
    {
        $out = [];
        foreach ($columns as $column => $ip) {
            if ($ip !== null && $ip !== '' && Schema::hasColumn($table, $column)) {
                $out[$column] = $ip;
            }
        }

        return $out;
    }

    public static function assign(Model $model, string $column, ?string $ip): void
    {
        if ($ip === null || $ip === '' || ! Schema::hasColumn($model->getTable(), $column)) {
            return;
        }
        $model->{$column} = $ip;
    }

    public static function write(
        string $actorType,
        ?int $actorId,
        string $action,
        ?string $ip = null,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?Request $request = null,
    ): void {
        if (! Schema::hasTable('seo_access_logs')) {
            return;
        }

        AccessLog::query()->create([
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'action' => $action,
            'ip' => $ip ?? self::ip($request),
            'user_agent' => self::userAgent($request),
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
        ]);
    }
}
