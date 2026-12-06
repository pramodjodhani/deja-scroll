<?php

namespace Tests\Feature;

use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IngestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['deja.ingest_token' => 'secret-token']);
    }

    public function test_requires_the_token(): void
    {
        $this->getJson('/api/ping')->assertUnauthorized();
        $this->withToken('wrong')->getJson('/api/ping')->assertUnauthorized();
        $this->withToken('secret-token')->getJson('/api/ping')->assertOk()->assertJson(['ok' => true]);
    }

    public function test_rejects_everything_when_no_token_is_configured(): void
    {
        config(['deja.ingest_token' => null]);

        $this->withToken('')->getJson('/api/ping')->assertUnauthorized();
    }

    public function test_ingests_kindle_highlights_without_duplicates(): void
    {
        $payload = [
            'source' => 'kindle',
            'items' => [
                ['external_id' => 'h1', 'title' => 'Atomic Habits', 'author' => 'James Clear', 'body' => 'You do not rise to the level of your goals.'],
                ['external_id' => 'h2', 'title' => 'Atomic Habits', 'body' => 'Every action is a vote.', 'note' => 'Use this for the gym'],
            ],
        ];

        $this->withToken('secret-token')->postJson('/api/ingest', $payload)
            ->assertOk()
            ->assertJson(['received' => 2, 'created' => 2]);

        $this->withToken('secret-token')->postJson('/api/ingest', $payload)
            ->assertOk()
            ->assertJson(['received' => 2, 'created' => 0]);

        $this->assertSame(2, Item::where('source', 'kindle')->count());
        $this->assertSame('Use this for the gym', Item::where('external_id', 'h2')->value('note'));
    }

    public function test_rejects_unknown_sources(): void
    {
        $this->withToken('secret-token')
            ->postJson('/api/ingest', ['source' => 'tiktok', 'items' => [['external_id' => '1']]])
            ->assertUnprocessable();
    }
}
