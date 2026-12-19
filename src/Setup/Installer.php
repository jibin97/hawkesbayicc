<?php

declare(strict_types=1);

namespace App\Setup;

use App\Auth\AdminAccount;
use App\Config\Env;
use App\Database\Connection;
use App\Database\Migrator;
use App\Forms\FormToken;
use App\Media\ImageStore;
use App\Media\StarterPhotos;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Web installer for hosting without SSH (public/initialize.php): checks each INSTALL.md step and runs the
 * ones that are still pending. Every action is safe to repeat.
 *
 * Step states: done, todo (will be run / needs input), warn (works, but worth fixing), fail (must be fixed by
 * hand), wait (blocked by an earlier step).
 */
final class Installer
{
    public const MIN_KEY_LENGTH = 24;
    private const ADMIN_LOCK = 'hbicc_setup_admin';

    /** @var bool|null whether the database connection works (cached per request) */
    private static ?bool $dbOk = null;
    private static ?string $dbError = null;

    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    // ------------------------------------------------------------------ checks

    /**
     * Server requirements: required ones block setup, the others are warnings.
     *
     * @return list<array{label:string, ok:bool, required:bool, detail:string}>
     */
    public static function requirements(): array
    {
        $gd   = function_exists('gd_info') ? gd_info() : [];
        $webp = (bool) ($gd['WebP Support'] ?? false);

        $limits = [
            ['upload_max_filesize', '10M', 'Largest single photo the admin can upload'],
            ['post_max_size', '64M', 'Largest upload of several photos at once'],
            ['memory_limit', '256M', 'Memory for resizing large photos'],
        ];

        $out = [
            ['label' => 'PHP 8.0 or newer', 'ok' => PHP_VERSION_ID >= 80000, 'required' => true, 'detail' => 'This server runs PHP ' . PHP_VERSION . '.'],
            ['label' => 'pdo_mysql extension', 'ok' => extension_loaded('pdo_mysql'), 'required' => true, 'detail' => 'Talks to the MySQL database.'],
            ['label' => 'mbstring extension', 'ok' => extension_loaded('mbstring'), 'required' => true, 'detail' => 'Handles text in names and messages.'],
            ['label' => 'gd extension with WebP', 'ok' => $webp, 'required' => true, 'detail' => $gd === [] ? 'gd is not installed: needed to resize photos.' : ($webp ? 'Resizes photos.' : 'gd is installed but without WebP support.')],
            ['label' => 'fileinfo extension', 'ok' => extension_loaded('fileinfo'), 'required' => true, 'detail' => 'Checks that uploads really are photos.'],
            ['label' => 'exif extension', 'ok' => extension_loaded('exif'), 'required' => false, 'detail' => 'Turns phone photos the right way up. Without it, some may appear sideways.'],
            ['label' => 'openssl extension', 'ok' => extension_loaded('openssl'), 'required' => false, 'detail' => 'Needed only for email alerts over a secure connection.'],
        ];
        foreach ($limits as [$key, $want, $why]) {
            $have   = (string) ini_get($key);
            $out[] = [
                'label'    => "{$key} at least {$want}",
                'ok'       => self::bytes($have) < 0 || self::bytes($have) >= self::bytes($want),
                'required' => false,
                'detail'   => "{$why}. Currently {$have}; change it in your hosting panel's PHP settings (e.g. cPanel → MultiPHP INI Editor).",
            ];
        }

        return $out;
    }

    public static function requirementsMet(): bool
    {
        foreach (self::requirements() as $r) {
            if ($r['required'] && !$r['ok']) {
                return false;
            }
        }

        return true;
    }

    /** Can we connect to the database with the DB_* settings? */
    public static function dbOk(): bool
    {
        if (self::$dbOk === null) {
            try {
                Connection::fromEnv();
                self::$dbOk = true;
            } catch (PDOException $e) {
                error_log('Installer: database connection failed: ' . $e->getMessage());
                self::$dbOk    = false;
                self::$dbError = 'Could not connect (' . AdminAccount::dbErrorHint($e) . ').';
            } catch (RuntimeException $e) {
                self::$dbOk    = false;
                self::$dbError = $e->getMessage() . ' (add it to .env).';
            }
        }

        return self::$dbOk;
    }

    /**
     * The status of every step, in order.
     *
     * @return list<array{id:string, title:string, state:string, items:list<array{state:string, text:string}>}>
     */
    public static function status(): array
    {
        $steps = [];

        // 1. Requirements
        $items = [];
        foreach (self::requirements() as $r) {
            $items[] = [
                'state' => $r['ok'] ? 'done' : ($r['required'] ? 'fail' : 'warn'),
                'text'  => $r['label'] . ': ' . $r['detail'],
            ];
        }
        $steps[] = self::step('requirements', 'Server requirements', $items);
        $blocked = !self::requirementsMet();

        // 2. Configuration
        $items = [];
        $items[] = is_file(self::root() . '/.env')
            ? ['state' => 'done', 'text' => '.env file found.']
            : ['state' => 'warn', 'text' => 'No .env file: using the server\'s environment variables.'];
        foreach (['DB_NAME', 'DB_USERNAME', 'DB_PASSWORD'] as $key) {
            $set     = (string) Env::get($key, '') !== '';
            $items[] = $set
                ? ['state' => 'done', 'text' => "{$key} is set."]
                : ['state' => $key === 'DB_PASSWORD' ? 'warn' : 'fail', 'text' => "{$key} is empty."];
        }
        $items[] = ['state' => 'done', 'text' => 'SETUP_KEY is set.'];
        $items[] = (string) Env::get('APP_URL', '') !== ''
            ? ['state' => 'done', 'text' => 'APP_URL is set.']
            : ['state' => 'warn', 'text' => 'APP_URL is empty: email alerts will have no link to the admin.'];
        $items[] = (string) Env::get('MAIL_HOST', '') !== ''
            ? ['state' => 'done', 'text' => 'Email alerts are on (MAIL_HOST is set).']
            : ['state' => 'warn', 'text' => 'Email alerts are off (MAIL_HOST is empty). Form messages are still saved and shown in the admin.'];
        $steps[] = self::step('config', 'Configuration (.env)', $items);
        $blocked = $blocked || end($steps)['state'] === 'fail';

        // 3. Database connection
        if ($blocked) {
            $steps[] = self::waiting('database', 'Database connection');
        } else {
            $items = self::dbOk()
                ? [['state' => 'done', 'text' => 'Connected to database ' . Env::get('DB_NAME') . '.']]
                : [['state' => 'fail', 'text' => (string) self::$dbError]];
            $steps[] = self::step('database', 'Database connection', $items);
            $blocked = !self::dbOk();
        }

        // 4. Folders and form key
        $items = [];
        if ((string) Env::get('APP_KEY', '') !== '') {
            $items[] = strlen((string) Env::get('APP_KEY')) >= 32
                ? ['state' => 'done', 'text' => 'Form security key: APP_KEY is set.']
                : ['state' => 'fail', 'text' => 'APP_KEY must be at least 32 characters (or leave it empty).'];
        } else {
            $items[] = strlen(trim((string) @file_get_contents(self::root() . '/storage/app.key'))) >= 64
                ? ['state' => 'done', 'text' => 'Form security key: storage/app.key exists.']
                : ['state' => 'todo', 'text' => 'Form security key: storage/app.key will be created.'];
        }
        $uploads = ImageStore::uploadsDir();
        $items[] = match (true) {
            !is_dir($uploads)      => ['state' => 'todo', 'text' => 'public/uploads/ will be created.'],
            !is_writable($uploads) => ['state' => 'fail', 'text' => 'public/uploads/ is not writable: set its permissions to 755 in the file manager.'],
            default                => ['state' => 'done', 'text' => 'public/uploads/ is writable.'],
        };
        $steps[] = self::step('folders', 'Folders and security key', $items);
        $blocked = $blocked || end($steps)['state'] === 'fail';

        // 5. Migrations
        if ($blocked) {
            $steps[] = self::waiting('migrations', 'Database tables (migrations)');
            $steps[] = self::waiting('photos', 'Starter photos');
            $steps[] = self::waiting('admin', 'First admin account');

            return $steps;
        }
        try {
            $status  = Migrator::fromEnv()->status();
            $pending = array_keys(array_filter($status, static fn (bool $a): bool => !$a));
            $items   = $pending === []
                ? [['state' => 'done', 'text' => 'All ' . count($status) . ' migrations applied.']]
                : array_map(static fn (string $f): array => ['state' => 'todo', 'text' => "{$f} will be applied."], $pending);
        } catch (PDOException $e) {
            error_log('Installer: migration status failed: ' . $e->getMessage());
            $pending = ['?'];
            $items   = [['state' => 'fail', 'text' => 'Could not read migration status (' . AdminAccount::dbErrorHint($e) . ').']];
        }
        $steps[] = self::step('migrations', 'Database tables (migrations)', $items);
        if ($pending !== []) {
            $steps[] = self::waiting('photos', 'Starter photos');
            $steps[] = self::waiting('admin', 'First admin account');

            return $steps;
        }

        // 6. Starter photos
        try {
            if (StarterPhotos::isDone()) {
                $items = [['state' => 'done', 'text' => 'Starter photos are loaded. Manage photos in the admin under Images.']];
            } else {
                $plan  = StarterPhotos::plan();
                $left  = count($plan['todo']);
                $items = [['state' => 'todo', 'text' => "{$left} of {$plan['total']} starter photos still to load."]];
                if ($plan['skipped_places'] > 0) {
                    $items[] = ['state' => 'done', 'text' => "{$plan['skipped_places']} place(s) already have photos from an admin and are left alone."];
                }
                foreach ($plan['invalid'] as $file) {
                    $items[] = ['state' => 'fail', 'text' => "{$file} is listed for a place that doesn't exist on the site."];
                }
            }
        } catch (PDOException $e) {
            error_log('Installer: photo status failed: ' . $e->getMessage());
            $items = [['state' => 'fail', 'text' => 'Could not check photos (' . AdminAccount::dbErrorHint($e) . ').']];
        }
        $steps[] = self::step('photos', 'Starter photos', $items);

        // 7. First admin
        try {
            $count = AdminAccount::count();
            $items = $count > 0
                ? [['state' => 'done', 'text' => $count === 1 ? 'An admin account exists.' : "{$count} admin accounts exist."]]
                : [['state' => 'todo', 'text' => 'No admin account yet: create one below.']];
        } catch (PDOException $e) {
            error_log('Installer: user count failed: ' . $e->getMessage());
            $items = [['state' => 'fail', 'text' => 'Could not check admin accounts (' . AdminAccount::dbErrorHint($e) . ').']];
        }
        $steps[] = self::step('admin', 'First admin account', $items);

        return $steps;
    }

    // ------------------------------------------------------------------ actions

    /**
     * Run the automatic steps (folders, migrations, one batch of photos) in order, stopping at the first failure.
     *
     * @return array{messages: list<array{type:string, text:string}>, more: bool} more = photos still loading
     */
    public static function run(): array
    {
        $start = microtime(true);
        // Many shared hosts ignore or disable this (on PHP 8 calling a disabled function is fatal, hence the check);
        // the photo batches are sized to fit the host's own limit anyway.
        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

        $msgs = [];
        $fail = static function (string $text) use (&$msgs): array {
            $msgs[] = ['type' => 'error', 'text' => $text];

            return ['messages' => $msgs, 'more' => false];
        };

        if (!self::requirementsMet()) {
            return $fail('Fix the server requirements marked ✗ first.');
        }
        if (!self::dbOk()) {
            return $fail((string) self::$dbError);
        }

        // Folders and key
        $uploads = ImageStore::uploadsDir();
        if (!is_dir($uploads)) {
            if (!@mkdir($uploads, 0755, true) && !is_dir($uploads)) {
                return $fail('Could not create public/uploads/. Create it in the file manager (permissions 755) and try again.');
            }
            $msgs[] = ['type' => 'ok', 'text' => 'Created public/uploads/.'];
        }
        if (!is_writable($uploads)) {
            return $fail('public/uploads/ is not writable: set its permissions to 755 in the file manager.');
        }
        try {
            FormToken::issue('setup');   // creates storage/app.key if APP_KEY isn't set
        } catch (RuntimeException $e) {
            return $fail($e->getMessage() . ' Or create the storage/ folder next to public/ (permissions 755).');
        }

        // Migrations
        try {
            $result = Migrator::fromEnv()->applyPending();
        } catch (PDOException $e) {   // before RuntimeException, its parent: never show raw DB errors
            error_log('Installer: migrations failed: ' . $e->getMessage());
            return $fail('Database error while checking migrations (' . AdminAccount::dbErrorHint($e) . ').');
        } catch (RuntimeException $e) {
            return $fail($e->getMessage());
        }
        if ($result['applied'] !== []) {
            $msgs[] = ['type' => 'ok', 'text' => 'Applied ' . count($result['applied']) . ' migration(s): ' . implode(', ', $result['applied']) . '.'];
        }
        if ($result['error'] !== null) {
            error_log("Installer: migration {$result['failed']} failed: " . $result['error']->getMessage());
            return $fail("Migration {$result['failed']} failed (" . AdminAccount::dbErrorHint($result['error'])
                . '). Later migrations were not run. The full error is in the PHP error log.');
        }

        // Starter photos, one time-limited batch
        try {
            if (StarterPhotos::isDone()) {
                if ($msgs === []) {
                    $msgs[] = ['type' => 'ok', 'text' => 'Everything was already set up: nothing to do.'];
                }
                return ['messages' => $msgs, 'more' => false];
            }
            $photos = StarterPhotos::run(self::photoBudget($start));
        } catch (PDOException $e) {
            error_log('Installer: photos failed: ' . $e->getMessage());
            return $fail('Database error while loading photos (' . AdminAccount::dbErrorHint($e) . ').');
        } catch (RuntimeException $e) {
            return $fail($e->getMessage());
        } catch (Throwable $e) {
            error_log('Installer: photos failed: ' . $e->getMessage());
            return $fail('Loading photos failed. The full error is in the PHP error log.');
        }

        if ($photos['added'] > 0) {
            $msgs[] = ['type' => 'ok', 'text' => "Loaded {$photos['added']} photo(s)."];
        }
        foreach ($photos['errors'] as $error) {
            $msgs[] = ['type' => 'error', 'text' => $error];
        }
        if ($photos['done']) {
            $msgs[] = ['type' => 'ok', 'text' => 'All starter photos are loaded.'];
        } elseif ($photos['errors'] === []) {
            $msgs[] = ['type' => 'ok', 'text' => "{$photos['remaining']} photo(s) to go…"];
        }

        return ['messages' => $msgs, 'more' => !$photos['done'] && $photos['errors'] === []];
    }

    /**
     * Create the first admin. Refused once any admin exists, so the page can't be used to add more later.
     *
     * @return array<string, string> field => error (empty on success)
     */
    public static function createFirstAdmin(string $email, string $name, string $password, string $confirm): array
    {
        $errors = [];
        $cleanEmail = AdminAccount::email($email);
        $cleanName  = AdminAccount::name($name);
        if ($cleanEmail === null) {
            $errors['email'] = 'Enter a valid email address (max 191 characters).';
        }
        if ($cleanName === null) {
            $errors['name'] = 'Enter a name of 1–100 characters.';
        }
        $problem = AdminAccount::passwordProblem($password);
        if ($problem !== null) {
            $errors['password'] = $problem;
        } elseif (!hash_equals($password, $confirm)) {
            $errors['confirm'] = 'The passwords don\'t match.';
        }
        if ($errors !== []) {
            return $errors;
        }

        try {
            $pdo  = Connection::fromEnv();
            $lock = $pdo->prepare('SELECT GET_LOCK(:l, 5)');
            $lock->execute(['l' => self::ADMIN_LOCK]);
            if ((int) $lock->fetchColumn() !== 1) {
                return ['form' => 'Busy: please try again.'];
            }
            try {
                if (AdminAccount::count() > 0) {
                    return ['form' => 'An admin account already exists. Log in at /admin.'];
                }
                AdminAccount::create((string) $cleanEmail, (string) $cleanName, $password);
            } finally {
                $pdo->prepare('SELECT RELEASE_LOCK(:l)')->execute(['l' => self::ADMIN_LOCK]);
            }
        } catch (PDOException $e) {
            error_log('Installer: creating admin failed: ' . $e->getMessage());
            return ['form' => 'Could not create the account (' . AdminAccount::dbErrorHint($e) . ').'];
        }

        return [];
    }

    // ------------------------------------------------------------------ helpers

    /** Seconds the photo batch may use: about half of PHP's time limit, minus what has already been spent. */
    private static function photoBudget(float $start): float
    {
        $limit  = (int) ini_get('max_execution_time');
        $budget = $limit > 0 ? min(20.0, $limit * 0.5) : 20.0;

        return max(3.0, $budget - (microtime(true) - $start));
    }

    /**
     * @param list<array{state:string, text:string}> $items
     * @return array{id:string, title:string, state:string, items:list<array{state:string, text:string}>}
     */
    private static function step(string $id, string $title, array $items): array
    {
        $states = array_column($items, 'state');
        $state  = match (true) {
            in_array('fail', $states, true) => 'fail',
            in_array('todo', $states, true) => 'todo',
            in_array('warn', $states, true) => 'warn',
            default                         => 'done',
        };

        return ['id' => $id, 'title' => $title, 'state' => $state, 'items' => $items];
    }

    /** @return array{id:string, title:string, state:string, items:list<array{state:string, text:string}>} */
    private static function waiting(string $id, string $title): array
    {
        return ['id' => $id, 'title' => $title, 'state' => 'wait', 'items' => [['state' => 'wait', 'text' => 'Waiting for the steps above.']]];
    }

    /** "64M" → bytes; -1 (unlimited) stays negative. */
    private static function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return $value === '-1' ? -1 : 0;
        }
        $n = (int) $value;

        return match (strtoupper(substr($value, -1))) {
            'G'     => $n * 1024 ** 3,
            'M'     => $n * 1024 ** 2,
            'K'     => $n * 1024,
            default => $n,
        };
    }
}
