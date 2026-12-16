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

    public function test_labels_like_example_or_catatan_are_not_terms(): void
    {
        $items = (new HeuristicExtractor())->extract([
            $this->slide(2, 'Stack', [
                'Example: pushing 3 then 5 leaves 5 on top',
                'Catatan: stack bisa penuh jika memori habis',
                'e.g. - undo history in an editor',
                'Push: adds an item to the top of the stack',
            ]),
        ]);

        $this->assertSame(['Push'], array_column($items, 'term'));
    }

    public function test_only_step_like_titles_make_a_sequence_from_bullets(): void
    {
        $items = (new HeuristicExtractor())->extract([
            $this->slide(1, 'Algorithm Analysis', ['Time complexity', 'Space complexity', 'Big O notation']),
            $this->slide(2, 'Process vs Thread', ['Own memory', 'Shared memory', 'Heavier to create']),
            $this->slide(3, 'Langkah Push', ['Cek penuh', 'Naikkan top', 'Simpan data']),
        ]);

        $this->assertSame(['Langkah Push'], array_column($items, 'title'));
    }

    public function test_numbered_lines_under_a_comparison_title_are_not_a_sequence(): void
    {
        $items = (new HeuristicExtractor())->extract([
            $this->slide(5, 'Perbedaan Stack dan Queue', ['1. Urutan keluar', '2. Titik akses', '3. Contoh pemakaian']),
        ]);

        $this->assertSame([], $items);
    }
}
