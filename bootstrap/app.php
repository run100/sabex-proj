<?php

use App\Http\Middleware\AdminAllowIp;
use App\Http\Middleware\AdminAuthenticate;
use App\Http\Middleware\AdminNoIndex;
use App\Http\Middleware\CachePublicSeo;
use App\Http\Middleware\EnsurePublicHost;
use App\Http\Middleware\FinalizeCachedSeo;
use App\Http\Middleware\PrivateNoStore;
use App\Http\Middleware\RedirectTrailingSlash;
use App\Http\Middleware\RedirectWwwToApex;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TradesAuthenticate;
use App\Support\SabHost;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('seo:sab-calculator-refresh')
            ->dailyAt(env('SAB_CALCULATOR_SYNC_AT', '04:30'))
            ->when(fn () => filter_var(env('SAB_CALCULATOR_SYNC_ENABLED', false), FILTER_VALIDATE_BOOL))
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/sab-calculator-sync.log'));
        $schedule->command('seo:sab-exist-count-sync --skip-catalogs')
            ->dailyAt(env('SAB_EXIST_COUNT_SYNC_AT', '04:45'))
            ->when(fn () => filter_var(env('SAB_EXIST_COUNT_SYNC_ENABLED', true), FILTER_VALIDATE_BOOL))
            ->withoutOverlapping(60)
            ->appendOutputTo(storage_path('logs/sab-exist-count-sync.log'));
        $schedule->command('seo:sab-market-valuate')
            ->dailyAt(env('SAB_MARKET_VALUATE_AT', '05:00'))
            ->when(fn () => filter_var(env('SAB_MARKET_VALUATE_ENABLED', true), FILTER_VALIDATE_BOOL))
            ->withoutOverlapping(120)
            ->appendOutputTo(storage_path('logs/sab-market-valuate.log'));
        $schedule->command('seo:trade-expire')
            ->everyFiveMinutes()
            ->withoutOverlapping(10)
            ->appendOutputTo(storage_path('logs/sab-trade-expire.log'));
        $schedule->command('seo:sab-admin-abuse-log --auto-collect')
            ->everySixHours()
            ->when(fn (): bool => (bool) config('sab.admin_abuse_auto_sync_enabled', true))
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/sab-admin-abuse-sync.log'));
        $schedule->command('seo:sab-admin-abuse-log --auto-collect')
            ->cron('*/20 * * * *')
            ->timezone('America/New_York')
            ->days([Schedule::TUESDAY, Schedule::SATURDAY])
            ->between('13:00', '20:30')
            ->when(fn (): bool => (bool) config('sab.admin_abuse_auto_sync_enabled', true))
            ->withoutOverlapping(15)
            ->appendOutputTo(storage_path('logs/sab-admin-abuse-sync.log'));
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustHosts(at: fn () => SabHost::trustedHosts());
        $middleware->trustProxies(at: array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1,::1'))
        ))));
        // Order matters: prepend() pushes to the front, so apex redirect runs before trailing-slash normalization.
        $middleware->prepend(RedirectTrailingSlash::class);
        $middleware->prepend(RedirectWwwToApex::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->web(prepend: [
            FinalizeCachedSeo::class,
        ]);
        $middleware->preventRequestForgery(except: [
            'api/internal/admin-abuse/sync',
            'api/internal/news/sync',
        ]);
        $middleware->alias([
            'admin.ip' => AdminAllowIp::class,
            'admin.auth' => AdminAuthenticate::class,
            'admin.noindex' => AdminNoIndex::class,
            'public.host' => EnsurePublicHost::class,
            'trades.auth' => TradesAuthenticate::class,
            'cache.public.seo' => CachePublicSeo::class,
            'cache.private' => PrivateNoStore::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
