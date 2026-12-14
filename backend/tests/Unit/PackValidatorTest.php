<?php

namespace Tests\Unit;

use App\Pipeline\PackValidator;
use PHPUnit\Framework\TestCase;

class PackValidatorTest extends TestCase
{
    private function validator(): PackValidator
    {
        $deck = "[Slide 1] Stack\n- Stack: last in, first out\n- Push adds to the top\n"
            ."[Slide 2] Queue\n- Queue: first in, first out\n- Enqueue adds to the rear\n"
            ."[Slide 3] Errors\n- Popping an empty stack causes a stack underflow\n";

        return new PackValidator($deck, 3);
    }

    public function test_keeps_good_items_of_every_type(): void
    {
        $result = $this->validator()->validate([
            ['type' => 'definition', 'term' => 'Stack', 'definition' => 'Last in, first out', 'slide' => 1],
            ['type' => 'sequence', 'title' => 'Push', 'steps' => ['Check full', 'Move top', 'Store'], 'slide' => 1],
            ['type' => 'category', 'groups' => ['Stack' => ['push', 'pop'], 'Queue' => ['enqueue', 'dequeue']], 'slide' => 2],
            ['type' => 'mcq', 'question' => 'Popping an empty stack causes?', 'answer' => 'Stack underflow', 'distractors' => ['Overflow', 'Nothing', 'A crash'], 'slide' => 3],
        ]);

        $this->assertCount(4, $result['items']);
        $this->assertSame([], $result['warnings']);
    }

    public function test_drops_answers_that_are_not_in_the_slides(): void
    {
        $result = $this->validator()->validate([
            ['type' => 'definition', 'term' => 'Binary heap', 'definition' => 'A tree', 'slide' => 1],
            ['type' => 'mcq', 'question' => 'Which is fastest?', 'answer' => 'Hash table', 'distractors' => ['Stack', 'Queue'], 'slide' => 2],
        ]);

        $this->assertSame([], $result['items']);
        $this->assertStringContainsString('Binary heap', implode(' ', $result['warnings']));
    }

    public function test_drops_bad_slide_numbers_short_sequences_and_duplicates(): void
    {
        $result = $this->validator()->validate([
            ['type' => 'definition', 'term' => 'Queue', 'definition' => 'FIFO', 'slide' => 9],
            ['type' => 'sequence', 'title' => 'Too short', 'steps' => ['One', 'Two'], 'slide' => 1],
            ['type' => 'definition', 'term' => 'Stack', 'definition' => 'LIFO', 'slide' => 1],
            ['type' => 'definition', 'term' => 'stack', 'definition' => 'Again', 'slide' => 1],
            ['type' => 'riddle', 'text' => '?'],
        ]);

        $this->assertCount(1, $result['items']);
        $this->assertSame('Stack', $result['items'][0]['term']);
        $this->assertCount(4, $result['warnings']);
    }

    public function test_mcq_needs_two_distinct_wrong_options_without_the_answer(): void
    {
        $result = $this->validator()->validate([
            ['type' => 'mcq', 'question' => 'Last in, first out?', 'answer' => 'Stack', 'distractors' => ['Stack', 'stack', 'Queue'], 'slide' => 1],
        ]);

        $this->assertSame([], $result['items']);
    }

    public function test_items_in_two_groups_are_taken_out(): void
    {
        $result = $this->validator()->validate([
            ['type' => 'category', 'groups' => [
                'Stack' => ['push', 'pop', 'size'],
                'Queue' => ['enqueue', 'dequeue', 'size', 'front'],
            ], 'slide' => 2],
        ]);

        $groups = $result['items'][0]['groups'];
        $this->assertSame(['push', 'pop'], $groups['Stack']);
        $this->assertSame(['enqueue', 'dequeue', 'front'], $groups['Queue']);
    }
}
