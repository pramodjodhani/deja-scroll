<?php

namespace Tests\Unit;

use App\Models\Item;
use App\Services\FeedPicker;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class FeedPickerTest extends TestCase
{
    private function item(array $attributes): Item
    {
        return (new Item)->forceFill($attributes + ['starred' => false]);
    }

    public function test_recently_seen_items_weigh_far_less_than_old_ones(): void
    {
        $now = Carbon::parse('2026-12-06 12:00');
        $picker = new FeedPicker;

        $justSeen = $picker->weight($this->item(['last_shown_at' => $now->copy()->subHours(2)]), $now);
        $monthAgo = $picker->weight($this->item(['last_shown_at' => $now->copy()->subDays(30)]), $now);
        $never = $picker->weight($this->item(['last_shown_at' => null]), $now);

        $this->assertLessThan(1, $justSeen);
        $this->assertGreaterThan($justSeen * 100, $monthAgo);
        $this->assertGreaterThan($monthAgo, $never);
    }

    public function test_on_this_day_entries_get_a_big_boost(): void
    {
        $now = Carbon::parse('2026-12-06 12:00');
        $picker = new FeedPicker;

        $plain = $picker->weight($this->item(['original_at' => Carbon::parse('2023-03-01')]), $now);
        $onThisDay = $picker->weight($this->item(['original_at' => Carbon::parse('2023-12-06')]), $now);

        $this->assertSame($plain * 20, $onThisDay);
    }
}
