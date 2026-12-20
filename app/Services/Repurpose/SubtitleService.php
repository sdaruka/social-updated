<?php

namespace App\Services\Repurpose;

class SubtitleService
{
    public function generateSrt(string $transcript, ?int $durationSeconds = null): string
    {
        $words = array_values(array_filter(preg_split('/\s+/', trim($transcript))));
        if ($words === []) {
            return '';
        }

        $chunkSize = 12;
        $chunks = array_chunk($words, $chunkSize);
        $segments = count($chunks);

        $duration = $durationSeconds ?: max($segments * 4, 4);
        $segmentLength = max(2, (int) floor($duration / $segments));

        $lines = [];
        $start = 0;

        foreach ($chunks as $index => $chunk) {
            $end = $start + $segmentLength;
            $lines[] = (string) ($index + 1);
            $lines[] = $this->formatTime($start) . ' --> ' . $this->formatTime($end);
            $lines[] = implode(' ', $chunk);
            $lines[] = '';
            $start = $end;
        }

        return implode("\n", $lines);
    }

    private function formatTime(int $seconds): string
    {
        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);
        $secs = $seconds % 60;

        return sprintf('%02d:%02d:%02d,000', $hours, $minutes, $secs);
    }
}
