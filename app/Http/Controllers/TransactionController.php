<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * @deprecated Legacy controller retained for backward compatibility only.
 * Prefer App\Http\Controllers\Api\V1\TransactionController for API usage.
 */
class TransactionController extends Controller
{
    public function index()
    {
        $transactions = Order::where('user_id', Auth::id())
            ->with(['plan', 'invoice'])
            ->orderBy('created_at', 'desc')
            ->paginate(15);
            
        return response()->json($transactions);
    }
}
