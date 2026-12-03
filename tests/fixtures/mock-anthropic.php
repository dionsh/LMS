<?php

declare(strict_types=1);

/*
 * A stand-in for Anthropic's Messages API, for tests/assistant_test.sh (T25).
 * Run with PHP's built-in server:
 *
 *   php -S 127.0.0.1:8766 tests/fixtures/mock-anthropic.php
 *
 * It keeps the last request it received (its headers and body) in
 * MOCK_ANTHROPIC_DIR (or the system's temp folder)/last-request.json, so a
 * test can check what the portal sent, and it answers like the API. A tag in
 * the newest question picks the answer:
 *   [refuzo]   a refusal (stop_reason "refusal")
 *   [401]      the key is not accepted (authentication_error)
 *   [529]      the API is overloaded (overloaded_error)
 *   [markdown] an answer with markdown marks in it
 *   otherwise  "Përgjigje prove." with a thinking block before it, as the
 *              API sends with adaptive thinking
 */

$dir = getenv('MOCK_ANTHROPIC_DIR') ?: sys_get_temp_dir();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

header('Content-Type: application/json');

if ($method !== 'POST' || !preg_match('#/v1/messages$#', (string) $path)) {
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
file_put_contents($dir . '/last-request.json', json_encode(['headers' => $headers, 'body' => $body], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

// The newest question: the last message of role "user"
$question = '';
foreach ((array) ($body['messages'] ?? []) as $message) {
    if (($message['role'] ?? '') === 'user') {
        $question = is_string($message['content'] ?? null) ? $message['content'] : json_encode($message['content']);
    }
}

$error = static function (int $status, string $type, string $message): bool {
    http_response_code($status);
    echo json_encode(['type' => 'error', 'error' => ['type' => $type, 'message' => $message], 'request_id' => 'req_mock']);

    return true;
};

if (str_contains($question, '[401]')) {
    return $error(401, 'authentication_error', 'invalid x-api-key');
}
if (str_contains($question, '[529]')) {
    return $error(529, 'overloaded_error', 'Overloaded');
}

$usage = ['input_tokens' => 1200, 'output_tokens' => 40, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 3000];
$reply = [
    'id'            => 'msg_mock_' . bin2hex(random_bytes(6)),
    'type'          => 'message',
    'role'          => 'assistant',
    'model'         => (string) ($body['model'] ?? 'claude-opus-5-5'),
    'stop_reason'   => 'end_turn',
    'stop_sequence' => null,
    'stop_details'  => null,
    'usage'         => $usage,
];

if (str_contains($question, '[refuzo]')) {
    $reply['content'] = [];
    $reply['stop_reason'] = 'refusal';
    $reply['stop_details'] = ['type' => 'refusal', 'category' => null, 'explanation' => 'Declined in a test.'];
} elseif (str_contains($question, '[markdown]')) {
    $reply['content'] = [['type' => 'text', 'text' => "## Orari\n**Ora 2:** Matematikë"]];
} else {
    $reply['content'] = [
        ['type' => 'thinking', 'thinking' => '', 'signature' => 'mock-signature'],
        ['type' => 'text', 'text' => 'Përgjigje prove.'],
    ];
}

echo json_encode($reply, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

return true;
