<?php

use App\Http\Middleware\EnsurePublicHost;
use App\Support\SabHost;
use Illuminate\Support\Facades\Route;

Route::domain(SabHost::host('admin'))->group(static function (): void {
    require __DIR__.'/admin.php';
});

Route::middleware(EnsurePublicHost::class)->group(static function (): void {
    require __DIR__.'/www.php';
    require __DIR__.'/trading.php';
    require __DIR__.'/user.php';
    require __DIR__.'/api.php';
});
