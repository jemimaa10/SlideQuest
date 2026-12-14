<?php

namespace App\Pipeline;

/**
 * Drops slides with nothing to learn from (agenda, thank you, references,
 * empty or picture-only slides) and splits the rest into chunks for the
 * extractor.
 */
class SlideCleaner
{
    /** Titles of filler slides, in English and Indonesian. */
    private const FILLER = '/^(agenda|outline|overview|contents?|table of contents|daftar isi|learning outcomes?|'
        .'thank you|thanks|terima ?kasih|q ?(&|and) ?a|questions?|any questions|ada pertanyaan|'
        .'references?|referensi|daftar pustaka|bibliography|sumber|the end|selesai)\b/iu';

    /**
     * @param  array<int, array{number: int, title: string, lines: string[], notes: string}>  $slides
     * @return array<int, array{number: int, title: string, lines: string[], notes: string}>
     */
    public function clean(array $slides): array
    {
        return array_values(array_filter($slides, function (array $slide) {
            if ($slide['lines'] === []) {
                return false; // title-only section slides and picture-only slides
            }
            if ($slide['title'] !== '' && preg_match(self::FILLER, $slide['title'])) {
                return false;
            }

            return true;
        }));
    }

    /**
     * Consecutive slides grouped into chunks of at most $maxChars of text.
     *
     * @param  array<int, array{number: int, title: string, lines: string[], notes: string}>  $slides
     * @return array<int, array<int, array{number: int, title: string, lines: string[], notes: string}>>
     */
    public function chunks(array $slides, int $maxChars): array
    {
        $chunks = [];
        $current = [];
        $size = 0;
        foreach ($slides as $slide) {
            $length = mb_strlen(self::render([$slide]));
            if ($current !== [] && $size + $length > $maxChars) {
                $chunks[] = $current;
                $current = [];
                $size = 0;
            }
            $current[] = $slide;
            $size += $length;
        }
        if ($current !== []) {
            $chunks[] = $current;
        }

        return $chunks;
    }

    /**
     * Slides as plain text with "[Slide N]" markers, the form the extractor reads.
     *
     * @param  array<int, array{number: int, title: string, lines: string[], notes: string}>  $slides
     */
    public static function render(array $slides): string
    {
        $out = '';
        foreach ($slides as $slide) {
            $out .= "[Slide {$slide['number']}] {$slide['title']}\n";
            foreach ($slide['lines'] as $line) {
                $out .= "- {$line}\n";
            }
            if ($slide['notes'] !== '') {
                $out .= "Notes: {$slide['notes']}\n";
            }
            $out .= "\n";
        }

        return $out;
    }
}
