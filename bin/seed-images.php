<?php

/**
 * Loads the starter photos (database/seed-images/) into the `images` table and public/uploads/.
 * Run once after the migrations. Places that already have photos an admin uploaded are skipped, so it is safe to
 * re-run and never overwrites admin work. (Shared hosting: public/initialize.php does the same.)
 *
 *   php bin/seed-images.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Media\StarterPhotos;

try {
    $result = StarterPhotos::run();
} catch (PDOException $e) {
    fwrite(STDERR, "Database error: {$e->getMessage()}\nRun `php bin/migrate.php` first.\n");
    exit(1);
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

foreach ($result['errors'] as $error) {
    fwrite(STDERR, "Failed {$error}\n");
}
echo "Added {$result['added']} photo(s).";
if ($result['skipped_places'] > 0) {
    echo " Skipped {$result['skipped_places']} place(s) that already have admin photos.";
}
echo "\n";
exit($result['errors'] === [] ? 0 : 1);
