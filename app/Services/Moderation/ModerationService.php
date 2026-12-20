<?php

namespace App\Services\Moderation;

use App\Models\ModerationBlocklistItem;

class ModerationService
{
    public function evaluate(string $content, int $tenantId): array
    {
        $text = trim($content);
        if ($text === '') {
            return [
                'is_spam' => false,
                'reason' => null,
                'matched' => null,
            ];
        }

        $blockMatch = $this->checkBlocklist($text, $tenantId);
        if ($blockMatch !== null) {
            return [
                'is_spam' => true,
                'reason' => 'blocklist',
                'matched' => $blockMatch,
            ];
        }

        if (!$this->heuristicsEnabled()) {
            return [
                'is_spam' => false,
                'reason' => null,
                'matched' => null,
            ];
        }

        $linkCount = $this->countLinks($text);
        if ($linkCount > config('moderation.max_links', 2)) {
            return [
                'is_spam' => true,
                'reason' => 'too_many_links',
                'matched' => (string) $linkCount,
            ];
        }

        if ($this->hasExcessiveRepeats($text)) {
            return [
                'is_spam' => true,
                'reason' => 'excessive_repeats',
                'matched' => null,
            ];
        }

        if ($this->isAllCaps($text)) {
            return [
                'is_spam' => true,
                'reason' => 'all_caps',
                'matched' => null,
            ];
        }

        return [
            'is_spam' => false,
            'reason' => null,
            'matched' => null,
        ];
    }

    private function checkBlocklist(string $text, int $tenantId): ?string
    {
        $items = ModerationBlocklistItem::where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->get(['pattern', 'match_type']);

        foreach ($items as $item) {
            $pattern = (string) $item->pattern;
            if ($pattern === '') {
                continue;
            }

            if ($item->match_type === 'regex') {
                $delimited = $this->toRegex($pattern);
                if ($delimited !== null && @preg_match($delimited, $text) === 1) {
                    return $pattern;
                }
                continue;
            }

            if (stripos($text, $pattern) !== false) {
                return $pattern;
            }
        }

        return null;
    }

    private function toRegex(string $pattern): ?string
    {
        $delim = '/';
        if (str_starts_with($pattern, $delim) && strrpos($pattern, $delim) !== 0) {
            return $pattern;
        }
        return $delim . $pattern . $delim . 'i';
    }

    private function countLinks(string $text): int
    {
        return preg_match_all('/https?:\\/\\//i', $text);
    }

    private function hasExcessiveRepeats(string $text): bool
    {
        return (bool) preg_match('/(.)\\1{6,}/', $text);
    }

    private function isAllCaps(string $text): bool
    {
        $letters = preg_replace('/[^A-Za-z]/', '', $text);
        if ($letters === '') {
            return false;
        }
        return strtoupper($letters) === $letters && strlen($letters) >= 10;
    }

    private function heuristicsEnabled(): bool
    {
        return (bool) config('moderation.enable_heuristics', true);
    }
}
