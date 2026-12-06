<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One thing worth seeing again: a journal entry, a highlight, a bookmark.
 *
 * @property int $id
 * @property string $source
 * @property string $external_id
 * @property ?string $title
 * @property ?string $body
 * @property ?string $note
 * @property ?string $author
 * @property ?string $url
 * @property ?string $media_url
 * @property ?Carbon $original_at
 * @property ?array $meta
 * @property int $times_shown
 * @property ?Carbon $last_shown_at
 * @property bool $starred
 * @property bool $hidden
 */
class Item extends Model
{
    protected $fillable = [
        'source', 'external_id', 'title', 'body', 'note', 'author',
        'url', 'media_url', 'original_at', 'meta',
    ];

    protected function casts(): array
    {
        return [
            'original_at' => 'datetime',
            'last_shown_at' => 'datetime',
            'meta' => 'array',
            'starred' => 'boolean',
            'hidden' => 'boolean',
        ];
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('hidden', false);
    }

    /**
     * Insert or update an item coming from a source, keeping the
     * feed's own state (times shown, starred, hidden) untouched.
     */
    public static function upsertFromSource(string $source, array $data): self
    {
        $item = static::firstOrNew([
            'source' => $source,
            'external_id' => (string) $data['external_id'],
        ]);

        $item->fill(collect($data)->only([
            'title', 'body', 'note', 'author', 'url', 'media_url', 'original_at', 'meta',
        ])->all());

        $item->save();

        return $item;
    }

    public function sourceLabel(): string
    {
        return config("deja.sources.{$this->source}", ucfirst($this->source));
    }

    /**
     * "3 years ago", or null when the date is unknown.
     */
    public function ageLabel(): ?string
    {
        return $this->original_at?->diffForHumans(['parts' => 1]);
    }

    /**
     * Shape sent to the React feed.
     */
    public function toFeedArray(): array
    {
        return [
            'id' => $this->id,
            'source' => $this->source,
            'source_label' => $this->sourceLabel(),
            'title' => $this->title,
            'body' => $this->body,
            'note' => $this->note,
            'author' => $this->author,
            'url' => $this->url,
            'media_url' => $this->media_url,
            'original_at' => $this->original_at?->toIso8601String(),
            'age' => $this->ageLabel(),
            'on_this_day' => $this->isOnThisDay(),
            'starred' => $this->starred,
            'times_shown' => $this->times_shown,
        ];
    }

    public function isOnThisDay(?Carbon $today = null): bool
    {
        $today ??= now();

        return $this->original_at !== null
            && $this->original_at->year < $today->year
            && $this->original_at->format('m-d') === $today->format('m-d');
    }
}
