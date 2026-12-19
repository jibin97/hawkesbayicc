<?php

declare(strict_types=1);

namespace App\Media;

use App\Database\Connection;
use PDOException;
use RuntimeException;

/**
 * Loads the starter photos (database/seed-images/, listed in manifest.php) into `images` and public/uploads/.
 * Used by bin/seed-images.php and the web installer, which runs it in time-limited batches.
 *
 * Never touches what an admin has done: a place that holds any photo not from the manifest is skipped.
 * A place holding only starter photos (an earlier run that was cut off) gets its missing ones added.
 * Once everything is in, the step is recorded in `setup_steps` and the installer stops offering it.
 */
final class StarterPhotos
{
    public const STEP = 'starter-photos';
    private const LOCK = 'hbicc_seed_images';

    public static function dir(): string
    {
        return dirname(__DIR__, 2) . '/database/seed-images';
    }

    /** True once every starter photo has been loaded (or the database already had photos before 007/008). */
    public static function isDone(): bool
    {
        $stmt = Connection::fromEnv()->prepare('SELECT 1 FROM setup_steps WHERE step = :s');
        $stmt->execute(['s' => self::STEP]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * What still needs loading.
     *
     * @return array{todo: list<array{file:string,section:string,item:?string,alt:string,fit:string}>,
     *               total: int, skipped_places: int, invalid: list<string>}
     */
    public static function plan(): array
    {
        /** @var list<array{file:string,section:string,item:?string,alt:string,fit:string}> $manifest */
        $manifest = require self::dir() . '/manifest.php';

        $byPlace = [];
        $invalid = [];
        foreach ($manifest as $entry) {
            if (!Sections::isValid($entry['section'], $entry['item'])) {
                $invalid[] = $entry['file'];
                continue;
            }
            $byPlace[self::place($entry['section'], $entry['item'])][] = $entry;
        }

        // Original file names already stored, per place.
        $existing = [];
        $rows = Connection::fromEnv()
            ->query("SELECT section, item_key, original_name FROM images WHERE section <> 'unassigned'")
            ->fetchAll();
        foreach ($rows as $r) {
            $existing[self::place($r['section'], $r['item_key'])][] = (string) $r['original_name'];
        }

        $todo    = [];
        $skipped = 0;
        foreach ($byPlace as $place => $entries) {
            $have  = $existing[$place] ?? [];
            $files = array_column($entries, 'file');
            if (array_diff($have, $files) !== []) {
                $skipped++;   // an admin has put their own photos here
                continue;
            }
            foreach ($entries as $entry) {
                if (!in_array($entry['file'], $have, true)) {
                    $todo[] = $entry;
                }
            }
        }

        return ['todo' => $todo, 'total' => count($manifest), 'skipped_places' => $skipped, 'invalid' => $invalid];
    }

    /**
     * Load pending photos until done or until $seconds have passed (at least one photo is always tried).
     *
     * @return array{added: int, remaining: int, skipped_places: int, errors: list<string>, done: bool}
     * @throws RuntimeException when another run is already loading photos
     * @throws PDOException on database errors outside a single photo
     */
    public static function run(float $seconds = INF): array
    {
        $pdo  = Connection::fromEnv();
        $lock = $pdo->prepare('SELECT GET_LOCK(:l, 0)');
        $lock->execute(['l' => self::LOCK]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new RuntimeException('Photos are already being loaded in another window. Try again in a minute.');
        }

        try {
            $start  = microtime(true);
            $plan   = self::plan();
            $errors = array_map(static fn (string $f): string => "{$f}: not a valid place on the site.", $plan['invalid']);
            $added  = 0;

            foreach ($plan['todo'] as $i => $entry) {
                if ($i > 0 && microtime(true) - $start >= $seconds) {
                    break;
                }
                try {
                    $files = ImageStore::fromPath(self::dir() . '/' . $entry['file'], $entry['section'], $entry['file']);
                    ImageRepository::create($files + [
                        'section'     => $entry['section'],
                        'item_key'    => $entry['item'],
                        'alt_text'    => $entry['alt'],
                        'fit'         => $entry['fit'],
                        'uploaded_by' => null,
                    ]);
                    $added++;
                } catch (UploadException | PDOException $e) {
                    error_log("Starter photo {$entry['file']} failed: {$e->getMessage()}");
                    $errors[] = $entry['file'] . ': ' . ($e instanceof UploadException ? $e->getMessage() : 'database error (see the PHP error log).');
                }
            }

            $remaining = count($plan['todo']) - $added;
            $done      = $remaining === 0 && $errors === [];
            if ($done) {
                $pdo->prepare('INSERT IGNORE INTO setup_steps (step) VALUES (:s)')->execute(['s' => self::STEP]);
            }

            return [
                'added'          => $added,
                'remaining'      => $remaining,
                'skipped_places' => $plan['skipped_places'],
                'errors'         => $errors,
                'done'           => $done,
            ];
        } finally {
            $pdo->prepare('SELECT RELEASE_LOCK(:l)')->execute(['l' => self::LOCK]);
        }
    }

    private static function place(string $section, ?string $item): string
    {
        return $section . ($item !== null ? ':' . $item : '');
    }
}
