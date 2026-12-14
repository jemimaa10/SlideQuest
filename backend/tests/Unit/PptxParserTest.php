<?php

namespace Tests\Unit;

use App\Pipeline\PipelineException;
use App\Pipeline\PptxParser;
use App\Support\MinimalPptx;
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
}
