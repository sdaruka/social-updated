<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\SmartSchedulingService;
use Illuminate\Http\Request;
use App\Traits\ProvidesApiResponse;

class SchedulingController extends Controller
{
    use ProvidesApiResponse;

    protected $schedulingService;

    public function __construct(SmartSchedulingService $schedulingService)
    {
        $this->schedulingService = $schedulingService;
    }

    /**
     * Get the best posting time for selected accounts.
     */
    public function bestTime(Request $request)
    {
        $request->validate([
            'account_ids' => 'required|array',
            'account_ids.*' => 'integer|exists:social_accounts,id'
        ]);

        $result = $this->schedulingService->getBestPostingTime($request->account_ids);

        return $this->success($result, 'Best posting time calculated based on historical engagement.');
    }
}
