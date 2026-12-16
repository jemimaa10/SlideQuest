<?php

namespace Tests\Feature;

use App\Models\Deck;
use App\Models\Play;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Start a game, the game loads the deck and sends the result, the result shows in the history. */
class PlayFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Deck $deck;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['name' => 'Siti']);
        $this->deck = $this->user->decks()->create([
            'title' => 'Stack and Queue', 'original_name' => 'sq.pptx', 'file_path' => 'decks/sq.pptx', 'status' => Deck::READY,
            'pack' => ['deck' => 'Stack and Queue', 'language' => 'en', 'items' => [
                ['type' => 'definition', 'term' => 'Stack', 'definition' => 'Last in, first out', 'slide' => 3],
            ]],
        ]);
    }

    private function startPlay(string $map = 'science_lab'): Play
    {
        $response = $this->actingAs($this->user)->post("/decks/{$this->deck->id}/play", ['map' => $map]);
        $play = Play::latest('id')->firstOrFail();
        $response->assertRedirect("/play/{$play->id}");

        return $play;
    }

    public function test_the_whole_game_ends_up_in_the_history(): void
    {
        $play = $this->startPlay();
        $this->assertSame(Play::PLAYING, $play->status);
        $this->assertSame(48, strlen($play->token));

        $this->assertSame('science_lab', $play->map);
        $this->get("/play/{$play->id}")->assertOk()
            ->assertViewHas('gameUrl', fn (string $url) => str_ends_with($url, 'game/index.html?play='.$play->token.'&map=science_lab&lang=en'));

        // the game, with only the token
        $this->getJson("/api/plays/{$play->token}")
            ->assertOk()
            ->assertJsonPath('deck', 'Stack and Queue')
            ->assertJsonPath('items.0.term', 'Stack')
            ->assertJsonPath('player', 'Siti')
            ->assertJsonPath('map', 'science_lab');

        $this->travel(2)->minutes();
        $this->postJson("/api/plays/{$play->token}/finish", [
            'correct' => 9, 'total' => 10,
            'results' => [
                ['room' => 'Library', 'mode' => 'term_match', 'correct' => 4, 'total' => 4],
                ['room' => 'Exam Hall', 'mode' => 'boss', 'correct' => 5, 'total' => 6],
            ],
        ])->assertOk()->assertJsonPath('stars', 3)->assertJsonPath('history_url', route('history.show', $play));

        $play->refresh();
        $this->assertSame(Play::FINISHED, $play->status);
        $this->assertSame(90, $play->percent());
        $this->assertNotNull($play->finished_at);

        $this->get('/history')->assertOk()->assertSee('Stack and Queue')->assertSee('9/10');
        $this->get("/history/{$play->id}")->assertOk()->assertSee('Term Match')->assertSee('Boss Fight')
            ->assertSee('Orbital Research Station');
        $this->get("/play/{$play->id}")->assertRedirect("/history/{$play->id}");
        $this->get('/')->assertSee('Stack and Queue');

        // a token works once
        $this->getJson("/api/plays/{$play->token}")->assertStatus(410);
        $this->postJson("/api/plays/{$play->token}/finish", ['correct' => 10, 'total' => 10, 'results' => []])->assertStatus(409);
    }

    public function test_a_game_left_halfway_carries_on(): void
    {
        $play = $this->startPlay();
        $progress = [
            'done' => ['12,7', '30,4'],
            'results' => [['room' => 'Library', 'mode' => 'mcq', 'correct' => 2, 'total' => 3, 'missed' => [['text' => 'Stack?', 'slide' => 3]]]],
            'used' => ['def:stack'],
            'modes' => ['mcq'],
            'cell' => [14, 8],
        ];
        $this->postJson("/api/plays/{$play->token}/progress", $progress)->assertOk();

        // the game opened again gets it back
        $this->getJson("/api/plays/{$play->token}")->assertOk()
            ->assertJsonPath('progress.done', ['12,7', '30,4'])
            ->assertJsonPath('progress.cell', [14, 8]);
        // the website offers to carry on
        $this->get('/')->assertOk()->assertSee(__('app.resume.title'))->assertSee(route('plays.show', $play));
        $this->get("/decks/{$this->deck->id}")->assertOk()->assertSee(route('plays.show', $play));

        // bad state is turned away
        $this->postJson("/api/plays/{$play->token}/progress", ['done' => ['x'], 'results' => [], 'used' => [], 'modes' => ['dance'], 'cell' => [1]])
            ->assertUnprocessable()->assertJsonValidationErrors(['done.0', 'modes.0', 'cell']);

        // finishing clears it and the offer goes away
        $this->travel(2)->minutes();
        $this->postJson("/api/plays/{$play->token}/finish", ['correct' => 2, 'total' => 3, 'results' => $progress['results']])->assertOk();
        $this->assertNull($play->fresh()->progress);
        $this->get('/')->assertDontSee(__('app.resume.title'));
        $this->postJson("/api/plays/{$play->token}/progress", $progress)->assertStatus(409);
    }

    public function test_the_player_picks_a_map_before_playing(): void
    {
        $this->actingAs($this->user)->get("/decks/{$this->deck->id}/play")
            ->assertOk()
            ->assertSee('Computer Science Building')
            ->assertSee('Orbital Research Station')
            ->assertSee('img/maps/science_lab.jpg');

        $this->post("/decks/{$this->deck->id}/play", ['map' => 'moon_base'])->assertSessionHasErrors('map');
        $this->post("/decks/{$this->deck->id}/play", [])->assertSessionHasErrors('map');
        $this->assertSame(0, Play::count());

        // the map played last time is picked already
        $this->startPlay('science_lab');
        $this->get("/decks/{$this->deck->id}/play")->assertViewHas('chosen', 'science_lab');
    }

    public function test_a_map_that_was_taken_away_falls_back_to_the_default(): void
    {
        $play = $this->deck->plays()->create(['user_id' => $this->user->id, 'map' => 'old_map', 'status' => Play::PLAYING]);

        $this->assertSame(__('app.maps.cs_building.name'), $play->mapName());
        $this->actingAs($this->user)->get("/decks/{$this->deck->id}/play")->assertOk()->assertViewHas('chosen', 'cs_building');
    }

    public function test_save_and_play_goes_to_the_map_choice(): void
    {
        $this->deck->update(['slides' => [['number' => 1, 'title' => 'Stack', 'lines' => ['Stack: last in, first out'], 'notes' => '']]]);

        $this->actingAs($this->user)->put("/decks/{$this->deck->id}", [
            'title' => 'Stack', 'action' => 'play',
            'definitions' => [['term' => 'Stack', 'definition' => 'last in, first out', 'slide' => 1]],
        ])->assertRedirect("/decks/{$this->deck->id}/play");
    }

    public function test_unfinished_games_are_not_in_the_history(): void
    {
        $play = $this->startPlay();

        $this->get('/history')->assertOk()->assertDontSee('Stack and Queue');
        $this->get("/history/{$play->id}")->assertNotFound();
    }

    public function test_the_result_is_validated(): void
    {
        $play = $this->startPlay();

        $this->postJson("/api/plays/{$play->token}/finish", ['correct' => 5, 'total' => 3, 'results' => [['room' => 'X', 'mode' => 'chess']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['total', 'results.0.mode', 'results.0.correct']);
        $this->getJson('/api/plays/not-a-token')->assertNotFound();

        // a row can't score more than it asked, and the numbers stay small
        $this->postJson("/api/plays/{$play->token}/finish", ['correct' => 1, 'total' => 1, 'results' => [
            ['room' => 'Library', 'mode' => 'mcq', 'correct' => 5, 'total' => 1],
            ['room' => 'Lab', 'mode' => 'mcq', 'correct' => 1, 'total' => 999999],
        ]])->assertUnprocessable()->assertJsonValidationErrors(['results.0.correct', 'results.1.total']);
        $this->assertSame(Play::PLAYING, $play->refresh()->status);
    }

    public function test_only_the_known_keys_of_a_row_are_saved(): void
    {
        $play = $this->startPlay();
        $this->travel(2)->minutes(); // past the shortest believable game

        $this->postJson("/api/plays/{$play->token}/finish", ['correct' => 3, 'total' => 4, 'results' => [
            ['room' => 'Library', 'mode' => 'mcq', 'correct' => 3, 'total' => 4, 'blob' => str_repeat('x', 1000)],
        ]])->assertOk();

        $this->assertSame([['room' => 'Library', 'mode' => 'mcq', 'correct' => 3, 'total' => 4]], $play->refresh()->results);
    }

    public function test_a_play_is_finished_only_once_even_when_two_requests_race(): void
    {
        $play = $this->startPlay();
        $this->travel(2)->minutes(); // past the shortest believable game
        // a second copy loaded before the first request saved, like a parallel request
        $stale = Play::findOrFail($play->id);

        $this->assertTrue($play->finish(3, 4, [['room' => 'Library', 'mode' => 'mcq', 'correct' => 3, 'total' => 4]]));
        $this->assertFalse($stale->finish(4, 4, []));

        // the first result stays, and the stale copy now shows it
        $play->refresh();
        $this->assertSame(3, $play->correct);
        $this->assertSame('Library', $play->results[0]['room']);
        $this->assertSame(3, $stale->correct);
        $this->assertTrue($stale->isFinished());

        $this->postJson("/api/plays/{$play->token}/finish", ['correct' => 4, 'total' => 4, 'results' => []])->assertStatus(409);
        $this->assertSame(3, $play->refresh()->correct);
    }

    public function test_the_endpoint_gives_409_when_another_request_finished_first(): void
    {
        $play = $this->startPlay();
        $this->travel(2)->minutes(); // past the shortest believable game
        // right after the route loads the play (still "playing"), another request finishes it
        $done = false;
        Play::retrieved(function (Play $loaded) use (&$done) {
            if (! $done) {
                $done = true;
                Play::query()->whereKey($loaded->id)->toBase()->update(['status' => Play::FINISHED, 'correct' => 1, 'total' => 4]);
            }
        });

        $this->postJson("/api/plays/{$play->token}/finish", ['correct' => 4, 'total' => 4, 'results' => []])->assertStatus(409);
        $this->assertSame(1, $play->refresh()->correct);
    }

    public function test_an_abandoned_game_cannot_be_loaded_or_finished(): void
    {
        $play = $this->startPlay();
        $this->travel(Play::OPEN_HOURS - 1)->hours();
        $this->getJson("/api/plays/{$play->token}")->assertOk();

        $this->travel(2)->hours();
        $this->getJson("/api/plays/{$play->token}")->assertStatus(410);

        // the page of that game sends the player back to the deck, with a message
        $this->get("/play/{$play->id}")->assertRedirect("/decks/{$this->deck->id}")
            ->assertSessionHas('status', __('app.play.expired'));

        $this->travel(Play::FINISH_GRACE_HOURS)->hours();
        $this->postJson("/api/plays/{$play->token}/finish", ['correct' => 1, 'total' => 1, 'results' => []])->assertStatus(410);
        $this->assertSame(Play::PLAYING, $play->refresh()->status);
    }

    public function test_a_saved_game_stays_open_for_days_after_its_last_save(): void
    {
        $play = $this->startPlay();
        $progress = ['done' => ['12,7'], 'results' => [], 'used' => [], 'modes' => ['mcq'], 'cell' => [14, 8]];
        $this->postJson("/api/plays/{$play->token}/progress", $progress)->assertOk();

        // the next day, well past OPEN_HOURS: still offered and still loads
        $this->travel(Play::OPEN_HOURS + 24)->hours();
        $this->getJson("/api/plays/{$play->token}")->assertOk()->assertJsonPath('progress.done', ['12,7']);
        $this->assertSame(1, $this->user->plays()->inProgress()->count());

        // saving again starts the days over
        $this->postJson("/api/plays/{$play->token}/progress", $progress)->assertOk();
        $this->travel(Play::SAVED_OPEN_DAYS)->days();
        $this->travel(-1)->hours();
        $this->getJson("/api/plays/{$play->token}")->assertOk();

        // left too long after the last save: gone from "Continue" and refused
        $this->travel(2)->hours();
        $this->assertSame(0, $this->user->plays()->inProgress()->count());
        $this->getJson("/api/plays/{$play->token}")->assertStatus(410);
        $this->travel(Play::FINISH_GRACE_HOURS)->hours();
        $this->postJson("/api/plays/{$play->token}/progress", $progress)->assertStatus(410);
    }

    public function test_a_game_loaded_just_in_time_can_still_save_its_result(): void
    {
        $play = $this->startPlay();
        $this->travel(Play::OPEN_HOURS - 1)->hours();
        $this->getJson("/api/plays/{$play->token}")->assertOk();

        // played for two hours, past the load limit but within the grace time
        $this->travel(2)->hours();
        $this->postJson("/api/plays/{$play->token}/finish", ['correct' => 1, 'total' => 1, 'results' => []])->assertOk();
        $this->assertSame(Play::FINISHED, $play->refresh()->status);
    }

    public function test_old_rows_with_odd_numbers_show_clamped(): void
    {
        $play = $this->startPlay();
        $play->finish(1, 1, [['room' => 'Library', 'mode' => 'mcq', 'correct' => 999999, 'total' => 1]]);

        $this->get("/history/{$play->id}")->assertOk()->assertSee('1/1')->assertDontSee('999999')->assertSee('width: 100%', false);
    }

    public function test_a_deck_without_items_cannot_be_played(): void
    {
        $this->deck->update(['pack' => ['deck' => 'x', 'items' => []]]);

        $this->actingAs($this->user)->post("/decks/{$this->deck->id}/play", ['map' => 'cs_building'])->assertStatus(409);
        $this->get("/decks/{$this->deck->id}/play")->assertStatus(409);
    }

    public function test_history_belongs_to_its_user_and_can_be_deleted(): void
    {
        $play = $this->startPlay();
        $play->finish(3, 4, []);
        $other = User::factory()->create();

        $this->actingAs($other)->get("/history/{$play->id}")->assertNotFound();
        $this->delete("/history/{$play->id}")->assertNotFound();
        $this->get("/play/{$play->id}")->assertNotFound();

        $this->actingAs($this->user)->delete("/history/{$play->id}")->assertRedirect('/history');
        $this->assertModelMissing($play);
    }

    public function test_stars_follow_the_game_rule(): void
    {
        $this->assertSame(0, Play::starsFor(0, 0));
        $this->assertSame(1, Play::starsFor(5, 10));
        $this->assertSame(2, Play::starsFor(6, 10));
        $this->assertSame(3, Play::starsFor(9, 10));
    }
}
