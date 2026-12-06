<?php

return [

    /*
    | How many cards one scrolling session shows before the feed says
    | "that's enough for now". 0 turns the limit off.
    */
    'session_limit' => (int) env('DEJA_SESSION_LIMIT', 30),

    /*
    | Cards returned per request while scrolling.
    */
    'batch_size' => 8,

    /*
    | Shared secret the browser extension sends as a Bearer token.
    */
    'ingest_token' => env('DEJA_INGEST_TOKEN'),

    /*
    | Sources the feed knows about, with the label shown on cards.
    */
    'sources' => [
        'journal' => 'Journal',
        'kindle' => 'Kindle',
        'x' => 'X bookmark',
        'instagram' => 'Instagram save',
    ],

    'notion' => [
        'token' => env('NOTION_TOKEN'),
        'database_id' => env('NOTION_DATABASE_ID'),
        'date_property' => env('NOTION_DATE_PROPERTY'),
        'version' => '2022-06-28',
    ],

    'x' => [
        'client_id' => env('X_CLIENT_ID'),
        'client_secret' => env('X_CLIENT_SECRET'),
    ],

];
