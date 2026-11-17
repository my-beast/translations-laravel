<?php

declare(strict_types=1);

/*
 * My Beast Translations (services.my-beast.com/translations): your app's lang/ files pushed as they are, reviewed
 * there, and pulled back. `php artisan translations:push`, `translations:pull`, `translations:check`.
 */
return [
    // The product's address and the project's server secret (sk_….…: the project's Settings → Keys, or the lines
    // My Beast Secrets holds). Without them the commands say so and change nothing.
    'url' => env('MYBEAST_TRANSLATIONS_URL'),
    'secret' => env('MYBEAST_TRANSLATIONS_SECRET'),

    // The language your developers write. Left empty: the app's fallback locale (config/app.php).
    'source' => env('MYBEAST_TRANSLATIONS_SOURCE'),

    // Which of lang/'s files are your app's own words: the groups (lang/{locale}/*.php) and the JSON file
    // (lang/{locale}.json). Groups to leave out are named by their file: 'validation', 'admin/users'.
    'groups' => true,
    'json' => true,
    'except' => [],

    // One call's wait at most, in seconds. Finishing a first push of thousands of strings may take a while.
    'timeout' => (int) env('MYBEAST_TRANSLATIONS_TIMEOUT', 300),
];
