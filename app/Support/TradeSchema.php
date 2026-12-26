<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class TradeSchema
{
    private const READY_CACHE_KEY = 'sab:trade_schema:ready:v1';

    private const IDENTITIES_CACHE_KEY = 'sab:trade_schema:identities:v1';

    private const PIN_COLUMNS_CACHE_KEY = 'sab:trade_schema:pin_columns:v1';

    private const CACHE_TTL_SECONDS = 3600;

    private static ?bool $readyMemo = null;

    private static ?bool $identitiesMemo = null;

    private static ?bool $pinColumnsMemo = null;

    public static function forgetCache(): void
    {
        self::$readyMemo = null;
        self::$identitiesMemo = null;
        self::$pinColumnsMemo = null;
        Cache::forget(self::READY_CACHE_KEY);
        Cache::forget(self::IDENTITIES_CACHE_KEY);
        Cache::forget(self::PIN_COLUMNS_CACHE_KEY);
    }

    public static function ready(): bool
    {
        if (app()->runningUnitTests()) {
            return self::checkReady();
        }

        if (self::$readyMemo !== null) {
            return self::$readyMemo;
        }

        if (Cache::get(self::READY_CACHE_KEY) === true) {
            return self::$readyMemo = true;
        }

        $ready = self::checkReady();
        if ($ready) {
            Cache::put(self::READY_CACHE_KEY, true, self::CACHE_TTL_SECONDS);
        }

        return self::$readyMemo = $ready;
    }

    public static function identitiesReady(): bool
    {
        if (app()->runningUnitTests()) {
            return self::checkIdentitiesReady();
        }

        if (self::$identitiesMemo !== null) {
            return self::$identitiesMemo;
        }

        if (Cache::get(self::IDENTITIES_CACHE_KEY) === true) {
            return self::$identitiesMemo = true;
        }

        $ready = self::checkIdentitiesReady();
        if ($ready) {
            Cache::put(self::IDENTITIES_CACHE_KEY, true, self::CACHE_TTL_SECONDS);
        }

        return self::$identitiesMemo = $ready;
    }

    public static function hasPinColumns(): bool
    {
        if (app()->runningUnitTests()) {
            return self::checkPinColumns();
        }

        if (self::$pinColumnsMemo !== null) {
            return self::$pinColumnsMemo;
        }

        if (Cache::get(self::PIN_COLUMNS_CACHE_KEY) === true) {
            return self::$pinColumnsMemo = true;
        }

        $ready = self::checkPinColumns();
        if ($ready) {
            Cache::put(self::PIN_COLUMNS_CACHE_KEY, true, self::CACHE_TTL_SECONDS);
        }

        return self::$pinColumnsMemo = $ready;
    }

    private static function checkReady(): bool
    {
        return Schema::hasTable('seo_trade_users')
            && Schema::hasTable('seo_trade_listings')
            && Schema::hasColumn('seo_trade_users', 'profile_id')
            && Schema::hasColumn('seo_trade_users', 'profile_visibility')
            && Schema::hasColumn('seo_trade_users', 'moderation_status')
            && Schema::hasColumn('seo_trade_users', 'roblox_user_id');
    }

    private static function checkIdentitiesReady(): bool
    {
        return self::ready()
            && Schema::hasTable('seo_trade_auth_accounts')
            && Schema::hasTable('seo_trade_email_codes');
    }

    private static function checkPinColumns(): bool
    {
        return Schema::hasTable('seo_trade_listings')
            && Schema::hasColumns('seo_trade_listings', ['is_top', 'is_hot', 'sort_order']);
    }
}
