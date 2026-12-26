<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;

final class SabSeasonalTheme
{
    public static function isChristmas(?Request $request = null, ?CarbonInterface $at = null): bool
    {
        if ($request instanceof Request) {
            $override = strtolower(trim((string) $request->query('theme', '')));
            if (in_array($override, ['christmas', 'xmas', 'on'], true)) {
                return true;
            }
            if (in_array($override, ['off', 'none', 'default'], true)) {
                return false;
            }
        }

        $configured = strtolower(trim((string) config('services.sab.seasonal_theme', 'auto')));
        if (in_array($configured, ['christmas', 'xmas', 'on'], true)) {
            return true;
        }
        if (in_array($configured, ['off', 'none', 'false'], true)) {
            return false;
        }

        $now = $at ?? now();
        $month = (int) $now->month;
        $day = (int) $now->day;

        return $month === 12 || ($month === 1 && $day <= 5);
    }
}
