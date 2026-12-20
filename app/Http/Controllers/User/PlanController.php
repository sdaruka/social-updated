<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\Request;

class PlanController extends Controller
{
    public function index()
    {
        $plans = Plan::all();
        $currency = app(\App\Services\CurrencyService::class)->getUserCurrency();
        return view('user.plans.index', compact('plans', 'currency'));
    }
}
