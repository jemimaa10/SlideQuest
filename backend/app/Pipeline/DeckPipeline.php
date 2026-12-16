<?php

namespace App\Pipeline;

use App\Models\Deck;
use App\Pipeline\Extractors\Extractor;
use App\Pipeline\Extractors\GeminiExtractor;
use App\Pipeline\Extractors\HeuristicExtractor;
use Illuminate\Support\Facades\Storage;

/**
 * Slides to game pack: parse the .pptx, drop filler slides, extract items
 * chunk by chunk, then validate them. The result waits for a human review
 * before the game can load it.
 */
class DeckPipeline
{
    public function __construct(
        private PptxParser $parser,
        private SlideCleaner $cleaner,
        private PdfParser $pdfParser,
    ) {
    }

    public function run(Deck $deck): void
    {
        $path = Storage::disk('local')->path($deck->file_path);
        $isPdf = strtolower(pathinfo($deck->original_name ?: $path, PATHINFO_EXTENSION)) === 'pdf';
        $slides = $isPdf ? $this->pdfParser->parse($path) : $this->parser->parse($path);
        $content = $this->cleaner->clean($slides);
        if ($content === []) {
            throw new PipelineException('No slides with text were found. Slides that are only pictures are skipped.');
        }

        $warnings = [];
        $extractor = $this->extractor($warnings);
        $items = [];
        $chunks = $this->cleaner->chunks($content, (int) config('slidequest.chunk_chars'));
        $failed = [];
        foreach ($extractor->extractMany($chunks) as $index => $result) {
            if ($result instanceof PipelineException) {
                $failed[$index + 1] = $result;
                continue;
            }
            array_push($items, ...$result);
        }
        if (count($failed) === count($chunks)) {
            throw reset($failed);
        }
        if ($failed !== []) {
            $warnings[] = sprintf(
                'Part %s of %d of the slides could not be read (%s). The other parts are fine; "Generate again" retries the whole deck.',
                implode(', ', array_keys($failed)), count($chunks), reset($failed)->getMessage(),
            );
        }

        $result = $this->validator($slides)->validate($items);
        if ($result['items'] === []) {
            $warnings[] = 'Nothing usable was found. Add items by hand below, or try another deck.';
        }

        $deck->update([
            'status' => Deck::REVIEW,
            'error' => null,
            'extractor' => $extractor->name(),
            'slides' => $slides,
            'pack' => $this->pack($deck->title, $slides, $result['items']),
            'warnings' => array_merge($warnings, $result['warnings']),
        ]);
    }

    /** Validator for items of this deck (answers must come from its slides). */
    public function validator(array $slides): PackValidator
    {
        return new PackValidator(SlideCleaner::render($slides), count($slides));
    }

    public function pack(string $title, array $slides, array $items): array
    {
        return [
            'deck' => $title,
            'language' => self::language(SlideCleaner::render($slides)),
            'items' => array_values($items),
        ];
    }

    /** "id" when the slides read as mostly Indonesian, otherwise "en". */
    public static function language(string $text): string
    {
        $words = array_count_values(explode(' ', PackValidator::normalize($text)));
        $count = fn (array $list) => array_sum(array_map(fn ($w) => $words[$w] ?? 0, $list));
        $indonesian = $count(['yang', 'dan', 'adalah', 'untuk', 'dengan', 'dari', 'ini', 'pada', 'atau', 'dalam', 'akan', 'tidak']);
        $english = $count(['the', 'and', 'is', 'of', 'to', 'in', 'for', 'with', 'are', 'a', 'an', 'not']);

        return $indonesian > $english ? 'id' : 'en';
    }

    /** @param  string[]  $warnings */
    private function extractor(array &$warnings): Extractor
    {
        if (config('slidequest.extractor') === 'gemini') {
            $key = (string) config('slidequest.gemini.key');
            if ($key !== '') {
                return new GeminiExtractor(
                    $key,
                    (string) config('slidequest.gemini.model'),
                    (string) config('slidequest.gemini.base_url'),
                    (int) config('slidequest.gemini.timeout'),
                    config('slidequest.gemini.fallback_model') ?: null,
                    config('slidequest.gemini.thinking_budget'),
                    (int) config('slidequest.gemini.concurrency'),
                );
            }
            $warnings[] = 'No GEMINI_API_KEY is set, so simple rules were used instead of AI. Results will be thin.';
        }

        return new HeuristicExtractor();
    }
}
