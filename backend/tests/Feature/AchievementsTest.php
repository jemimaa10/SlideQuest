<?php

namespace Tests\Feature;

use App\Models\Deck;
use App\Models\Play;
use App\Models\User;
use App\Support\Achievements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Badges come from the games played; the result page shows the ones a game just earned. */
class AchievementsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Deck $deck;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->deck = $this->user->decks()->create([
            'title' => 'Stack', 'original_name' => 's.pptx', 'file_path' => 'decks/s.pptx', 'status' => Deck::READY,
            'pack' => ['deck' => 'Stack', 'items' => [['type' => 'definition', 'term' => 'Stack', 'definition' => 'LIFO', 'slide' => 1]]],
        ]);
    }

    private function play(int $correct, int $total, string $map = 'cs_building', int $minutes = 10): Play
    {
        $play = $this->deck->plays()->create(['user_id' => $this->user->id, 'map' => $map, 'status' => Play::PLAYING]);
        $this->travel($minutes)->minutes();
        $play->finish($correct, $total, []);

        return $play;
    }

    public function test_badges_follow_the_games(): void
    {
        $this->assertSame([], Achievements::earned($this->user));

        $this->play(5, 10);
        $this->assertSame(['first_game'], Achievements::earned($this->user));
        $this->play(5, 10, 'library');

        $perfect = $this->play(10, 10, 'science_lab', 3);
        $earned = Achievements::earned($this->user);
        foreach (['three_stars', 'perfect', 'speedy', 'explorer'] as $key) {
            $this->assertContains($key, $earned);
        }
        $this->assertNotContains('marathon', $earned);

        // the result page shows what that game earned, not what was there already
        $new = array_column(Achievements::newWith($perfect), 'key');
        $this->assertContains('perfect', $new);
        $this->assertNotContains('first_game', $new);
        $this->actingAs($this->user)->get("/history/{$perfect->id}")->assertOk()->assertSee(__('app.badges.perfect.0'));

        // the profile lists every badge
        $this->actingAs($this->user)->get('/profile')->assertOk()
            ->assertSee(__('app.badges.marathon.0'))
            ->assertSee(__('app.badges.intro', ['count' => count($earned), 'all' => count(Achievements::BADGES)]));
    }
}
