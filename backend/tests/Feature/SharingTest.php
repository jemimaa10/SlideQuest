<?php

namespace Tests\Feature;

use App\Models\Deck;
use App\Models\Play;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sharing a deck (many-to-many), its leaderboard, and practising what was missed. */
class SharingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $friend;

    private Deck $deck;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['name' => 'Owner']);
        $this->friend = User::factory()->create(['name' => 'Friend']);
        $items = [];
        foreach (range(1, 10) as $n) {
            $items[] = ['type' => 'definition', 'term' => "Term {$n}", 'definition' => "Meaning {$n}", 'slide' => $n];
        }
        $this->deck = $this->owner->decks()->create([
            'title' => 'Stacks', 'original_name' => 's.pptx', 'file_path' => 's', 'status' => Deck::READY,
            'pack' => ['deck' => 'Stacks', 'language' => 'en', 'items' => $items],
        ]);
    }

    private function finishGame(User $user, int $correct, int $total, array $missed = []): Play
    {
        $play = $this->deck->plays()->create(['user_id' => $user->id, 'map' => 'cs_building', 'status' => Play::PLAYING]);
        $this->travel(2)->minutes();
        $this->postJson("/api/plays/{$play->token}/finish", [
            'correct' => $correct, 'total' => $total,
            'results' => [['room' => 'Library', 'mode' => 'term_match', 'correct' => $correct, 'total' => $total, 'missed' => $missed]],
        ])->assertOk();

        return $play->refresh();
    }

    public function test_a_shared_deck_can_be_joined_and_played_but_not_edited(): void
    {
        $this->actingAs($this->friend)->get("/decks/{$this->deck->id}")->assertNotFound();

        $this->actingAs($this->owner)->post("/decks/{$this->deck->id}/share")->assertSessionHas('status');
        $code = $this->deck->refresh()->share_code;
        $this->assertNotNull($code);
        $this->get("/decks/{$this->deck->id}")->assertSee(route('decks.join', $code));

        $this->actingAs($this->friend)->get("/join/{$code}")->assertRedirect("/decks/{$this->deck->id}");
        $this->assertTrue($this->deck->members()->whereKey($this->friend->id)->exists());
        $this->assertTrue($this->friend->sharedDecks()->whereKey($this->deck->id)->exists());

        $this->get("/decks/{$this->deck->id}")->assertOk()->assertSee('Shared with you')->assertDontSee('Check the questions');
        $this->get('/')->assertSee('Stacks');
        $this->get("/decks/{$this->deck->id}/play")->assertOk();
        $this->post("/decks/{$this->deck->id}/play", ['map' => 'science_lab'])->assertRedirect();
        $this->assertSame($this->friend->id, Play::latest('id')->value('user_id'));

        // but only the owner edits, shares or deletes
        $this->put("/decks/{$this->deck->id}", ['title' => 'Mine'])->assertNotFound();
        $this->delete("/decks/{$this->deck->id}")->assertNotFound();
        $this->post("/decks/{$this->deck->id}/share")->assertNotFound();
    }

    public function test_stopping_sharing_locks_people_out_and_they_can_leave(): void
    {
        $this->actingAs($this->owner)->post("/decks/{$this->deck->id}/share");
        $code = $this->deck->refresh()->share_code;
        $this->actingAs($this->friend)->get("/join/{$code}");

        $this->actingAs($this->owner)->delete("/decks/{$this->deck->id}/share");
        $this->actingAs($this->friend)->get("/decks/{$this->deck->id}")->assertNotFound();
        $this->get("/join/{$code}")->assertRedirect('/')->assertSessionHasErrors('share');

        $this->actingAs($this->owner)->post("/decks/{$this->deck->id}/share");
        $this->actingAs($this->friend)->post("/decks/{$this->deck->id}/leave")->assertRedirect('/');
        $this->assertFalse($this->deck->members()->whereKey($this->friend->id)->exists());
    }

    public function test_the_owner_can_remove_someone(): void
    {
        $this->actingAs($this->owner)->post("/decks/{$this->deck->id}/share");
        $this->actingAs($this->friend)->get('/join/'.$this->deck->refresh()->share_code);

        $this->actingAs($this->owner)->delete("/decks/{$this->deck->id}/members/{$this->friend->id}");

        $this->assertSame(0, $this->deck->members()->count());
    }

    public function test_the_leaderboard_keeps_each_players_best_real_game(): void
    {
        $this->actingAs($this->owner)->post("/decks/{$this->deck->id}/share");
        $this->actingAs($this->friend)->get('/join/'.$this->deck->refresh()->share_code);
        $this->finishGame($this->owner, 6, 10);
        $this->finishGame($this->friend, 9, 10);
        $this->finishGame($this->friend, 5, 10);

        $board = $this->deck->leaderboard();
        $this->assertSame(['Friend', 'Owner'], $board->pluck('user.name')->all());
        $this->assertSame(9, $board[0]->correct);

        $this->actingAs($this->owner)->get("/decks/{$this->deck->id}")->assertSee('Leaderboard')->assertSeeInOrder(['Friend', '9/10', 'Owner', '6/10']);
    }

    public function test_practice_replays_only_the_missed_slides(): void
    {
        $play = $this->finishGame($this->owner, 8, 10, [['text' => 'Term 3', 'slide' => 3], ['text' => 'Term 7', 'slide' => 7]]);
        $this->assertSame([3, 7], $play->missedSlides());

        $this->actingAs($this->owner)->get("/history/{$play->id}")->assertSee('Practise the missed ones')->assertSee('Term 7');
        $this->post("/history/{$play->id}/practice")->assertRedirect();
        $practice = Play::latest('id')->firstOrFail();
        $this->assertTrue($practice->practice);
        $this->assertSame([3, 7], $practice->focus_slides);

        $items = $this->getJson("/api/plays/{$practice->token}")->assertOk()->assertJsonPath('practice', true)->json('items');
        $this->assertSame([3, 7], array_slice(array_column($items, 'slide'), 0, 2));
        $this->assertLessThanOrEqual(8, count($items));

        // practice games stay off the leaderboard
        $this->travel(2)->minutes();
        $this->postJson("/api/plays/{$practice->token}/finish", ['correct' => 2, 'total' => 2, 'results' => []])->assertOk();
        $this->assertSame(1, $this->deck->leaderboard()->count());
    }

    public function test_impossible_scores_are_refused(): void
    {
        $play = $this->deck->plays()->create(['user_id' => $this->owner->id, 'status' => Play::PLAYING]);

        // too quick
        $this->postJson("/api/plays/{$play->token}/finish", ['correct' => 5, 'total' => 5, 'results' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('total');
        $this->travel(2)->minutes();
        // computers that do not add up
        $this->postJson("/api/plays/{$play->token}/finish", [
            'correct' => 10, 'total' => 10,
            'results' => [['room' => 'Lab', 'mode' => 'mcq', 'correct' => 2, 'total' => 10]],
        ])->assertUnprocessable()->assertJsonValidationErrors('results');
        // more questions than the deck has
        $this->postJson("/api/plays/{$play->token}/finish", ['correct' => 500, 'total' => 500, 'results' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('total');
        $this->assertFalse($play->refresh()->isFinished());
    }
}
