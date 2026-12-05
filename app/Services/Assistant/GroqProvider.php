<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Core\Logger;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\ConnectException;
use Throwable;

/**
 * Open models through Groq (T27, T28), with Groq's OpenAI-compatible Chat
 * Completions API over HTTPS (Guzzle; Groq has no PHP SDK).
 *
 * A chain of models, as EnergyFlow has: openai/gpt-oss-120b, then
 * openai/gpt-oss-20b (ai.model and ai.fallback_models). Each model has its
 * own limits on Groq's free plan, so when one is rate-limited, overloaded or
 * no longer offered, the next one answers. A key Groq refuses stops the
 * chain: every model would refuse it. When every model is at its limit and
 * the soonest is free again within a few seconds, it is asked once more.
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
    public const FALLBACK_MODELS = ['openai/gpt-oss-20b'];
    public const BASE_URL = 'https://api.groq.com/openai/v1';

    /**
     * When every model is at its limit, wait at most this long (Groq's retry-after) for the soonest one:
     * the free plan refills each minute, and the panel says the assistant is writing meanwhile.
     */
    private const MAX_WAIT_SECONDS = 10;

    /** @param list<string> $fallbacks models tried in order after $model */
    public function __construct(
        #[\SensitiveParameter]
        private readonly string $key,
        private readonly string $model = self::DEFAULT_MODEL,
        private readonly ?string $baseUrl = null,
        private readonly string $effort = 'low',
        private readonly int $maxTokens = 800,
        private readonly array $fallbacks = self::FALLBACK_MODELS,
    ) {
    }

    public function label(): string
    {
        return 'Groq';
    }

    public function identity(): string
    {
        // Since 5 Dec the site does not name the service behind it (the creator's choice): an AI, all the same
        return 'an AI language model';
    }

    public function ready(): bool
    {
        return $this->key !== '' && class_exists(HttpClient::class);
    }

    public function wholeKnowledge(): bool
    {
        return false;
    }

    /** @return list<string> the models, in the order they are tried */
    public function models(): array
    {
        return array_values(array_unique(array_filter([$this->model, ...$this->fallbacks], static fn (string $m): bool => trim($m) !== '')));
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

        $queue = $this->models();
        $waits = [];
        $waited = false;
        $last = null;
        while (($model = array_shift($queue)) !== null) {
            [$reply, $next, $wait] = $this->ask($model, $messages);
            if (!$next) {
                return $reply;
            }
            $last = $reply;
            if ($wait !== null) {
                $waits[$model] = $wait;
            }
            if ($queue === [] && !$waited && $waits !== [] && min($waits) <= self::MAX_WAIT_SECONDS) {
                // Every model is at its limit; the free plan refills within seconds, so one short wait beats giving up
                asort($waits);
                $soonest = (string) array_key_first($waits);
                sleep(max(1, $waits[$soonest]));
                $waited = true;
                $queue = [$soonest];
            }
        }

        return $last ?? Reply::failed(503, Reply::UNAVAILABLE);
    }

    /**
     * One model's answer.
     *
     * @return array{0: Reply, 1: bool, 2: ?int} the reply, whether the next model should be tried, and the wait it asked for
     */
    private function ask(string $model, array $messages): array
    {
        $body = [
            'model'                 => $model,
            'messages'              => $messages,
            'max_completion_tokens' => $this->maxTokens,
            'temperature'           => 0.4,
        ];
        if (str_starts_with($model, 'openai/gpt-oss')) {
            $body['reasoning_effort'] = $this->effort;   // low, medium or high on gpt-oss
            $body['include_reasoning'] = false;          // the answer only, never the reasoning
        }

        try {
            $response = (new HttpClient(['timeout' => 30, 'connect_timeout' => 5, 'http_errors' => false]))->request(
                'POST',
                rtrim($this->baseUrl ?? self::BASE_URL, '/') . '/chat/completions',
                [
                    'headers' => ['Authorization' => 'Bearer ' . $this->key, 'Content-Type' => 'application/json', 'Accept' => 'application/json'],
                    'body'    => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                ],
            );
        } catch (ConnectException $e) {
            // Groq out of reach or too slow: another model would wait as long
            Logger::warning('Assistant: no answer from the API', ['provider' => 'groq', 'model' => $model, 'error' => $e::class, 'message' => $e->getMessage()]);

            return [Reply::failed(504, Reply::NO_TIME, 0, 0, $model), false, null];
        } catch (Throwable $e) {
            Logger::error('Assistant: ' . $e->getMessage(), ['provider' => 'groq', 'model' => $model, 'error' => $e::class]);

            return [Reply::failed(500, Reply::UNAVAILABLE, 0, 0, $model), false, null];
        }

        $status = $response->getStatusCode();
        $data = json_decode((string) $response->getBody(), true);
        $error = is_array($data) ? (string) ($data['error']['message'] ?? '') : '';
        $context = ['provider' => 'groq', 'model' => $model, 'status' => $status, 'message' => mb_substr($error, 0, 200)];

        if ($status === 401 || $status === 403) {
            Logger::error('Assistant: the API key is not accepted', $context);

            return [Reply::failed(503, Reply::UNAVAILABLE, 0, 0, $model), false, null];
        }
        if ($status === 429) {
            Logger::warning('Assistant: the API is busy', $context);
            $retryAfter = $response->getHeaderLine('retry-after');
            $seconds = is_numeric($retryAfter) ? (int) ceil((float) $retryAfter) : null;

            return [Reply::busy($seconds), true, $seconds];
        }
        if ($status >= 500) {
            Logger::warning('Assistant: the API is busy', $context);

            return [Reply::busy(), true, null];
        }
        if ($status === 404 || ($status === 400 && preg_match('/model/i', $error))) {
            // A model Groq no longer offers: the next one may still be there
            Logger::error('Assistant: the model is not available', $context);

            return [Reply::failed(502, Reply::UNAVAILABLE, 0, 0, $model), true, null];
        }
        if ($status !== 200 || !is_array($data)) {
            Logger::error('Assistant: the API refused the request', $context);

            return [Reply::failed(502, Reply::UNAVAILABLE, 0, 0, $model), false, null];
        }

        $choice = $data['choices'][0] ?? [];
        $inputTokens = (int) ($data['usage']['prompt_tokens'] ?? 0);
        $outputTokens = (int) ($data['usage']['completion_tokens'] ?? 0);
        $finish = (string) ($choice['finish_reason'] ?? '');

        if ($finish === 'content_filter') {
            return [Reply::refused($inputTokens, $outputTokens, $model), false, null];
        }

        $text = Reply::plain((string) ($choice['message']['content'] ?? ''));
        if ($text === '') {
            // An empty answer (all of it spent on reasoning): the next model may do better
            return [Reply::failed(502, Reply::EMPTY, $inputTokens, $outputTokens, $model), true, null];
        }

        return [Reply::answered($finish === 'length' ? $text . ' …' : $text, $inputTokens, $outputTokens, $model), false, null];
    }
}
