<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

/** Log in with Google, with Google itself faked. */
class GoogleLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'test-id', 'services.google.client_secret' => 'test-secret']);
    }

    private function googleReturns(string $id, string $email, string $name = 'Budi Santoso', ?bool $verified = true): void
    {
        // the raw answer from Google; a null $verified leaves the claim out altogether
        $raw = ['sub' => $id, 'email' => $email] + ($verified === null ? [] : ['email_verified' => $verified]);
        $google = (new GoogleUser)->setRaw($raw)->map([
            'id' => $id, 'email' => $email, 'name' => $name, 'avatar' => 'https://lh3.example/photo.jpg',
        ]);
        $driver = Mockery::mock(\Laravel\Socialite\Two\GoogleProvider::class);
        $driver->shouldReceive('redirectUrl')->andReturnSelf();
        $driver->shouldReceive('user')->andReturn($google);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
    }

    public function test_the_button_shows_only_when_google_is_set_up(): void
    {
        $this->get('/login')->assertSee('Continue with Google')->assertSee('/auth/google');

        config(['services.google.client_id' => null]);
        $this->get('/login')->assertDontSee('Continue with Google');
        $this->get('/auth/google')->assertNotFound();
    }

    public function test_google_is_sent_back_to_this_sites_own_callback(): void
    {
        config(['app.url' => 'slidequest.up.railway.app']); // a host without https:// must not break it

        $response = $this->get('/auth/google');

        $response->assertRedirect();
        $this->assertStringStartsWith('https://accounts.google.com/', $response->headers->get('Location'));
        $this->assertStringContainsString('redirect_uri='.urlencode(route('google.callback')), $response->headers->get('Location'));
    }

    public function test_a_new_google_user_gets_an_account_and_a_profile(): void
    {
        $this->googleReturns('g-123', 'Budi.S@Gmail.com');

        $this->get('/auth/google/callback?code=x&state=y')->assertRedirect('/');

        $user = User::where('google_id', 'g-123')->firstOrFail();
        $this->assertSame('budi.s@gmail.com', $user->email);
        $this->assertSame('budi.s', $user->username);
        $this->assertSame('Budi Santoso', $user->name);
        $this->assertSame('https://lh3.example/photo.jpg', $user->avatar);
        $this->assertFalse($user->hasPassword());
        $this->assertNotNull($user->profile);
        $this->assertAuthenticatedAs($user);
    }

    public function test_an_existing_account_with_the_same_email_is_linked_not_copied(): void
    {
        $user = User::factory()->create(['email' => 'siti@gmail.com', 'username' => 'siti']);
        $this->googleReturns('g-456', 'siti@gmail.com');

        $this->get('/auth/google/callback?code=x&state=y')->assertRedirect('/');

        $this->assertSame(1, User::count());
        $this->assertSame('g-456', $user->refresh()->google_id);
        $this->assertTrue($user->hasPassword()); // a verified account keeps its password
        $this->assertAuthenticatedAs($user);
    }

    public function test_an_unverified_account_with_the_same_email_loses_its_password_when_linked(): void
    {
        // someone else registered the address first, with a password they know
        $this->post('/register', [
            'name' => 'Not Siti', 'username' => 'notsiti', 'email' => 'siti@gmail.com',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ]);
        $this->post('/logout');
        $user = User::where('email', 'siti@gmail.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $oldToken = $user->remember_token;

        $this->googleReturns('g-456', 'siti@gmail.com');
        $this->get('/auth/google/callback?code=x&state=y')->assertRedirect('/');

        $user->refresh();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('g-456', $user->google_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertFalse($user->hasPassword());
        $this->assertNotSame($oldToken, $user->remember_token);

        $this->post('/logout');
        $this->post('/login', ['login' => 'notsiti', 'password' => 'rahasia123'])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_an_account_tied_to_another_google_account_loses_its_password_when_linked(): void
    {
        // set up by someone else's Google account, given a password, then moved to this
        // address while the old code still kept it marked verified
        $user = User::factory()->create([
            'username' => 'notsiti', 'email' => 'siti@gmail.com', 'password' => 'rahasia123',
            'google_id' => 'g-other', 'email_verified_at' => now(),
        ]);

        $this->googleReturns('g-456', 'siti@gmail.com');
        $this->get('/auth/google/callback?code=x&state=y')->assertRedirect('/');

        $user->refresh();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('g-456', $user->google_id);
        $this->assertFalse($user->hasPassword());
    }

    public function test_linking_an_unverified_account_ends_its_other_sessions(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'siti@gmail.com']);
        $other = User::factory()->create();
        DB::table('sessions')->insert([
            ['id' => 'theirs', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'someone-else', 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()],
        ]);
        config(['session.driver' => 'database']);
        $this->googleReturns('g-456', 'siti@gmail.com');

        $this->get('/auth/google/callback?code=x&state=y')->assertRedirect('/');

        $this->assertDatabaseMissing('sessions', ['id' => 'theirs']);
        $this->assertDatabaseHas('sessions', ['id' => 'someone-else']);
    }

    public function test_an_unverified_google_email_is_not_linked_or_used(): void
    {
        $user = User::factory()->create(['email' => 'siti@gmail.com']);

        foreach ([false, null] as $verified) {
            $this->googleReturns('g-456', 'siti@gmail.com', verified: $verified);
            $this->get('/auth/google/callback?code=x&state=y')
                ->assertRedirect('/login')
                ->assertSessionHasErrors('login');
        }

        $this->assertGuest();
        $this->assertNull($user->refresh()->google_id);
        $this->assertTrue($user->hasPassword());
        $this->assertSame(1, User::count());
    }

    public function test_usernames_from_google_do_not_clash(): void
    {
        User::factory()->create(['username' => 'budi']);
        $this->googleReturns('g-789', 'budi@gmail.com');

        $this->get('/auth/google/callback?code=x&state=y');

        $this->assertSame('budi2', User::where('google_id', 'g-789')->value('username'));
    }

    public function test_cancelling_at_google_goes_back_to_the_login_page(): void
    {
        $this->get('/auth/google/callback?error=access_denied')
            ->assertRedirect('/login')
            ->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_a_google_only_account_can_set_a_password_without_an_old_one(): void
    {
        $this->googleReturns('g-123', 'budi@gmail.com');
        $this->get('/auth/google/callback?code=x&state=y');
        $user = User::where('google_id', 'g-123')->firstOrFail();

        $this->get('/profile')->assertSee('Set a password')->assertDontSee('Current password');
        $this->put('/profile/password', ['password' => 'rahasia123', 'password_confirmation' => 'rahasia123'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($user->refresh()->hasPassword());
        $this->post('/logout');
        $this->post('/login', ['login' => 'budi', 'password' => 'rahasia123'])->assertRedirect('/');
    }

    public function test_a_google_only_account_cannot_log_in_with_an_empty_password(): void
    {
        $this->googleReturns('g-123', 'budi@gmail.com');
        $this->get('/auth/google/callback?code=x&state=y');
        $this->post('/logout');

        $this->post('/login', ['login' => 'budi', 'password' => 'anything'])->assertSessionHasErrors('login');
        $this->assertGuest();
    }
}
