<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Stevebauman\Location\Facades\Location;

class CurrencyService
{
    /**
     * Get the user's currency code based on location.
     *
     * @return string
     */
    public function getUserCurrency()
    {
        // Allow manual override via query string (useful for testing)
        if (request()->has('currency')) {
            $currency = strtoupper(request('currency'));
            if (in_array($currency, ['INR', 'USD', 'EUR', 'GBP'])) {
                // Determine if we should persist this choice
                // session(['currency' => $currency]); 
                return $currency;
            }
        }

        // Check if user has a preference set in session (optional future feature)
        if (session()->has('currency')) {
            return session('currency');
        }

        // Detect location
        $ip = request()->ip();
        // $ip = '103.211.202.0'; // Test Indian IP
        
        try {
            $position = Location::get($ip);
            if ($position && $position->countryCode === 'IN') {
                return 'INR';
            }
        } catch (\Exception $e) {
            // Log error or silently fail to default
        }

        return 'USD';
    }

    /**
     * Get the current USD to INR exchange rate.
     *
     * @return float
     */
    public function getExchangeRate()
    {
        return Cache::remember('usd_inr_rate', 3600, function () { // Cache for 1 hour
            try {
                // Yahoo Finance API
                $response = Http::get('https://query1.finance.yahoo.com/v8/finance/chart/INR=X');
                if ($response->successful()) {
                    $data = $response->json();
                    return $data['chart']['result'][0]['meta']['regularMarketPrice'] ?? 90;
                }
            } catch (\Exception $e) {
                // Log error if needed
            }
            return 90; // Fallback to 90 if API fails
        });
    }

    /**
     * Convert amount from USD to target currency.
     *
     * @param float $amountInUsd
     * @param string $targetCurrency
     * @return float
     */
    public function convert($amountInUsd, $targetCurrency = null)
    {
        $targetCurrency = $targetCurrency ?? $this->getUserCurrency();

        if ($targetCurrency === 'USD') {
            return $amountInUsd;
        }

        if ($targetCurrency === 'INR') {
            return $amountInUsd * $this->getExchangeRate();
        }

        return $amountInUsd;
    }

    /**
     * Format the amount with currency symbol.
     *
     * @param float $amount
     * @param string $currency
     * @return string
     */
    public function format($amount, $currency = null)
    {
        $currency = $currency ?? $this->getUserCurrency();

        if ($currency === 'INR') {
            return '₹' . number_format($amount, 2);
        }

        return '$' . number_format($amount, 2);
    }
}
