<?php

namespace Tests\Feature;

use App\Models\Deck;
use App\Models\User;
use App\Support\MinimalPptx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** Upload -> generate -> review: each user works on their own decks. */
class DeckFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = User::factory()->create();
    }

    private function upload(string $title = ''): Deck
    {
        $path = tempnam(sys_get_temp_dir(), 'deck').'.pptx';
        MinimalPptx::write($path, MinimalPptx::sampleSlides());
        $file = new UploadedFile($path, 'Stack and Queue.pptx', null, null, true);

        $response = $this->actingAs($this->user)->post('/decks', ['deck' => $file, 'title' => $title]);

        $deck = Deck::latest('id')->firstOrFail();
        $response->assertRedirect("/decks/{$deck->id}");

        return $deck;
    }

    public function test_a_busy_ai_puts_the_deck_back_in_line_instead_of_failing(): void
    {
        Sleep::fake();
        config(['slidequest.extractor' => 'gemini', 'slidequest.gemini.key' => 'test-key', 'slidequest.gemini.base_url' => 'https://gemini.example/v1beta']);
        Http::fake(['gemini.example/*' => Http::response(['error' => ['message' => 'Quota exceeded.']], 429)]);

        $deck = $this->upload()->fresh();

        $this->assertSame(Deck::QUEUED, $deck->status);
        $this->assertNotNull($deck->retry_at);
        $this->assertTrue($deck->retry_at->isFuture());
        $this->actingAs($this->user)->get("/decks/{$deck->id}")->assertOk()->assertSee(__('app.decks.ai_busy'));
    }

    public function test_a_wrong_api_key_still_fails_at_once(): void
    {
        Sleep::fake();
        config(['slidequest.extractor' => 'gemini', 'slidequest.gemini.key' => 'bad', 'slidequest.gemini.base_url' => 'https://gemini.example/v1beta']);
        Http::fake(['gemini.example/*' => Http::response(['error' => ['message' => 'API key not valid.']], 400)]);

        $deck = $this->upload()->fresh();

        $this->assertSame(Deck::FAILED, $deck->status);
        $this->assertNull($deck->retry_at);
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/decks')->assertRedirect('/login');
        $this->get('/')->assertRedirect('/login');
    }

    public function test_upload_generates_items_for_review(): void
    {
        $deck = $this->upload();

        $this->assertSame($this->user->id, $deck->user_id);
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

        $this->get("/decks/{$deck->id}")->assertOk()->assertSee('Push')->assertSee('Save and play');
    }

    public function test_rejects_files_that_are_not_pptx_or_pdf(): void
    {
        $this->actingAs($this->user)
            ->post('/decks', ['deck' => UploadedFile::fake()->create('slides.ppt', 10)])
            ->assertSessionHasErrors('deck');
        $this->assertSame(0, Deck::count());
    }

    public function test_generate_again_is_refused_while_the_deck_is_working(): void
    {
        $deck = $this->upload();
        $deck->update(['status' => Deck::PROCESSING]);

        $this->post("/decks/{$deck->id}/retry")->assertStatus(409);
        $this->assertSame(Deck::PROCESSING, $deck->fresh()->status);
    }

    public function test_a_job_the_queue_gave_up_on_marks_the_deck_failed(): void
    {
        $deck = $this->upload();
        $deck->update(['status' => Deck::PROCESSING]);

        (new \App\Jobs\ProcessDeck($deck->id))->failed(new \RuntimeException('timed out'));

        $deck->refresh();
        $this->assertSame(Deck::FAILED, $deck->status);
        $this->assertSame(__('app.decks.failed_interrupted'), $deck->error);
    }

    public function test_a_stuck_deck_can_be_tried_again_or_deleted(): void
    {
        $deck = $this->upload();
        $deck->update(['status' => Deck::PROCESSING]);

        // still within a job's time: keep waiting
        $this->get("/decks/{$deck->id}")->assertOk()->assertSee(__('app.decks.working'))->assertDontSee(__('app.decks.stuck'));
        $this->post("/decks/{$deck->id}/retry")->assertStatus(409);

        $this->travel(Deck::STUCK_MINUTES + 1)->minutes();
        $this->get("/decks/{$deck->id}")->assertOk()
            ->assertSee(__('app.decks.stuck'))
            ->assertDontSee('http-equiv="refresh"', false);
        $this->post("/decks/{$deck->id}/retry")->assertRedirect("/decks/{$deck->id}");
        $this->assertNotSame(Deck::PROCESSING, $deck->fresh()->status);
    }

    public function test_a_deck_waiting_for_a_busy_ai_is_not_stuck(): void
    {
        $deck = $this->upload();
        // the longest wait for the AI: 15 minutes, more than STUCK_MINUTES
        $deck->update(['status' => Deck::QUEUED, 'retry_at' => now()->addSeconds(max(\App\Jobs\ProcessDeck::BUSY_DELAYS))]);

        $this->travel(Deck::STUCK_MINUTES + 1)->minutes();
        $this->get("/decks/{$deck->id}")->assertOk()->assertSee(__('app.decks.ai_busy'))->assertDontSee(__('app.decks.stuck'));
        $this->post("/decks/{$deck->id}/retry")->assertStatus(409);

        // the retry was due long ago and nothing happened: the worker is gone
        $this->travel(Deck::STUCK_MINUTES + 15)->minutes();
        $this->get("/decks/{$deck->id}")->assertOk()->assertSee(__('app.decks.stuck'));
        $this->post("/decks/{$deck->id}/retry")->assertRedirect("/decks/{$deck->id}");
        $this->assertNull($deck->fresh()->retry_at);
    }

    public function test_the_queue_worker_tip_is_shown_only_when_running_locally(): void
    {
        $deck = $this->upload();
        $deck->update(['status' => Deck::PROCESSING]);

        $this->get("/decks/{$deck->id}")->assertSee(__('app.decks.working_wait'))->assertDontSee('queue:work');
    }

    public function test_a_broken_pptx_fails_with_a_message(): void
    {
        $file = UploadedFile::fake()->createWithContent('broken.pptx', 'not a zip');

        $this->actingAs($this->user)->post('/decks', ['deck' => $file]);

        $deck = Deck::firstOrFail();
        $this->assertSame(Deck::FAILED, $deck->status);
        $this->assertStringContainsString('not a readable .pptx', $deck->error);
    }

    public function test_review_edits_are_validated_and_saved(): void
    {
        $deck = $this->upload('Session 5');

        $this->put("/decks/{$deck->id}", [
            'title' => 'DS Session 5',
            'action' => 'save',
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
        $this->assertSame(Deck::READY, $deck->status);
        $this->assertSame('DS Session 5', $deck->pack['deck']);
        $this->assertSame(['definition', 'sequence', 'category', 'mcq'], array_column($deck->items(), 'type'));
        $this->assertSame(['Check if full', 'Increase top', 'Store the item'], $deck->items()[1]['steps']);
        $this->assertSame(['Stack' => ['push', 'pop'], 'Queue' => ['enqueue', 'dequeue']], $deck->items()[2]['groups']);
        $this->assertStringContainsString('Made up', implode(' ', $deck->warnings));
    }

    public function test_the_review_form_is_validated(): void
    {
        $deck = $this->upload();

        $this->put("/decks/{$deck->id}", ['title' => '', 'definitions' => [['term' => 'X', 'slide' => 'abc']]])
            ->assertSessionHasErrors(['title', 'definitions.0.slide']);
    }

    public function test_playing_needs_at_least_one_item(): void
    {
        $deck = $this->upload();

        $this->put("/decks/{$deck->id}", ['title' => 'Empty', 'action' => 'play'])
            ->assertSessionHasErrors('items');
        $this->assertSame(Deck::REVIEW, $deck->refresh()->status);
    }

    public function test_decks_can_be_searched_and_filtered(): void
    {
        $this->user->decks()->create(['title' => 'Stack and Queue', 'original_name' => 'a.pptx', 'file_path' => 'a', 'status' => Deck::READY]);
        $this->user->decks()->create(['title' => 'Binary Trees', 'original_name' => 'b.pptx', 'file_path' => 'b', 'status' => Deck::FAILED]);

        $this->actingAs($this->user)->get('/decks?q=stack')->assertSee('Stack and Queue')->assertDontSee('Binary Trees');
        $this->get('/decks?status=failed')->assertSee('Binary Trees')->assertDontSee('Stack and Queue');
        $this->get('/decks?status=nonsense')->assertSessionHasErrors('status');
    }

    public function test_a_deck_can_be_deleted(): void
    {
        $deck = $this->upload();

        $this->delete("/decks/{$deck->id}")->assertRedirect('/decks');
        $this->assertModelMissing($deck);
    }

    public function test_nobody_else_can_open_or_change_a_deck(): void
    {
        $deck = $this->upload();
        $other = User::factory()->create();

        $this->actingAs($other)->get("/decks/{$deck->id}")->assertNotFound();
        $this->put("/decks/{$deck->id}", ['title' => 'Mine now'])->assertNotFound();
        $this->delete("/decks/{$deck->id}")->assertNotFound();
        $this->post("/decks/{$deck->id}/play", ['map' => 'cs_building'])->assertNotFound();
        $this->get("/decks/{$deck->id}/play")->assertNotFound();
        $this->get('/decks')->assertDontSee('Stack and Queue');
        $this->assertModelExists($deck);
    }
}
