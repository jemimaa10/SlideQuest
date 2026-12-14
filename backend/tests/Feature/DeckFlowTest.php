<?php

namespace Tests\Feature;

use App\Models\Deck;
use App\Support\MinimalPptx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Upload -> generate -> review -> publish -> the game reads it. */
class DeckFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function upload(string $title = ''): Deck
    {
        $path = tempnam(sys_get_temp_dir(), 'deck').'.pptx';
        MinimalPptx::write($path, MinimalPptx::sampleSlides());
        $file = new UploadedFile($path, 'Stack and Queue.pptx', null, null, true);

        $response = $this->post('/decks', ['deck' => $file, 'title' => $title]);

        $deck = Deck::latest('id')->firstOrFail();
        $response->assertRedirect("/decks/{$deck->id}");

        return $deck;
    }

    public function test_upload_generates_items_for_review(): void
    {
        $deck = $this->upload();

        $this->assertSame(Deck::REVIEW, $deck->status);
        $this->assertSame('Stack and Queue', $deck->title);
        $this->assertSame('heuristic', $deck->extractor);
        $this->assertCount(7, $deck->slides);
        $types = array_count_values(array_column($deck->items(), 'type'));
        $this->assertGreaterThanOrEqual(5, $types['definition'] ?? 0);
        $this->assertSame(1, $types['sequence'] ?? 0);
        $this->assertSame(1, $types['category'] ?? 0);
        // filler slides (agenda, thank you) give nothing
        $this->assertNotContains(2, array_column($deck->items(), 'slide'));

        $this->get("/decks/{$deck->id}")->assertOk()->assertSee('Push')->assertSee('Save and publish');
    }

    public function test_rejects_files_that_are_not_pptx(): void
    {
        $this->post('/decks', ['deck' => UploadedFile::fake()->create('slides.pdf', 10)])
            ->assertSessionHasErrors('deck');
        $this->assertSame(0, Deck::count());
    }

    public function test_a_broken_pptx_fails_with_a_message(): void
    {
        $file = UploadedFile::fake()->createWithContent('broken.pptx', 'not a zip');

        $this->post('/decks', ['deck' => $file]);

        $deck = Deck::firstOrFail();
        $this->assertSame(Deck::FAILED, $deck->status);
        $this->assertStringContainsString('not a readable .pptx', $deck->error);
    }

    public function test_review_edits_are_validated_then_published_for_the_game(): void
    {
        $deck = $this->upload('Session 5');

        $this->put("/decks/{$deck->id}", [
            'title' => 'DS Session 5',
            'action' => 'publish',
            'definitions' => [
                ['term' => 'Stack', 'definition' => 'Last in, first out', 'slide' => 3],
                ['term' => 'Push', 'definition' => 'Adds to the top', 'slide' => 3, 'remove' => '1'],
                ['term' => 'Made up', 'definition' => 'Not in the slides', 'slide' => 3],
                ['term' => '', 'definition' => '', 'slide' => ''],
            ],
            'sequences' => [
                ['title' => 'Push onto a stack', 'steps' => "Check if full\r\nIncrease top\r\nStore the item", 'slide' => 5],
            ],
            'categories' => [
                ['groups' => "Stack: push, pop\nQueue: enqueue, dequeue", 'slide' => 6],
            ],
            'questions' => [
                ['question' => 'Which structure is used for undo history?', 'answer' => 'Stack', 'distractors' => "Queue\nprinter jobs", 'slide' => 6],
            ],
        ])->assertRedirect("/decks/{$deck->id}");

        $deck->refresh();
        $this->assertSame(Deck::PUBLISHED, $deck->status);
        $this->assertSame(['definition', 'sequence', 'category', 'mcq'], array_column($deck->items(), 'type'));
        $this->assertStringContainsString('Made up', implode(' ', $deck->warnings));

        $this->getJson('/api/packs')
            ->assertOk()
            ->assertJsonPath('0.id', $deck->id)
            ->assertJsonPath('0.deck', 'DS Session 5')
            ->assertJsonPath('0.items', 4);

        $this->getJson("/api/packs/{$deck->id}")
            ->assertOk()
            ->assertJsonPath('deck', 'DS Session 5')
            ->assertJsonPath('language', 'en')
            ->assertJsonPath('items.0', ['type' => 'definition', 'term' => 'Stack', 'definition' => 'Last in, first out', 'slide' => 3])
            ->assertJsonPath('items.1.steps', ['Check if full', 'Increase top', 'Store the item'])
            ->assertJsonPath('items.2.groups', ['Stack' => ['push', 'pop'], 'Queue' => ['enqueue', 'dequeue']])
            ->assertJsonPath('items.3.distractors', ['Queue', 'printer jobs']);
    }

    public function test_unpublished_decks_are_hidden_from_the_game(): void
    {
        $deck = $this->upload();

        $this->getJson('/api/packs')->assertOk()->assertExactJson([]);
        $this->getJson("/api/packs/{$deck->id}")->assertNotFound();
    }

    public function test_publishing_needs_at_least_one_item(): void
    {
        $deck = $this->upload();

        $this->put("/decks/{$deck->id}", ['title' => 'Empty', 'action' => 'publish'])
            ->assertSessionHasErrors('items');
        $this->assertSame(Deck::REVIEW, $deck->refresh()->status);
    }
}
