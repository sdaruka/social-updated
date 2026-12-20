<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\File;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class LogController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('view_logs');

        $availableFiles = $this->availableLogFiles();
        $selectedFile = $this->resolveSelectedLogFile($request, $availableFiles);
        $logFile = storage_path("logs/{$selectedFile}");
        $logs = [];

        if (File::exists($logFile)) {
            $fileContent = File::get($logFile);
            
            // Regex to match log entries: [Timestamp] Env.Level: Message
            $pattern = '/\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] (\w+)\.(\w+): (.*?)(?=\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\]|$)/s';
            
            preg_match_all($pattern, $fileContent, $matches, PREG_SET_ORDER);
            
            $priorityMap = [
                'emergency' => 10, 'alert' => 9, 'critical' => 8, 'error' => 7,
                'warning' => 6, 'notice' => 5, 'info' => 4, 'debug' => 3,
            ];

            // Limit to last 1000 entries to prevent memory overflow on huge files
            $matches = array_slice(array_reverse($matches), 0, 1000); 

            foreach ($matches as $match) {
                $level = strtolower($match[3]);
                $logs[] = [
                    'timestamp' => $match[1],
                    'env' => $match[2],
                    'level' => $level,
                    'message' => trim($match[4]),
                    'priority' => $priorityMap[$level] ?? 0,
                ];
            }
        }

        $logsCollection = collect($logs);
        
        if ($request->filled('level')) {
            $level = strtolower($request->input('level'));
            $logsCollection = $logsCollection->filter(fn($log) => $log['level'] === $level);
        }

        $perPage = 50;
        $page = $request->input('page', 1);
        $sliced = $logsCollection->forPage($page, $perPage)->values();
        
        $audit = [
            'total' => $logsCollection->count(),
            'per_page' => $perPage,
            'current_page' => (int)$page,
            'last_page' => ceil($logsCollection->count() / $perPage),
            'data' => $sliced
        ];

        return response()->json([
            'success' => true,
            'logs' => $audit,
            'files' => $availableFiles,
            'current_file' => $selectedFile
        ]);
    }

    public function clear(Request $request)
    {
        $this->authorize('delete_logs');

        $availableFiles = $this->availableLogFiles();
        $selectedFile = $this->resolveSelectedLogFile($request, $availableFiles);
        $logFile = storage_path("logs/{$selectedFile}");
        
        if (File::exists($logFile)) {
            File::put($logFile, '');
            return response()->json(['success' => true, 'message' => "Log file [{$selectedFile}] cleared."]);
        }

        return response()->json(['success' => false, 'error' => 'Log file not found.'], 404);
    }

    /**
     * @return array<int,string>
     */
    private function availableLogFiles(): array
    {
        return collect(File::files(storage_path('logs')))
            ->filter(fn ($file) => $file->getExtension() === 'log')
            ->map(fn ($file) => $file->getFilename())
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @param  array<int,string>  $availableFiles
     */
    private function resolveSelectedLogFile(Request $request, array $availableFiles): string
    {
        $selectedFile = (string) $request->input('log_file', 'laravel.log');

        if ($request->has('date')) {
            $selectedFile = 'laravel-' . (string) $request->input('date') . '.log';
        }

        if ($selectedFile === '' || str_contains($selectedFile, '/') || str_contains($selectedFile, '\\') || str_contains($selectedFile, '..')) {
            throw new NotFoundHttpException('Log file not found.');
        }

        if (!in_array($selectedFile, $availableFiles, true)) {
            throw new NotFoundHttpException('Log file not found.');
        }

        return $selectedFile;
    }
}
