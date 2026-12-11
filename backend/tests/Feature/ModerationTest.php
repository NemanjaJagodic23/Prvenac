<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Notifications\AdApproved;
use App\Notifications\AdRejected;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ModerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_approves_ad(): void
    {
        $admin = $this->admin();
        $ad = $this->makeAd(null, ['status' => Ad::STATUS_PENDING]);

        $this->actingAs($admin)->postJson("/api/admin/ads/{$ad->id}/approve")
            ->assertOk()->assertJsonPath('ad.status', 'approved');

        $ad->refresh();
        $this->assertSame(Ad::STATUS_APPROVED, $ad->status);
        $this->assertSame($admin->id, $ad->moderated_by);
        $this->assertNotNull($ad->moderated_at);
    }

    public function test_admin_rejects_ad_with_reason(): void
    {
        $ad = $this->makeAd(null, ['status' => Ad::STATUS_PENDING]);

        $this->actingAs($this->admin())->postJson("/api/admin/ads/{$ad->id}/reject", ['reason' => 'Nema slika'])
            ->assertOk();

        $ad->refresh();
        $this->assertSame(Ad::STATUS_REJECTED, $ad->status);
        $this->assertSame('Nema slika', $ad->rejection_reason);
    }

    public function test_reject_requires_reason(): void
    {
        $ad = $this->makeAd(null, ['status' => Ad::STATUS_PENDING]);

        $this->actingAs($this->admin())->postJson("/api/admin/ads/{$ad->id}/reject", [])
            ->assertStatus(422)->assertJsonValidationErrors('reason');

        $this->assertSame(Ad::STATUS_PENDING, $ad->fresh()->status);
    }

    public function test_approving_clears_previous_rejection_reason(): void
    {
        $ad = $this->makeAd(null, ['status' => Ad::STATUS_REJECTED, 'rejection_reason' => 'Staro']);

        $this->actingAs($this->admin())->postJson("/api/admin/ads/{$ad->id}/approve")->assertOk();

        $this->assertNull($ad->fresh()->rejection_reason);
    }

    public function test_queue_shows_pending_by_default_with_counts(): void
    {
        $this->makeAd(null, ['title' => 'Čeka', 'status' => Ad::STATUS_PENDING]);
        $this->makeAd(null, ['title' => 'Odobren']);
        $this->makeAd(null, ['title' => 'Odbijen', 'status' => Ad::STATUS_REJECTED]);

        $response = $this->actingAs($this->admin())->getJson('/api/admin/moderation')->assertOk();

        $this->assertSame(['Čeka'], collect($response->json('ads'))->pluck('title')->all());
        $response->assertJsonPath('counts', ['pending' => 1, 'approved' => 1, 'rejected' => 1]);
    }

    public function test_owner_gets_email_when_ad_is_approved(): void
    {
        Notification::fake();
        $ad = $this->makeAd(null, ['status' => Ad::STATUS_PENDING]);

        $this->actingAs($this->admin())->postJson("/api/admin/ads/{$ad->id}/approve")->assertOk();

        Notification::assertSentTo($ad->user, AdApproved::class, function (AdApproved $n) use ($ad) {
            $mail = $n->toMail($ad->user);
            return $mail->subject === 'Vaš oglas je odobren'
                && str_contains($mail->actionUrl, "/oglas/{$ad->id}");
        });
    }

    public function test_owner_gets_email_with_reason_when_ad_is_rejected(): void
    {
        Notification::fake();
        $ad = $this->makeAd(null, ['status' => Ad::STATUS_PENDING]);

        $this->actingAs($this->admin())->postJson("/api/admin/ads/{$ad->id}/reject", ['reason' => 'Nema slika'])->assertOk();

        Notification::assertSentTo($ad->user, AdRejected::class, function (AdRejected $n) use ($ad) {
            $mail = $n->toMail($ad->user);
            return in_array('Razlog: Nema slika', $mail->introLines, true)
                && str_contains($mail->actionUrl, "/ads/{$ad->id}/edit");
        });
    }

    public function test_reject_reason_message_is_in_serbian(): void
    {
        $ad = $this->makeAd(null, ['status' => Ad::STATUS_PENDING]);

        $this->actingAs($this->admin())->postJson("/api/admin/ads/{$ad->id}/reject", [])
            ->assertStatus(422)
            ->assertJsonPath('errors.reason.0', 'Razlog odbijanja je obavezan.');
    }

    public function test_queue_shows_payment_info(): void
    {
        $this->makeAd(null, [
            'status'          => Ad::STATUS_PENDING,
            'paid_until'      => now()->addMonth(),
            'sponsored_until' => now()->addMonth(),
        ]);

        $this->actingAs($this->admin())->getJson('/api/admin/moderation')
            ->assertOk()
            ->assertJsonPath('ads.0.is_paid', true)
            ->assertJsonPath('ads.0.is_sponsored', true);
    }

    public function test_queue_search(): void
    {
        $this->makeAd(null, ['title' => 'Sala Kristal', 'status' => Ad::STATUS_PENDING]);
        $this->makeAd(null, ['title' => 'Bend Zvezda', 'status' => Ad::STATUS_PENDING]);

        $titles = collect($this->actingAs($this->admin())->getJson('/api/admin/moderation?search=Kristal')->json('ads'))
            ->pluck('title')->all();

        $this->assertSame(['Sala Kristal'], $titles);
    }
}
