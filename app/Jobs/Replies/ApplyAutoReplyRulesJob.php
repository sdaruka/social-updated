<?php

namespace App\Jobs\Replies;

use App\Models\Engagement;
use App\Services\Replies\AutoReplyRuleService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ApplyAutoReplyRulesJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(private readonly int $engagementId)
    {
        $this->onQueue('webhooks');
    }

    public function handle(AutoReplyRuleService $rules): void
    {
        $engagement = Engagement::find($this->engagementId);
        if (!$engagement || $engagement->is_spam) {
            return;
        }

        $rule = $rules->findMatch($engagement);
        if (!$rule || !$rule->template) {
            return;
        }

        // Placeholder: do not auto-send yet. Store suggested reply in metadata.
        $metadata = (array) ($engagement->metadata ?? []);
        $metadata['auto_reply'] = [
            'rule_id' => $rule->id,
            'template_id' => $rule->template->id,
            'content' => $rule->template->content,
        ];

        $engagement->metadata = $metadata;
        $engagement->save();

        Log::info('Auto reply rule matched', [
            'engagement_id' => $engagement->id,
            'rule_id' => $rule->id,
        ]);
    }
}
