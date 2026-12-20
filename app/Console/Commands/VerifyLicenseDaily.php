<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\System\LicenseVerificationService;

class VerifyLicenseDaily extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'license:verify';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Silently verify the system license against the licensing server (license.bhumis.in)';

    /**
     * Execute the console command.
     */
    public function handle(LicenseVerificationService $licenseService)
    {
        $this->info('Starting silent license verification...');
        
        $isValid = $licenseService->verifySilently();
        
        if ($isValid) {
            $this->info('License verified successfully.');
            return self::SUCCESS;
        } else {
            $this->error('License verification failed. The system may be locked.');
            return self::FAILURE;
        }
    }
}
