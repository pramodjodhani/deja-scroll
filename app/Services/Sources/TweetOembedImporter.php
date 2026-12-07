<?php

namespace App\Services\Sources;

use App\Models\Item;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Saves tweets from a list of tweet URLs, using X's free oEmbed endpoint.
 *
 * It is fed by `php artisan deja:import-x-urls`, which reads the file made by
 * tools/x-bookmarks-export.js. Each tweet becomes an "x" item, the same kind
 * the API sync in XBookmarks makes, so both ways can be mixed freely.
 *
 * Why: reading bookmarks through the X API costs credits. oEmbed
 * (publish.twitter.com) needs no key and no credits. It gives the text, the
 * author and the date, but no images, so cards made this way have no picture.
 */
class TweetOembedImporter
{
    private const OEMBED_URL = 'https://publish.twitter.com/oembed';

    /**
     * @param  iterable<string>  $urls
     * @return array{fetched:int, created:int, skipped:int, failed:array<string,string>}
     */
    public function import(iterable $urls, bool $refresh = false, ?callable $progress = null, int $pauseMs = 300): array
    {
        $result = ['fetched' => 0, 'created' => 0, 'skipped' => 0, 'failed' => []];

        foreach ($urls as $url) {
            $id = self::tweetId($url);

            if ($id === null) {
                continue;
            }

            if (! $refresh && Item::where('source', 'x')->where('external_id', $id)->exists()) {
                $result['skipped']++;
                $progress && $progress($url);

                continue;
            }

            try {
                $item = Item::upsertFromSource('x', $this->fetch($url) + ['external_id' => $id]);
                $result['fetched']++;
                $result['created'] += $item->wasRecentlyCreated ? 1 : 0;
            } catch (Throwable $e) {
                $result['failed'][$url] = $e->getMessage();
            }

            if ($progress) {
                $progress($url);
            }

            // Be gentle: oEmbed is free but rate limited.
            usleep($pauseMs * 1000);
        }

        return $result;
    }

    /**
     * Pulls every tweet URL out of any text, one per tweet, in the order found.
     *
     * @return list<string>
     */
    public static function urlsFromText(string $text): array
    {
        preg_match_all('~https?://(?:www\.|mobile\.)?(?:x|twitter)\.com/(\w+)/status/(\d+)~i', $text, $matches, PREG_SET_ORDER);

        $urls = [];
        foreach ($matches as [, $handle, $id]) {
            $urls[$id] ??= "https://x.com/{$handle}/status/{$id}";
        }

        return array_values($urls);
    }

    public static function tweetId(string $url): ?string
    {
        return preg_match('~/status/(\d+)~', $url, $match) ? $match[1] : null;
    }

    /**
     * Asks oEmbed for one tweet and turns the answer into item fields.
     */
    private function fetch(string $url): array
    {
        $response = Http::get(self::OEMBED_URL, [
            'url' => $url,
            'omit_script' => 1,
            'dnt' => 'true',
        ]);

        if ($response->status() === 404) {
            throw new \RuntimeException('not found (deleted, or from a private account)');
        }

        $oembed = $response->throw()->json();
        [$body, $date] = $this->parseEmbedHtml($oembed['html'] ?? '');
        $handle = basename((string) ($oembed['author_url'] ?? ''));

        return [
            'body' => $body,
            'author' => $handle ? "{$oembed['author_name']} (@{$handle})" : ($oembed['author_name'] ?? null),
            'url' => $url,
            'original_at' => $date,
            'meta' => ['oembed_html' => $oembed['html'] ?? null],
        ];
    }

    /**
     * Reads the tweet text and date out of the embed's <blockquote>.
     *
     * The embed looks like:
     *   <blockquote><p>Tweet text…</p>&mdash; Name (@handle) <a href="…">December 5, 2024</a></blockquote>
     *
     * @return array{0:string, 1:?Carbon}
     */
    private function parseEmbedHtml(string $html): array
    {
        if ($html === '') {
            return ['', null];
        }

        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new DOMXPath($dom);

        $paragraph = $xpath->query('//blockquote/p')->item(0);
        $body = '';
        if ($paragraph) {
            foreach ($xpath->query('.//br', $paragraph) as $br) {
                $br->parentNode->replaceChild($dom->createTextNode("\n"), $br);
            }
            $body = trim($paragraph->textContent);
        }

        $links = $xpath->query('//blockquote/a');
        $dateText = $links->length ? trim($links->item($links->length - 1)->textContent) : '';

        try {
            $date = $dateText !== '' ? Carbon::parse($dateText) : null;
        } catch (Throwable) {
            $date = null;
        }

        return [$body, $date];
    }
}
