<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\SyncState;
use App\Services\Sources\NotionJournal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NotionJournalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'deja.notion.token' => 'ntn_test',
            'deja.notion.database_id' => 'db123',
            'deja.notion.date_property' => 'Date',
        ]);
    }

    private function fakeNotion(): void
    {
        Http::fake([
            'api.notion.com/v1/databases/db123/query' => Http::response([
                'results' => [[
                    'id' => 'page-1',
                    'url' => 'https://www.notion.so/page-1',
                    'created_time' => '2024-01-10T10:00:00.000Z',
                    'properties' => [
                        'Name' => ['type' => 'title', 'title' => [['plain_text' => 'A good day']]],
                        'Date' => ['type' => 'date', 'date' => ['start' => '2023-12-06']],
                    ],
                ]],
                'has_more' => false,
            ]),
            'api.notion.com/v1/blocks/page-1/children*' => Http::response([
                'results' => [
                    ['id' => 'b1', 'type' => 'paragraph', 'has_children' => false,
                        'paragraph' => ['rich_text' => [['plain_text' => 'Walked 10k steps.']]]],
                    ['id' => 'b2', 'type' => 'bulleted_list_item', 'has_children' => false,
                        'bulleted_list_item' => ['rich_text' => [['plain_text' => 'Read Atomic Habits']]]],
                    ['id' => 'b3', 'type' => 'image', 'has_children' => false, 'image' => []],
                ],
                'has_more' => false,
            ]),
        ]);
    }

    public function test_syncs_pages_into_journal_items(): void
    {
        $this->fakeNotion();

        $result = app(NotionJournal::class)->sync();

        $this->assertSame(['fetched' => 1, 'created' => 1], $result);

        $item = Item::where('source', 'journal')->sole();
        $this->assertSame('A good day', $item->title);
        $this->assertSame("Walked 10k steps.\n• Read Atomic Habits", $item->body);
        $this->assertSame('2023-12-06', $item->original_at->toDateString());
        $this->assertNotNull(SyncState::getValue('notion.last_synced_at'));
    }

    public function test_second_sync_only_asks_for_edited_pages(): void
    {
        $this->fakeNotion();
        $notion = app(NotionJournal::class);

        $notion->sync();
        $notion->sync();

        $queries = Http::recorded(fn (Request $r) => str_contains($r->url(), '/query'))->values();
        $this->assertArrayNotHasKey('filter', $queries[0][0]->data());
        $this->assertSame('last_edited_time', $queries[1][0]->data()['filter']['timestamp']);
        $this->assertSame(1, Item::count());
    }
}
