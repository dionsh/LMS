<?php

declare(strict_types=1);

/*
 * Both of the assistant's providers, directly (T27, T28), for
 * tests/assistant_test.sh, which starts the stand-in for their APIs: what
 * each sends (read back from the stand-in), how each reads an answer and an
 * error, and Groq's chain of models. Prints one "name=value" line per fact;
 * texts are JSON, so an answer with a line break stays on one line.
 *
 *   php tests/assistant_providers.php <the stand-in's address> <its folder>
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\Assistant\AnthropicProvider;
use App\Services\Assistant\GroqProvider;
use App\Services\Assistant\ModelOutput;

[, $mock, $dir] = $argv + [null, 'http://127.0.0.1:8766', sys_get_temp_dir()];
$text = static fn (string $value): string => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$tries = static function () use ($dir): string {
    $log = is_file($dir . '/requests.log') ? trim((string) file_get_contents($dir . '/requests.log')) : '';
    @unlink($dir . '/requests.log');

    return implode(',', array_map(static fn (string $line): string => (string) substr($line, strpos($line, ' ') + 1), $log === '' ? [] : explode("\n", $log)));
};
$turns = [['question' => 'Pyetja e parë', 'context' => 'Konteksti i parë', 'answer' => 'Përgjigja e parë']];
$providers = [
    'groq'      => new GroqProvider('gsk_test-key', GroqProvider::DEFAULT_MODEL, $mock . '/openai/v1'),
    'anthropic' => new AnthropicProvider('test-key', AnthropicProvider::DEFAULT_MODEL, $mock),
];

foreach ($providers as $name => $provider) {
    $tries();
    $reply = $provider->answer('Njohuritë', $turns, 'Pyetja e dytë', 'Konteksti i dytë');
    $request = json_decode((string) file_get_contents($dir . '/last-request.json'), true);
    $body = $request['body'];
    $last = $body['messages'][count($body['messages']) - 1];
    $read = ModelOutput::parse($reply->text);

    echo "{$name}.answer={$reply->outcome} {$reply->status} " . $text($read['answer']) . "\n";
    echo "{$name}.tags={$read['scope']} " . implode('+', $read['sources']) . " {$read['page']} " . $text(implode(' | ', $read['follow_ups'])) . "\n";
    echo "{$name}.roles=" . implode(',', array_column($body['messages'], 'role')) . "\n";
    echo "{$name}.model={$body['model']}\n";
    echo "{$name}.whole=" . json_encode($provider->wholeKnowledge()) . "\n";
    if ($name === 'groq') {
        echo 'groq.last=' . $text((string) $last['content']) . "\n";
        echo 'groq.reasoning=' . ($body['reasoning_effort'] ?? '') . ' ' . json_encode($body['include_reasoning'] ?? null) . "\n";
        echo 'groq.auth=' . ($request['headers']['authorization'] ?? '') . "\n";
        echo 'groq.chain=' . implode(',', $provider->models()) . "\n";
    } else {
        echo 'anthropic.fallbacks=' . json_encode($body['fallbacks'] ?? null) . "\n";
    }

    foreach (['[401]' => 'key', '[429]' => 'limit', '[529]' => 'busy', '[refuzo]' => 'refusal', '[markdown]' => 'markdown', '[bosh]' => 'empty',
              '[429:120b]' => 'limit_first', '[404:120b]' => 'gone_first'] as $tag => $fact) {
        $tries();
        $reply = $provider->answer('Njohuritë', [], "{$tag} pyetje", 'Konteksti');
        $shown = $reply->outcome === 'answered' ? ModelOutput::parse($reply->text)['answer'] : $reply->text;
        echo "{$name}.{$fact}={$reply->outcome} {$reply->status} " . $text($shown) . "\n";
        echo "{$name}.{$fact}.tries=" . $tries() . "\n";
    }
}
