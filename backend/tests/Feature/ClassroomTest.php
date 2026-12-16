<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\Deck;
use App\Models\Play;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A lecturer makes a class and gives it a deck; students join, play, and the lecturer sees the scores. */
class ClassroomTest extends TestCase
{
    use RefreshDatabase;

    private User $lecturer;

    private User $student;

    private Deck $deck;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lecturer = User::factory()->create(['name' => 'Bu Rina']);
        $this->student = User::factory()->create(['name' => 'Andi']);
        $this->deck = $this->lecturer->decks()->create([
            'title' => 'Laravel Routing', 'original_name' => 'r.pptx', 'file_path' => 'decks/r.pptx', 'status' => Deck::READY,
            'pack' => ['deck' => 'Laravel Routing', 'items' => [['type' => 'definition', 'term' => 'Route', 'definition' => 'URL to code', 'slide' => 1]]],
        ]);
    }

    private function makeClass(): Classroom
    {
        $this->actingAs($this->lecturer)->post('/classes', ['name' => 'Web A'])->assertRedirect();
        $classroom = Classroom::firstOrFail();
        $this->actingAs($this->lecturer)->post("/classes/{$classroom->id}/decks", ['deck_id' => $this->deck->id])->assertRedirect();

        return $classroom;
    }

    public function test_the_whole_class_flow(): void
    {
        $classroom = $this->makeClass();
        $this->assertSame($this->lecturer->id, $classroom->user_id);
        $this->assertSame(6, strlen($classroom->code));
        $this->assertTrue($classroom->decks()->whereKey($this->deck->id)->exists());

        // before joining the student cannot see the class or play its deck
        $this->actingAs($this->student)->get("/classes/{$classroom->id}")->assertForbidden();
        $this->actingAs($this->student)->get("/decks/{$this->deck->id}/play")->assertNotFound();

        // join with the code, typed in lower case
        $this->actingAs($this->student)->post('/classes/join', ['code' => strtolower($classroom->code)])
            ->assertRedirect("/classes/{$classroom->id}");
        $this->actingAs($this->student)->get("/classes/{$classroom->id}")->assertOk()
            ->assertSee('Laravel Routing')->assertSee(__('app.classes.not_played'));
        $this->actingAs($this->student)->get("/decks/{$this->deck->id}/play")->assertOk();

        // the student plays twice; the lecturer sees the best game
        foreach ([[3, 10], [8, 10]] as [$correct, $total]) {
            $play = $this->deck->plays()->create(['user_id' => $this->student->id, 'map' => 'cs_building', 'status' => Play::PLAYING]);
            $play->finish($correct, $total, []);
        }
        $this->actingAs($this->lecturer)->get("/classes/{$classroom->id}")->assertOk()
            ->assertSee('Andi')->assertSee('80%')->assertDontSee('30%');
        $csv = $this->actingAs($this->lecturer)->get("/classes/{$classroom->id}/export")->assertOk()->streamedContent();
        $this->assertStringContainsString('Laravel Routing', $csv);
        $this->assertStringContainsString('Andi,'.$this->student->username.',80,80', $csv);

        // students cannot manage the class
        $this->actingAs($this->student)->get("/classes/{$classroom->id}/export")->assertForbidden();
        $this->actingAs($this->student)->delete("/classes/{$classroom->id}")->assertForbidden();

        // removed from the class: no more playing its deck
        $this->actingAs($this->lecturer)->delete("/classes/{$classroom->id}/students/{$this->student->id}")->assertRedirect();
        $this->actingAs($this->student)->get("/decks/{$this->deck->id}/play")->assertNotFound();
    }

    public function test_join_by_link_and_bad_codes(): void
    {
        $classroom = $this->makeClass();
        $this->actingAs($this->student)->get("/classes/join/{$classroom->code}")->assertRedirect("/classes/{$classroom->id}");
        $this->assertTrue($classroom->hasStudent($this->student));

        $this->actingAs($this->student)->post('/classes/join', ['code' => 'NOPE99'])->assertSessionHasErrors('code');
        // the lecturer opening their own link is not added as a student
        $this->actingAs($this->lecturer)->get("/classes/join/{$classroom->code}");
        $this->assertFalse($classroom->hasStudent($this->lecturer));

        $this->actingAs($this->student)->post("/classes/{$classroom->id}/leave")->assertRedirect('/classes');
        $this->assertFalse($classroom->hasStudent($this->student));
    }

    public function test_only_own_playable_decks_can_be_added(): void
    {
        $classroom = $this->makeClass();
        $other = $this->student->decks()->create([
            'title' => 'Not yours', 'original_name' => 'x.pptx', 'file_path' => 'decks/x.pptx', 'status' => Deck::READY,
            'pack' => ['items' => [['type' => 'definition', 'term' => 'a', 'definition' => 'b', 'slide' => 1]]],
        ]);
        $empty = $this->lecturer->decks()->create(['title' => 'Empty', 'original_name' => 'e.pptx', 'file_path' => 'decks/e.pptx', 'status' => Deck::READY, 'pack' => ['items' => []]]);

        $this->actingAs($this->lecturer)->post("/classes/{$classroom->id}/decks", ['deck_id' => $other->id])->assertSessionHasErrors('deck_id');
        $this->actingAs($this->lecturer)->post("/classes/{$classroom->id}/decks", ['deck_id' => $empty->id])->assertSessionHasErrors('deck_id');
        $this->actingAs($this->lecturer)->post('/classes', ['name' => ''])->assertSessionHasErrors('name');
        $this->assertSame(1, $classroom->decks()->count());
    }
}
