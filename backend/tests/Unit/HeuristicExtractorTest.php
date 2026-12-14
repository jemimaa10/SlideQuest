<?php

namespace Tests\Unit;

use App\Pipeline\Extractors\HeuristicExtractor;
use PHPUnit\Framework\TestCase;

class HeuristicExtractorTest extends TestCase
{
    private function slide(int $number, string $title, array $lines): array
    {
        return ['number' => $number, 'title' => $title, 'lines' => $lines, 'notes' => ''];
    }

    public function test_finds_definitions_in_english_and_indonesian(): void
    {
        $items = (new HeuristicExtractor())->extract([
            $this->slide(1, 'Basics', [
                'Stack: a collection where the last item added is the first removed',
                'Queue adalah struktur data yang mengikuti prinsip FIFO',
                'Enqueue - adds an item to the rear',
                'This line is just a sentence about nothing in particular',
            ]),
        ]);

        $terms = array_column(array_filter($items, fn ($i) => $i['type'] === 'definition'), 'term');
        $this->assertSame(['Stack', 'Queue', 'Enqueue'], array_values($terms));
    }

    public function test_numbered_steps_become_a_sequence(): void
    {
        $items = (new HeuristicExtractor())->extract([
            $this->slide(4, 'Push', ['1. Check if full', '2. Increase top', '3. Store the item']),
        ]);

        $this->assertSame(['Check if full', 'Increase top', 'Store the item'], $items[0]['steps']);
        $this->assertSame(4, $items[0]['slide']);
    }

    public function test_comparison_table_becomes_a_category(): void
    {
        $items = (new HeuristicExtractor())->extract([
            $this->slide(6, 'Stack vs Queue', ['Stack | Queue', 'push | enqueue', 'pop | dequeue']),
        ]);

        $this->assertSame(['Stack' => ['push', 'pop'], 'Queue' => ['enqueue', 'dequeue']], $items[0]['groups']);
    }
}
