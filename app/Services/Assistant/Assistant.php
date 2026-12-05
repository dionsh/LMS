<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Core\Config;
use App\Core\Logger;
use App\Core\Session;
use App\Models\AssistantRequest;
use DateTimeImmutable;

/**
 * Asistenti (T25, T27, T28): answers questions about the school, the
 * education system of Kosovo, timetables, a reader's own work and the
 * portal — the way EnergyFlow's assistant does:
 *
 *   1. a question far from school → a polite refusal, no model call;
 *   2. a greeting, thanks, "what can you do", and the portal's own data —
 *      the lesson now, a day's timetable, the bells, homework, tests, marks,
 *      the terms, the teachers, the contacts, where a page is → answered
 *      from the database (Intents, DataAnswers): no model, no cost, never a
 *      wrong time or mark;
 *   3. everything else → the model (Provider: Groq or Anthropic), with its
 *      instructions, the knowledge the question touches (Knowledge) and the
 *      reader's data (Context); its answer read from tagged lines
 *      (ModelOutput), every time and number in it checked against what it
 *      was given (Grounding), with one retry. When the model cannot answer,
 *      a data answer the question also asked for beats an apology.
 *
 * One request per model question, no tools: the code, not the model,
 * gathers what an answer needs, so a visitor can never draw out what only a
 * signed-in reader may see.
 *
 * The conversation lives in the session as turns, each with what its
 * context gave; the model sees the last few (WINDOW), so a long one stays
 * small. Limits: 500 characters a question, 10 questions a conversation, 20
 * questions in 10 minutes per visitor or account, and a limit per day on the
 * model's questions for the whole site. Only counts are stored
 * (assistant_requests), never what was asked or answered.
 */
final class Assistant
{
    public const MAX_CHARACTERS = 500;
    public const MAX_QUESTIONS = 10;

    /** The turns the model sees with each question. */
    public const WINDOW = 4;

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

        if ($name === 'groq') {
            $fallbacks = Config::get('ai.fallback_models');
            $fallbacks = is_string($fallbacks) ? array_map('trim', explode(',', $fallbacks)) : (is_array($fallbacks) ? $fallbacks : GroqProvider::FALLBACK_MODELS);

            return new GroqProvider($key, $model !== '' ? $model : GroqProvider::DEFAULT_MODEL, $baseUrl !== '' ? $baseUrl : null, $effort,
                $maxTokens !== null ? (int) $maxTokens : 800, array_values(array_filter($fallbacks)));
        }

        return new AnthropicProvider($key, $model !== '' ? $model : AnthropicProvider::DEFAULT_MODEL, $baseUrl !== '' ? $baseUrl : null, $effort,
            $maxTokens !== null ? (int) $maxTokens : 2048);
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
     * @return array{status: int, reply?: string, error?: string, follow_ups?: list<string>, link?: array{url: string, label: string}}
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
        $userId = $user !== null ? (int) $user['id'] : null;
        if (AssistantRequest::countFromSince($clientKey, $now->modify('-10 minutes')->format('Y-m-d H:i:s')) >= (int) Config::get('ai.per_visitor', 20)) {
            return ['status' => 429, 'error' => 'Keni bërë shumë pyetje brenda pak minutash. Provoni përsëri pas pak.'];
        }

        // The conversation so far; a full one starts again
        $conversation = Session::get(self::SESSION_KEY);
        if (!is_array($conversation) || !is_array($conversation['turns'] ?? null) || count($conversation['turns']) >= self::MAX_QUESTIONS) {
            $conversation = ['turns' => []];
        }
        $turns = array_values(array_filter($conversation['turns'], 'is_array'));
        $last = $turns === [] ? null : $turns[count($turns) - 1];
        $role = $user['role'] ?? null;
        $data = new DataAnswers($user, $now);

        // 1–2. Answered by the portal itself
        $intent = Intents::detect($question, $now, is_array($last['intent'] ?? null) ? $last['intent'] : null);
        if ($intent !== null && empty($intent['defer']) && ($answer = $data->answer($intent, $question)) !== null) {
            AssistantRequest::record($clientKey, $userId, 0, 0, 'portal');
            self::remember($turns, ['question' => $question, 'context' => '', 'answer' => $answer['text'], 'given' => [], 'intent' => $intent, 'source' => 'portal']);

            return Reply::portal($answer['text'])->with($answer['follow_ups'], Pages::link($answer['page'], $role))->toArray();
        }

        // 3. The model, within the site's limit for the day
        if (AssistantRequest::countModelSince($now->format('Y-m-d 00:00:00')) >= (int) Config::get('ai.daily_limit', 300)) {
            $fallback = $intent !== null ? $data->answer($intent, $question) : null;

            return $fallback !== null
                ? Reply::portal($fallback['text'])->with($fallback['follow_ups'], Pages::link($fallback['page'], $role))->toArray()
                : Reply::failed(429, 'Asistenti ka marrë sot aq pyetje sa mundet. Provoni përsëri nesër. Pyetjet për orarin, detyrat dhe notat funksionojnë edhe tani.')
                    ->with($data->dataFollowUps())->toArray();
        }

        $provider = self::provider();
        $window = array_slice($turns, -self::WINDOW);
        [$context, $given] = Context::message($question, $user, $now, $window);
        $topic = ($last !== null ? $last['question'] . "\n" : '') . $question;
        $knowledge = Knowledge::systemPrompt($provider->identity(), $topic, $role, $provider->wholeKnowledge());
        $history = array_map(static fn (array $t): array => ['question' => (string) $t['question'], 'context' => (string) ($t['context'] ?? ''), 'answer' => (string) $t['answer']], $window);

        // The session is not needed while the API answers: the reader's other pages load meanwhile
        Session::release();
        [$reply, $parsed] = self::model($provider, $knowledge, $history, $question, $context);
        Session::resume();

        AssistantRequest::record($clientKey, $userId, $reply->inputTokens, $reply->outputTokens, $reply->outcome);

        if ($reply->outcome === 'answered') {
            self::remember($turns, ['question' => $question, 'context' => $context, 'answer' => $reply->text, 'given' => $given, 'intent' => $intent, 'source' => 'model']);

            return $reply->with($parsed['follow_ups'] !== [] ? $parsed['follow_ups'] : $data->defaultFollowUps(), Pages::link($parsed['page'], $role))->toArray();
        }

        // The model could not answer: what the question also asked of the portal's data beats an apology
        $fallback = $intent !== null && in_array($reply->outcome, ['failed', 'refused'], true) ? $data->answer($intent, $question) : null;
        if ($fallback !== null) {
            return Reply::portal($fallback['text'])->with($fallback['follow_ups'], Pages::link($fallback['page'], $role))->toArray();
        }

        return $reply->with($reply->outcome === 'failed' ? $data->dataFollowUps() : $data->defaultFollowUps())->toArray();
    }

    /** Forgets the conversation: the next question starts a new one. */
    public static function restart(): void
    {
        Session::forget(self::SESSION_KEY);
    }

    /**
     * The model's answer: read from its tagged lines, asked once more when it
     * refused a question about school, or wrote a time or number it was not given.
     *
     * @param list<array{question: string, context: string, answer: string}> $history
     * @return array{0: Reply, 1: ?array} the reply (tokens of both tries), and the tagged lines read
     */
    private static function model(Provider $provider, string $knowledge, array $history, string $question, string $context): array
    {
        $facts = implode("\n", [$knowledge, ...array_column($history, 'context'), ...array_column($history, 'question'), $context, $question]);
        $inputTokens = 0;
        $outputTokens = 0;
        $turns = $history;
        $note = $context;

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $reply = $provider->answer($knowledge, $turns, $question, $note);
            $inputTokens += $reply->inputTokens;
            $outputTokens += $reply->outputTokens;
            $tokens = static fn (Reply $r): Reply => $r->with([], null, null, $inputTokens, $outputTokens);
            if ($reply->outcome !== 'answered') {
                return [$tokens($reply), null];
            }

            $parsed = ModelOutput::parse($reply->text);
            if ($parsed['scope'] === 'out') {
                if ($attempt === 0 && Intents::inScope($question)) {
                    // Models sometimes refuse a school question the facts cannot answer; it is in scope all the same,
                    // unless it asks the model to do a student's own work
                    $turns = [...$history, ['question' => $question, 'context' => $context, 'answer' => $reply->text]];
                    $note = $context . "\n- Shënim nga portali: this question is in scope, it is about school, education or the portal, "
                        . "unless it asks you to do a student's homework, test or essay for them (then keep SCOPE: out). "
                        . 'Answer it (SCOPE: in): what SCHOOL, EDUCATION and this block say, then general guidance. Same output format.';
                    continue;
                }

                // Still out after the reminder: a school question it may not answer is a student's own work
                return [$tokens(Reply::refused(0, 0, $reply->model, $attempt === 1 ? Reply::OWN_WORK : Reply::REFUSED)), $parsed];
            }
            if (trim($parsed['answer']) === '') {
                return [$tokens(Reply::failed(502, Reply::EMPTY, 0, 0, $reply->model)), $parsed];
            }

            // A general answer may say what is typical; one that uses the facts may hold only theirs
            $general = $parsed['sources'] !== [] && array_diff($parsed['sources'], ['general']) === [];
            $unmatched = $general ? [] : Grounding::unmatched($parsed['answer'], $facts);
            if ($unmatched === [] || $attempt === 1) {
                if ($unmatched !== []) {
                    Logger::warning('Assistant: an answer holds what it was not given', ['unmatched' => $unmatched, 'model' => $reply->model]);
                }

                return [$tokens(Reply::answered($parsed['answer'], 0, 0, $reply->model)), $parsed];
            }
            $turns = [...$history, ['question' => $question, 'context' => $context, 'answer' => $reply->text]];
            $note = $context . "\n- Shënim nga portali: these times or numbers in your answer are not in SCHOOL, EDUCATION or this block: "
                . implode(', ', $unmatched) . '. Write the answer again with only times and numbers that are there; if one is not available, say so. Same output format.';
        }

        return [Reply::failed(502, Reply::EMPTY), null];
    }

    /** Appends a turn to the conversation in the session. */
    private static function remember(array $turns, array $turn): void
    {
        $turns[] = $turn;
        Session::set(self::SESSION_KEY, ['turns' => $turns]);
    }
}
