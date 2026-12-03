<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Core\Config;
use App\Core\Session;
use App\Models\AssistantRequest;
use DateTimeImmutable;

/**
 * Asistenti (T25, T27): answers a question about the school, a timetable or
 * the portal with a language model: an open model through Groq, or Claude
 * through Anthropic's API (Provider).
 *
 * One request per question, with no tools: the code, not the model, gathers
 * what an answer needs (Knowledge, Context), so a visitor can never draw out
 * what only a signed-in reader may see.
 *
 * The conversation lives in the session as turns (each question, the
 * context that came with it, and the answer), append-only; each provider
 * lays them out as its API expects. What a conversation was given once is
 * not sent again (Context).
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

    /**
     * Who answers here: ai.provider when it is set (AI_PROVIDER, or
     * GROQ_API_KEY in the environment); otherwise the key decides, since a
     * Groq key starts with "gsk_" (one typed into ANTHROPIC_API_KEY works too).
     */
    public static function provider(): Provider
    {
        $key = trim((string) Config::get('ai.key', ''));
        $name = strtolower(trim((string) Config::get('ai.provider', '')));
        if (!in_array($name, ['groq', 'anthropic'], true)) {
            $name = str_starts_with($key, 'gsk_') ? 'groq' : 'anthropic';
        }

        $model = trim((string) Config::get('ai.model', ''));
        $baseUrl = trim((string) Config::get('ai.base_url', ''));
        $effort = (string) Config::get('ai.effort', 'low');
        $maxTokens = Config::get('ai.max_tokens');

        return $name === 'groq'
            ? new GroqProvider($key, $model !== '' ? $model : GroqProvider::DEFAULT_MODEL, $baseUrl !== '' ? $baseUrl : null, $effort, $maxTokens !== null ? (int) $maxTokens : 1200)
            : new AnthropicProvider($key, $model !== '' ? $model : AnthropicProvider::DEFAULT_MODEL, $baseUrl !== '' ? $baseUrl : null, $effort, $maxTokens !== null ? (int) $maxTokens : 2048);
    }

    /** Is the assistant set up here: a key, and its provider's library? */
    public static function enabled(): bool
    {
        return self::provider()->ready();
    }

    /**
     * One question, answered.
     *
     * @param array|null $user the signed-in reader (Auth::user()), or null for a visitor
     * @return array{status: int, reply?: string, error?: string}
     */
    public static function ask(string $question, ?array $user, string $ip, DateTimeImmutable $now): array
    {
        // Only the portal writes the <portali> block (GroqProvider): never a person
        $question = trim(str_ireplace(['<portali>', '</portali>'], '', str_replace(["\r\n", "\r"], "\n", $question)));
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
        if (!is_array($conversation) || !is_array($conversation['turns'] ?? null) || !is_array($conversation['classes'] ?? null)
            || count($conversation['turns']) >= self::MAX_QUESTIONS) {
            $conversation = ['turns' => [], 'classes' => []];
        }
        [$context, $classes] = Context::message($question, $user, $now, $conversation['classes'], $conversation['turns'] === []);
        $provider = self::provider();

        // The session is not needed while the API answers: the reader's other pages load meanwhile
        Session::release();
        $reply = $provider->answer(Knowledge::systemPrompt($provider->identity()), $conversation['turns'], $question, $context);
        Session::resume();

        AssistantRequest::record($clientKey, $user !== null ? (int) $user['id'] : null, $reply->inputTokens, $reply->outputTokens, $reply->outcome);

        if ($reply->outcome === 'answered') {
            $conversation['turns'][] = ['question' => $question, 'context' => $context, 'answer' => $reply->text];
            $conversation['classes'] = $classes;
            Session::set(self::SESSION_KEY, $conversation);
        }

        return $reply->toArray();
    }

    /** Forgets the conversation: the next question starts a new one. */
    public static function restart(): void
    {
        Session::forget(self::SESSION_KEY);
    }
}
