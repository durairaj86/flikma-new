<?php

namespace App\Console\Commands;

use App\Services\SlackAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;
use Throwable;

/**
 * Daily database backup: a gzip-compressed SQL dump in storage/app/private/backups (not reachable from the web), the
 * newest N kept. Written in plain PHP — no mysqldump or exec() needed, which shared hosting often blocks. The result
 * (or the failure) goes to the "Database backups" Slack channel (Admin → Settings → Slack alerts).
 */
class BackupDatabase extends Command
{
    protected $signature = 'db:backup {--keep=14 : how many backups to keep}';

    protected $description = 'Back up the database to a compressed SQL file (storage/app/private/backups) and report the result to Slack';

    public function handle(): int
    {
        $started = microtime(true);
        $file = null;
        try {
            $dir = storage_path('app/private/backups');
            if (! is_dir($dir) && ! @mkdir($dir, 0775, true)) {
                throw new \RuntimeException('Cannot create ' . $dir);
            }
            $cfg = config('database.connections.' . config('database.default'));
            $name = $cfg['database'];
            $file = $dir . '/' . $name . '-' . now()->format('Y-m-d_His') . '.sql.gz';
            $tmp = $file . '.part';

            $pdo = $this->pdo($cfg);
            $gz = gzopen($tmp, 'wb6');
            if (! $gz) {
                throw new \RuntimeException('Cannot write ' . $tmp);
            }
            $w = fn (string $s) => gzwrite($gz, $s);
            $w("-- {$name} backup " . now()->toDateTimeString() . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

            $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
            $rows = 0;
            foreach ($tables as [$table]) {
                $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`')->fetch(PDO::FETCH_NUM)[1];
                $w("DROP TABLE IF EXISTS `{$table}`;\n{$create};\n\n");
                $rows += $this->dumpRows($pdo, $table, $w);
                $w("\n");
            }
            $w("SET FOREIGN_KEY_CHECKS=1;\n-- end of backup\n");
            gzclose($gz);

            // a file that cannot be read back as gzip is not a backup
            $check = gzopen($tmp, 'rb');
            $tail = '';
            while (! gzeof($check)) {
                $tail = substr($tail . gzread($check, 1048576), -64);
            }
            gzclose($check);
            if (! str_contains($tail, '-- end of backup')) {
                throw new \RuntimeException('The backup file failed its read-back check.');
            }
            rename($tmp, $file);

            $kept = $this->prune($dir, max(1, (int) $this->option('keep')));
            $info = ['file' => basename($file), 'size' => $this->human(filesize($file)), 'tables' => count($tables),
                'rows' => $rows, 'seconds' => round(microtime(true) - $started, 1), 'kept' => $kept];
            $this->info("Backup OK: {$info['file']} ({$info['size']}, {$info['tables']} tables, {$rows} rows)");
            SlackAlert::backupResult(true, $info);

            return self::SUCCESS;
        } catch (Throwable $e) {
            if ($file) {
                @unlink($file . '.part');
            }
            $this->error('Backup failed: ' . $e->getMessage());
            \Illuminate\Support\Facades\Log::error('Database backup failed: ' . $e->getMessage());
            SlackAlert::backupResult(false, ['error' => $e->getMessage()]);

            return self::FAILURE;
        }
    }

    /** A second connection, unbuffered, so a big table streams instead of filling memory. */
    private function pdo(array $cfg): PDO
    {
        $dsn = 'mysql:host=' . $cfg['host'] . ';port=' . $cfg['port'] . ';dbname=' . $cfg['database'] . ';charset=utf8mb4'
            . (! empty($cfg['unix_socket']) ? ';unix_socket=' . $cfg['unix_socket'] : '');
        $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
        ]);
        $pdo->exec("SET NAMES utf8mb4");

        return $pdo;
    }

    private function dumpRows(PDO $pdo, string $table, callable $w): int
    {
        $count = 0;
        $batch = [];
        $head = null;
        $stmt = $pdo->query('SELECT * FROM `' . str_replace('`', '``', $table) . '`');
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $head ??= 'INSERT INTO `' . $table . '` (`' . implode('`,`', array_keys($row)) . '`) VALUES ';
            $batch[] = '(' . implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)) . ')';
            $count++;
            if (count($batch) >= 200) {
                $w($head . implode(",\n", $batch) . ";\n");
                $batch = [];
            }
        }
        $stmt->closeCursor();
        if ($batch) {
            $w($head . implode(",\n", $batch) . ";\n");
        }

        return $count;
    }

    private function prune(string $dir, int $keep): int
    {
        $files = glob($dir . '/*.sql.gz') ?: [];
        rsort($files);   // names carry the date, newest first
        foreach (array_slice($files, $keep) as $old) {
            @unlink($old);
        }

        return min(count($files), $keep);
    }

    private function human(int $b): string
    {
        return $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : round($b / 1024) . ' KB';
    }
}
