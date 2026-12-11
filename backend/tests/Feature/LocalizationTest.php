<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AdApproved;
use App\Notifications\AdRejected;
use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    private function en(): array
    {
        return ['Accept-Language' => 'en'];
    }

    public function test_messages_are_serbian_by_default_and_english_on_request(): void
    {
        $credentials = ['email' => 'nema@nema.rs', 'password' => 'pogresna1'];

        $this->postJson('/api/login', $credentials)
            ->assertStatus(401)->assertJsonPath('message', 'Uneseni podaci nisu ispravni.');

        $this->postJson('/api/login', $credentials, $this->en())
            ->assertStatus(401)->assertJsonPath('message', 'The credentials you entered are incorrect.');

        // Nepoznat jezik → srpski
        $this->postJson('/api/login', $credentials, ['Accept-Language' => 'de-DE,de;q=0.9'])
            ->assertStatus(401)->assertJsonPath('message', 'Uneseni podaci nisu ispravni.');
    }

    public function test_validation_and_error_responses_follow_the_language(): void
    {
        $this->postJson('/api/register', [], $this->en())
            ->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'Full name is required.')
            ->assertJsonPath('errors.terms.0', 'You must accept the Terms of Service and the Privacy Policy.');

        // Laravel-ove poruke validacije (bez sopstvene poruke) su na engleskom
        $this->actingAs(User::factory()->create())->putJson('/api/user/locale', [], $this->en())
            ->assertStatus(422)->assertJsonPath('errors.locale.0', 'The locale field is required.');
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/ads/999999/public', $this->en())
            ->assertNotFound()->assertJsonPath('message', 'Resource not found.');
        $this->getJson('/api/user', $this->en())
            ->assertUnauthorized()->assertJsonPath('message', 'You are not logged in.');
    }

    public function test_pricing_errors_with_placeholders_are_translated(): void
    {
        $owner = User::factory()->create();
        $ad = $this->makeAd($owner, ['min_guests' => 30]);

        $this->actingAs($owner)->putJson("/api/ads/{$ad->id}", [
            'type' => 'venue', 'title' => 'Sala', 'capacity' => 200, 'min_guests' => 30,
            'pricing_rules' => [
                ['price' => 100, 'price_type' => 'per_guest', 'guest_min' => 20, 'guest_max' => 50],
                ['price' => 90, 'price_type' => 'per_guest', 'guest_min' => 50, 'guest_max' => 100],
            ],
        ], $this->en())
            ->assertStatus(422)
            ->assertJsonPath('errors', fn ($errors) => in_array(
                'The minimum number of guests cannot be less than 30 (the listing\'s minimum).',
                $errors['pricing_rules.0.guest_min'],
            ) && in_array(
                'The range 50–100 overlaps another price in the same section.',
                $errors['pricing_rules.1.guest_min'],
            ));
    }

    public function test_plan_labels_are_translated(): void
    {
        $this->getJson('/api/plans', $this->en())->assertOk()->assertJsonPath('plans.0.label', '1 month');
        $this->getJson('/api/plans')->assertOk()->assertJsonPath('plans.0.label', '1 mesec');
    }

    public function test_register_stores_language_and_sends_verification_in_it(): void
    {
        Notification::fake();

        $this->postJson('/api/register', [
            'name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'lozinka123',
            'password_confirmation' => 'lozinka123', 'terms' => true,
        ], $this->en())
            ->assertCreated()
            ->assertJsonPath('message', 'Registration successful. Please verify your email address.');

        $user = User::where('email', 'ana@example.com')->first();
        $this->assertSame('en', $user->locale);
        Notification::assertSentTo($user, VerifyEmail::class,
            fn ($notification, $channels, $notifiable, $locale) => $locale === 'en');
    }

    public function test_password_reset_email_uses_the_language_of_the_request(): void
    {
        Notification::fake();
        $user = User::factory()->create(['locale' => 'sr']);

        $this->postJson('/api/forgot-password', ['email' => $user->email], $this->en())->assertOk();

        Notification::assertSentTo($user, ResetPassword::class,
            fn ($notification, $channels, $notifiable, $locale) => $locale === 'en');
    }

    public function test_login_and_locale_endpoint_remember_the_language(): void
    {
        $user = User::factory()->create(['password' => 'lozinka123', 'locale' => 'sr']);

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'lozinka123'], $this->en())
            ->assertOk()->assertJsonPath('user.locale', 'en');
        $this->assertSame('en', $user->refresh()->locale);

        $this->actingAs($user)->putJson('/api/user/locale', ['locale' => 'sr'])
            ->assertOk()->assertJsonPath('locale', 'sr');
        $this->assertSame('sr', $user->fresh()->locale);

        $this->actingAs($user)->putJson('/api/user/locale', ['locale' => 'de'])
            ->assertStatus(422)->assertJsonValidationErrors('locale');
        $this->assertSame('sr', $user->fresh()->locale);
    }

    public function test_moderation_emails_use_the_owner_language_not_the_admin_one(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['locale' => 'en']);
        $approved = $this->makeAd($owner, ['status' => 'pending']);
        $rejected = $this->makeAd($owner, ['status' => 'pending']);

        // Administrator radi na srpskom (bez zaglavlja)
        $this->actingAs($this->admin())->postJson("/api/admin/ads/{$approved->id}/approve")->assertOk();
        $this->postJson("/api/admin/ads/{$rejected->id}/reject", ['reason' => 'Nema slika'])->assertOk();

        Notification::assertSentTo($owner, AdApproved::class,
            fn ($notification, $channels, $notifiable, $locale) => $locale === 'en');
        Notification::assertSentTo($owner, AdRejected::class,
            fn ($notification, $channels, $notifiable, $locale) => $locale === 'en');
    }

    public function test_approval_email_renders_in_english(): void
    {
        $owner = User::factory()->create(['name' => 'Ana', 'locale' => 'en']);
        $ad = $this->makeAd($owner, ['title' => 'Sala Lipa']);

        app()->setLocale('en');
        $mail = (new AdApproved($ad))->toMail($owner);

        $this->assertSame('Your listing has been approved', $mail->subject);
        $this->assertSame('Hello, Ana!', $mail->greeting);
        $this->assertSame('Your listing "Sala Lipa" has been approved.', $mail->introLines[0]);
        $this->assertSame('View listing', $mail->actionText);
    }
}
