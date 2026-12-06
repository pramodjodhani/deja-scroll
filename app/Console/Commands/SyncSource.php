<?php

namespace App\Console\Commands;

use App\Services\Sources\NotionJournal;
use App\Services\Sources\XBookmarks;
use Illuminate\Console\Command;
use Throwable;

class SyncSource extends Command
{
    protected $signature = 'deja:sync
        {source=all : notion, x or all}
        {--full : Re-fetch everything instead of only what changed}';

    protected $description = 'Pull new items from Notion and/or X bookmarks.';

    public function handle(NotionJournal $notion, XBookmarks $x): int
    {
        $source = $this->argument('source');
        $full = (bool) $this->option('full');
        $failed = false;

        $jobs = [
            'notion' => fn () => $notion->sync($full),
            'x' => fn () => $x->sync($full),
        ];

        if ($source !== 'all' && ! isset($jobs[$source])) {
            $this->error("Unknown source '{$source}'. Use notion, x or all.");

            return self::INVALID;
        }

        foreach ($jobs as $name => $job) {
            if ($source !== 'all' && $source !== $name) {
                continue;
            }

            try {
                $result = $job();
                $this->info("{$name}: {$result['fetched']} fetched, {$result['created']} new.");
            } catch (Throwable $e) {
                $failed = true;
                report($e);
                $this->error("{$name}: {$e->getMessage()}");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
