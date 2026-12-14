<?php

namespace App\Pipeline;

/**
 * Checks game items in code before anyone plays them: required fields, sane
 * lengths, valid slide numbers, no duplicates, and answers that actually
 * appear in the slide text (LLMs sometimes make facts up).
 *
 * Items are in the game pack format (see data/sample_pack.json in the game):
 *   definition {term, definition, slide}
 *   sequence   {title, steps[], slide}
 *   category   {groups: {name: [items]}, slide}
 *   mcq        {question, answer, distractors[], slide}
 */
class PackValidator
{
    /** @var array<string, true> */
    private array $deckWords = [];

    private string $deckText;

    /** @var array<string, int> reason => count */
    private array $dropped = [];

    /** @var string[] */
    private array $examples = [];

    /**
     * @param  string  $deckText  all slide text the answers must come from
     * @param  int  $slideCount  number of slides in the deck
     */
    public function __construct(string $deckText, private int $slideCount)
    {
        $this->deckText = ' '.self::normalize($deckText).' ';
        foreach (explode(' ', trim($this->deckText)) as $word) {
            if ($word !== '') {
                $this->deckWords[$word] = true;
            }
        }
    }

    /**
     * @param  array<int, mixed>  $items
     * @return array{items: array<int, array<string, mixed>>, warnings: string[]}
     */
    public function validate(array $items): array
    {
        $this->dropped = [];
        $this->examples = [];
        $clean = [];
        $seen = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $checked = match ($item['type'] ?? null) {
                'definition' => $this->definition($item),
                'sequence' => $this->sequence($item),
                'category' => $this->category($item),
                'mcq' => $this->mcq($item),
                default => $this->drop('unknown item type'),
            };
            if ($checked === null) {
                continue;
            }
            $key = $checked['type'].':'.self::normalize(match ($checked['type']) {
                'definition' => $checked['term'],
                'sequence' => $checked['title'],
                'category' => implode(' ', array_keys($checked['groups'])).' '.implode(' ', array_merge(...array_values($checked['groups']))),
                'mcq' => $checked['question'],
            });
            if (isset($seen[$key])) {
                $this->drop('duplicate');

                continue;
            }
            $seen[$key] = true;
            $clean[] = $checked;
        }

        return ['items' => $clean, 'warnings' => $this->warnings()];
    }

    /** Lower case, letters and digits only, single spaces. */
    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? '';

        return trim($text);
    }

    /** True when the phrase (or nearly all of its words) appears in the slides. */
    public function appearsInDeck(string $phrase): bool
    {
        $normal = self::normalize($phrase);
        if ($normal === '') {
            return false;
        }
        if (str_contains($this->deckText, ' '.$normal.' ')) {
            return true;
        }
        $words = explode(' ', $normal);
        $found = count(array_filter($words, fn ($w) => isset($this->deckWords[$w])));

        return $found / count($words) >= 0.75;
    }

    private function definition(array $item): ?array
    {
        $term = $this->text($item['term'] ?? '', 80);
        $definition = $this->text($item['definition'] ?? '', 300);
        $slide = $this->slide($item['slide'] ?? null);
        if ($term === '' || $definition === '') {
            return $this->drop('missing term or definition');
        }
        if ($slide === null) {
            return $this->drop('bad slide number');
        }
        if (! $this->appearsInDeck($term)) {
            return $this->drop('term not found in the slides', $term);
        }

        return ['type' => 'definition', 'term' => $term, 'definition' => $definition, 'slide' => $slide];
    }

    private function sequence(array $item): ?array
    {
        $title = $this->text($item['title'] ?? '', 120);
        $slide = $this->slide($item['slide'] ?? null);
        $steps = [];
        foreach ((array) ($item['steps'] ?? []) as $step) {
            $step = $this->text($step, 120);
            if ($step !== '' && ! in_array($step, $steps, true)) {
                $steps[] = $step;
            }
        }
        if ($title === '' || count($steps) < 3) {
            return $this->drop('sequence with fewer than 3 steps');
        }
        if ($slide === null) {
            return $this->drop('bad slide number');
        }

        return ['type' => 'sequence', 'title' => $title, 'steps' => array_slice($steps, 0, 8), 'slide' => $slide];
    }

    private function category(array $item): ?array
    {
        $slide = $this->slide($item['slide'] ?? null);
        $groups = [];
        $owner = [];
        foreach ((array) ($item['groups'] ?? []) as $name => $members) {
            $name = $this->text($name, 40);
            if ($name === '') {
                continue;
            }
            foreach ((array) $members as $member) {
                $member = $this->text($member, 60);
                if ($member === '') {
                    continue;
                }
                $key = self::normalize($member);
                if (! isset($owner[$key])) {
                    $owner[$key] = $name;
                    $groups[$name][] = $member;
                } elseif ($owner[$key] !== $name && $owner[$key] !== '') {
                    // in two groups: ambiguous, take it out of both
                    $groups[$owner[$key]] = array_values(array_filter($groups[$owner[$key]], fn ($m) => self::normalize($m) !== $key));
                    $owner[$key] = '';
                }
            }
        }
        $groups = array_filter($groups, fn ($members) => $members !== []);
        if (count($groups) < 2 || count(array_merge(...array_values($groups))) < 4) {
            return $this->drop('category with fewer than 2 groups or 4 items');
        }
        if ($slide === null) {
            return $this->drop('bad slide number');
        }

        return ['type' => 'category', 'groups' => $groups, 'slide' => $slide];
    }

    private function mcq(array $item): ?array
    {
        $question = $this->text($item['question'] ?? '', 300);
        $answer = $this->text($item['answer'] ?? '', 120);
        $slide = $this->slide($item['slide'] ?? null);
        $distractors = [];
        foreach ((array) ($item['distractors'] ?? []) as $d) {
            $d = $this->text($d, 120);
            if ($d !== '' && self::normalize($d) !== self::normalize($answer) && ! in_array($d, $distractors, true)) {
                $distractors[] = $d;
            }
        }
        if ($question === '' || $answer === '') {
            return $this->drop('missing question or answer');
        }
        if (count($distractors) < 2) {
            return $this->drop('question with fewer than 2 wrong options');
        }
        if ($slide === null) {
            return $this->drop('bad slide number');
        }
        if (! $this->appearsInDeck($answer)) {
            return $this->drop('answer not found in the slides', $answer);
        }

        return ['type' => 'mcq', 'question' => $question, 'answer' => $answer, 'distractors' => array_slice($distractors, 0, 3), 'slide' => $slide];
    }

    private function text(mixed $value, int $max): string
    {
        if (! is_scalar($value)) {
            return '';
        }
        $text = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)).'…' : $text;
    }

    private function slide(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }
        $slide = (int) $value;

        return $slide >= 1 && $slide <= $this->slideCount ? $slide : null;
    }

    private function drop(string $reason, string $example = ''): null
    {
        $this->dropped[$reason] = ($this->dropped[$reason] ?? 0) + 1;
        if ($example !== '' && count($this->examples) < 5) {
            $this->examples[] = $example;
        }

        return null;
    }

    /** @return string[] */
    private function warnings(): array
    {
        $warnings = [];
        foreach ($this->dropped as $reason => $count) {
            $warnings[] = "Removed {$count} item".($count === 1 ? '' : 's').": {$reason}.";
        }
        if ($this->examples !== []) {
            $warnings[] = 'Not found in the slides: '.implode(', ', $this->examples).'.';
        }

        return $warnings;
    }
}
