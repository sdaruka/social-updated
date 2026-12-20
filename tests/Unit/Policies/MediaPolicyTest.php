<?php

namespace Tests\Unit\Policies;

use App\Models\Media;
use App\Models\User;
use App\Policies\MediaPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MediaPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_manage_media(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $media = Media::create([
            'user_id' => $owner->id,
            'filename' => 'file.jpg',
            'path' => 'media/u/file.jpg',
            'url' => '/storage/media/u/file.jpg',
            'mime_type' => 'image/jpeg',
            'type' => 'image',
            'size' => 123,
        ]);

        $policy = new MediaPolicy();
        $this->assertTrue($policy->view($owner, $media));
        $this->assertTrue($policy->update($owner, $media));
        $this->assertTrue($policy->delete($owner, $media));
        $this->assertTrue($policy->reformat($owner, $media));
    }

    public function test_admin_can_manage_any_media(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $admin = User::factory()->create(['role' => 'admin']);
        $media = Media::create([
            'user_id' => $owner->id,
            'filename' => 'file.jpg',
            'path' => 'media/u/file.jpg',
            'url' => '/storage/media/u/file.jpg',
            'mime_type' => 'image/jpeg',
            'type' => 'image',
            'size' => 123,
        ]);

        $policy = new MediaPolicy();
        $this->assertTrue($policy->view($admin, $media));
        $this->assertTrue($policy->applyWatermark($admin, $media));
        $this->assertTrue($policy->stream($admin, $media));
    }

    public function test_regular_user_cannot_manage_others_media(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        $media = Media::create([
            'user_id' => $owner->id,
            'filename' => 'file.jpg',
            'path' => 'media/u/file.jpg',
            'url' => '/storage/media/u/file.jpg',
            'mime_type' => 'image/jpeg',
            'type' => 'image',
            'size' => 123,
        ]);

        $policy = new MediaPolicy();
        $this->assertFalse($policy->view($other, $media));
        $this->assertFalse($policy->delete($other, $media));
    }
}

