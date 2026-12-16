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

    /**
     * Several chunks; an extractor may send them side by side. One entry per
     * chunk, in order: its items, or the PipelineException that made it fail.
     *
     * @param  array<int, array>  $chunks
     * @return array<int, array|\App\Pipeline\PipelineException>
     */
    public function extractMany(array $chunks): array;

    /** Short name stored on the deck, e.g. "gemini:gemini-flash-latest". */
    public function name(): string;
}
