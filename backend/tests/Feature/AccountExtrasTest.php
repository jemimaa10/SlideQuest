<?php

namespace Tests\Feature;

use App\Models\Deck;
use App\Models\User;
use App\Support\MinimalPdf;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Forgot password, upload limits, PDF decks and the admin page. */
class AccountExtrasTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_sends_a_link_that_sets_a_new_password(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'siti@example.com', 'username' => 'siti']);

        $this->get('/login')->assertSee('Forgot password?');
        $this->post('/forgot-password', ['email' => 'siti@example.com'])->assertSessionHas('status');
        // an unknown email gets the same answer
        $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertSessionHas('status');

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });
        $this->get("/reset-password/{$token}?email=siti@example.com")->assertOk()->assertSee('Set a new password');
        $this->post('/reset-password', [
            'token' => $token, 'email' => 'siti@example.com',
            'password' => 'baru12345', 'password_confirmation' => 'baru12345',
        ])->assertRedirect('/login');

        $this->post('/login', ['login' => 'siti', 'password' => 'baru12345'])->assertRedirect('/');
    }

    public function test_uploads_per_day_are_limited(): void
    {
        Storage::fake('local');
        config(['slidequest.daily_upload_limit' => 2]);
        $user = User::factory()->create();
        foreach (range(1, 2) as $n) {
            $user->decks()->create(['title' => "D{$n}", 'original_name' => 'd.pptx', 'file_path' => 'd', 'status' => Deck::READY]);
        }

        $this->actingAs($user)->post('/decks', ['deck' => UploadedFile::fake()->create('more.pptx', 5)])
            ->assertSessionHasErrors(['deck' => "You have reached today's limit of 2 uploads. Try again tomorrow."]);
        $this->assertSame(2, Deck::count());

        $this->travel(1)->days();
        $this->post('/decks', ['deck' => UploadedFile::fake()->createWithContent('more.pptx', 'x')])->assertSessionHasNoErrors();
    }

    public function test_generating_again_is_limited_per_hour(): void
    {
        config(['slidequest.hourly_regenerate_limit' => 1, 'queue.default' => 'null']);
        $user = User::factory()->create();
        $deck = $user->decks()->create(['title' => 'D', 'original_name' => 'd.pptx', 'file_path' => 'd', 'status' => Deck::FAILED]);

        $this->actingAs($user)->post("/decks/{$deck->id}/retry")->assertSessionHasNoErrors();
        $deck->refresh()->update(['status' => Deck::FAILED]);
        $this->post("/decks/{$deck->id}/retry")->assertSessionHasErrors('deck');
    }

    public function test_a_pdf_deck_is_read_page_by_page(): void
    {
        Storage::fake('local');
        $path = tempnam(sys_get_temp_dir(), 'deck').'.pdf';
        MinimalPdf::write($path, [
            ['Stack and Queue', ['Data Structures, Session 5']],
            ['Stack', ['Stack: a collection where the last item added is the first removed (LIFO).', 'Push: adds an item to the top of the stack.']],
            ['Queue', ['Queue: a collection where the first item added is the first removed (FIFO).', 'Enqueue: adds an item to the back of the queue.']],
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)->post('/decks', ['deck' => new UploadedFile($path, 'Stack and Queue.pdf', null, null, true)]);

        $deck = Deck::firstOrFail();
        $this->assertSame(Deck::REVIEW, $deck->status);
        $this->assertCount(3, $deck->slides);
        $this->assertSame('Stack', $deck->slides[1]['title']);
        $this->assertContains('Stack', array_column($deck->itemsOfType('definition'), 'term'));
    }

    public function test_only_admins_see_the_admin_page(): void
    {
        $user = User::factory()->create(['email' => 'boss@example.com']);

        $this->actingAs($user)->get('/admin')->assertForbidden();
        $this->artisan('slidequest:admin', ['login' => 'boss@example.com'])->assertSuccessful();
        $this->actingAs($user->refresh())->get('/admin')->assertOk()->assertSee('AI decks today');
        $this->get('/')->assertSee(route('admin'));

        $this->artisan('slidequest:admin', ['login' => 'boss@example.com', '--remove' => true])->assertSuccessful();
        $this->assertFalse($user->refresh()->is_admin);
        $this->artisan('slidequest:admin', ['login' => 'ghost'])->assertFailed();
    }
}
