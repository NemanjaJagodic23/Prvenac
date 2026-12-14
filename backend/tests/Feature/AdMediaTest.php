<?php

namespace Tests\Feature;

use App\Models\AdMedia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdMediaTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->user = User::factory()->create();
    }

    public function test_owner_can_upload_image(): void
    {
        $ad = $this->makeAd($this->user);

        $path = $this->actingAs($this->user)
            ->postJson("/api/ads/{$ad->id}/media", [
                'type' => 'image',
                'file' => UploadedFile::fake()->image('venue.png', 800, 600),
            ])
            ->assertCreated()
            ->json('data.path');

        $this->assertStringStartsWith("ads/{$ad->id}/", $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_new_image_on_approved_ad_sends_it_back_to_moderation(): void
    {
        $ad = $this->makeAd($this->user);

        $this->actingAs($this->user)
            ->postJson("/api/ads/{$ad->id}/media", [
                'type' => 'image',
                'file' => UploadedFile::fake()->image('new.png', 800, 600),
            ])
            ->assertCreated()
            ->assertJsonPath('meta.requires_moderation', true);

        $this->assertSame(\App\Models\Ad::STATUS_PENDING, $ad->fresh()->status);
    }

    public function test_image_limit_is_ten(): void
    {
        $ad = $this->makeAd($this->user);
        for ($i = 0; $i < 10; $i++) {
            AdMedia::create(['ad_id' => $ad->id, 'type' => 'image', 'path' => "ads/{$ad->id}/{$i}.jpg", 'order' => $i]);
        }

        $this->actingAs($this->user)
            ->postJson("/api/ads/{$ad->id}/media", ['type' => 'image', 'file' => UploadedFile::fake()->image('11.png')])
            ->assertStatus(422);
    }

    public function test_only_one_video_allowed(): void
    {
        $ad = $this->makeAd($this->user);
        AdMedia::create(['ad_id' => $ad->id, 'type' => 'video', 'path' => "ads/{$ad->id}/v.mp4", 'order' => 0]);

        $this->actingAs($this->user)
            ->postJson("/api/ads/{$ad->id}/media", [
                'type' => 'video',
                'file' => UploadedFile::fake()->create('second.mp4', 100, 'video/mp4'),
            ])
            ->assertStatus(422);
    }

    public function test_php_file_disguised_as_image_is_rejected(): void
    {
        $ad = $this->makeAd($this->user);

        $this->actingAs($this->user)
            ->postJson("/api/ads/{$ad->id}/media", [
                'type' => 'image',
                'file' => UploadedFile::fake()->createWithContent('slika.php', '<?php echo "hack";'),
            ])
            ->assertStatus(422);

        $this->assertSame(0, AdMedia::count());
    }

    public function test_owner_can_delete_own_media(): void
    {
        $ad = $this->makeAd($this->user);
        Storage::disk('public')->put("ads/{$ad->id}/image.jpg", 'x');
        $media = AdMedia::create(['ad_id' => $ad->id, 'type' => 'image', 'path' => "ads/{$ad->id}/image.jpg", 'order' => 0]);

        $this->actingAs($this->user)->deleteJson("/api/ads/{$ad->id}/media/{$media->id}")->assertOk();

        $this->assertDatabaseMissing('ad_media', ['id' => $media->id]);
        Storage::disk('public')->assertMissing("ads/{$ad->id}/image.jpg");
    }
}
