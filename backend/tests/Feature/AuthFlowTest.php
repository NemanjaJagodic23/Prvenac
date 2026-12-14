<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AuthFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_unverified_user_and_sends_email(): void
    {
        Notification::fake();

        $this->postJson('/api/register', [
            'name'                  => 'John Smith',
            'email'                 => 'pera@example.com',
            'password'              => 'password123',
            'password_confirmation' => 'password123',
            'terms'                 => true,
        ])->assertCreated();

        $user = User::where('email', 'pera@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertFalse($user->is_admin);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_registration_cannot_make_user_admin(): void
    {
        $this->postJson('/api/register', [
            'name'                  => 'Hacker',
            'email'                 => 'haker@example.com',
            'password'              => 'password123',
            'password_confirmation' => 'password123',
            'terms'                 => true,
            'is_admin'              => true,
        ])->assertCreated();

        $this->assertFalse(User::where('email', 'haker@example.com')->first()->is_admin);
    }

    public function test_duplicate_email_is_rejected(): void
    {
        User::factory()->create(['email' => 'postoji@example.com']);

        $this->postJson('/api/register', [
            'name'                  => 'Second',
            'email'                 => 'postoji@example.com',
            'password'              => 'password123',
            'password_confirmation' => 'password123',
            'terms'                 => true,
        ])->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_registration_requires_accepting_terms(): void
    {
        Notification::fake();

        foreach ([[], ['terms' => false], ['terms' => '0']] as $extra) {
            $this->postJson('/api/register', [
                'name'                  => 'Without Terms',
                'email'                 => 'bezuslova@example.com',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
            ] + $extra)->assertStatus(422)->assertJsonValidationErrors('terms');
        }

        $this->assertDatabaseMissing('users', ['email' => 'bezuslova@example.com']);
        Notification::assertNothingSent();
    }

    public function test_registration_stores_terms_acceptance_time(): void
    {
        Notification::fake();

        $this->postJson('/api/register', [
            'name'                  => 'With Terms',
            'email'                 => 'uslovi@example.com',
            'password'              => 'password123',
            'password_confirmation' => 'password123',
            'terms'                 => true,
        ])->assertCreated();

        $this->assertNotNull(User::where('email', 'uslovi@example.com')->first()->terms_accepted_at);
    }

    public function test_verification_email_is_queued_and_in_serbian(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create(['name' => 'Mike']);
        app()->setLocale('sr');
        $user->sendEmailVerificationNotification();

        Notification::assertSentTo($user, VerifyEmail::class, function ($notification) use ($user) {
            $this->assertInstanceOf(\Illuminate\Contracts\Queue\ShouldQueue::class, $notification);

            $html = (string) $notification->toMail($user)->render();
            $this->assertStringNotContainsString("having trouble", $html);
            $this->assertStringContainsString('kopirajte link', $html);
            $this->assertStringContainsString('Nađi salu', $html);
            return true;
        });
    }

    public function test_api_tokens_expire(): void
    {
        $this->assertSame(60 * 24 * 30, config('sanctum.expiration'));

        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/user')->assertOk();

        $this->travel(31)->days();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }

    public function test_unverified_user_cannot_log_in(): void
    {
        User::factory()->unverified()->create(['email' => 'nov@example.com', 'password' => 'password123']);

        $this->postJson('/api/login', ['email' => 'nov@example.com', 'password' => 'password123'])
            ->assertForbidden();
    }

    public function test_verified_user_logs_in_and_gets_token(): void
    {
        User::factory()->create(['email' => 'ok@example.com', 'password' => 'password123']);

        $token = $this->postJson('/api/login', ['email' => 'ok@example.com', 'password' => 'password123'])
            ->assertOk()
            ->assertJsonMissingPath('data.user.password')
            ->json('data.token');

        $this->withToken($token)->getJson('/api/user')->assertOk();
    }

    public function test_logout_revokes_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/api/logout')->assertOk();

        $this->assertCount(0, $user->fresh()->tokens);
    }

    public function test_valid_verification_link_verifies_email(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);

        $this->get($url)->assertRedirect(config('frontend.url') . '/login?verified=1');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_verification_link_with_wrong_hash_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1('drugi@example.com'),
        ]);

        $this->get($url)->assertRedirect(config('frontend.url') . '/login?verified=invalid');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_expired_or_tampered_verification_link_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $params = ['id' => $user->id, 'hash' => sha1($user->email)];

        $expired = URL::temporarySignedRoute('verification.verify', now()->subMinute(), $params);
        $this->get($expired)->assertRedirect(config('frontend.url') . '/login?verified=expired');

        $unsigned = route('verification.verify', $params);
        $this->get($unsigned)->assertRedirect(config('frontend.url') . '/login?verified=expired');

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
}
