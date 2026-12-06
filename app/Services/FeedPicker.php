<?php

namespace App\Services;

use App\Models\Item;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Chooses which cards to show next.
 *
 * Not newest-first: every item gets a weight, and a weighted random
 * sample is drawn. Things you haven't seen in a long time weigh more,
 * things you just saw weigh almost nothing, and journal entries from
 * this day in earlier years get a strong boost.
 */
class FeedPicker
{
    /** How many random candidates to score per request. */
    private const CANDIDATE_POOL = 400;

    /**
     * @param  array<int>  $excludeIds  items already on screen
     * @return Collection<int, Item>
     */
    public function next(int $count, array $excludeIds = [], ?Carbon $now = null): Collection
    {
        $now ??= now();

        $candidates = Item::visible()
            ->whereNotIn('id', $excludeIds)
            ->inRandomOrder()
            ->limit(self::CANDIDATE_POOL)
            ->get();

        // "On this day" entries can be missed by the random pool, so add them explicitly.
        $onThisDay = Item::visible()
            ->whereNotIn('id', $excludeIds)
            ->whereMonth('original_at', $now->month)
            ->whereDay('original_at', $now->day)
            ->whereYear('original_at', '<', $now->year)
            ->limit(50)
            ->get();

        $candidates = $candidates->concat($onThisDay)->unique('id');

        return $this->weightedSample($candidates, $count, $now);
    }

    public function weight(Item $item, Carbon $now): float
    {
        if ($item->last_shown_at === null) {
            // Never seen in the feed: a solid weight, like something unseen for months.
            $weight = 120.0;
        } else {
            $days = max(0.0, $item->last_shown_at->diffInHours($now) / 24);
            // Shown within the last day: nearly never. Then grows, capped at a year.
            $weight = $days < 1 ? 0.05 : min($days, 365.0);
        }

        if ($item->starred) {
            $weight *= 1.5;
        }

        if ($item->isOnThisDay($now)) {
            $weight *= 20;
        }

        return $weight;
    }

    /**
     * Efraimidis–Spirakis weighted sampling without replacement:
     * key = u^(1/w), keep the largest keys.
     *
     * @param  Collection<int, Item>  $items
     * @return Collection<int, Item>
     */
    private function weightedSample(Collection $items, int $count, Carbon $now): Collection
    {
        return $items
            ->map(function (Item $item) use ($now) {
                $u = max(mt_rand() / mt_getrandmax(), PHP_FLOAT_MIN);

                return ['item' => $item, 'key' => $u ** (1 / $this->weight($item, $now))];
            })
            ->sortByDesc('key')
            ->take($count)
            ->pluck('item')
            ->values();
    }

    /**
     * Record that these items were shown.
     *
     * @param  Collection<int, Item>  $items
     */
    public function markShown(Collection $items, ?Carbon $now = null): void
    {
        if ($items->isEmpty()) {
            return;
        }

        Item::whereIn('id', $items->pluck('id'))->update([
            'times_shown' => DB::raw('times_shown + 1'),
            'last_shown_at' => $now ?? now(),
        ]);
    }
}
