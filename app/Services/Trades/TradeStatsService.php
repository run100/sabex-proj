<?php

namespace App\Services\Trades;

use App\Models\TradeListing;
use App\Models\TradeUser;

class TradeStatsService
{
    /**
     * @return array<string, int|float|null>
     */
    public function forUser(TradeUser $user): array
    {
        $uid = (int) $user->id;
        $row = TradeListing::query()
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN owner_user_id = ? THEN 1 ELSE 0 END), 0) as trades_posted, '
                .'COALESCE(SUM(CASE WHEN owner_user_id = ? AND counterparty_user_id IS NOT NULL THEN 1 ELSE 0 END), 0) as trades_accepted, '
                .'COALESCE(SUM(CASE WHEN counterparty_user_id = ? THEN 1 ELSE 0 END), 0) as trades_joined, '
                .'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as trades_completed, '
                .'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as trades_failed, '
                .'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as trades_disputed',
                [
                    $uid,
                    $uid,
                    $uid,
                    TradeListing::STATUS_COMPLETED,
                    TradeListing::STATUS_FAILED,
                    TradeListing::STATUS_DISPUTED,
                ]
            )
            ->where(function ($q) use ($uid): void {
                $q->where('owner_user_id', $uid)->orWhere('counterparty_user_id', $uid);
            })
            ->first();

        $posted = (int) ($row?->trades_posted ?? 0);
        $accepted = (int) ($row?->trades_accepted ?? 0);
        $joined = (int) ($row?->trades_joined ?? 0);
        $completed = (int) ($row?->trades_completed ?? 0);
        $failed = (int) ($row?->trades_failed ?? 0);
        $disputed = (int) ($row?->trades_disputed ?? 0);
        $closed = $completed + $failed;

        return [
            'trades_posted' => $posted,
            'trades_joined' => $joined,
            'trades_accepted' => $accepted,
            'trades_completed' => $completed,
            'trades_failed' => $failed,
            'trades_disputed' => $disputed,
            'completion_rate' => $closed > 0 ? round($completed / $closed, 4) : null,
        ];
    }
}
