<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\City;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        City::create(['name' => 'Beograd']);
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'type'          => 'venue',
            'title'         => 'New venue',
            'location'      => 'Beograd',
            'capacity'      => 150,
            'min_guests'    => 30,
            'event_types'   => ['wedding'],
            'amenities'     => ['parking'],
            'pricing_rules' => [
                ['label' => 'Standard', 'price' => 1500, 'price_type' => 'flat'],
                ['label' => 'Saturday', 'price' => 2000, 'price_type' => 'flat', 'days_of_week' => [6]],
            ],
        ], $overrides);
    }

    public function test_new_ad_is_pending_and_belongs_to_user(): void
    {
        $id = $this->actingAs($this->user)->postJson('/api/ads', $this->validPayload())
            ->assertCreated()
            ->json('data.id');

        $ad = Ad::findOrFail($id);
        $this->assertSame(Ad::STATUS_PENDING, $ad->fresh()->status);
        $this->assertSame($this->user->id, $ad->user_id);
        $this->assertCount(2, $ad->pricingRules);
        $this->assertNull($ad->paid_until, 'A new listing must not be active without payment');
    }

    public function test_user_cannot_set_status_or_owner_on_create(): void
    {
        $other = User::factory()->create();

        $id = $this->actingAs($this->user)->postJson('/api/ads', $this->validPayload([
            'status'     => 'approved',
            'user_id'    => $other->id,
            'paid_until' => now()->addYear()->toDateTimeString(),
        ]))->assertCreated()->json('data.id');

        $ad = Ad::findOrFail($id);
        $this->assertSame(Ad::STATUS_PENDING, $ad->status);
        $this->assertSame($this->user->id, $ad->user_id);
        $this->assertNull($ad->paid_until);
    }

    public function test_validation_errors(): void
    {
        $cases = [
            'min_guests'               => ['capacity' => 50, 'min_guests' => 100],
            'location'                 => ['location' => 'A city that does not exist'],
            'title'                    => ['title' => ''],
            'event_types.0'            => ['event_types' => ['unknown_type']],
            'pricing_rules.0.price'    => ['pricing_rules' => [['label' => 'No price']]],
            'pricing_rules.1.price'    => ['pricing_rules' => [['price' => 10], ['price' => -5]]],
            'pricing_rules.0.price_type' => ['pricing_rules' => [['price' => 10, 'price_type' => 'free']]],
            'pricing_rules.0.days_of_week.0' => ['pricing_rules' => [['price' => 10, 'days_of_week' => [9]]]],
            'pricing_rules.0.guest_max' => ['pricing_rules' => [['price' => 10, 'guest_min' => 100, 'guest_max' => 50]]],
            'pricing_rules.0.date_to'   => ['pricing_rules' => [['price' => 10, 'date_from' => '2027-05-10', 'date_to' => '2027-05-01']]],
        ];

        foreach ($cases as $field => $override) {
            $this->actingAs($this->user)
                ->postJson('/api/ads', $this->validPayload($override))
                ->assertStatus(422)
                ->assertJsonValidationErrors($field);
        }

        $this->assertSame(0, Ad::count());
    }

    public function test_pricing_rule_with_only_one_guest_limit_is_valid(): void
    {
        $this->actingAs($this->user)->postJson('/api/ads', $this->validPayload([
            'pricing_rules' => [
                ['price' => 10, 'price_type' => 'per_guest', 'guest_max' => 100],
                ['price' => 8,  'price_type' => 'per_guest', 'guest_min' => 101],
            ],
        ]))->assertCreated();
    }

    public function test_update_replaces_pricing_rules(): void
    {
        $ad = $this->makeAd($this->user);
        $ad->pricingRules()->create(['label' => 'Old', 'price' => 100, 'price_type' => 'flat']);

        $this->actingAs($this->user)->putJson("/api/ads/{$ad->id}", $this->validPayload([
            'pricing_rules' => [['label' => 'New', 'price' => 200, 'days_of_week' => ['5', '6']]],
        ]))->assertOk();

        $rules = $ad->fresh()->pricingRules;
        $this->assertCount(1, $rules);
        $this->assertSame('New', $rules[0]->label);
        $this->assertSame([5, 6], $rules[0]->days_of_week);
    }

    public function test_editing_rejected_ad_sends_it_back_to_moderation(): void
    {
        $ad = $this->makeAd($this->user, [
            'status'           => Ad::STATUS_REJECTED,
            'rejection_reason' => 'Images missing',
            'moderated_at'     => now(),
        ]);

        $this->actingAs($this->user)->putJson("/api/ads/{$ad->id}", $this->validPayload())->assertOk();

        $ad->refresh();
        $this->assertSame(Ad::STATUS_PENDING, $ad->status);
        $this->assertNull($ad->rejection_reason);
        $this->assertNull($ad->moderated_at);
    }

    public function test_editing_approved_ad_sends_it_back_to_moderation_and_hides_it(): void
    {
        $ad = $this->makeAd($this->user);
        $this->getJson("/api/ads/{$ad->id}/public")->assertOk();

        $this->actingAs($this->user)->putJson("/api/ads/{$ad->id}", $this->validPayload(['title' => 'New title']))
            ->assertOk()
            ->assertJsonPath('meta.requires_moderation', true)
            ->assertJsonPath('data.status', Ad::STATUS_PENDING);

        $this->assertSame(Ad::STATUS_PENDING, $ad->fresh()->status);
        $this->getJson("/api/ads/{$ad->id}/public")->assertNotFound();
        $this->assertSame([], collect($this->getJson('/api/ads/active')->json('data'))->pluck('id')->all());
    }

    public function test_saving_approved_ad_without_changes_keeps_it_approved(): void
    {
        $ad = $this->makeAd($this->user);
        $ad->pricingRules()->create(['label' => 'Standard', 'price' => 1500, 'price_type' => 'flat']);

        $this->actingAs($this->user)->putJson("/api/ads/{$ad->id}", [
            'type'          => 'venue',
            'title'         => 'Test venue',
            'content'       => 'Venue description',
            'location'      => 'Beograd',
            'capacity'      => 200,
            'pricing_rules' => [['label' => 'Standard', 'price' => 1500, 'price_type' => 'flat']],
        ])->assertOk()->assertJsonPath('meta.requires_moderation', false);

        $this->assertSame(Ad::STATUS_APPROVED, $ad->fresh()->status);
    }

    public function test_update_with_minimum_above_capacity_is_rejected_and_changes_nothing(): void
    {
        $ad = $this->makeAd($this->user, ['capacity' => 200, 'min_guests' => 50]);

        $this->actingAs($this->user)
            ->putJson("/api/ads/{$ad->id}", $this->validPayload(['capacity' => 50, 'min_guests' => 100]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('min_guests');

        $ad->refresh();
        $this->assertSame([200, 50, Ad::STATUS_APPROVED], [$ad->capacity, $ad->min_guests, $ad->status]);
        $this->assertNull($ad->moderation_paused_at);
    }

    public function test_changing_only_booked_dates_does_not_require_moderation(): void
    {
        $ad = $this->makeAd($this->user);

        $this->actingAs($this->user)->postJson("/api/ads/{$ad->id}/bookings", ['date' => '2027-03-14'])->assertOk();

        $this->assertSame(Ad::STATUS_APPROVED, $ad->fresh()->status);
    }

    public function test_deleting_ad_removes_its_files(): void
    {
        Storage::fake('public');
        $ad = $this->makeAd($this->user);
        Storage::disk('public')->put("ads/{$ad->id}/image.jpg", 'x');

        $this->actingAs($this->user)->deleteJson("/api/ads/{$ad->id}")->assertOk();

        $this->assertDatabaseMissing('ads', ['id' => $ad->id]);
        Storage::disk('public')->assertMissing("ads/{$ad->id}/image.jpg");
    }

    public function test_booking_toggle_and_calendar(): void
    {
        $ad = $this->makeAd($this->user);

        $this->actingAs($this->user)->postJson("/api/ads/{$ad->id}/bookings", ['date' => '2027-03-14'])
            ->assertOk()->assertJsonPath('data.status', 'booked');

        $this->getJson("/api/ads/{$ad->id}/calendar?month=2027-03")
            ->assertOk()->assertJsonPath('data', ['2027-03-14']);

        $this->actingAs($this->user)->postJson("/api/ads/{$ad->id}/bookings", ['date' => '2027-03-14'])
            ->assertOk()->assertJsonPath('data.status', 'available');

        $this->getJson("/api/ads/{$ad->id}/calendar?month=2027-03")
            ->assertOk()->assertJsonPath('data', []);
    }

    public function test_booking_requires_valid_date(): void
    {
        $ad = $this->makeAd($this->user);

        $this->actingAs($this->user)->postJson("/api/ads/{$ad->id}/bookings", ['date' => '14.03.2027'])
            ->assertStatus(422);
    }
}
