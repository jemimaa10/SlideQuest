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
            ['type' => 'sequence', 'title' => 'Push', 'steps' => ['Push', 'Adds to the top', 'Stack underflow'], 'slide' => 1],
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

    public function test_a_category_keeps_only_its_three_largest_groups(): void
    {
        $result = $this->validator()->validate([
            ['type' => 'category', 'groups' => [
                'Stack' => ['push', 'pop', 'top'],
                'Small' => ['underflow'],
                'Queue' => ['enqueue', 'dequeue'],
                'Other' => ['stack', 'queue', 'empty'],
            ], 'slide' => 2],
        ]);

        // the largest three, in their first order
        $this->assertSame(['Stack', 'Queue', 'Other'], array_keys($result['items'][0]['groups']));
        $this->assertStringContainsString('3 largest groups', implode(' ', $result['warnings']));
    }

    public function test_steps_or_members_mostly_missing_from_the_slides_are_kept_with_a_warning(): void
    {
        $result = $this->validator()->validate([
            ['type' => 'sequence', 'title' => 'Made up', 'steps' => ['Boil water', 'Add tea', 'Drink'], 'slide' => 1],
            ['type' => 'category', 'groups' => ['Fruit' => ['apple', 'pear'], 'Veg' => ['leek', 'kale']], 'slide' => 1],
            ['type' => 'sequence', 'title' => 'Real', 'steps' => ['Push', 'Enqueue', 'Boil water'], 'slide' => 1],
        ]);

        $this->assertCount(3, $result['items']);
        $warnings = implode(' ', $result['warnings']);
        $this->assertStringContainsString('sequence "Made up"', $warnings);
        $this->assertStringContainsString('category "Fruit / Veg"', $warnings);
        $this->assertStringNotContainsString('Real', $warnings);
    }

    public function test_near_duplicate_wrong_options_count_once(): void
    {
        $result = $this->validator()->validate([
            ['type' => 'mcq', 'question' => 'LIFO?', 'answer' => 'Stack', 'distractors' => ['Queue', 'queue.', ' QUEUE '], 'slide' => 1],
            ['type' => 'mcq', 'question' => 'FIFO?', 'answer' => 'Queue', 'distractors' => ['Stack', 'stack!', 'Tree'], 'slide' => 2],
        ]);

        $this->assertCount(1, $result['items']);
        $this->assertSame(['Stack', 'Tree'], $result['items'][0]['distractors']);
    }

    public function test_the_term_is_hidden_inside_its_definition(): void
    {
        $result = $this->validator()->validate([
            ['type' => 'definition', 'term' => 'Stack', 'definition' => 'A stack is last in, first out; STACK grows up', 'slide' => 1],
        ]);

        $this->assertSame('A ___ is last in, first out; ___ grows up', $result['items'][0]['definition']);
    }

    public function test_hiding_the_term_matches_whole_words_and_abbreviations(): void
    {
        $this->assertSame('Sent from ship to shore over ___', PackValidator::hideTerm('IP', 'Sent from ship to shore over IP'));
        $this->assertSame('A ___ (___) lists operations', PackValidator::hideTerm('Abstract Data Type (ADT)', 'A abstract data type (ADT) lists operations'));
        $this->assertSame('Pushes onto ___', PackValidator::hideTerm('Call-stack', 'Pushes onto call stack'));
        // symbols that belong to the name stay with it
        $this->assertSame('___ extends C with classes', PackValidator::hideTerm('C++', 'C++ extends C with classes'));
        $this->assertSame('___ runs on ASP.NET', PackValidator::hideTerm('C#', 'C# runs on ASP.NET'));
        $this->assertSame('___ grows with n', PackValidator::hideTerm('O(n)', 'O(n) grows with n'));
    }

    public function test_a_category_left_too_small_after_trimming_is_not_counted_as_trimmed(): void
    {
        $result = $this->validator()->validate([
            ['type' => 'category', 'groups' => ['Stack' => ['push'], 'Queue' => ['enqueue'], 'Tree' => ['root'], 'Heap' => ['top']], 'slide' => 2],
        ]);

        $this->assertSame([], $result['items']);
        $this->assertStringNotContainsString('3 largest groups', implode(' ', $result['warnings']));
    }

    public function test_a_definition_that_is_only_the_term_is_dropped(): void
    {
        $result = $this->validator()->validate([
            ['type' => 'definition', 'term' => 'Stack', 'definition' => 'Stack.', 'slide' => 1],
        ]);

        $this->assertSame([], $result['items']);
    }
}
