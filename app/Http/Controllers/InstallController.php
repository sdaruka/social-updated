<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Artisan;
use App\Models\User;
use App\Services\System\LicenseVerificationService;
use Exception;
use PDO;

class InstallController extends Controller implements \Illuminate\Routing\Controllers\HasMiddleware
{
    /**
     * Ensure the installer is only accessible if not installed.
     */
    public static function middleware(): array
    {
        return [
            function (Request $request, \Closure $next) {
                if (file_exists(storage_path('installed.lock')) && !$request->is('install/complete')) {
                    return redirect('/');
                }
                return $next($request);
            },
        ];
    }

    public function welcome()
    {
        $requirements = [
            'php' => version_compare(PHP_VERSION, '8.2.0', '>='),
            'openssl' => extension_loaded('openssl'),
            'pdo' => extension_loaded('pdo'),
            'mbstring' => extension_loaded('mbstring'),
            'tokenizer' => extension_loaded('tokenizer'),
            'xml' => extension_loaded('xml'),
            'ctype' => extension_loaded('ctype'),
            'json' => extension_loaded('json'),
            'curl' => extension_loaded('curl'),
            'zip' => extension_loaded('zip'),
            'gd' => extension_loaded('gd') || extension_loaded('imagick'),
        ];

        $allRequirementsMet = !in_array(false, $requirements, true);

        return view('installer.welcome', compact('requirements', 'allRequirementsMet'));
    }

    public function permissions()
    {
        $permissions = [
            'storage/app/' => is_writable(storage_path('app/')),
            'storage/framework/' => is_writable(storage_path('framework/')),
            'storage/logs/' => is_writable(storage_path('logs/')),
            'bootstrap/cache/' => is_writable(base_path('bootstrap/cache/')),
            '.env' => is_writable(base_path('.env')) || is_writable(base_path()), // Need to be able to write .env
        ];

        $allPermissionsMet = !in_array(false, $permissions, true);

        return view('installer.permissions', compact('permissions', 'allPermissionsMet'));
    }

    public function license(Request $request)
    {
        return view('installer.license');
    }

    public function verifyLicense(Request $request, LicenseVerificationService $licenseService)
    {
        $request->validate([
            'purchase_code' => 'required|string|max:255'
        ]);

        $result = $licenseService->activate($request->purchase_code);

        if ($result['success']) {
            return redirect()->route('install.database')->with('success', 'License activated successfully!');
        }

        return back()->with('error', $result['message']);
    }

    public function startTrial(LicenseVerificationService $licenseService)
    {
        try {
            // Register trial with license server (Phone Home)
            $serverUrl = env('LICENSE_SERVER_URL', 'https://license.bhumis.in');
            $domain = request()->getHost();
            
            try {
                \Illuminate\Support\Facades\Http::withHeaders([
                    'X-Api-Secret' => env('LICENSE_API_SECRET')
                ])->post($serverUrl . '/api/v1/licenses/trial/init', [
                    'domain' => $domain
                ]);
            } catch (Exception $e) {
                // We log but don't block the trial if the server is temporarily down, 
                // but in production we might want to be more strict.
                \Illuminate\Support\Facades\Log::warning('Failed to register trial with server: ' . $e->getMessage());
            }

            // Set trial for 14 days from now locally
            $expiry = now()->addDays(14)->toDateTimeString();
            
            $this->updateEnvironmentFile([
                'TRIAL_EXPIRES_AT' => $expiry,
                'LICENSE_TYPE' => 'standard'
            ]);

            return redirect()->route('install.database')->with('success', '14-Day Free Trial started!');
        } catch (Exception $e) {
            return back()->with('error', 'Failed to start trial: ' . $e->getMessage());
        }
    }

    public function database()
    {
        return view('installer.database');
    }

    public function setupDatabase(Request $request)
    {
        $request->validate([
            'db_host' => 'required',
            'db_port' => 'required',
            'db_database' => 'required',
            'db_username' => 'required',
        ]);

        try {
            // Test Connection
            $dsn = "mysql:host={$request->db_host};port={$request->db_port};dbname={$request->db_database}";
            $pdo = new PDO($dsn, $request->db_username, $request->db_password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            
            // Write to .env
            $this->updateEnvironmentFile([
                'DB_HOST' => $request->db_host,
                'DB_PORT' => $request->db_port,
                'DB_DATABASE' => $request->db_database,
                'DB_USERNAME' => $request->db_username,
                'DB_PASSWORD' => $request->db_password ?? '',
            ]);

            return redirect()->route('install.migrate')->with('success', 'Database connected successfully!');

        } catch (Exception $e) {
            return back()->withInput()->with('error', 'Could not connect to the database. Please check your credentials. Error: ' . $e->getMessage());
        }
    }

    public function migrate()
    {
        return view('installer.migrate');
    }

    public function runMigration()
    {
        try {
            set_time_limit(300);
            
            // Clear config cache to ensure new DB credentials are used
            Artisan::call('config:clear');
            
            // Run Migrations and Seeders
            Artisan::call('migrate', ['--force' => true, '--seed' => true]);

            // Clear cache after seeding
            Artisan::call('cache:clear');
            Artisan::call('view:clear');

            return redirect()->route('install.admin')->with('success', 'Database migrated successfully!');
        } catch (Exception $e) {
            return back()->with('error', 'Migration failed: ' . $e->getMessage());
        }
    }

    public function admin()
    {
        return view('installer.admin');
    }

    public function setupAdmin(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255',
            'password' => 'required|string|min:8|confirmed',
        ]);

        try {
            // Check if admin exists from seeding
            $user = User::where('email', $request->email)->first();
            
            if (!$user) {
                // Remove default seed user if making a custom one
                User::where('email', 'admin@example.com')->delete();
                
                $user = User::create([
                    'name' => $request->name,
                    'email' => $request->email,
                    'password' => Hash::make($request->password),
                    'email_verified_at' => now(),
                    'role_id' => 1 // Assuming 1 is Admin/Super Admin
                ]);
            } else {
                $user->password = Hash::make($request->password);
                $user->save();
            }

            // Write installed.lock
            file_put_contents(storage_path('installed.lock'), now()->toDateTimeString());

            // Set app url in env
            $this->updateEnvironmentFile([
                'APP_URL' => url('/'),
                'APP_ENV' => 'production',
                'APP_DEBUG' => 'false'
            ]);

            return redirect()->route('install.complete');
            
        } catch (Exception $e) {
            return back()->withInput()->with('error', 'Failed to setup admin user: ' . $e->getMessage());
        }
    }

    public function complete()
    {
        if (!file_exists(storage_path('installed.lock'))) {
            return redirect()->route('install.welcome');
        }
        
        return view('installer.complete');
    }

    /**
     * Helper to update .env values
     */
    protected function updateEnvironmentFile(array $data)
    {
        $path = base_path('.env');

        if (file_exists($path)) {
            $env = file_get_contents($path);

            foreach ($data as $key => $value) {
                // Ensure value is quoted if it has spaces
                if (preg_match('/\s/', $value)) {
                    $value = '"' . $value . '"';
                }

                // Match exactly the key, e.g., DB_HOST=...
                $pattern = "/^{$key}=.*/m";
                
                if (preg_match($pattern, $env)) {
                    $env = preg_replace($pattern, "{$key}={$value}", $env);
                } else {
                    $env .= "\n{$key}={$value}";
                }
            }

            file_put_contents($path, $env);
        } else {
            // If .env doesn't exist, try to copy .env.example
            if (file_exists(base_path('.env.example'))) {
                copy(base_path('.env.example'), $path);
                $this->updateEnvironmentFile($data);
            }
        }
    }
}
