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
use App\Core\Config;
use App\Core\Logger;
use App\Core\Session;
use App\Models\AssistantRequest;
use DateTimeImmutable;
use GuzzleHttp\Client as HttpClient;
use Throwable;

/**
 * Asistenti (T25): answers a question about the school, a timetable or the
 * portal with Claude, through Anthropic's official PHP SDK.
 *
 * One request to the Messages API per question, with no tools: the code, not
 * the model, gathers what an answer needs (Knowledge, Context), so a visitor
 * can never draw out what only a signed-in reader may see.
 *
 * The conversation lives in the session, append-only and as text: each
 * question, the system message that came with it, and the answer. Thinking
 * blocks are never sent back (a history without them is accepted), so a
 * later request cannot fail the check that ties them to their conversation.
 * The fixed knowledge is cached by the API.
 *
 * Limits: 500 characters a question, 10 questions a conversation, 20
 * questions in 10 minutes per visitor or account, and a limit per day for the
 * whole site, so a public page cannot run up the bill. Only counts are
 * stored (assistant_requests), never what was asked or answered.
 */
final class Assistant
{
    public const MAX_CHARACTERS = 500;
    public const MAX_QUESTIONS = 10;

    private const SESSION_KEY = 'assistant';
    private const UNAVAILABLE = 'Asistenti nuk është i disponueshëm tani. Provoni përsëri më vonë.';
    private const BUSY = 'Asistenti është i zënë. Provoni përsëri pas pak.';

    /** On a refusal these models hand the question to another one (server-side fallback, beta). */
    private const FALLBACK_MODELS = ['claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5', 'claude-fable-5-2', 'claude-fable-5-1'];
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    /** Is the assistant set up here: a key, and the SDK installed? */
    public static function enabled(): bool
    {
        return trim((string) Config::get('ai.key', '')) !== '' && class_exists(Client::class);
    }

    /**
     * One question, answered.
     *
     * @param array|null $user the signed-in reader (Auth::user()), or null for a visitor
     * @return array{status: int, reply?: string, error?: string}
     */
    public static function ask(string $question, ?array $user, string $ip, DateTimeImmutable $now): array
    {
        $question = trim(str_replace(["\r\n", "\r"], "\n", $question));
        if ($question === '') {
            return ['status' => 422, 'error' => 'Shkruani pyetjen tuaj.'];
        }
        if (mb_strlen($question) > self::MAX_CHARACTERS) {
            return ['status' => 422, 'error' => 'Pyetja mund të ketë deri në ' . self::MAX_CHARACTERS . ' karaktere.'];
        }

        $clientKey = hash('sha256', $user !== null ? 'user:' . $user['id'] : 'ip:' . $ip);
        if (AssistantRequest::countFromSince($clientKey, $now->modify('-10 minutes')->format('Y-m-d H:i:s')) >= (int) Config::get('ai.per_visitor', 20)) {
            return ['status' => 429, 'error' => 'Keni bërë shumë pyetje brenda pak minutash. Provoni përsëri pas pak.'];
        }
        if (AssistantRequest::countSince($now->format('Y-m-d 00:00:00')) >= (int) Config::get('ai.daily_limit', 300)) {
            return ['status' => 429, 'error' => 'Asistenti ka marrë sot aq pyetje sa mundet. Provoni përsëri nesër.'];
        }

        // The conversation so far; a full one starts again
        $conversation = Session::get(self::SESSION_KEY);
        if (!is_array($conversation) || !is_array($conversation['messages'] ?? null) || !is_array($conversation['questions'] ?? null)
            || !is_array($conversation['classes'] ?? null) || count($conversation['questions']) >= self::MAX_QUESTIONS) {
            $conversation = ['messages' => [], 'questions' => [], 'classes' => []];
        }
        [$context, $classes] = Context::message($question, $user, $now, $conversation['classes'], $conversation['messages'] === []);
        $turn = [
            ['role' => 'user', 'content' => $question],
            ['role' => 'system', 'content' => $context],
        ];

        // The session is not needed while the API answers: the reader's other pages load meanwhile
        Session::release();
        [$result, $inputTokens, $outputTokens, $outcome] = self::call([...$conversation['messages'], ...$turn]);
        Session::resume();

        AssistantRequest::record($clientKey, $user !== null ? (int) $user['id'] : null, $inputTokens, $outputTokens, $outcome);

        if ($outcome === 'answered') {
            $conversation['messages'] = [...$conversation['messages'], ...$turn, ['role' => 'assistant', 'content' => $result['reply']]];
            $conversation['questions'][] = $question;
            $conversation['classes'] = $classes;
            Session::set(self::SESSION_KEY, $conversation);
        }

        return $result;
    }

    /** Forgets the conversation: the next question starts a new one. */
    public static function restart(): void
    {
        Session::forget(self::SESSION_KEY);
    }

    /**
     * @param list<array{role: string, content: string}> $messages
     * @return array{0: array{status: int, reply?: string, error?: string}, 1: int, 2: int, 3: string}
     *         the result, the input and output tokens, and the outcome (answered, refused, failed)
     */
    private static function call(array $messages): array
    {
        $model = (string) Config::get('ai.model', 'claude-opus-5-5');
        $fallback = in_array($model, self::FALLBACK_MODELS, true);

        try {
            $client = new Client(
                apiKey: (string) Config::get('ai.key'),
                baseUrl: ((string) Config::get('ai.base_url', '')) ?: null,
                requestOptions: [
                    'timeout'     => 45.0,
                    'maxRetries'  => 1,
                    'transporter' => new HttpClient(['timeout' => 45, 'connect_timeout' => 5]),
                ],
            );

            $message = $client->beta->messages->create(
                maxTokens: (int) Config::get('ai.max_tokens', 2048),
                messages: $messages,
                model: $model,
                cacheControl: ['type' => 'ephemeral'],
                fallbacks: $fallback ? 'default' : null,
                outputConfig: ['effort' => (string) Config::get('ai.effort', 'low')],
                system: [['type' => 'text', 'text' => Knowledge::systemPrompt(), 'cacheControl' => ['type' => 'ephemeral']]],
                betas: $fallback ? [self::FALLBACK_BETA] : null,
            );
        } catch (AuthenticationException|PermissionDeniedException|PaymentRequiredException $e) {
            Logger::error('Assistant: the API key is not accepted', ['error' => $e::class, 'message' => $e->getMessage()]);

            return [['status' => 503, 'error' => self::UNAVAILABLE], 0, 0, 'failed'];
        } catch (RateLimitException|OverloadedException $e) {
            Logger::warning('Assistant: the API is busy', ['error' => $e::class]);

            return [['status' => 503, 'error' => self::BUSY], 0, 0, 'failed'];
        } catch (APIStatusException $e) {
            Logger::error('Assistant: the API refused the request', ['error' => $e::class, 'message' => $e->getMessage()]);

            return [['status' => 502, 'error' => self::UNAVAILABLE], 0, 0, 'failed'];
        } catch (APIConnectionException $e) {
            Logger::warning('Assistant: no answer from the API', ['error' => $e::class, 'message' => $e->getMessage()]);

            return [['status' => 504, 'error' => 'Asistenti nuk u përgjigj në kohë. Provoni përsëri.'], 0, 0, 'failed'];
        } catch (Throwable $e) {
            Logger::error('Assistant: ' . $e->getMessage(), ['error' => $e::class]);

            return [['status' => 500, 'error' => self::UNAVAILABLE], 0, 0, 'failed'];
        }

        $usage = $message->usage;
        $inputTokens = $usage->inputTokens + (int) $usage->cacheCreationInputTokens + (int) $usage->cacheReadInputTokens;
        $outputTokens = $usage->outputTokens;

        if ($message->stopReason === 'refusal') {
            return [['status' => 200, 'reply' => 'Për këtë nuk mund t’ju ndihmoj. Pyetni për shkollën, orarin ose portalin.'], $inputTokens, $outputTokens, 'refused'];
        }

        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }
        $text = self::plain($text);
        if ($text === '') {
            return [['status' => 502, 'error' => 'Asistenti nuk dha përgjigje. Provoni ta shkruani pyetjen ndryshe.'], $inputTokens, $outputTokens, 'failed'];
        }
        if ($message->stopReason === 'max_tokens') {
            $text .= ' …';
        }

        return [['status' => 200, 'reply' => $text], $inputTokens, $outputTokens, 'answered'];
    }

    /** The answer as plain text: the page shows it as text, so markdown marks would only be noise. */
    private static function plain(string $text): string
    {
        $text = preg_replace('/\*\*(.+?)\*\*/su', '$1', $text) ?? $text;
        $text = preg_replace('/^#{1,6}\s*/mu', '', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }
}
