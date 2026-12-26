<?php

namespace App\Support;

use App\Models\TradeListing;
use App\Models\TradeUser;
use Illuminate\Support\Collection;

class TradeIndexEligibility
{
    private const BATCH_SIZE = 2000;

    public static function verifiedCompletedCount(TradeUser $user): int
    {
        return TradeListing::query()
            ->where('status', TradeListing::STATUS_COMPLETED)
            ->where(function ($q) use ($user): void {
                $q->where('owner_user_id', $user->id)
                    ->orWhere('counterparty_user_id', $user->id);
            })
            ->count();
    }

    public static function activeCount(TradeUser $user): int
    {
        return TradeListing::query()
            ->where('owner_user_id', $user->id)
            ->where('status', TradeListing::STATUS_OPEN)
            ->count();
    }

    public static function isEligible(TradeUser $user): bool
    {
        if (! TradeProfileAccess::canAccessProfile($user)) {
            return false;
        }
        $completed = self::verifiedCompletedCount($user);
        if ($completed >= 3) {
            return true;
        }
        $active = self::activeCount($user);

        return ($active + $completed) >= 5;
    }

    /**
     * @param  array<string, int|float|null>  $stats
     */
    public static function isEligibleFromStats(TradeUser $user, array $stats, ?int $activeCount = null): bool
    {
        if (! TradeProfileAccess::canAccessProfile($user)) {
            return false;
        }
        $completed = (int) ($stats['trades_completed'] ?? 0);
        if ($completed >= 3) {
            return true;
        }
        if ($activeCount === null && isset($stats['trades_posted']) && ((int) $stats['trades_posted'] + $completed) < 5) {
            return false;
        }
        $active = $activeCount ?? self::activeCount($user);

        return ($active + $completed) >= 5;
    }

    /**
     * @param  Collection<int, TradeUser>  $users
     * @return Collection<int, TradeUser>
     */
    public static function filterEligible(Collection $users): Collection
    {
        $accessible = $users
            ->filter(fn (TradeUser $user): bool => TradeProfileAccess::canAccessProfile($user))
            ->values();

        if ($accessible->isEmpty()) {
            return collect();
        }

        $completedCounts = [];
        $activeCounts = [];

        foreach (array_chunk($accessible->pluck('id')->all(), self::BATCH_SIZE) as $ids) {
            $completedByOwner = TradeListing::query()
                ->where('status', TradeListing::STATUS_COMPLETED)
                ->whereIn('owner_user_id', $ids)
                ->selectRaw('owner_user_id as uid, count(*) as cnt')
                ->groupBy('owner_user_id')
                ->pluck('cnt', 'uid');

            foreach ($completedByOwner as $uid => $count) {
                $completedCounts[(int) $uid] = ($completedCounts[(int) $uid] ?? 0) + (int) $count;
            }

            $completedByCounterparty = TradeListing::query()
                ->where('status', TradeListing::STATUS_COMPLETED)
                ->whereIn('counterparty_user_id', $ids)
                ->where(function ($q): void {
                    $q->whereNull('owner_user_id')
                        ->orWhereColumn('counterparty_user_id', '!=', 'owner_user_id');
                })
                ->selectRaw('counterparty_user_id as uid, count(*) as cnt')
                ->groupBy('counterparty_user_id')
                ->pluck('cnt', 'uid');

            foreach ($completedByCounterparty as $uid => $count) {
                $completedCounts[(int) $uid] = ($completedCounts[(int) $uid] ?? 0) + (int) $count;
            }

            $activeByOwner = TradeListing::query()
                ->where('status', TradeListing::STATUS_OPEN)
                ->whereIn('owner_user_id', $ids)
                ->selectRaw('owner_user_id as uid, count(*) as cnt')
                ->groupBy('owner_user_id')
                ->pluck('cnt', 'uid');

            foreach ($activeByOwner as $uid => $count) {
                $activeCounts[(int) $uid] = ($activeCounts[(int) $uid] ?? 0) + (int) $count;
            }
        }

        return $accessible
            ->filter(function (TradeUser $user) use ($completedCounts, $activeCounts): bool {
                $id = (int) $user->id;
                $completed = $completedCounts[$id] ?? 0;
                $active = $activeCounts[$id] ?? 0;

                return $completed >= 3 || ($active + $completed) >= 5;
            })
            ->values();
    }
}
