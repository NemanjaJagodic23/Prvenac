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
            ->assertOk()->assertJsonPath('data.status', 'approved');

        $ad->refresh();
        $this->assertSame(Ad::STATUS_APPROVED, $ad->status);
        $this->assertSame($admin->id, $ad->moderated_by);
        $this->assertNotNull($ad->moderated_at);
    }

    public function test_admin_rejects_ad_with_reason(): void
    {
        $ad = $this->makeAd(null, ['status' => Ad::STATUS_PENDING]);

        $this->actingAs($this->admin())->postJson("/api/admin/ads/{$ad->id}/reject", ['reason' => 'No images'])
            ->assertOk();

        $ad->refresh();
        $this->assertSame(Ad::STATUS_REJECTED, $ad->status);
        $this->assertSame('No images', $ad->rejection_reason);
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
        $ad = $this->makeAd(null, ['status' => Ad::STATUS_REJECTED, 'rejection_reason' => 'Old']);

        $this->actingAs($this->admin())->postJson("/api/admin/ads/{$ad->id}/approve")->assertOk();

        $this->assertNull($ad->fresh()->rejection_reason);
    }

    public function test_queue_shows_pending_by_default_with_counts(): void
    {
        $this->makeAd(null, ['title' => 'Waiting', 'status' => Ad::STATUS_PENDING]);
        $this->makeAd(null, ['title' => 'Approved']);
        $this->makeAd(null, ['title' => 'Rejected', 'status' => Ad::STATUS_REJECTED]);

        $response = $this->actingAs($this->admin())->getJson('/api/admin/moderation')->assertOk();

        $this->assertSame(['Waiting'], collect($response->json('data'))->pluck('title')->all());
        $response->assertJsonPath('meta.counts', ['pending' => 1, 'approved' => 1, 'rejected' => 1]);
    }

    public function test_owner_gets_email_when_ad_is_approved(): void
    {
        Notification::fake();
        $ad = $this->makeAd(null, ['status' => Ad::STATUS_PENDING]);

        $this->actingAs($this->admin())->postJson("/api/admin/ads/{$ad->id}/approve")->assertOk();

        Notification::assertSentTo($ad->user, AdApproved::class, function (AdApproved $n) use ($ad) {
            $mail = $n->toMail($ad->user);
            return $mail->subject === 'Your listing has been approved'
                && str_contains($mail->actionUrl, "/listing/{$ad->id}");
        });
    }

    public function test_approval_email_for_visible_ad_links_to_public_page(): void
    {
        Notification::fake();
        $ad = $this->makeAd(null, ['status' => Ad::STATUS_PENDING]);

        $this->actingAs($this->admin())->postJson("/api/admin/ads/{$ad->id}/approve")->assertOk();

        Notification::assertSentTo($ad->user, AdApproved::class, function (AdApproved $n) use ($ad) {
            $mail = $n->toMail($ad->user);
            return $mail->actionText === 'View listing'
                && str_ends_with($mail->actionUrl, "/listing/{$ad->id}")
                && in_array('The listing is now publicly visible to all visitors.', $mail->introLines, true);
        });
    }

    public static function notVisibleAfterApproval(): array
    {
        return [
            'not paid' => [null],
            'expired'     => ['2020-01-01 00:00:00'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('notVisibleAfterApproval')]
    public function test_approval_email_for_inactive_ad_links_to_activation(?string $paidUntil): void
    {
        Notification::fake();
        $ad = $this->makeAd(null, ['status' => Ad::STATUS_PENDING, 'paid_until' => $paidUntil]);

        $this->actingAs($this->admin())->postJson("/api/admin/ads/{$ad->id}/approve")->assertOk();

        Notification::assertSentTo($ad->user, AdApproved::class, function (AdApproved $n) use ($ad) {
            $mail = $n->toMail($ad->user);
            return $mail->actionText === 'Activate listing'
                && str_ends_with($mail->actionUrl, "/ads/{$ad->id}/pay")
                && in_array('Your listing has been approved. Activate it to make it publicly visible.', $mail->introLines, true)
                && !in_array('The listing is now publicly visible to all visitors.', $mail->introLines, true);
        });
    }

    public function test_paid_time_is_returned_for_days_spent_waiting_for_reapproval(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::create(2027, 3, 1, 12));
        $owner = \App\Models\User::factory()->create();
        $ad = $this->makeAd($owner, [
            'paid_until'      => '2027-03-11 12:00:00',
            'sponsored_until' => '2027-03-05 12:00:00',
        ]);

        // The owner edits an active ad → pending, the pause starts
        $this->actingAs($owner)->putJson("/api/ads/{$ad->id}", [
            'title' => 'New title', 'type' => 'venue',
            'pricing_rules' => [['label' => 'Standard', 'price' => 1500, 'price_type' => 'flat']],
        ])
            ->assertOk()->assertJsonPath('meta.requires_moderation', true);
        $this->assertNotNull($ad->fresh()->moderation_paused_at);

        // The admin approves after 7 days
        $this->travel(7)->days();
        $this->actingAs($this->admin())->postJson("/api/admin/ads/{$ad->id}/approve")->assertOk();

        $ad->refresh();
        $this->assertSame('2027-03-18 12:00:00', $ad->paid_until->format('Y-m-d H:i:s'));
        $this->assertSame('2027-03-12 12:00:00', $ad->sponsored_until->format('Y-m-d H:i:s'));
        $this->assertNull($ad->moderation_paused_at);
    }

    public function test_rejection_does_not_extend_but_later_approval_covers_whole_wait(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::create(2027, 3, 1, 12));
        $ad = $this->makeAd(null, ['paid_until' => '2027-04-01 12:00:00']);
        app(\App\Services\AdModerationService::class)->sendBackToModeration($ad);

        $this->travel(2)->days();
        $this->actingAs($this->admin())->postJson("/api/admin/ads/{$ad->id}/reject", ['reason' => 'Bad images'])->assertOk();
        $ad->refresh();
        $this->assertSame('2027-04-01 12:00:00', $ad->paid_until->format('Y-m-d H:i:s'), 'Rejection does not extend');
        $this->assertNotNull($ad->moderation_paused_at);

        $this->travel(3)->days();
        $this->actingAs($this->admin())->postJson("/api/admin/ads/{$ad->id}/approve")->assertOk();
        $this->assertSame('2027-04-06 12:00:00', $ad->fresh()->paid_until->format('Y-m-d H:i:s'));
    }

    public function test_inactive_ad_sent_to_moderation_gets_no_extension(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::create(2027, 3, 1, 12));
        $ad = $this->makeAd(null, ['paid_until' => '2027-02-01 12:00:00', 'sponsored_until' => null]);
        app(\App\Services\AdModerationService::class)->sendBackToModeration($ad);
        $this->assertNull($ad->fresh()->moderation_paused_at);

        $this->travel(5)->days();
        $this->actingAs($this->admin())->postJson("/api/admin/ads/{$ad->id}/approve")->assertOk();

        $this->assertSame('2027-02-01 12:00:00', $ad->fresh()->paid_until->format('Y-m-d H:i:s'));
    }

    public function test_owner_gets_email_with_reason_when_ad_is_rejected(): void
    {
        Notification::fake();
        $ad = $this->makeAd(null, ['status' => Ad::STATUS_PENDING]);

        $this->actingAs($this->admin())->postJson("/api/admin/ads/{$ad->id}/reject", ['reason' => 'No images'])->assertOk();

        Notification::assertSentTo($ad->user, AdRejected::class, function (AdRejected $n) use ($ad) {
            $mail = $n->toMail($ad->user);
            return in_array('Reason: No images', $mail->introLines, true)
                && str_contains($mail->actionUrl, "/ads/{$ad->id}/edit");
        });
    }

    public function test_reject_reason_message_is_in_serbian(): void
    {
        $ad = $this->makeAd(null, ['status' => Ad::STATUS_PENDING]);

        $this->actingAs($this->admin())->postJson("/api/admin/ads/{$ad->id}/reject", [])
            ->assertStatus(422)
            ->assertJsonPath('errors.reason.0', 'A rejection reason is required.');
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
            ->assertJsonPath('data.0.is_paid', true)
            ->assertJsonPath('data.0.is_sponsored', true);
    }

    public function test_queue_search(): void
    {
        $this->makeAd(null, ['title' => 'Kristal Hall', 'status' => Ad::STATUS_PENDING]);
        $this->makeAd(null, ['title' => 'Zvezda Band', 'status' => Ad::STATUS_PENDING]);

        $titles = collect($this->actingAs($this->admin())->getJson('/api/admin/moderation?search=Kristal')->json('data'))
            ->pluck('title')->all();

        $this->assertSame(['Kristal Hall'], $titles);
    }
}
