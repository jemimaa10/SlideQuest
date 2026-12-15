<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_language_switch_is_kept_in_the_session(): void
    {
        $this->get('/login')->assertSee('Log in');

        $this->get('/locale/id')->assertRedirect();
        $this->assertSame('id', session('locale'));
        $this->get('/login')->assertSee('Masuk')->assertSee('Username atau email');

        $this->get('/locale/en');
        $this->get('/login')->assertSee('Username or email');
        $this->get('/locale/fr')->assertNotFound();
    }

    public function test_validation_messages_are_translated(): void
    {
        $this->get('/locale/id');
        $this->post('/register', [])->assertSessionHasErrors(['name' => 'Nama lengkap wajib diisi.']);
    }

    public function test_the_profile_language_is_used_after_login(): void
    {
        $user = User::factory()->create(['username' => 'siti', 'password' => 'rahasia123']);
        $user->profile()->create(['locale' => 'id']);

        $this->post('/login', ['login' => 'siti', 'password' => 'rahasia123']);

        $this->get('/')->assertSee('Halo, '.$user->name)->assertSee('Riwayat');
    }
}
