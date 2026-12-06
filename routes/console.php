<?php

use App\Services\Sources\XBookmarks;
use Illuminate\Support\Facades\Schedule;

/*
| Needs one cron entry on the server:
|   * * * * * cd /path/to/deja-scroll && php artisan schedule:run >> /dev/null 2>&1
*/

// Notion journal: free API, check twice a day.
Schedule::command('deja:sync notion')
    ->twiceDaily(6, 18)
    ->withoutOverlapping()
    ->when(fn () => filled(config('deja.notion.token')) && filled(config('deja.notion.database_id')));

// X bookmarks: paid API, once a day is plenty.
Schedule::command('deja:sync x')
    ->dailyAt('05:30')
    ->withoutOverlapping()
    ->when(fn () => app(XBookmarks::class)->isConnected());
