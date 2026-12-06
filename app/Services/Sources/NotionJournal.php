<?php

namespace App\Services\Sources;

use App\Models\Item;
use App\Models\SyncState;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Pulls journal entries from a Notion database.
 *
 * Each page becomes one item: its title, its date (a date property if
 * configured, otherwise the page's created time) and its text content.
 * Only pages edited since the last sync are fetched.
 */
class NotionJournal
{
    private const API = 'https://api.notion.com/v1';

    private const STATE_KEY = 'notion.last_synced_at';

    /** Maximum characters of page text kept per entry. */
    private const MAX_BODY = 20000;

    /**
     * @return array{fetched:int, created:int}
     */
    public function sync(bool $full = false, ?callable $progress = null): array
    {
        $config = config('deja.notion');

        if (empty($config['token']) || empty($config['database_id'])) {
            throw new RuntimeException('Set NOTION_TOKEN and NOTION_DATABASE_ID in .env first.');
        }

        $startedAt = now();
        $since = $full ? null : SyncState::getValue(self::STATE_KEY);

        $body = ['page_size' => 100];

        if ($since) {
            $body['filter'] = [
                'timestamp' => 'last_edited_time',
                'last_edited_time' => ['on_or_after' => $since],
            ];
        }

        $fetched = 0;
        $created = 0;
        $cursor = null;

        do {
            if ($cursor) {
                $body['start_cursor'] = $cursor;
            }

            $response = $this->client()
                ->post(self::API."/databases/{$config['database_id']}/query", $body)
                ->throw()
                ->json();

            foreach ($response['results'] ?? [] as $page) {
                if (($page['archived'] ?? false) || ($page['in_trash'] ?? false)) {
                    Item::where('source', 'journal')->where('external_id', $page['id'])
                        ->update(['hidden' => true]);

                    continue;
                }

                $item = $this->storePage($page, $config['date_property'] ?? null);
                $fetched++;
                $created += $item->wasRecentlyCreated ? 1 : 0;

                if ($progress) {
                    $progress($item);
                }
            }

            $cursor = ($response['has_more'] ?? false) ? ($response['next_cursor'] ?? null) : null;
        } while ($cursor);

        SyncState::putValue(self::STATE_KEY, $startedAt->toIso8601String());

        return ['fetched' => $fetched, 'created' => $created];
    }

    private function storePage(array $page, ?string $dateProperty): Item
    {
        $properties = $page['properties'] ?? [];

        return Item::upsertFromSource('journal', [
            'external_id' => $page['id'],
            'title' => $this->pageTitle($properties),
            'body' => mb_substr($this->pageText($page['id']), 0, self::MAX_BODY),
            'url' => $page['url'] ?? null,
            'original_at' => $this->pageDate($page, $properties, $dateProperty),
        ]);
    }

    private function pageTitle(array $properties): ?string
    {
        foreach ($properties as $property) {
            if (($property['type'] ?? null) === 'title') {
                $title = trim($this->plain($property['title'] ?? []));

                return $title === '' ? null : mb_substr($title, 0, 255);
            }
        }

        return null;
    }

    private function pageDate(array $page, array $properties, ?string $dateProperty): ?Carbon
    {
        if ($dateProperty && isset($properties[$dateProperty])) {
            $property = $properties[$dateProperty];
            $value = match ($property['type'] ?? null) {
                'date' => $property['date']['start'] ?? null,
                'created_time' => $property['created_time'] ?? null,
                default => null,
            };

            if ($value) {
                return Carbon::parse($value);
            }
        }

        return isset($page['created_time']) ? Carbon::parse($page['created_time']) : null;
    }

    /**
     * Flattens the page's blocks into plain text, one block per line,
     * one level of nesting deep (enough for lists and toggles).
     */
    private function pageText(string $blockId, int $depth = 0): string
    {
        $lines = [];
        $cursor = null;

        do {
            $query = ['page_size' => 100] + ($cursor ? ['start_cursor' => $cursor] : []);
            $response = $this->client()
                ->get(self::API."/blocks/{$blockId}/children", $query)
                ->throw()
                ->json();

            foreach ($response['results'] ?? [] as $block) {
                $line = $this->blockText($block);

                if ($line !== null) {
                    $lines[] = str_repeat('  ', $depth).$line;
                }

                if (($block['has_children'] ?? false) && $depth < 1 && $block['type'] !== 'child_page') {
                    $child = $this->pageText($block['id'], $depth + 1);

                    if ($child !== '') {
                        $lines[] = $child;
                    }
                }
            }

            $cursor = ($response['has_more'] ?? false) ? ($response['next_cursor'] ?? null) : null;
        } while ($cursor);

        return trim(implode("\n", $lines));
    }

    private function blockText(array $block): ?string
    {
        $type = $block['type'] ?? '';
        $content = $block[$type] ?? [];
        $text = $this->plain($content['rich_text'] ?? []);

        return match ($type) {
            'paragraph', 'quote', 'callout', 'toggle' => $text,
            'heading_1', 'heading_2', 'heading_3' => $text,
            'bulleted_list_item' => "• {$text}",
            'numbered_list_item' => "– {$text}",
            'to_do' => (($content['checked'] ?? false) ? '☑ ' : '☐ ').$text,
            'divider' => '',
            default => null, // images, embeds, databases… skipped
        };
    }

    private function plain(array $richText): string
    {
        return implode('', array_map(fn ($part) => $part['plain_text'] ?? '', $richText));
    }

    private function client(): PendingRequest
    {
        return Http::withToken(config('deja.notion.token'))
            ->withHeaders(['Notion-Version' => config('deja.notion.version')])
            ->acceptJson()
            ->timeout(30)
            ->retry(3, 1000, fn ($e) => $e instanceof \Illuminate\Http\Client\RequestException
                && $e->response->status() === 429, throw: false);
    }
}
