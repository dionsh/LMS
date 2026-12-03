<?php

declare(strict_types=1);

/*
 * A stand-in for the assistant's APIs, for tests/assistant_test.sh (T25, T27):
 * Anthropic's Messages API (POST /v1/messages) and Groq's OpenAI-compatible
 * Chat Completions API (POST /openai/v1/chat/completions). Run with PHP's
 * built-in server:
 *
 *   php -S 127.0.0.1:8766 tests/fixtures/mock-anthropic.php
 *
 * It keeps the last request it received (its path, headers and body, the key
 * hidden) in MOCK_ANTHROPIC_DIR (or the system's temp folder)/last-request.json,
 * so a test can check what the portal sent, and it answers like the API. A
 * tag in the newest question picks the answer:
 *   [refuzo]   a refusal (Anthropic: stop_reason "refusal"; Groq: finish_reason "content_filter")
 *   [401]      the key is not accepted
 *   [429]      a rate limit, with retry-after: 7
 *   [529]      the API is overloaded (Anthropic 529, Groq 503)
 *   [markdown] an answer with markdown marks in it
 *   otherwise  "Përgjigje prove." (from Anthropic with a thinking block before it,
 *              as the API sends with adaptive thinking)
 */

$dir = getenv('MOCK_ANTHROPIC_DIR') ?: sys_get_temp_dir();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$api = match (true) {
    (bool) preg_match('#/v1/messages$#', $path)                => 'anthropic',
    (bool) preg_match('#/openai/v1/chat/completions$#', $path) => 'groq',
    default                                                    => null,
};

header('Content-Type: application/json');

if ($method !== 'POST' || $api === null) {
    http_response_code(404);
    echo json_encode(['type' => 'error', 'error' => ['type' => 'not_found_error', 'message' => 'Not found']]);
    return true;
}

$raw = (string) file_get_contents('php://input');
$body = json_decode($raw, true);
$headers = [];
foreach (getallheaders() as $name => $value) {
    $headers[strtolower($name)] = in_array(strtolower($name), ['x-api-key', 'authorization'], true) ? '(set)' : $value;
}
file_put_contents($dir . '/last-request.json', json_encode(['api' => $api, 'path' => $path, 'headers' => $headers, 'body' => $body], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

// The newest question: the last message of role "user"
$question = '';
foreach ((array) ($body['messages'] ?? []) as $message) {
    if (($message['role'] ?? '') === 'user') {
        $question = is_string($message['content'] ?? null) ? $message['content'] : json_encode($message['content']);
    }
}

$error = static function (int $status, string $type, string $message, array $extraHeaders = []) use ($api): bool {
    http_response_code($status);
    foreach ($extraHeaders as $name => $value) {
        header("$name: $value");
    }
    echo json_encode($api === 'groq'
        ? ['error' => ['message' => $message, 'type' => $type]]
        : ['type' => 'error', 'error' => ['type' => $type, 'message' => $message], 'request_id' => 'req_mock']);

    return true;
};

if (str_contains($question, '[401]')) {
    return $error(401, $api === 'groq' ? 'invalid_request_error' : 'authentication_error', 'Invalid API Key');
}
if (str_contains($question, '[429]')) {
    return $error(429, $api === 'groq' ? 'tokens' : 'rate_limit_error', 'Rate limit reached', ['retry-after' => '7']);
}
if (str_contains($question, '[529]')) {
    return $error($api === 'groq' ? 503 : 529, $api === 'groq' ? 'service_unavailable' : 'overloaded_error', 'Overloaded');
}

$text = str_contains($question, '[markdown]') ? "## Orari\n**Ora 2:** Matematikë" : 'Përgjigje prove.';
$refused = str_contains($question, '[refuzo]');

if ($api === 'groq') {
    echo json_encode([
        'id'      => 'chatcmpl-mock-' . bin2hex(random_bytes(6)),
        'object'  => 'chat.completion',
        'created' => time(),
        'model'   => (string) ($body['model'] ?? 'openai/gpt-oss-120b'),
        'choices' => [[
            'index'         => 0,
            'message'       => ['role' => 'assistant', 'content' => $refused ? '' : $text],
            'finish_reason' => $refused ? 'content_filter' : 'stop',
        ]],
        'usage'   => ['prompt_tokens' => 4200, 'completion_tokens' => 40, 'total_tokens' => 4240],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return true;
}

$reply = [
    'id'            => 'msg_mock_' . bin2hex(random_bytes(6)),
    'type'          => 'message',
    'role'          => 'assistant',
    'model'         => (string) ($body['model'] ?? 'claude-opus-5-5'),
    'stop_reason'   => $refused ? 'refusal' : 'end_turn',
    'stop_sequence' => null,
    'stop_details'  => $refused ? ['type' => 'refusal', 'category' => null, 'explanation' => 'Declined in a test.'] : null,
    'usage'         => ['input_tokens' => 1200, 'output_tokens' => 40, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 3000],
    'content'       => $refused ? [] : (str_contains($question, '[markdown]')
        ? [['type' => 'text', 'text' => $text]]
        : [['type' => 'thinking', 'thinking' => '', 'signature' => 'mock-signature'], ['type' => 'text', 'text' => $text]]),
];

echo json_encode($reply, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

return true;
