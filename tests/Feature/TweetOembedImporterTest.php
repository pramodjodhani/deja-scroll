<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Services\Sources\TweetOembedImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TweetOembedImporterTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_finds_tweet_urls_in_any_text(): void
    {
        $text = "https://x.com/alice/status/111\nsee https://twitter.com/bob/status/222/photo/1 and https://x.com/alice/status/111 again";

        $this->assertSame(
            ['https://x.com/alice/status/111', 'https://x.com/bob/status/222'],
            TweetOembedImporter::urlsFromText($text),
        );
    }

    public function test_it_imports_tweets_and_skips_stored_or_missing_ones(): void
    {
        Item::upsertFromSource('x', ['external_id' => '333', 'body' => 'already here']);

        Http::fake([
            'publish.twitter.com/oembed?url=https%3A%2F%2Fx.com%2Falice%2Fstatus%2F111*' => Http::response([
                'author_name' => 'Alice',
                'author_url' => 'https://twitter.com/alice',
                'html' => '<blockquote class="twitter-tweet"><p lang="en" dir="ltr">Hello<br>world &amp; more <a href="https://t.co/x">pic.twitter.com/x</a></p>&mdash; Alice (@alice) <a href="https://twitter.com/alice/status/111?ref_src=twsrc%5Etfw">December 5, 2024</a></blockquote>',
            ]),
            'publish.twitter.com/*' => Http::response('', 404),
        ]);

        $result = (new TweetOembedImporter)->import([
            'https://x.com/alice/status/111',
            'https://x.com/gone/status/222',
            'https://x.com/carol/status/333',
        ], pauseMs: 0);

        $this->assertSame(1, $result['created']);
        $this->assertSame(1, $result['skipped']);
        $this->assertArrayHasKey('https://x.com/gone/status/222', $result['failed']);

        $item = Item::where('external_id', '111')->first();
        $this->assertSame("Hello\nworld & more pic.twitter.com/x", $item->body);
        $this->assertSame('Alice (@alice)', $item->author);
        $this->assertSame('https://x.com/alice/status/111', $item->url);
        $this->assertSame('2024-12-05', $item->original_at->toDateString());
        $this->assertStringContainsString('twitter-tweet', $item->meta['oembed_html']);
    }
}
