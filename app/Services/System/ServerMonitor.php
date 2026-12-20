<?php

namespace App\Services\System;

use Illuminate\Support\Facades\Process;

class ServerMonitor
{
    public function getStats(): array
    {
        return [
            'cpu' => $this->getCpuUsage(),
            'ram' => $this->getRamUsage(),
            'disk' => $this->getDiskUsage(),
            'checks' => $this->getSystemChecks(),
            'timestamp' => now()->toIso8601String(),
        ];
    }

    public function getSystemChecks(): array
    {
        // 1. PHP Version
        $phpVersion = phpversion();
        
        // 2. Database
        try {
            \Illuminate\Support\Facades\DB::connection()->getPdo();
            $dbStatus = true;
        } catch (\Throwable $e) {
            $dbStatus = false;
        }

        // 3. Redis
        $redisError = '';
        try {
            \Illuminate\Support\Facades\Redis::connection()->ping();
            $redisStatus = true;
        } catch (\Throwable $e) {
            $redisStatus = false;
            $redisError = $e->getMessage();
        }

        // 4. FFMpeg
        $ffmpegPath = env('FFMPEG_PATH', 'ffmpeg');
        $ffmpegStatus = false;
        $ffmpegVersion = 'Not Found';
        
        // Simple check if executable
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
             $check = shell_exec("\"$ffmpegPath\" -version 2>&1");
        } else {
             $check = shell_exec("$ffmpegPath -version 2>&1");
        }
        
        if ($check && strpos($check, 'ffmpeg version') !== false) {
             $ffmpegStatus = true;
             preg_match('/ffmpeg version (\S+)/', $check, $matches);
             $ffmpegVersion = $matches[1] ?? 'Detected';
        }

        return [
            [
                'name' => 'PHP Version',
                'status' => version_compare($phpVersion, '8.1.0', '>='),
                'detail' => $phpVersion,
                'icon' => 'mdi-language-php'
            ],
            [
                'name' => 'Database',
                'status' => $dbStatus,
                'detail' => $dbStatus ? 'Connected' : 'Connection Failed',
                'icon' => 'mdi-database'
            ],
            [
                'name' => 'Redis',
                'status' => $redisStatus,
                'detail' => $redisStatus ? 'Connected' : 'Failed: ' . substr($redisError, 0, 50),
                'icon' => 'mdi-database-clock-outline'
            ],
            [
                'name' => 'FFMpeg',
                'status' => $ffmpegStatus,
                'detail' => $ffmpegStatus ? "v$ffmpegVersion" : 'Not Found/Path Invalid',
                'icon' => 'mdi-video'
            ],
            [
                'name' => 'SSL/Secure',
                'status' => request()->secure(),
                'detail' => request()->secure() ? 'HTTPS' : 'HTTP (Insecure)',
                'icon' => 'mdi-lock'
            ]
        ];
    }

    protected function getCpuUsage(): int
    {
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            // Windows
            try {
                $cmd = "wmic cpu get loadpercentage /value";
                $output = shell_exec($cmd);
                if ($output && preg_match('/LoadPercentage=(\d+)/', $output, $matches)) {
                    return (int) $matches[1];
                }
            } catch (\Exception $e) {}
            return 0;
        } else {
            // Linux - Try /proc/stat for real-time usage first (more accurate than loadavg)
            $stat = $this->getServerLoadLinuxData();
            if ($stat !== null) {
                return $stat;
            }

            // Fallback to Load Average normalized by Core Count
            $load = sys_getloadavg();
            $cores = $this->getCoreCount();
            if ($load && $cores > 0) {
                return (int) min(100, ($load[0] / $cores) * 100); 
            }
            return 0;
        }
    }

    protected function getRamUsage(): int
    {
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
             // Windows
            $output = shell_exec('wmic OS get FreePhysicalMemory,TotalVisibleMemorySize /value');
            $total = 0; $free = 0;
            if (preg_match('/TotalVisibleMemorySize=(\d+)/', $output, $matches)) {
                $total = (int) $matches[1];
            }
            if (preg_match('/FreePhysicalMemory=(\d+)/', $output, $matches)) {
                $free = (int) $matches[1];
            }
            if ($total > 0) {
                return (int) round((($total - $free) / $total) * 100);
            }
            return 0;
        } else {
            // Linux - Parse `free -m` command
            try {
                $free = shell_exec('free');
                $free = (string) trim($free);
                $free_arr = explode("\n", $free);
                
                // Usually line 2 is Mem: total used free shared buff/cache available
                // Parsing with regex is safer than explode/filter due to variable spaces
                $memLine = $free_arr[1] ?? '';
                if (preg_match('/Mem:\s+(\d+)\s+(\d+)/', $memLine, $matches)) {
                    $total = $matches[1];
                    $used = $matches[2]; // 'used' in `free` isn't always total - available.
                    
                    // Better approach: calculate from MemTotal and MemAvailable in /proc/meminfo
                    if (file_exists('/proc/meminfo')) {
                        $memInfo = file_get_contents('/proc/meminfo');
                        preg_match('/MemTotal:\s+(\d+)/', $memInfo, $mt);
                        preg_match('/MemAvailable:\s+(\d+)/', $memInfo, $ma);
                        if (isset($mt[1]) && isset($ma[1]) && $mt[1] > 0) {
                            return (int) round((($mt[1] - $ma[1]) / $mt[1]) * 100);
                        }
                    }
                    
                    if ($total > 0) return (int) round(($used / $total) * 100);
                }
            } catch (\Exception $e) {}
            return 0;
        }
    }

    protected function getDiskUsage(): int
    {
        try {
            $ds = disk_total_space(base_path());
            $df = disk_free_space(base_path());
            if ($ds === false || $df === false || $ds == 0) return 0;
            return (int) round((($ds - $df) / $ds) * 100);
        } catch (\Exception $e) {
            return 0;
        }
    }

    // Helper to count CPU cores on Linux
    protected function getCoreCount(): int
    {
        $cores = 1;
        if (is_file('/proc/cpuinfo')) {
            $cpuinfo = file_get_contents('/proc/cpuinfo');
            preg_match_all('/^processor/m', $cpuinfo, $matches);
            $cores = count($matches[0]);
        } else {
            $cores = (int) shell_exec('nproc');
        }
        return $cores > 0 ? $cores : 1;
    }

    // Helper for real-time CPU calc from /proc/stat
    protected function getServerLoadLinuxData()
    {
        if (is_readable('/proc/stat')) {
            $stats = @file_get_contents('/proc/stat');

            if ($stats !== false) {
                // Remove double spaces to make it easier to extract values
                $stats = preg_replace("/[[:blank:]]+/", " ", $stats);

                // Separate lines
                $stats = str_replace(array("\r\n", "\n\r", "\r"), "\n", $stats);
                $stats = explode("\n", $stats);

                // Separate values for the first line (cpu total)
                $stats = explode(" ", $stats[0]);

                // user + nice + system + idle + iowait + irq + softirq + steal
                $user = $stats[1] ?? 0;
                $nice = $stats[2] ?? 0;
                $sys = $stats[3] ?? 0;
                $idle = $stats[4] ?? 0;
                $iowait = $stats[5] ?? 0;
                $irq = $stats[6] ?? 0;
                $softirq = $stats[7] ?? 0;
                $steal = $stats[8] ?? 0;

                $total = $user + $nice + $sys + $idle + $iowait + $irq + $softirq + $steal;
                $active = $total - $idle;
                
                // We need previous state to calc diff, but for instantaneous request we can't easily wait.
                // Alternative: just return (active / total * 100) is cumulative since boot (avg).
                // But normally we need 2 samples.
                // Since specific real-time is hard without delay, falling back to normalized loadavg is safer for stateless request.
                // Returning null to trigger fallback.
                return null; 
            }
        }
        return null;
    }
}
