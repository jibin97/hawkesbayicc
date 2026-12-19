<?php

/**
 * Create an admin user.
 *
 * Usage:
 *   php bin/create-admin.php [--email=you@example.com] [--name="Your Name"]
 *
 * Email and name are prompted for if not given. The password is always prompted for
 * (hidden, entered twice) and is never accepted as a flag, so it stays out of shell
 * history and process listings.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Auth\AdminAccount;

function fail(string $message): void
{
    fwrite(STDERR, "Error: {$message}\n");
    exit(1);
}

function readLineFromStdin(): string
{
    $line = fgets(STDIN);
    if ($line === false) {
        fail('No input received.');
    }

    return rtrim($line, "\r\n");
}

function prompt(string $label): string
{
    fwrite(STDOUT, $label);

    return trim(readLineFromStdin());
}

function promptHidden(string $label): string
{
    fwrite(STDOUT, $label);

    $isTty = stream_isatty(STDIN);
    if ($isTty) {
        shell_exec('stty -echo');
    }
    try {
        $value = readLineFromStdin();
    } finally {
        if ($isTty) {
            shell_exec('stty echo');
            fwrite(STDOUT, PHP_EOL);
        }
    }

    return $value;
}

function validateEmail(string $email): string
{
    $valid = AdminAccount::email($email);
    if ($valid === null) {
        fail('Please provide a valid email address (max 191 characters).');
    }

    return $valid;
}

function validateName(string $name): string
{
    $valid = AdminAccount::name($name);
    if ($valid === null) {
        fail('Name must be 1-100 characters with no control characters.');
    }

    return $valid;
}

$options = getopt('h', ['email:', 'name:', 'help']);
if ($options === false || isset($options['h']) || isset($options['help'])) {
    fwrite(STDOUT, "Usage: php bin/create-admin.php [--email=EMAIL] [--name=NAME]\n");
    exit(0);
}

$emailArg = $options['email'] ?? null;
$nameArg  = $options['name'] ?? null;
if (is_array($emailArg) || is_array($nameArg)) {
    fail('Pass --email and --name at most once each.');
}

$email = validateEmail($emailArg ?? prompt('Email: '));
$name  = validateName($nameArg ?? prompt('Name: '));

$password = promptHidden('Password (min ' . AdminAccount::MIN_PASSWORD_LENGTH . ' characters): ');
$problem  = AdminAccount::passwordProblem($password);
if ($problem !== null) {
    fail($problem);
}
if (!hash_equals($password, promptHidden('Confirm password: '))) {
    fail('Passwords do not match.');
}

try {
    $id = AdminAccount::create($email, $name, $password);
} catch (PDOException $e) {
    // Caught before RuntimeException (its parent). Never print the raw message: it can include the DB user and host.
    if (($e->errorInfo[1] ?? null) === 1062) {
        fail("A user with email {$email} already exists.");
    }
    fail('Database error (' . AdminAccount::dbErrorHint($e) . ').');
} catch (RuntimeException $e) {
    // Missing configuration (from Env::require); message names the key only.
    fail($e->getMessage() . ' (check .env)');
} finally {
    unset($password);
}

fwrite(STDOUT, "Created admin user #{$id} ({$email}).\n");
