<?php

namespace Tests\Unit\Services\AI;

use App\Models\AIConfiguration;
use App\Services\AI\OpenAIService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OpenAIServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_generate_video_creates_public_mp4_from_openai_video_job(): void
    {
        Storage::fake('public');

        $config = AIConfiguration::create([
            'provider' => 'openai',
            'display_name' => 'OpenAI',
            'api_key' => 'sk-test-1234567890',
            'selected_model' => 'gpt-4o',
            'is_active' => true,
            'is_custom' => false,
        ]);

        Http::fake([
            'https://api.openai.com/v1/videos' => Http::response(['id' => 'vid_123'], 200),
            'https://api.openai.com/v1/videos/vid_123' => Http::response([
                'id' => 'vid_123',
                'status' => 'completed',
                'model' => 'sora-2',
            ], 200),
            'https://api.openai.com/v1/videos/vid_123/content' => Http::response('fake-mp4-binary', 200, [
                'Content-Type' => 'video/mp4',
            ]),
        ]);

        $service = new OpenAIService($config);
        $result = $service->generateVideo('Create a short cinematic product teaser.', [
            'model' => 'sora-2',
        ]);

        $this->assertTrue($result['success']);
        $this->assertSame('sora-2', $result['model']);
        $this->assertStringContainsString('/storage/ai/generated-videos/', (string) $result['url']);
        $files = Storage::disk('public')->allFiles('ai/generated-videos');
        $this->assertNotEmpty($files);
        $this->assertTrue(collect($files)->contains(fn (string $path) => str_ends_with($path, '.mp4')));
    }
}
