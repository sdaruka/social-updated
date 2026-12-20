<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Carbon\Carbon;

class SitemapController extends Controller
{
    public function index()
    {
        $urls = [
            '/'                     => ['priority' => '1.0', 'freq' => 'daily'],
            '/pages/about'          => ['priority' => '0.8', 'freq' => 'monthly'],
            '/pages/contact'        => ['priority' => '0.8', 'freq' => 'monthly'],
            '/legal/privacy-policy' => ['priority' => '0.5', 'freq' => 'yearly'],   // FIXED
            '/legal/terms'          => ['priority' => '0.5', 'freq' => 'yearly'],
            '/legal/cookie'         => ['priority' => '0.5', 'freq' => 'yearly'],
            '/legal/data-deletion'  => ['priority' => '0.5', 'freq' => 'yearly'],
            '/login'                => ['priority' => '0.8', 'freq' => 'monthly'],
            '/register'             => ['priority' => '0.9', 'freq' => 'monthly'],
        ];

        // Render sitemap XML
        $content = view('sitemap', compact('urls'))->render();

        return response($content, 200)
            ->header('Content-Type', 'application/xml')
            ->header('X-Robots-Tag', 'noindex, noarchive')
            ->header('Cache-Control', 'no-transform');  
    }
}
