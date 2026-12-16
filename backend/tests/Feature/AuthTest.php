<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_makes_the_user_and_their_profile_and_logs_in(): void
    {
        $this->post('/register', [
            'name' => 'Budi Santoso',
            'username' => 'Budi_S',
            'email' => 'Budi@Example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertRedirect('/');

        $user = User::where('username', 'budi_s')->firstOrFail();
        $this->assertSame('budi@example.com', $user->email);
        $this->assertNotNull($user->profile);
        $this->assertAuthenticatedAs($user);
    }

    public function test_register_is_validated(): void
    {
        User::factory()->create(['username' => 'taken', 'email' => 'taken@example.com']);

        $this->post('/register', [
            'name' => '',
            'username' => 'taken',
            'email' => 'taken@example.com',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertSessionHasErrors(['name', 'username', 'email', 'password']);

        $this->post('/register', ['name' => 'A', 'username' => 'has space', 'email' => 'x@example.com', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123'])
            ->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_login_works_with_the_username_or_the_email(): void
    {
        $user = User::factory()->create(['username' => 'siti', 'email' => 'siti@example.com', 'password' => 'rahasia123']);

        $this->post('/login', ['login' => 'siti', 'password' => 'rahasia123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        $this->post('/login', ['login' => 'SITI@example.com', 'password' => 'rahasia123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);

        // a phone keyboard that capitalises the first letter must not matter
        $this->post('/logout');
        $this->post('/login', ['login' => 'Siti', 'password' => 'rahasia123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_register_attempts_are_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/register', ['name' => ''])->assertSessionHasErrors('name');
        }
        $this->post('/register', [
            'name' => 'Budi', 'username' => 'budi', 'email' => 'budi@example.com',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ])->assertStatus(429);
        $this->assertSame(0, User::count());
    }

    public function test_game_api_calls_do_not_use_up_the_register_limit(): void
    {
        // a class playing on one network: the game's API calls come from the same IP
        for ($i = 0; $i < 10; $i++) {
            $this->getJson('/api/plays/no-such-token');
        }
        $this->post('/register', [
            'name' => 'Budi', 'username' => 'budi', 'email' => 'budi@example.com',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ])->assertRedirect('/');
        $this->assertSame(1, User::count());
    }

    public function test_changing_the_email_clears_its_verification(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com']);
        $form = ['name' => $user->name, 'username' => $user->username, 'email' => 'old@example.com', 'locale' => 'en'];

        $this->actingAs($user)->put('/profile', $form)->assertSessionHasNoErrors();
        $this->assertNotNull($user->refresh()->email_verified_at, 'same email: still verified');

        $this->put('/profile', ['email' => 'new@example.com'] + $form)->assertSessionHasNoErrors();
        $this->assertSame('new@example.com', $user->refresh()->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_a_wrong_password_is_refused_and_attempts_are_limited(): void
    {
        User::factory()->create(['username' => 'siti', 'password' => 'rahasia123']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['login' => 'siti', 'password' => 'wrong'])->assertSessionHasErrors('login');
        }
        $this->post('/login', ['login' => 'siti', 'password' => 'rahasia123'])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_logged_in_users_skip_the_login_page(): void
    {
        $this->actingAs(User::factory()->create())->get('/login')->assertRedirect('/');
    }

    public function test_profile_and_password_can_be_changed(): void
    {
        $user = User::factory()->create(['password' => 'rahasia123']);

        $this->actingAs($user)->put('/profile', [
            'name' => 'New Name', 'username' => 'newname', 'email' => 'new@example.com',
            'institution' => 'BINUS', 'major' => 'CS', 'bio' => '', 'locale' => 'en',
        ])->assertRedirect('/profile');
        $this->assertSame('newname', $user->refresh()->username);
        $this->assertSame('BINUS', $user->profile->institution);

        $this->put('/profile/password', ['current_password' => 'wrong', 'password' => 'baru12345', 'password_confirmation' => 'baru12345'])
            ->assertSessionHasErrorsIn('password', 'current_password');
        $this->put('/profile/password', ['current_password' => 'rahasia123', 'password' => 'baru12345', 'password_confirmation' => 'baru12345'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(password_verify('baru12345', $user->refresh()->password));
    }
}
