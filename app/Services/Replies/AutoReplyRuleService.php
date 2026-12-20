<?php

namespace App\Services\Replies;

use App\Models\AutoReplyRule;
use App\Models\Engagement;
use App\Models\User;

class AutoReplyRuleService
{
    public function list(User $user)
    {
        $tenantId = $user->tenantId();

        return AutoReplyRule::with('template')
            ->where('tenant_id', $tenantId)
            ->orderBy('name')
            ->get();
    }

    public function findMatch(Engagement $engagement): ?AutoReplyRule
    {
        $rules = AutoReplyRule::with('template')
            ->where('tenant_id', $engagement->tenant_id)
            ->where('is_active', true)
            ->orderByDesc('confidence_min')
            ->get();

        $text = strtolower((string) $engagement->content);

        foreach ($rules as $rule) {
            if ($rule->platform && $rule->platform !== $engagement->platform) {
                continue;
            }

            if ($this->matches($rule->match_type, $rule->pattern, $text)) {
                return $rule;
            }
        }

        return null;
    }

    private function matches(string $type, string $pattern, string $text): bool
    {
        if ($type === 'regex') {
            $regex = $this->toRegex($pattern);
            if ($regex === null) {
                return false;
            }
            return @preg_match($regex, $text) === 1;
        }

        return str_contains($text, strtolower($pattern));
    }

    private function toRegex(string $pattern): ?string
    {
        if ($pattern === '') {
            return null;
        }
        if (str_starts_with($pattern, '/') && strrpos($pattern, '/') !== 0) {
            return $pattern;
        }
        return '/' . $pattern . '/i';
    }
}
