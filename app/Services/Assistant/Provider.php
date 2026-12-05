<?php

declare(strict_types=1);

namespace App\Services\Assistant;

/**
 * Who answers the assistant's open questions (T27): Claude through
 * Anthropic's API, or open models through Groq. Assistant picks one from the
 * configuration (ai.provider, or the key's prefix) and gives it the same
 * things: the knowledge, the conversation so far and the new question with
 * its context. Each lays them out as its API expects.
 */
interface Provider
{
    /** As the panel names it: "Claude i Anthropic", "Groq". */
    public function label(): string;

    /** What the model is, for its instructions ("Who are you?"). */
    public function identity(): string;

    /** Is it set up here: a key, and the library it needs? */
    public function ready(): bool;

    /**
     * All the knowledge with every question (T28)? A provider that caches the
     * prompt keeps it whole, so the cache holds; the others get only what a
     * question touches, which keeps each request small.
     */
    public function wholeKnowledge(): bool;

    /**
     * @param list<array{question: string, context: string, answer: string}> $turns the conversation so far
     */
    public function answer(string $knowledge, array $turns, string $question, string $context): Reply;
}
