<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_is_throttled_after_five_failed_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['email' => 'a@example.com', 'password' => 'pogresna'])
                ->assertStatus(401);
        }

        $this->postJson('/api/login', ['email' => 'a@example.com', 'password' => 'pogresna'])
            ->assertStatus(429);
    }

    public function test_failed_logins_do_not_block_forgot_password(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/login', ['email' => 'a@example.com', 'password' => 'pogresna']);
        }

        $this->postJson('/api/forgot-password', ['email' => 'a@example.com'])->assertOk();
    }

    public function test_register_returns_all_password_errors(): void
    {
        $errors = $this->postJson('/api/register', [
            'name'                  => 'Test',
            'email'                 => 'novi@example.com',
            'password'              => '123',
            'password_confirmation' => '456',
            'terms'                 => true,
        ])->assertStatus(422)->json('errors.password');

        $this->assertCount(2, $errors);
    }

    public function test_forgot_password_does_not_reveal_unknown_email(): void
    {
        $this->postJson('/api/forgot-password', ['email' => 'nepostojeci@example.com'])
            ->assertOk()
            ->assertJsonPath('message', 'Ako nalog sa ovom email adresom postoji, poslali smo link za resetovanje lozinke.');
    }

    public function test_full_password_reset_flow(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'korisnik@example.com']);
        $user->createToken('stari');

        $this->postJson('/api/forgot-password', ['email' => 'korisnik@example.com'])->assertOk();

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use (&$token, $user) {
            $token = $n->token;
            // Link u emailu vodi na frontend
            $url = $n->toMail($user)->actionUrl;
            return str_starts_with($url, rtrim(config('frontend.url'), '/') . '/reset-password?token=');
        });

        $this->postJson('/api/reset-password', [
            'token'                 => $token,
            'email'                 => 'korisnik@example.com',
            'password'              => 'novaLozinka123',
            'password_confirmation' => 'novaLozinka123',
        ])->assertOk();

        $user->refresh();
        $this->assertTrue(Hash::check('novaLozinka123', $user->password));
        $this->assertCount(0, $user->tokens, 'Stari API tokeni treba da budu obrisani');
    }

    public function test_reset_with_invalid_token_fails(): void
    {
        User::factory()->create(['email' => 'korisnik@example.com']);

        $this->postJson('/api/reset-password', [
            'token'                 => 'pogresan-token',
            'email'                 => 'korisnik@example.com',
            'password'              => 'novaLozinka123',
            'password_confirmation' => 'novaLozinka123',
        ])->assertStatus(422);
    }
}
