<?php

namespace App\Console\Commands;

use App\Services\Sources\TweetOembedImporter;
use Illuminate\Console\Command;

/**
 * Imports X bookmarks from a file of tweet URLs, without the paid X API.
 *
 * Make the file with tools/x-bookmarks-export.js on x.com/i/bookmarks.
 * Any text that contains tweet URLs works, so a hand-made list is fine too.
 */
class ImportXBookmarkUrls extends Command
{
    protected $signature = 'deja:import-x-urls
        {file : Text file with tweet URLs, e.g. ~/Downloads/x-bookmarks.txt}
        {--refresh : Fetch tweets again even if they are already stored}';

    protected $description = 'Import X bookmarks from a list of tweet URLs using the free oEmbed endpoint.';

    public function handle(TweetOembedImporter $importer): int
    {
        $file = $this->argument('file');

        if (! is_readable($file)) {
            $this->error("Can't read {$file}.");

            return self::INVALID;
        }

        $urls = TweetOembedImporter::urlsFromText(file_get_contents($file));

        if ($urls === []) {
            $this->error('No tweet URLs found in that file.');

            return self::INVALID;
        }

        $this->info(count($urls).' tweet URLs found.');
        $bar = $this->output->createProgressBar(count($urls));

        $result = $importer->import($urls, (bool) $this->option('refresh'), fn () => $bar->advance());
        $bar->finish();
        $this->newLine(2);

        $this->info("{$result['fetched']} fetched, {$result['created']} new, {$result['skipped']} already stored.");

        foreach ($result['failed'] as $url => $reason) {
            $this->warn("Skipped {$url}: {$reason}");
        }

        return self::SUCCESS;
    }
}
