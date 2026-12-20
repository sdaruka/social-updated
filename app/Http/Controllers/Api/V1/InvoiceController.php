<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Services\CurrencyService;

class InvoiceController extends Controller
{
    public function index(CurrencyService $currencyService)
    {
        $invoices = Invoice::with(['order.plan', 'user'])->where('user_id', Auth::id())->orderBy('created_at', 'desc')->paginate(10);
        
        $items = collect($invoices->items())->map(function ($invoice) use ($currencyService) {
            $currency = $invoice->order ? $invoice->order->currency : 'USD';
            $invoice->formatted_amount = $currencyService->format($invoice->amount, $currency);
            $invoice->user->billing_address = $invoice->user->settings['billing_address'] ?? null;
            return $invoice;
        });

        return response()->json([
            'success' => true,
            'data' => $items,
            'meta' => [
                'current_page' => $invoices->currentPage(),
                'last_page' => $invoices->lastPage(),
                'total' => $invoices->total(),
            ]
        ]);
    }

    public function show($id, CurrencyService $currencyService)
    {
        $invoice = Invoice::with(['order.plan', 'user'])->where('user_id', Auth::id())->where('id', $id)->firstOrFail();
        $currency = $invoice->order ? $invoice->order->currency : 'USD';
        $invoice->formatted_amount = $currencyService->format($invoice->amount, $currency);
        $invoice->user->billing_address = $invoice->user->settings['billing_address'] ?? null;

        return response()->json([
            'success' => true,
            'data' => $invoice
        ]);
    }

    public function download($id)
    {
        // Redirect to the web view for printing/downloading
        return response()->json([
            'success' => true,
            'download_url' => route('invoices.show', $id)
        ]);
    }
}
