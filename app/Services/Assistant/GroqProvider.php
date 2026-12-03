<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Core\Logger;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\ConnectException;
use Throwable;

/**
 * An open model through Groq (T27): openai/gpt-oss-120b by default, with
 * Groq's OpenAI-compatible Chat Completions API over HTTPS (Guzzle; Groq
 * has no PHP SDK).
 *
 * The knowledge is the system message. The portal's context for each
 * question goes at the top of that question's user message, inside
 * <portali>…</portali>: every model reads it in place, while not every
 * model takes a system message later in a conversation. Assistant removes
 * the marks from what a person types, so only the portal can write that
 * block. The reasoning of gpt-oss stays out of the answer (include_reasoning
 * false), and its effort is low: a chat, and Groq's free plan counts every
 * token against a limit per minute.
 */
final class GroqProvider implements Provider
{
    public const DEFAULT_MODEL = 'openai/gpt-oss-120b';
    public const BASE_URL = 'https://api.groq.com/openai/v1';

    public function __construct(
        #[\SensitiveParameter]
        private readonly string $key,
        private readonly string $model = self::DEFAULT_MODEL,
        private readonly ?string $baseUrl = null,
        private readonly string $effort = 'low',
        private readonly int $maxTokens = 1200,
    ) {
    }

    public function label(): string
    {
        return 'Groq';
    }

    public function identity(): string
    {
        return 'an AI model (' . $this->model . ') running on Groq';
    }

    public function ready(): bool
    {
        return $this->key !== '' && class_exists(HttpClient::class);
    }

    /** A question as the model reads it: the portal's context first, marked, then the person's words. */
    public static function userMessage(string $question, string $context): string
    {
        return "<portali>\n" . $context . "\n</portali>\n\nPyetja: " . $question;
    }

    public function answer(string $knowledge, array $turns, string $question, string $context): Reply
    {
        $messages = [['role' => 'system', 'content' => $knowledge]];
        foreach ($turns as $turn) {
            $messages[] = ['role' => 'user', 'content' => self::userMessage($turn['question'], $turn['context'])];
            $messages[] = ['role' => 'assistant', 'content' => $turn['answer']];
        }
        $messages[] = ['role' => 'user', 'content' => self::userMessage($question, $context)];

        $body = [
            'model'                 => $this->model,
            'messages'              => $messages,
            'max_completion_tokens' => $this->maxTokens,
            'temperature'           => 0.5,
        ];
        if (str_starts_with($this->model, 'openai/gpt-oss')) {
            $body['reasoning_effort'] = $this->effort;   // low, medium or high on gpt-oss
            $body['include_reasoning'] = false;          // the answer only, never the reasoning
        }

        try {
            $response = (new HttpClient(['timeout' => 45, 'connect_timeout' => 5, 'http_errors' => false]))->request(
                'POST',
                rtrim($this->baseUrl ?? self::BASE_URL, '/') . '/chat/completions',
                [
                    'headers' => ['Authorization' => 'Bearer ' . $this->key, 'Content-Type' => 'application/json', 'Accept' => 'application/json'],
                    'body'    => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                ],
            );
        } catch (ConnectException $e) {
            Logger::warning('Assistant: no answer from the API', ['provider' => 'groq', 'error' => $e::class, 'message' => $e->getMessage()]);

            return Reply::failed(504, Reply::NO_TIME);
        } catch (Throwable $e) {
            Logger::error('Assistant: ' . $e->getMessage(), ['provider' => 'groq', 'error' => $e::class]);

            return Reply::failed(500, Reply::UNAVAILABLE);
        }

        $status = $response->getStatusCode();
        $data = json_decode((string) $response->getBody(), true);
        $error = is_array($data) ? (string) ($data['error']['message'] ?? '') : '';

        if ($status === 401 || $status === 403) {
            Logger::error('Assistant: the API key is not accepted', ['provider' => 'groq', 'status' => $status, 'message' => $error]);

            return Reply::failed(503, Reply::UNAVAILABLE);
        }
        if ($status === 429) {
            Logger::warning('Assistant: the API is busy', ['provider' => 'groq', 'status' => 429, 'message' => $error]);
            $retryAfter = $response->getHeaderLine('retry-after');

            return Reply::busy(is_numeric($retryAfter) ? (int) ceil((float) $retryAfter) : null);
        }
        if ($status >= 500) {
            Logger::warning('Assistant: the API is busy', ['provider' => 'groq', 'status' => $status, 'message' => $error]);

            return Reply::busy();
        }
        if ($status !== 200 || !is_array($data)) {
            Logger::error('Assistant: the API refused the request', ['provider' => 'groq', 'status' => $status, 'message' => $error]);

            return Reply::failed(502, Reply::UNAVAILABLE);
        }

        $choice = $data['choices'][0] ?? [];
        $inputTokens = (int) ($data['usage']['prompt_tokens'] ?? 0);
        $outputTokens = (int) ($data['usage']['completion_tokens'] ?? 0);
        $finish = (string) ($choice['finish_reason'] ?? '');

        if ($finish === 'content_filter') {
            return Reply::refused($inputTokens, $outputTokens);
        }

        $text = Reply::plain((string) ($choice['message']['content'] ?? ''));
        if ($text === '') {
            return Reply::failed(502, Reply::EMPTY, $inputTokens, $outputTokens);
        }

        return Reply::answered($finish === 'length' ? $text . ' …' : $text, $inputTokens, $outputTokens);
    }
}
