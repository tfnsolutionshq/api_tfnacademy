<?php

declare(strict_types=1);

/*
 * Operational alerts to a Google Chat space. An empty webhook URL switches them off.
 */
return [
    'google_chat' => [
        'webhook_url' => env('GOOGLE_CHAT_WEBHOOK_URL'),
    ],

    // The same problem is reported once within this period. 0 reports every time.
    'dedupe_seconds' => (int) env('GOOGLE_CHAT_ALERT_DEDUPE_SECONDS', 300),

    // Upper limit across all problems, so one bad hour cannot flood the chat.
    'max_per_hour' => (int) env('GOOGLE_CHAT_ALERT_MAX_PER_HOUR', 30),

    // Where repeat tracking is kept. Not the database: a database outage must still be reportable.
    'cache_store' => env('GOOGLE_CHAT_ALERT_CACHE_STORE', 'file'),

    // A queued job waiting longer than this suggests the queue worker has stopped.
    'queue_stalled_minutes' => (int) env('GOOGLE_CHAT_ALERT_QUEUE_STALLED_MINUTES', 10),
];
