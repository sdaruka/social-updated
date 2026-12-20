<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\System\LicenseVerificationService;
use Exception;

class TrialAuthController extends Controller
{
    /**
     * Activate the license from the trial-expired page.
     */
    public function activate(Request $request, LicenseVerificationService $licenseService)
    {
        $request->validate([
            'license_code' => 'required|string|max:255'
        ]);

        try {
            $result = $licenseService->activate($request->license_code);

            if ($result['success']) {
                return redirect('/')->with('success', 'System activated! Thank you for your purchase.');
            }

            return back()->with('error', $result['message']);
        } catch (Exception $e) {
            return back()->with('error', 'Activation failed: ' . $e->getMessage());
        }
    }
}
