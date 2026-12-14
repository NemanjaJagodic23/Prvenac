<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicAdsApiTest extends TestCase
{
    use RefreshDatabase;

    private function approvedAd(): Ad
    {
        $owner = User::factory()->create();

        return Ad::create([
            'user_id'       => $owner->id,
            'type'          => 'venue',
            'status'        => Ad::STATUS_APPROVED,
            'title'         => 'Test venue',
            'content'       => 'Description',
            'location'      => 'Beograd',
            'paid_until'    => now()->addMonth(),
            'contact_name'  => 'John Smith',
            'contact_phone' => '+381601234567',
            'contact_email' => 'kontakt@example.com',
        ]);
    }

    public function test_ad_list_does_not_expose_contact_or_moderation_fields(): void
    {
        $this->approvedAd();

        $ad = $this->getJson('/api/ads/active')->assertOk()->json('data.0');

        foreach (['contact_name', 'contact_phone', 'contact_email', 'status',
                  'rejection_reason', 'moderated_at', 'moderated_by', 'user_id', 'user'] as $field) {
            $this->assertArrayNotHasKey($field, $ad, "The list must not return the field {$field}");
        }
        $this->assertSame('Test venue', $ad['title']);
    }

    public function test_single_ad_shows_contact_but_not_moderation_fields(): void
    {
        $created = $this->approvedAd();

        $ad = $this->getJson("/api/ads/{$created->id}/public")->assertOk()->json('data');

        $this->assertSame('+381601234567', $ad['contact_phone']);
        foreach (['status', 'rejection_reason', 'moderated_at', 'moderated_by', 'user_id'] as $field) {
            $this->assertArrayNotHasKey($field, $ad);
        }
    }
}
