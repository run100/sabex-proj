<?php

namespace App\Providers;

use App\Services\Seo\SabValueChangesService;
use App\Support\AccessLogService;
use App\Support\TradeApi;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(SabValueChangesService::class);

        $this->app->resolving(TrustProxies::class, static function (): void {
            TrustProxies::at(config('sab.trusted_proxies', []));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $apiRateLimited = static fn (Request $request, array $headers) => TradeApi::error(
            'RATE_LIMITED',
            'Too many requests.',
            429
        )->withHeaders($headers);

        RateLimiter::for('admin-login', static function (Request $request): Limit {
            $email = strtolower(trim((string) $request->input('email', '')));
            $ip = AccessLogService::ip($request) ?? 'unknown';

            return Limit::perMinute(10)->by($email.'|'.$ip);
        });

        RateLimiter::for('admin-heavy', static function (Request $request): Limit {
            $adminId = (string) ($request->user('admin')?->getAuthIdentifier() ?? '');
            $ip = AccessLogService::ip($request) ?? 'unknown';

            return Limit::perMinute(10)->by($adminId.'|'.$ip);
        });

        RateLimiter::for('trades-auth', static function (Request $request): Limit {
            $ip = AccessLogService::ip($request) ?? 'unknown';

            return Limit::perMinute(20)->by($ip);
        });

        RateLimiter::for('trades-api-read', static function (Request $request) use ($apiRateLimited): Limit {
            $userId = (string) ($request->user('trades')?->getAuthIdentifier() ?? '');
            $ip = AccessLogService::ip($request) ?? 'unknown';

            return Limit::perMinute(180)->by($userId.'|'.$ip)->response($apiRateLimited);
        });

        RateLimiter::for('trades-search', static function (Request $request) use ($apiRateLimited): Limit {
            $userId = (string) ($request->user('trades')?->getAuthIdentifier() ?? '');
            $ip = AccessLogService::ip($request) ?? 'unknown';

            return Limit::perMinute(60)->by($userId.'|'.$ip)->response($apiRateLimited);
        });

        RateLimiter::for('trades-api-write', static function (Request $request) use ($apiRateLimited): Limit {
            $userId = (string) ($request->user('trades')?->getAuthIdentifier() ?? '');
            $ip = AccessLogService::ip($request) ?? 'unknown';

            return Limit::perMinute(60)->by($userId.'|'.$ip)->response($apiRateLimited);
        });
    }
}
