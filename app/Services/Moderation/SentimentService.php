<?php

namespace App\Services\Moderation;

class SentimentService
{
    public function analyze(string $content): string
    {
        $text = strtolower(trim($content));
        if ($text === '') {
            return 'neutral';
        }

        $positive = (int) config('sentiment.positive_weight', 1);
        $negative = (int) config('sentiment.negative_weight', -1);

        $score = 0;
        foreach ((array) config('sentiment.positive_words', []) as $word) {
            if ($word !== '' && str_contains($text, $word)) {
                $score += $positive;
            }
        }
        foreach ((array) config('sentiment.negative_words', []) as $word) {
            if ($word !== '' && str_contains($text, $word)) {
                $score += $negative;
            }
        }

        if ($score > 0) {
            return 'positive';
        }
        if ($score < 0) {
            return 'negative';
        }
        return 'neutral';
    }
}
