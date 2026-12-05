<?php

declare(strict_types=1);

/*
 * Does the assistant's key work (T28)? Asks each model the assistant would
 * use one short question and says which ones answer. It changes nothing and
 * never prints the key.
 *
 *   php database/check-ai.php
 *
 * The key comes from where the portal takes it: GROQ_API_KEY or
 * ANTHROPIC_API_KEY in the environment, else config.local.php. To check the
 * hosted copy's key on this computer, type it in PowerShell first (it stays
 * in that window only):
 *
 *   $env:GROQ_API_KEY = "gsk_…"
 *   C:\xampp_ick\php\php.exe database\check-ai.php
 *
 * It exits with 0 when the first model answers.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Config;
use App\Services\Assistant\AnthropicProvider;
use App\Services\Assistant\Assistant;
use App\Services\Assistant\GroqProvider;

$say = static fn (string $line) => fwrite(STDOUT, $line . PHP_EOL);
$provider = Assistant::provider();
if (!$provider->ready()) {
    $say('Asistenti nuk ka çelës (GROQ_API_KEY ose ANTHROPIC_API_KEY), ose mungon vendor/ (composer install).');
    exit(1);
}

$key = trim((string) Config::get('ai.key', ''));
$baseUrl = trim((string) Config::get('ai.base_url', '')) ?: null;
$say('Ofruesi: ' . $provider->label() . '; çelësi ka ' . strlen($key) . ' karaktere' . ($baseUrl !== null ? '; adresa: ' . $baseUrl : '') . '.');

// Each model on its own, with nothing to fall back to: which of them answer?
$models = $provider instanceof GroqProvider ? $provider->models() : [(string) (Config::get('ai.model') ?: AnthropicProvider::DEFAULT_MODEL)];
$first = false;
foreach ($models as $i => $model) {
    $single = $provider instanceof GroqProvider
        ? new GroqProvider($key, $model, $baseUrl, 'low', 300, [])
        : new AnthropicProvider($key, $model, $baseUrl, 'low', 300);
    $started = microtime(true);
    $reply = $single->answer('Reply with the single word OK.', [], 'OK?', 'Kontroll i çelësit.');
    $took = (int) round((microtime(true) - $started) * 1000);
    $say(sprintf('- %s: %s (%d ms)', $model, $reply->outcome === 'answered' ? 'përgjigjet' : 'nuk përgjigjet: ' . $reply->text, $took));
    if ($i === 0) {
        $first = $reply->outcome === 'answered';
    }
}

$say($first ? 'Çelësi punon.' : 'Modeli i parë nuk u përgjigj: shihni mesazhin më lart dhe storage/logs (ose regjistrin e Render).');
exit($first ? 0 : 1);
