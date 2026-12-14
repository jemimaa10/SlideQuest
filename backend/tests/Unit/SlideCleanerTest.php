<?php

namespace Tests\Unit;

use App\Pipeline\SlideCleaner;
use PHPUnit\Framework\TestCase;

class SlideCleanerTest extends TestCase
{
    private function slide(int $number, string $title, array $lines): array
    {
        return ['number' => $number, 'title' => $title, 'lines' => $lines, 'notes' => ''];
    }

    public function test_drops_filler_and_empty_slides(): void
    {
        $kept = (new SlideCleaner())->clean([
            $this->slide(1, 'Pertemuan 5', []),
            $this->slide(2, 'Agenda', ['Stack', 'Queue']),
            $this->slide(3, 'Stack', ['LIFO']),
            $this->slide(4, 'Daftar Pustaka', ['Book A']),
            $this->slide(5, 'Terima Kasih', ['Ada pertanyaan?']),
            $this->slide(6, 'References', ['Book B']),
            $this->slide(7, 'Queue', ['FIFO']),
        ]);

        $this->assertSame([3, 7], array_column($kept, 'number'));
    }

    public function test_chunks_keep_slides_in_order_and_under_the_limit(): void
    {
        $slides = [];
        for ($i = 1; $i <= 10; $i++) {
            $slides[] = $this->slide($i, "Topic {$i}", [str_repeat('x', 200)]);
        }

        $chunks = (new SlideCleaner())->chunks($slides, 700);

        $this->assertGreaterThan(1, count($chunks));
        $this->assertSame(range(1, 10), array_column(array_merge(...$chunks), 'number'));
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(700, mb_strlen(SlideCleaner::render($chunk)));
        }
    }

    public function test_render_marks_each_slide(): void
    {
        $text = SlideCleaner::render([$this->slide(4, 'Stack', ['LIFO'])]);

        $this->assertStringContainsString('[Slide 4] Stack', $text);
        $this->assertStringContainsString('- LIFO', $text);
    }
}
