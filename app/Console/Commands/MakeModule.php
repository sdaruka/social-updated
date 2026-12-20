<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

class MakeModule extends Command
{
    protected $signature = 'make:module {name : Module name} {--force : Overwrite existing module}';
    protected $description = 'Create a new module skeleton under Modules/';

    public function handle(Filesystem $files): int
    {
        $name = Str::studly($this->argument('name'));
        $basePath = base_path("Modules/{$name}");

        if ($files->exists($basePath) && !$this->option('force')) {
            $this->error("Module {$name} already exists. Use --force to overwrite.");
            return self::FAILURE;
        }

        $directories = [
            'Actions',
            'Jobs',
            'Services',
            'Models',
            'Events',
            'Listeners',
            'Http/Controllers',
            'Http/Resources',
            'Routes',
            'Database/migrations',
            'Database/seeders',
            'Tests/Feature',
            'Tests/Unit',
        ];

        foreach ($directories as $dir) {
            $files->ensureDirectoryExists($basePath . '/' . $dir);
        }

        $this->writeStub($files, $basePath . '/Routes/api.php', "<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n\nRoute::middleware('auth:sanctum')->group(function () {\n    // Module routes\n});\n");
        $this->writeStub($files, $basePath . '/Routes/web.php', "<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n\nRoute::middleware('web')->group(function () {\n    // Module web routes\n});\n");
        $this->writeStub($files, $basePath . '/config.php', "<?php\n\nreturn [\n    'name' => '{$name}',\n];\n");

        $this->info("Module {$name} created at {$basePath}");

        return self::SUCCESS;
    }

    private function writeStub(Filesystem $files, string $path, string $contents): void
    {
        if ($files->exists($path) && !$this->option('force')) {
            return;
        }

        $files->put($path, $contents);
    }
}
