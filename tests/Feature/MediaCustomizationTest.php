<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Illuminate\Support\Facades\Storage;
use App\Services\Media\Actions\ReformatVideoAction;
use App\Services\Media\Actions\ExtractVideoFramesAction;
use App\Services\Media\Actions\ApplyWatermarkAction;
use Mockery;

class MediaCustomizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_only_owner_can_reformat_video(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $media = Media::create([
            'user_id' => $owner->id,
            'filename' => 'test.mp4',
            'path' => 'media/test.mp4',
            'url' => '/storage/media/test.mp4',
            'type' => 'video',
            'mime_type' => 'video/mp4',
            'disk' => 'public'
        ]);

        // Mock the action
        $mock = Mockery::mock(ReformatVideoAction::class);
        $mock->shouldReceive('execute')->andReturn('media/reformatted.mp4');
        $this->app->instance(ReformatVideoAction::class, $mock);

        Sanctum::actingAs($otherUser);
        $this->postJson("/api/v1/media/{$media->id}/reformat", [
            'target_ratio' => '9:16',
            'method' => 'pad'
        ])->assertForbidden();

        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/media/{$media->id}/reformat", [
            'target_ratio' => '9:16',
            'method' => 'pad'
        ])->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_only_owner_can_extract_frames(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $media = Media::create([
            'user_id' => $owner->id,
            'filename' => 'test.mp4',
            'type' => 'video',
            'disk' => 'public',
            'path' => 'media/test.mp4',
            'url' => '/storage/media/test.mp4',
            'mime_type' => 'video/mp4',
        ]);

        // Mock the action
        $mock = Mockery::mock(ExtractVideoFramesAction::class);
        $mock->shouldReceive('execute')->andReturn([]);
        $this->app->instance(ExtractVideoFramesAction::class, $mock);

        Sanctum::actingAs($otherUser);
        $this->getJson("/api/v1/media/{$media->id}/frames")->assertForbidden();

        Sanctum::actingAs($owner);
        $this->getJson("/api/v1/media/{$media->id}/frames")->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_only_owner_can_apply_watermark(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $media = Media::create([
            'user_id' => $owner->id,
            'filename' => 'test.mp4',
            'type' => 'video',
            'disk' => 'public',
            'path' => 'media/test.mp4',
            'url' => '/storage/media/test.mp4',
            'mime_type' => 'video/mp4',
        ]);

        // Mock the action
        $mock = Mockery::mock(ApplyWatermarkAction::class);
        $mock->shouldReceive('execute')->andReturn('media/watermarked.mp4');
        $this->app->instance(ApplyWatermarkAction::class, $mock);

        Sanctum::actingAs($otherUser);
        $this->postJson("/api/v1/media/{$media->id}/watermark")->assertForbidden();

        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/media/{$media->id}/watermark")->assertOk()
            ->assertJsonPath('success', true);
    }
}
