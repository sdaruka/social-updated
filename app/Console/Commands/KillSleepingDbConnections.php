<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class KillSleepingDbConnections extends Command
{
    protected $signature = 'db:kill-sleeping';
    protected $description = 'Kill sleeping MariaDB/MySQL connections older than configured threshold';

    public function handle(): int
    {
        if (!config('db_maintenance.kill_sleeping_enabled')) {
            $this->line('DB sleep killer disabled.');
            return self::SUCCESS;
        }

        $connection = (string) config('db_maintenance.connection', config('database.default'));
        $sleepSeconds = max(10, (int) config('db_maintenance.sleep_seconds', 120));
        $targetUser = (string) config('db_maintenance.target_user');
        $targetDb = (string) config('db_maintenance.target_database');

        $db = DB::connection($connection);
        $connectionId = (int) ($db->selectOne('SELECT CONNECTION_ID() as id')->id ?? 0);

        $query = "SELECT ID, USER, HOST, DB, COMMAND, TIME
                  FROM INFORMATION_SCHEMA.PROCESSLIST
                  WHERE COMMAND = 'Sleep' AND TIME >= ?";
        $bindings = [$sleepSeconds];

        if ($targetUser !== '') {
            $query .= " AND USER = ?";
            $bindings[] = $targetUser;
        }

        if ($targetDb !== '') {
            $query .= " AND DB = ?";
            $bindings[] = $targetDb;
        }

        $rows = $db->select($query, $bindings);
        $killed = 0;

        foreach ($rows as $row) {
            $id = (int) ($row->ID ?? 0);
            if ($id === 0 || $id === $connectionId) {
                continue;
            }

            try {
                $db->statement("KILL {$id}");
                $killed++;
            } catch (\Throwable $e) {
                Log::warning('Failed to kill sleeping DB connection', [
                    'id' => $id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Log::info('DB sleep cleanup completed', [
        //     'killed' => $killed,
        //     'threshold_seconds' => $sleepSeconds,
        //     'target_user' => $targetUser ?: null,
        //     'target_db' => $targetDb ?: null,
        // ]);

        $this->info("Killed {$killed} sleeping connections.");

        return self::SUCCESS;
    }
}
