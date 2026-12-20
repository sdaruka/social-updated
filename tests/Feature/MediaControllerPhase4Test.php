<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MediaControllerPhase4Test extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_list_and_filter_media(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        Media::create([
            'user_id' => $user->id,
            'filename' => 'img-1.jpg',
            'path' => 'media/u1/img-1.jpg',
            'url' => '/storage/media/u1/img-1.jpg',
            'mime_type' => 'image/jpeg',
            'type' => 'image',
            'size' => 100,
        ]);

        Media::create([
            'user_id' => $user->id,
            'filename' => 'vid-1.mp4',
            'path' => 'media/u1/vid-1.mp4',
            'url' => '/storage/media/u1/vid-1.mp4',
            'mime_type' => 'video/mp4',
            'type' => 'video',
            'size' => 200,
        ]);

        Media::create([
            'user_id' => $otherUser->id,
            'filename' => 'other.jpg',
            'path' => 'media/u2/other.jpg',
            'url' => '/storage/media/u2/other.jpg',
            'mime_type' => 'image/jpeg',
            'type' => 'image',
            'size' => 120,
        ]);

        Sanctum::actingAs($user);

        $all = $this->getJson('/api/v1/media');
        $all->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data');

        $video = $this->getJson('/api/v1/media?type=video');
        $video->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'video');
    }

    public function test_status_returns_only_owned_media_items(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $owned = Media::create([
            'user_id' => $user->id,
            'filename' => 'owned.jpg',
            'path' => 'media/u1/owned.jpg',
            'url' => '/storage/media/u1/owned.jpg',
            'mime_type' => 'image/jpeg',
            'type' => 'image',
            'size' => 100,
        ]);

        $other = Media::create([
            'user_id' => $otherUser->id,
            'filename' => 'other.jpg',
            'path' => 'media/u2/other.jpg',
            'url' => '/storage/media/u2/other.jpg',
            'mime_type' => 'image/jpeg',
            'type' => 'image',
            'size' => 100,
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/media/status', [
            'ids' => [$owned->id, $other->id],
        ]);

        $response->assertOk()
            ->assertJsonPath((string) $owned->id . '.url', '/storage/media/u1/owned.jpg');

        $json = $response->json();
        $this->assertArrayNotHasKey((string) $other->id, $json);
    }

    public function test_owner_can_update_media_and_non_owner_cannot(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $media = Media::create([
            'user_id' => $owner->id,
            'filename' => 'old-name.jpg',
            'path' => 'media/u1/old-name.jpg',
            'url' => '/storage/media/u1/old-name.jpg',
            'mime_type' => 'image/jpeg',
            'type' => 'image',
            'size' => 100,
        ]);

        Sanctum::actingAs($owner);
        $okResponse = $this->putJson("/api/v1/media/{$media->id}", [
            'filename' => 'new-name.jpg',
            'watermark_text' => 'demo',
        ]);
        $okResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('media.filename', 'new-name.jpg');

        $this->assertDatabaseHas('media', [
            'id' => $media->id,
            'filename' => 'new-name.jpg',
            'watermark_text' => 'demo',
        ]);

        Sanctum::actingAs($otherUser);
        $forbiddenResponse = $this->putJson("/api/v1/media/{$media->id}", [
            'filename' => 'hijack.jpg',
        ]);
        $forbiddenResponse->assertForbidden();
    }
}
