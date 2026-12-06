<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeedTest extends TestCase
{
    use RefreshDatabase;

    private function item(array $attributes = []): Item
    {
        static $n = 0;
        $n++;

        return Item::upsertFromSource($attributes['source'] ?? 'journal', $attributes + [
            'external_id' => "ext-{$n}",
            'title' => "Entry {$n}",
            'body' => "Body {$n}",
        ]);
    }

    public function test_feed_returns_items_and_marks_them_shown(): void
    {
        $this->actingAs(User::factory()->create());
        $items = collect(range(1, 3))->map(fn () => $this->item());

        $response = $this->postJson('/app-api/feed/next', ['count' => 10])->assertOk();

        $this->assertCount(3, $response->json('items'));
        $this->assertSame(3, $response->json('total'));
        $this->assertEqualsCanonicalizing($items->pluck('id')->all(), array_column($response->json('items'), 'id'));

        foreach ($items as $item) {
            $this->assertSame(1, $item->refresh()->times_shown);
            $this->assertNotNull($item->last_shown_at);
        }
    }

    public function test_feed_skips_excluded_and_hidden_items(): void
    {
        $this->actingAs(User::factory()->create());
        $a = $this->item();
        $b = $this->item();
        $hidden = $this->item();
        $hidden->forceFill(['hidden' => true])->save();

        $ids = array_column(
            $this->postJson('/app-api/feed/next', ['exclude' => [$a->id]])->json('items'),
            'id',
        );

        $this->assertSame([$b->id], $ids);
    }

    public function test_star_toggles_and_hide_removes_from_feed(): void
    {
        $this->actingAs(User::factory()->create());
        $item = $this->item();

        $this->postJson("/app-api/items/{$item->id}/star")->assertJson(['starred' => true]);
        $this->postJson("/app-api/items/{$item->id}/star")->assertJson(['starred' => false]);

        $this->postJson("/app-api/items/{$item->id}/hide")->assertOk();
        $this->assertSame([], $this->postJson('/app-api/feed/next')->json('items'));
    }

    public function test_resyncing_an_item_keeps_feed_state(): void
    {
        $item = $this->item(['external_id' => 'same']);
        $item->forceFill(['starred' => true, 'times_shown' => 4])->save();

        Item::upsertFromSource('journal', ['external_id' => 'same', 'title' => 'Edited title']);

        $item->refresh();
        $this->assertSame('Edited title', $item->title);
        $this->assertTrue($item->starred);
        $this->assertSame(4, $item->times_shown);
        $this->assertSame(1, Item::count());
    }
}
