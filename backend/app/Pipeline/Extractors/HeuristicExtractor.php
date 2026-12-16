<?php

namespace App\Pipeline\Extractors;

/**
 * Finds game items with plain rules, no AI. Used when there is no Gemini key
 * (and in tests). It catches the common shapes of lecture slides:
 *
 *   "Stack: a collection where ..."          -> definition
 *   "Queue adalah struktur data ..."          -> definition
 *   a slide titled "Steps / Langkah / Tahap"  -> sequence of its bullets
 *   a numbered list 1. 2. 3.                  -> sequence
 *   a comparison table "Stack | Queue"        -> category
 *
 * Multiple-choice questions are left to the game, which builds them from the
 * definitions.
 */
class HeuristicExtractor implements Extractor
{
    /**
     * Titles that promise an order. "Process" or "algorithm" alone do not:
     * "Process vs Thread" or "Algorithm Analysis" are not lists of steps.
     */
    private const SEQUENCE_TITLE = '/\b(steps?|procedures?|how to|phases?|stages?|lifecycle|life cycle|langkah|tahap(an)?|cara|prosedur)\b/iu';

    /** "Label: text" lines that are not terms, e.g. "Example: ..." or "Catatan: ...". */
    private const NOT_A_LABEL = [
        'example', 'examples', 'contoh', 'note', 'notes', 'catatan', 'misal', 'misalnya', 'e.g', 'i.e',
        'definition', 'definisi', 'keterangan', 'tujuan', 'goal', 'goals', 'summary', 'ringkasan',
        'kesimpulan', 'conclusion', 'reference', 'references', 'referensi', 'sumber', 'source', 'tip', 'tips',
    ];

    /** Sentences that start like this are statements, not "Term is ..." definitions. */
    private const NOT_A_TERM = '/^(this|that|these|those|it|there|here|he|she|they|we|you|i|which|what|who|ini|itu|hal|dia|mereka|kita|kami|anda|yang|apa)\b/iu';

    private const COMPARISON_TITLE = '/(\bvs\.?\b|\bversus\b|comparison|differences?|perbandingan|perbedaan)/iu';

    public function name(): string
    {
        return 'heuristic';
    }

    public function extractMany(array $chunks): array
    {
        return array_map(fn (array $chunk) => $this->extract($chunk), array_values($chunks));
    }

    public function extract(array $slides): array
    {
        $items = [];
        foreach ($slides as $slide) {
            $lines = array_map([self::class, 'stripBullet'], $slide['lines']);

            foreach ($lines as $line) {
                if ($definition = $this->definition($line)) {
                    $items[] = $definition + ['slide' => $slide['number']];
                }
            }

            $plain = array_values(array_filter($lines, fn ($l) => ! str_contains($l, ' | ')));
            // "X vs Y" lists differences, which have no order, even when numbered
            $comparison = preg_match(self::COMPARISON_TITLE, $slide['title']);
            if (! $comparison && preg_match(self::SEQUENCE_TITLE, $slide['title']) && count($plain) >= 3 && count($plain) <= 8) {
                $items[] = ['type' => 'sequence', 'title' => $slide['title'], 'steps' => $plain, 'slide' => $slide['number']];
            } elseif (! $comparison && $this->isNumberedList($slide['lines'])) {
                $items[] = ['type' => 'sequence', 'title' => $slide['title'] ?: 'Steps', 'steps' => $plain, 'slide' => $slide['number']];
            }

            if ($category = $this->comparisonTable($slide)) {
                $items[] = $category;
            }
        }

        return $items;
    }

    public static function stripBullet(string $line): string
    {
        return trim(preg_replace('/^\s*(?:[-•*▪●◦►✓]|\d{1,2}[.)]|[a-hA-H][.)])\s+/u', '', $line) ?? $line);
    }

    /** @return array{type: string, term: string, definition: string}|null */
    private function definition(string $line): ?array
    {
        if (preg_match('/^(.{2,60}?)\s*[:–—=]\s+(.{8,})$/u', $line, $m)
            || preg_match('/^(.{2,60}?)\s+-\s+(.{8,})$/u', $line, $m)) {
            [$term, $definition] = [trim($m[1]), trim($m[2])];
        } elseif (preg_match('/^(.{2,50}?)\s+(is|are|adalah|merupakan|ialah)\s+(.{8,})$/iu', $line, $m)
            && ! preg_match(self::NOT_A_TERM, $m[1])) {
            [$term, $definition] = [trim($m[1]), trim($m[3])];
        } else {
            return null;
        }
        if (in_array(mb_strtolower(rtrim($term, '.')), self::NOT_A_LABEL, true)) {
            return null;
        }
        $definition = mb_strtoupper(mb_substr($definition, 0, 1)).mb_substr($definition, 1);
        $words = count(preg_split('/\s+/u', $term) ?: []);
        if ($words > 6 || str_contains($term, ' | ')) {
            return null;
        }

        return ['type' => 'definition', 'term' => $term, 'definition' => rtrim($definition, '.').'.'];
    }

    /** Three or more lines numbered 1., 2., 3. in order. */
    private function isNumberedList(array $lines): bool
    {
        $expected = 1;
        foreach ($lines as $line) {
            if (preg_match('/^\s*(\d{1,2})[.)]\s+/', $line, $m)) {
                if ((int) $m[1] !== $expected) {
                    return false;
                }
                $expected++;
            }
        }

        return $expected >= 4 && $expected - 1 <= 8;
    }

    /** A table whose header row names the groups, e.g. "Stack | Queue". */
    private function comparisonTable(array $slide): ?array
    {
        $rows = array_values(array_filter($slide['lines'], fn ($l) => str_contains($l, ' | ')));
        if (count($rows) < 3) {
            return null;
        }
        $header = array_map('trim', explode(' | ', $rows[0]));
        // a first column of row labels ("Aspect | Stack | Queue") is not a group
        $start = count($header) >= 3 && ! preg_match(self::COMPARISON_TITLE, $header[0]) ? 1 : 0;
        $names = array_slice($header, $start, 3);
        if (count($names) < 2 || in_array('', $names, true)) {
            return null;
        }
        $groups = array_fill_keys($names, []);
        foreach (array_slice($rows, 1) as $row) {
            $cells = array_map('trim', explode(' | ', $row));
            foreach ($names as $i => $name) {
                $cell = $cells[$start + $i] ?? '';
                if ($cell !== '' && mb_strlen($cell) <= 60) {
                    $groups[$name][] = $cell;
                }
            }
        }

        return ['type' => 'category', 'groups' => $groups, 'slide' => $slide['number']];
    }
}
