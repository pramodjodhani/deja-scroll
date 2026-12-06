<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;

class GenerateToken extends Command
{
    protected $signature = 'deja:token';

    protected $description = 'Generate a token for the browser extension (DEJA_INGEST_TOKEN).';

    public function handle(): int
    {
        $token = Str::random(48);

        $this->line('Add this to your .env, then paste the same value into the extension\'s options:');
        $this->newLine();
        $this->line("DEJA_INGEST_TOKEN={$token}");

        return self::SUCCESS;
    }
}
