<?php

namespace Tests\Feature\Auth;

use App\Mail\RegistrationOtpMail;
use App\Mail\WelcomeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    private function sentCode(): string
    {
        return Mail::sent(RegistrationOtpMail::class)->last()->code;
    }

    private function wrongCode(): string
    {
        return $this->sentCode() === '111111' ? '222222' : '111111';
    }

    public function test_account_is_only_created_after_the_emailed_code(): void
    {
        Mail::fake();

        $this->post('/register', $this->payload(['redirect' => '/buku']))->assertRedirect(route('register.verify'));
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->get(route('register.verify'))->assertOk()->assertSee('test@example.com');

        $this->post(route('register.verify.confirm'), ['code' => $this->wrongCode()])->assertSessionHasErrors('code');
        $this->assertDatabaseCount('users', 0);

        $this->post(route('register.verify.confirm'), ['code' => $this->sentCode()])->assertRedirect('/buku');
        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('password', $user->password));
        Mail::assertQueued(WelcomeMail::class, 1);
    }

    public function test_code_expires_and_locks_after_five_wrong_tries(): void
    {
        Mail::fake();
        $this->post('/register', $this->payload());
        foreach (range(1, 5) as $i) {
            $this->post(route('register.verify.confirm'), ['code' => $this->wrongCode()]);
        }
        $this->post(route('register.verify.confirm'), ['code' => $this->sentCode()])->assertSessionHasErrors('code');

        $this->post(route('register.verify.resend'))->assertSessionHasErrors('code');
        $this->travel(61)->seconds();
        $this->post(route('register.verify.resend'))->assertSessionHasNoErrors();
        Mail::assertSent(RegistrationOtpMail::class, 2);

        $this->travel(11)->minutes();
        $this->post(route('register.verify.confirm'), ['code' => $this->sentCode()])->assertSessionHasErrors('code');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_one_address_cannot_be_flooded_with_codes(): void
    {
        Mail::fake();
        foreach (range(1, 7) as $i) {
            $this->post('/register', $this->payload());
        }
        Mail::assertSent(RegistrationOtpMail::class, 5);
    }

    public function test_verification_without_a_pending_registration_returns_to_the_form(): void
    {
        $this->get(route('register.verify'))->assertRedirect(route('register'));
        $this->post(route('register.verify.confirm'), ['code' => '123456'])->assertRedirect(route('register'));
        $this->post(route('register.verify.resend'))->assertRedirect(route('register'));
    }

    public function test_failed_email_shows_an_error_and_creates_nothing(): void
    {
        Mail::shouldReceive('to->send')->andThrow(new \RuntimeException('smtp mati'));
        $this->post('/register', $this->payload())->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 0);
        $this->assertNull(session('registration_otp'));
    }

    public function test_code_email_renders(): void
    {
        $this->assertStringContainsString('482913', (new RegistrationOtpMail('Budi', '482913', 10))->render());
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
