<?php

namespace App\Pipeline\Extractors;

/**
 * Turns a chunk of slides into game items (definition, sequence, category,
 * mcq) in the game pack format. Items are checked by PackValidator afterwards,
 * so an extractor may return rough results.
 */
interface Extractor
{
    /**
     * @param  array<int, array{number: int, title: string, lines: string[], notes: string}>  $slides
     * @return array<int, array<string, mixed>>
     */
    public function extract(array $slides): array;

    /** Short name stored on the deck, e.g. "gemini:gemini-flash-latest". */
    public function name(): string;
}
