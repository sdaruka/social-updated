<?php

namespace App\Services\Repurpose;

use App\Models\AIConfiguration;
use App\Models\Media;
use App\Services\AI\AIServiceFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

class SpeechToTextService
{
    /**
     * @return array{success:bool,text?:string,provider?:string,model?:string,error?:string}
     */
    public function transcribe(Media $media): array
    {
        $config = $this->resolveConfig();
        if (!$config) {
            return ['success' => false, 'error' => 'No AI provider configured for transcription.'];
        }

        $disk = $media->disk ?? config('filesystems.default');
        $inputPath = $media->optimized_path ?? $media->path;
        $inputAbsolute = Storage::disk($disk)->path($inputPath);

        try {
            $audioPath = $this->extractAudio($inputAbsolute, $media->id);
        } catch (\Throwable $e) {
            Log::warning('Audio extraction failed', ['error' => $e->getMessage()]);
            return ['success' => false, 'error' => 'Failed to extract audio for transcription.'];
        }

        $apiRoot = rtrim((string) ($config->base_url ?: 'https://api.openai.com/v1'), '/');
        $model = (string) ($config->settings['transcription_model'] ?? 'whisper-1');

        try {
            $response = Http::withToken($config->api_key)
                ->timeout(120)
                ->asMultipart()
                ->post($apiRoot . '/audio/transcriptions', [
                    ['name' => 'model', 'contents' => $model],
                    ['name' => 'file', 'contents' => fopen($audioPath, 'r'), 'filename' => basename($audioPath)],
                ]);

            if (!$response->successful()) {
                Log::error('Transcription failed', [
                    'status' => $response->status(),
                    'provider' => $config->provider,
                    'body' => $response->body(),
                ]);
                return ['success' => false, 'error' => 'Transcription provider error.'];
            }

            $text = (string) ($response->json('text') ?? '');
            if ($text === '') {
                return ['success' => false, 'error' => 'Transcription returned empty text.'];
            }

            return [
                'success' => true,
                'text' => $text,
                'provider' => $config->provider,
                'model' => $model,
            ];
        } catch (\Throwable $e) {
            Log::error('Transcription exception', ['error' => $e->getMessage()]);
            return ['success' => false, 'error' => 'Transcription service unavailable.'];
        } finally {
            $this->cleanup($audioPath);
        }
    }

    private function resolveConfig(): ?AIConfiguration
    {
        $configs = AIServiceFactory::activeConfigurations();
        if ($configs->isEmpty()) {
            return null;
        }

        $preferred = $configs->first(fn (AIConfiguration $c) => $c->provider === 'openai');
        return $preferred ?: $configs->first();
    }

    private function extractAudio(string $inputAbsolute, int $mediaId): ?string
    {
        $tmpDir = Storage::disk('local')->path('tmp/repurpose');
        if (!is_dir($tmpDir)) {
            mkdir($tmpDir, 0775, true);
        }

        $output = $tmpDir . DIRECTORY_SEPARATOR . "repurpose_{$mediaId}.mp3";

        $process = new Process([
            env('FFMPEG_PATH', 'ffmpeg'),
            '-y',
            '-i',
            $inputAbsolute,
            '-vn',
            '-acodec',
            'mp3',
            '-ar',
            '16000',
            '-ac',
            '1',
            $output,
        ]);

        $process->setTimeout(300);
        $process->run();

        if (!$process->isSuccessful()) {
            Log::warning('FFmpeg audio extract failed', ['error' => $process->getErrorOutput()]);
            throw new ProcessFailedException($process);
        }

        return file_exists($output) ? $output : null;
    }

    private function cleanup(?string $path): void
    {
        if ($path && file_exists($path)) {
            @unlink($path);
        }
    }
}
