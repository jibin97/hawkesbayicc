<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Applies database/migrations/*.sql in filename order, once each, recording them in `schema_migrations`.
 * Used by bin/migrate.php and the web installer (public/initialize.php).
 */
final class Migrator
{
    private const LOCK = 'hbicc_migrate';

    public function __construct(private PDO $pdo, private string $dir)
    {
    }

    public static function fromEnv(): self
    {
        return new self(Connection::fromEnv(), dirname(__DIR__, 2) . '/database/migrations');
    }

    /**
     * Every migration file and whether it has been applied, in run order.
     *
     * @return array<string, bool> filename => applied
     */
    public function status(): array
    {
        $this->ensureTable();
        $applied = array_flip($this->pdo->query('SELECT filename FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN));

        $out = [];
        foreach ($this->files() as $file) {
            $name       = basename($file);
            $out[$name] = isset($applied[$name]);
        }

        return $out;
    }

    /** @return list<string> filenames not yet applied, in run order */
    public function pending(): array
    {
        return array_keys(array_filter($this->status(), static fn (bool $applied): bool => !$applied));
    }

    /**
     * Apply every pending migration in order, stopping at the first failure.
     * A MySQL advisory lock stops two runs (e.g. two browser tabs) applying the same file twice.
     *
     * @param (callable(string): void)|null       $before called with each filename before it runs
     * @param (callable(string, bool): void)|null $after  called with each filename and whether it worked
     * @return array{applied: list<string>, failed: ?string, error: ?PDOException}
     * @throws RuntimeException when another run holds the lock
     */
    public function applyPending(?callable $before = null, ?callable $after = null): array
    {
        $lock = $this->pdo->prepare('SELECT GET_LOCK(:l, 10)');
        $lock->execute(['l' => self::LOCK]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new RuntimeException('Another migration run is in progress. Try again in a moment.');
        }

        $result = ['applied' => [], 'failed' => null, 'error' => null];
        try {
            $record = $this->pdo->prepare('INSERT INTO schema_migrations (filename) VALUES (:f)');
            foreach ($this->pending() as $name) {
                if ($before !== null) {
                    $before($name);
                }
                try {
                    // MySQL DDL commits implicitly, so a failed file can't be rolled back: fix it, then re-run.
                    $this->pdo->exec((string) file_get_contents($this->dir . '/' . $name));
                } catch (PDOException $e) {
                    $result['failed'] = $name;
                    $result['error']  = $e;
                    if ($after !== null) {
                        $after($name, false);
                    }
                    break;
                }
                $record->execute(['f' => $name]);
                $result['applied'][] = $name;
                if ($after !== null) {
                    $after($name, true);
                }
            }
        } finally {
            $this->pdo->prepare('SELECT RELEASE_LOCK(:l)')->execute(['l' => self::LOCK]);
        }

        return $result;
    }

    private function ensureTable(): void
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
            filename   VARCHAR(191) NOT NULL,
            applied_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (filename)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    /** @return list<string> */
    private function files(): array
    {
        $files = glob($this->dir . '/*.sql') ?: [];
        sort($files, SORT_STRING);

        return $files;
    }
}
