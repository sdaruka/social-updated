<?php

namespace Tests\Feature;

use App\Jobs\Repurpose\RepurposeOrchestratorJob;
use App\Models\Media;
use App\Models\RepurposeJob;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RepurposeControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_start_repurpose_job(): void
    {
        $user = User::factory()->create();
        $media = Media::create([
            'user_id' => $user->id,
            'filename' => 'video.mp4',
            'path' => 'media/u1/video.mp4',
            'url' => '/storage/media/u1/video.mp4',
            'mime_type' => 'video/mp4',
            'type' => 'video',
            'size' => 200,
        ]);

        Sanctum::actingAs($user);
        Bus::fake();

        $response = $this->postJson('/api/v1/repurpose', [
            'media_id' => $media->id,
            'platforms' => ['tiktok', 'youtube'],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.media_id', $media->id);

        $this->assertDatabaseHas('repurpose_jobs', [
            'user_id' => $user->id,
            'media_id' => $media->id,
            'status' => 'pending',
        ]);

        Bus::assertDispatched(RepurposeOrchestratorJob::class);
    }

    public function test_user_cannot_view_another_tenant_repurpose_job(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $media = Media::create([
            'user_id' => $owner->id,
            'filename' => 'video.mp4',
            'path' => 'media/u1/video.mp4',
            'url' => '/storage/media/u1/video.mp4',
            'mime_type' => 'video/mp4',
            'type' => 'video',
            'size' => 200,
        ]);

        $job = RepurposeJob::create([
            'tenant_id' => $owner->id,
            'user_id' => $owner->id,
            'media_id' => $media->id,
            'status' => 'pending',
            'platforms' => ['tiktok'],
        ]);

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/repurpose/' . $job->id)
            ->assertForbidden();
    }

    public function test_guest_cannot_access_repurpose_endpoints(): void
    {
        $this->postJson('/api/v1/repurpose', [])->assertUnauthorized();
        $this->getJson('/api/v1/repurpose')->assertUnauthorized();
    }
}
