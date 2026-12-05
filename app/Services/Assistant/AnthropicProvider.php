<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\OverloadedException;
use Anthropic\Core\Exceptions\PaymentRequiredException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Core\Logger;
use GuzzleHttp\Client as HttpClient;
use Throwable;

/**
 * Claude, through Anthropic's official PHP SDK (T25). One request to the
 * Messages API per question: the knowledge as the cached system prompt, then
 * the conversation append-only and as text — each question, its context as a
 * mid-conversation system message, and the answer. Thinking blocks are never
 * sent back, so no request can fail the check that ties them to their
 * conversation. On a refusal the API hands the question to another model
 * (server-side fallback, beta).
 */
final class AnthropicProvider implements Provider
{
    public const DEFAULT_MODEL = 'claude-opus-5-5';

    /** On a refusal these models hand the question to another one (server-side fallback, beta). */
    private const FALLBACK_MODELS = ['claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5', 'claude-fable-5-2', 'claude-fable-5-1'];
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    public function __construct(
        #[\SensitiveParameter]
        private readonly string $key,
        private readonly string $model = self::DEFAULT_MODEL,
        private readonly ?string $baseUrl = null,
        private readonly string $effort = 'low',
        private readonly int $maxTokens = 2048,
    ) {
    }

    public function label(): string
    {
        return 'Claude i Anthropic';
    }

    public function identity(): string
    {
        return 'Claude, an AI model made by Anthropic';
    }

    public function ready(): bool
    {
        return $this->key !== '' && class_exists(Client::class);
    }

    /** The whole knowledge every time: the API caches the prompt, and a prompt that changed would miss the cache. */
    public function wholeKnowledge(): bool
    {
        return true;
    }

    public function answer(string $knowledge, array $turns, string $question, string $context): Reply
    {
        $messages = [];
        foreach ($turns as $turn) {
            $messages[] = ['role' => 'user', 'content' => $turn['question']];
            $messages[] = ['role' => 'system', 'content' => $turn['context']];
            $messages[] = ['role' => 'assistant', 'content' => $turn['answer']];
        }
        $messages[] = ['role' => 'user', 'content' => $question];
        $messages[] = ['role' => 'system', 'content' => $context];
        $fallback = in_array($this->model, self::FALLBACK_MODELS, true);

        try {
            $client = new Client(
                apiKey: $this->key,
                baseUrl: $this->baseUrl,
                requestOptions: [
                    'timeout'     => 45.0,
                    'maxRetries'  => 1,
                    'transporter' => new HttpClient(['timeout' => 45, 'connect_timeout' => 5]),
                ],
            );

            $message = $client->beta->messages->create(
                maxTokens: $this->maxTokens,
                messages: $messages,
                model: $this->model,
                cacheControl: ['type' => 'ephemeral'],
                fallbacks: $fallback ? 'default' : null,
                outputConfig: ['effort' => $this->effort],
                system: [['type' => 'text', 'text' => $knowledge, 'cacheControl' => ['type' => 'ephemeral']]],
                betas: $fallback ? [self::FALLBACK_BETA] : null,
            );
        } catch (AuthenticationException|PermissionDeniedException|PaymentRequiredException $e) {
            Logger::error('Assistant: the API key is not accepted', ['provider' => 'anthropic', 'error' => $e::class, 'message' => $e->getMessage()]);

            return Reply::failed(503, Reply::UNAVAILABLE);
        } catch (RateLimitException|OverloadedException $e) {
            Logger::warning('Assistant: the API is busy', ['provider' => 'anthropic', 'error' => $e::class]);

            return Reply::busy();
        } catch (APIStatusException $e) {
            Logger::error('Assistant: the API refused the request', ['provider' => 'anthropic', 'error' => $e::class, 'message' => $e->getMessage()]);

            return Reply::failed(502, Reply::UNAVAILABLE);
        } catch (APIConnectionException $e) {
            Logger::warning('Assistant: no answer from the API', ['provider' => 'anthropic', 'error' => $e::class, 'message' => $e->getMessage()]);

            return Reply::failed(504, Reply::NO_TIME);
        } catch (Throwable $e) {
            Logger::error('Assistant: ' . $e->getMessage(), ['provider' => 'anthropic', 'error' => $e::class]);

            return Reply::failed(500, Reply::UNAVAILABLE);
        }

        $usage = $message->usage;
        $inputTokens = $usage->inputTokens + (int) $usage->cacheCreationInputTokens + (int) $usage->cacheReadInputTokens;
        $outputTokens = $usage->outputTokens;

        if ($message->stopReason === 'refusal') {
            return Reply::refused($inputTokens, $outputTokens, $this->model);
        }

        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }
        $text = Reply::plain($text);
        if ($text === '') {
            return Reply::failed(502, Reply::EMPTY, $inputTokens, $outputTokens);
        }

        return Reply::answered($message->stopReason === 'max_tokens' ? $text . ' …' : $text, $inputTokens, $outputTokens, $this->model);
    }
}
