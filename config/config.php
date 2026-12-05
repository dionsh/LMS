<?php

declare(strict_types=1);

/*
 * Default configuration.
 *
 * Machine-specific values (database credentials, environment) belong in
 * config.local.php, which overrides anything below and is never committed.
 * Copy config.local.example.php to get started.
 *
 * School information (name, address, texts…) is NOT configured here —
 * it lives in the `settings` table and is edited from the admin panel.
 */

$config = [
    'app' => [
        // 'production' hides error details; 'development' shows them and enables /_sistemi
        'env'       => 'production',
        // URL prefix of the app. null = auto-detect ('/lms-system' under XAMPP, '' at a domain root)
        'base_path' => null,
        // Full public address, e.g. 'https://portali.shkolla.edu' — printed on login slips.
        // null = taken from the current request.
        'url'       => null,
        // Kosovo
        'timezone'  => 'Europe/Belgrade',
        // Behind a host's proxy that answers over HTTPS (Render): trust its X-Forwarded-* headers
        // for the protocol and the visitor's address. Never where no proxy is in front.
        'trusted_proxy' => false,
        // A class project's hosted copy: a line on the public pages and Hyr says it is not the
        // school's official site, and search engines are asked not to index it
        'demo_notice'   => false,
        // 'file' (storage/logs/) or 'stderr' (a container's log, e.g. Render's)
        'log'           => 'file',
    ],

    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'kuvendi_lms',
        'user'    => 'kuvendi_app',   // production: a dedicated user with rights on this database only
        'pass'    => '',
        'charset' => 'utf8mb4',
        // The CA certificate of a database reached over TLS (Aiven): a file path, or null
        'ssl_ca'  => null,
    ],

    'session' => [
        'name'             => 'kai_session',
        'idle_timeout'     => 3600,    // seconds of inactivity before a signed-in user is logged out
        'absolute_timeout' => 43200,   // maximum length of a signed-in session (12 hours)
    ],

    // The scheduler's call to GET /cron (T29): the value of its X-Cron-Secret header, 16 characters
    // or more (CRON_SECRET; Render makes it up). Empty refuses every call.
    'cron' => [
        'secret' => '',
    ],

    // The assistant (T25, T27, T28): an open model through Groq, or Claude through Anthropic's API.
    // Without a key there is no assistant. The portal answers its own data questions without either.
    'ai' => [
        'provider'        => null,  // 'groq' or 'anthropic'; null = from the key (a Groq key starts with gsk_)
        'key'             => '',    // GROQ_API_KEY or ANTHROPIC_API_KEY in the environment, or config.local.php; never a committed file
        'model'           => null,  // null = openai/gpt-oss-120b on Groq, claude-opus-5-5 on Anthropic
        'fallback_models' => null,  // Groq: tried in order when the model is at its limit or gone; null = openai/gpt-oss-20b
        'effort'          => 'low', // a chat: short reasoning, quick answers
        'max_tokens'      => null,  // the reasoning and the answer together; null = 800 on Groq, 2048 on Anthropic
        'base_url'        => null,  // null = Anthropic's API (the tests point it at a local stand-in)
        'per_visitor'     => 20,    // questions per visitor or account in 10 minutes
        'daily_limit'     => 300,   // questions per day the model answers, for the whole site
    ],
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $config = array_replace_recursive($config, require $local);
}

// The environment, as a host sets it (Render, T26; docs/DEPLOYMENT.md). A variable
// that is set wins over both files; one that is missing or empty changes nothing.
$env = static function (string $name): ?string {
    $value = getenv($name);

    return $value === false || trim($value) === '' ? null : trim($value);
};
$flag = static fn (?string $value): ?bool => $value === null ? null : filter_var($value, FILTER_VALIDATE_BOOLEAN);
$number = static fn (?string $value): ?int => $value === null ? null : (int) $value;
$fromEnvironment = [
    'app' => [
        'env'           => $env('APP_ENV'),
        'url'           => $env('APP_URL'),
        'trusted_proxy' => $flag($env('TRUST_PROXY')),
        'demo_notice'   => $flag($env('DEMO_NOTICE')),
        'log'           => $env('LOG_CHANNEL'),
    ],
    'db' => [
        'host'   => $env('DB_HOST'),
        'port'   => $number($env('DB_PORT')),
        'name'   => $env('DB_NAME'),
        'user'   => $env('DB_USER'),
        'pass'   => getenv('DB_PASS') !== false && getenv('DB_PASS') !== '' ? getenv('DB_PASS') : null,   // as typed, spaces included
        'ssl_ca' => $env('DB_SSL_CA'),
    ],
    'cron' => [
        'secret' => $env('CRON_SECRET'),
    ],
    'ai' => [
        'provider'    => $env('AI_PROVIDER') ?? ($env('GROQ_API_KEY') !== null ? 'groq' : null),
        'key'         => $env('GROQ_API_KEY') ?? $env('ANTHROPIC_API_KEY'),
        'model'       => $env('AI_MODEL'),
        'fallback_models' => $env('AI_MODEL_FALLBACK'),   // comma-separated, e.g. "openai/gpt-oss-20b"
        'daily_limit' => $number($env('AI_DAILY_LIMIT')),
    ],
];
foreach ($fromEnvironment as $section => $values) {
    $config[$section] = array_replace($config[$section], array_filter($values, static fn (mixed $value): bool => $value !== null));
}

return $config;
