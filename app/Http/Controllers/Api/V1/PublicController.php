<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\Request;

class PublicController extends Controller
{
    /**
     * Get all public plans with currency detection.
     */
    public function plans()
    {
        $currencyService = app(\App\Services\CurrencyService::class);
        $currency = $currencyService->getUserCurrency();
        
        $plans = Plan::orderBy('price')->get()->map(function ($plan) use ($currencyService, $currency) {
            $convertedPrice = $currencyService->convert($plan->price, $currency);
            $plan->formatted_price = $currencyService->format($convertedPrice, $currency);
            $plan->currency = $currency;
            return $plan;
        });
        
        return response()->json([
            'success' => true,
            'data' => $plans,
            'meta' => [
                'currency' => $currency
            ]
        ]);
    }
}
