<?php

namespace App\Services\Repurpose;

use App\Services\AI\ResilientAIService;
use Illuminate\Support\Str;

class CaptionService
{
    public function __construct(private readonly ResilientAIService $ai)
    {
    }

    /**
     * @return array{success:bool,caption?:string,hashtags?:array<int,string>,provider?:string,model?:string,error?:string,usage?:array}
     */
    public function generate(string $transcript, string $platform): array
    {
        $prompt = $this->buildPrompt($transcript, $platform);
        $result = $this->ai->generateContent($prompt);

        if (!($result['success'] ?? false)) {
            return $result;
        }

        $content = (string) ($result['content'] ?? '');
        $parsed = $this->parseResponse($content);

        return array_merge($result, $parsed);
    }

    private function buildPrompt(string $transcript, string $platform): string
    {
        $platform = Str::title(str_replace('_', ' ', $platform));

        return <<<PROMPT
Create a {$platform} caption and hashtags based on the transcript below.
Return JSON only with keys: caption (string), hashtags (array of strings).

Transcript:
{$transcript}
PROMPT;
    }

    /**
     * @return array{caption?:string,hashtags?:array<int,string>}
     */
    private function parseResponse(string $content): array
    {
        $content = trim($content);

        $json = null;
        if (str_starts_with($content, '{') && str_ends_with($content, '}')) {
            $json = $content;
        } else {
            if (preg_match('/\{.*\}/s', $content, $match)) {
                $json = $match[0];
            }
        }

        if ($json) {
            $decoded = json_decode($json, true);
            if (is_array($decoded)) {
                return [
                    'caption' => isset($decoded['caption']) ? (string) $decoded['caption'] : null,
                    'hashtags' => isset($decoded['hashtags']) && is_array($decoded['hashtags'])
                        ? array_values(array_filter(array_map('strval', $decoded['hashtags'])))
                        : null,
                ];
            }
        }

        $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $content))));
        if ($lines !== []) {
            return [
                'caption' => $lines[0],
                'hashtags' => array_values(array_filter($lines, static fn($line) => str_starts_with($line, '#'))),
            ];
        }

        return [];
    }
}
