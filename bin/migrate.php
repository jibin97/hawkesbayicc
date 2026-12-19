<?php

/**
 * Applies database/migrations/*.sql in filename order, once each, and records them in `schema_migrations`.
 * Safe to run repeatedly: already-applied files are skipped. (Shared hosting: public/initialize.php does the same.)
 *
 *   php bin/migrate.php            apply pending migrations
 *   php bin/migrate.php --status   list applied / pending
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Database\Migrator;

try {
    $migrator = Migrator::fromEnv();
    $status   = $migrator->status();
} catch (Throwable $e) {
    fwrite(STDERR, "Could not connect to the database: {$e->getMessage()}\nCheck DB_* in .env.\n");
    exit(1);
}

if (in_array('--status', $argv, true)) {
    foreach ($status as $name => $applied) {
        printf("%-9s %s\n", $applied ? 'applied' : 'PENDING', $name);
    }
    exit(0);
}

try {
    $result = $migrator->applyPending(
        static function (string $name): void {
            echo "Applying {$name} … ";
        },
        static function (string $name, bool $ok): void {
            echo $ok ? "done\n" : "FAILED\n";
        }
    );
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

if ($result['error'] !== null) {
    fwrite(STDERR, $result['error']->getMessage() . "\nStopped; later migrations were not run.\n");
    exit(1);
}
$count = count($result['applied']);
echo $count === 0 ? "Nothing to do: database is up to date.\n" : "Applied {$count} migration(s).\n";
