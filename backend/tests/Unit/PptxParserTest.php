<?php

namespace Tests\Unit;

use App\Pipeline\PipelineException;
use App\Pipeline\PptxParser;
use App\Support\MinimalPptx;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

class PptxParserTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = tempnam(sys_get_temp_dir(), 'deck').'.pptx';
        MinimalPptx::write($this->path, MinimalPptx::sampleSlides());
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
        Container::setInstance(null);
    }

    /** Parse a deck of $slides written to the temp path. */
    private function parseDeck(array $slides, ?PptxParser $parser = null): array
    {
        MinimalPptx::write($this->path, $slides);

        return ($parser ?? new PptxParser())->parse($this->path);
    }

    private function assertTooLarge(callable $parse, string $message = 'This deck is too large to read.'): void
    {
        try {
            $parse();
            $this->fail('Expected the deck to be refused.');
        } catch (PipelineException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    public function test_reads_titles_lines_tables_and_notes_in_order(): void
    {
        $slides = (new PptxParser())->parse($this->path);

        $this->assertCount(7, $slides);
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], array_column($slides, 'number'));
        $this->assertSame('Stack', $slides[2]['title']);
        $this->assertContains('Push: adds an item to the top of a stack', $slides[2]['lines']);
        $this->assertSame('Think of a pile of plates.', $slides[2]['notes']);
        $this->assertContains('Stack | Queue', $slides[5]['lines']);
        $this->assertContains('undo history | printer jobs', $slides[5]['lines']);
    }

    public function test_ignores_slide_number_placeholders(): void
    {
        $slides = (new PptxParser())->parse($this->path);

        foreach ($slides as $slide) {
            $this->assertNotContains('7', $slide['lines']);
        }
    }

    public function test_title_only_slide_has_no_lines(): void
    {
        $slides = (new PptxParser())->parse($this->path);

        $this->assertSame('Data Structures', $slides[0]['title']);
        $this->assertSame([], $slides[0]['lines']);
    }

    public function test_rejects_a_file_that_is_not_a_pptx(): void
    {
        $bad = tempnam(sys_get_temp_dir(), 'bad');
        file_put_contents($bad, 'not a zip');

        try {
            $this->expectException(PipelineException::class);
            (new PptxParser())->parse($bad);
        } finally {
            @unlink($bad);
        }
    }

    public function test_reads_smartart_text_one_line_per_box(): void
    {
        $slides = $this->parseDeck([
            ['title' => 'Compiling', 'lines' => ['A compiler works in phases'], 'smartart' => ['Lexing', 'Parsing', 'Code generation']],
        ]);

        // empty root and connector points are skipped
        $this->assertSame(['A compiler works in phases', 'Lexing', 'Parsing', 'Code generation'], $slides[0]['lines']);
    }

    public function test_smartart_only_slide_is_not_empty(): void
    {
        $slides = $this->parseDeck([['title' => 'Cycle', 'smartart' => ['Plan', 'Do', 'Check', 'Act'], 'notes' => 'PDCA']]);

        $this->assertSame(['Plan', 'Do', 'Check', 'Act'], $slides[0]['lines']);
        $this->assertSame('PDCA', $slides[0]['notes']);
    }

    public function test_hidden_slide_is_emptied_and_keeps_powerpoint_numbering(): void
    {
        $slides = $this->parseDeck([
            ['title' => 'Intro', 'lines' => ['Shown']],
            ['title' => 'Answers', 'lines' => ['Secret answer'], 'notes' => 'Do not show', 'hidden' => true],
            ['title' => 'Outro', 'lines' => ['Also shown']],
        ]);

        // the slot stays so slide 3 is still "slide 3", as in PowerPoint
        $this->assertSame([1, 2, 3], array_column($slides, 'number'));
        $this->assertSame(['number' => 2, 'title' => '', 'lines' => [], 'notes' => '', 'hidden' => true], $slides[1]);
        $this->assertSame('Outro', $slides[2]['title']);
        $this->assertStringNotContainsString('Secret', json_encode($slides));
    }

    public function test_refuses_a_part_that_unzips_past_the_default_limit(): void
    {
        // about 6 MB of slide XML squeezes to a few KB in the zip
        $this->assertTooLarge(fn () => $this->parseDeck([['title' => 'Bomb', 'lines' => ['x'], 'padding' => 6 * 1024 * 1024]]));
        $this->assertLessThan(100 * 1024, filesize($this->path));
    }

    public function test_refuses_a_deck_whose_parts_add_up_past_the_total_limit(): void
    {
        $slide = ['title' => 'Big', 'lines' => ['x'], 'padding' => 4000];
        $parser = new PptxParser(maxPartBytes: 5000, maxTotalBytes: 12000);

        // each slide is under the part limit, two fit, three do not
        $this->assertCount(2, $this->parseDeck([$slide, $slide], $parser));
        $this->assertTooLarge(fn () => $this->parseDeck([$slide, $slide, $slide], $parser));
    }

    public function test_refuses_a_deck_with_too_many_slides(): void
    {
        $parser = new PptxParser(maxSlides: 2);
        $slide = ['title' => 'One', 'lines' => ['x']];

        $this->assertCount(2, $this->parseDeck([$slide, $slide], $parser));
        $this->assertTooLarge(fn () => $this->parseDeck([$slide, $slide, $slide], $parser), 'more than 2 slides');
    }

    public function test_limits_come_from_config_when_laravel_is_running(): void
    {
        $app = new Container();
        $app->instance('config', new Repository(['slidequest' => ['pptx' => ['max_part_bytes' => 1000]]]));
        Container::setInstance($app);

        $this->assertTooLarge(fn () => $this->parseDeck([['title' => 'Big', 'lines' => ['x'], 'padding' => 2000]]));
    }
}
