<?php

declare(strict_types=1);

/*
 * A stand-in for the assistant's APIs, for tests/assistant_test.sh (T25, T27,
 * T28): Anthropic's Messages API (POST /v1/messages) and Groq's
 * OpenAI-compatible Chat Completions API (POST /openai/v1/chat/completions).
 * Run with PHP's built-in server:
 *
 *   php -S 127.0.0.1:8766 tests/fixtures/mock-anthropic.php
 *
 * It keeps the last request it received (its path, headers and body, the key
 * hidden) in MOCK_ANTHROPIC_DIR (or the system's temp folder)/last-request.json,
 * and adds one line per request to requests.log (the API and the model), so a
 * test can check what the portal sent and how many tries it took. It answers
 * like the API, in the tagged lines instructions.md asks for (T28). A tag in
 * the newest question picks the answer:
 *   [refuzo]     a refusal (Anthropic: stop_reason "refusal"; Groq: finish_reason "content_filter")
 *   [401]        the key is not accepted
 *   [429]        a rate limit, with retry-after: 7, for every model
 *   [429:120b]   a rate limit for openai/gpt-oss-120b only: the next model answers
 *   [404:120b]   openai/gpt-oss-120b is not offered any more: the next model answers
 *   [529]        the API is overloaded (Anthropic 529, Groq 503)
 *   [bosh]       an empty answer
 *   [markdown]   an answer with markdown marks in it
 *   [jashte]     SCOPE: out — and in scope once the portal's note says it is
 *   [detyre]     SCOPE: out, even after the note (a student's own work)
 *   [numra]      a time it was not given (07:13) — and 08:00 once the portal's note asks again
 *   [pa-etiketa] an answer without the tagged lines
 *   otherwise    "Përgjigje prove." with PAGE orari and two follow-ups (from Anthropic with a
 *                thinking block before it, as the API sends with adaptive thinking)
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
$model = (string) ($body['model'] ?? '');
file_put_contents($dir . '/last-request.json', json_encode(['api' => $api, 'path' => $path, 'headers' => $headers, 'body' => $body], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
file_put_contents($dir . '/requests.log', $api . ' ' . $model . "\n", FILE_APPEND);

// The newest question: the last message of role "user" (with Anthropic, the system message after it is its context)
$question = '';
$context = '';
foreach ((array) ($body['messages'] ?? []) as $message) {
    $content = is_string($message['content'] ?? null) ? $message['content'] : json_encode($message['content'], JSON_UNESCAPED_UNICODE);
    if (($message['role'] ?? '') === 'user') {
        $question = $content;
        $context = '';
    } elseif (($message['role'] ?? '') === 'system') {
        $context = $content;
    }
}
$note = static fn (string $words): bool => str_contains($question . $context, 'Shënim nga portali: ' . $words);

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
if (str_contains($question, '[429]') || (str_contains($question, '[429:120b]') && $model === 'openai/gpt-oss-120b')) {
    return $error(429, $api === 'groq' ? 'tokens' : 'rate_limit_error', 'Rate limit reached', ['retry-after' => '7']);
}
if (str_contains($question, '[404:120b]') && $model === 'openai/gpt-oss-120b') {
    return $error(404, 'invalid_request_error', 'The model `openai/gpt-oss-120b` does not exist or you do not have access to it.');
}
if (str_contains($question, '[529]')) {
    return $error($api === 'groq' ? 503 : 529, $api === 'groq' ? 'service_unavailable' : 'overloaded_error', 'Overloaded');
}

$tagged = static fn (string $scope, string $sources, string $page, string $followUps, string $answer): string =>
    "SCOPE: {$scope}\nSOURCES: {$sources}\nPAGE: {$page}\nFOLLOW_UPS: {$followUps}\nANSWER:\n{$answer}";
$text = match (true) {
    str_contains($question, '[markdown]')   => $tagged('in', 'general', 'none', 'none', "## Orari\n**Ora 2:** Matematikë"),
    str_contains($question, '[bosh]')       => '',
    str_contains($question, '[pa-etiketa]') => 'Një përgjigje pa etiketa.',
    str_contains($question, '[detyre]')     => $tagged('out', 'none', 'none', 'none', ''),
    str_contains($question, '[jashte]')     => $note('this question is in scope')
        ? $tagged('in', 'general', 'none', 'none', 'Përgjigje pasi u pa që pyetja është për shkollën.')
        : $tagged('out', 'none', 'none', 'none', ''),
    str_contains($question, '[numra]')      => $note('these times or numbers')
        ? $tagged('in', 'school', 'none', 'none', 'Mësimi fillon në 08:00.')
        : $tagged('in', 'school', 'none', 'none', 'Mësimi fillon në 07:13.'),
    default                                 => $tagged('in', 'school, education', 'orari', 'Po nesër? | Kur mbaron mësimi?', 'Përgjigje prove.'),
};
$refused = str_contains($question, '[refuzo]');

if ($api === 'groq') {
    echo json_encode([
        'id'      => 'chatcmpl-mock-' . bin2hex(random_bytes(6)),
        'object'  => 'chat.completion',
        'created' => time(),
        'model'   => $model !== '' ? $model : 'openai/gpt-oss-120b',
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
    'model'         => $model !== '' ? $model : 'claude-opus-5-5',
    'stop_reason'   => $refused ? 'refusal' : 'end_turn',
    'stop_sequence' => null,
    'stop_details'  => $refused ? ['type' => 'refusal', 'category' => null, 'explanation' => 'Declined in a test.'] : null,
    'usage'         => ['input_tokens' => 1200, 'output_tokens' => 40, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 3000],
    'content'       => $refused || $text === '' ? [] : (str_contains($question, '[markdown]')
        ? [['type' => 'text', 'text' => $text]]
        : [['type' => 'thinking', 'thinking' => '', 'signature' => 'mock-signature'], ['type' => 'text', 'text' => $text]]),
];

echo json_encode($reply, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

return true;
