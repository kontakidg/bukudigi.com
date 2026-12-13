<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', $this->payload());

        $this->assertAuthenticated();
        $response->assertRedirect(route('library'));
    }

    public function test_spam_names_are_rejected(): void
    {
        foreach (['* * * $3000 ready: https://x.cc/ * * *', 'Claim at 1win.xyz'] as $name) {
            $this->post('/register', $this->payload(['name' => $name]))->assertSessionHasErrors('name');
        }

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_bots_are_rejected(): void
    {
        foreach ([['website' => 'x'], ['form_ts' => null], ['form_ts' => Crypt::encryptString((string) now()->timestamp)]] as $bot) {
            $this->post('/register', $this->payload($bot))->assertSessionHasErrors('email');
        }

        $this->assertGuest();
    }

    public function test_indonesian_names_with_titles_are_accepted(): void
    {
        $this->post('/register', $this->payload(['name' => "Dr. H. Ma'ruf Al-Amin, S.Kom."]))
            ->assertSessionHasNoErrors();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'form_ts' => Crypt::encryptString((string) (now()->timestamp - 10)),
        ], $overrides);
    }
}
