<?php

/**
 * Controller for the web installer, public/initialize.php (kept out of public/ so that file stays tiny and can show
 * a readable message on old PHP versions). See App\Setup\Installer for the steps themselves.
 *
 * Access: SETUP_KEY must be set in .env (min 24 chars) and typed into the page once per browser session.
 * Every POST is CSRF-checked and redirects back (post/redirect/get), so reloading never repeats an action.
 */

declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require APP_ROOT . '/src/bootstrap.php';

use App\Config\Env;
use App\Http\Session;
use App\Setup\Installer;

const SETUP_URL = '/initialize.php';

admin_headers();
header('X-Robots-Tag: noindex, nofollow');

$render = static function (array $vars): void {
    extract($vars, EXTR_SKIP);
    require APP_ROOT . '/views/setup/initialize.php';
};

// Locked until SETUP_KEY is configured: say how, and nothing else.
$setupKey = (string) Env::get('SETUP_KEY', '');
if (strlen($setupKey) < Installer::MIN_KEY_LENGTH) {
    http_response_code(403);
    $render(['mode' => 'locked', 'keyTooShort' => $setupKey !== '', 'suggestedKey' => bin2hex(random_bytes(20))]);
    exit;
}

Session::start();
// Tied to the key itself: changing or removing SETUP_KEY logs every browser out.
$keyTag = hash_hmac('sha256', 'setup-unlocked', $setupKey);
$authed = is_string($_SESSION['_setup'] ?? null) && hash_equals($keyTag, $_SESSION['_setup']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';

    if (!Session::verifyCsrf($_POST['csrf'] ?? null)) {
        $_SESSION['_setup_flash'] = [['type' => 'error', 'text' => 'The page had expired. Please try again.']];
    } elseif ($action === 'unlock') {
        $given = is_string($_POST['key'] ?? null) ? trim($_POST['key']) : '';
        if (hash_equals($setupKey, $given)) {
            Session::regenerate();
            $_SESSION['_setup'] = $keyTag;
        } else {
            // Slow down guessing (the key is long and random, so this is belt and braces).
            $fails = (int) ($_SESSION['_setup_fails'] ?? 0) + 1;
            $_SESSION['_setup_fails'] = $fails;
            sleep(min(5, $fails));
            $_SESSION['_setup_flash'] = [['type' => 'error', 'text' => 'That key doesn\'t match SETUP_KEY in .env.']];
        }
    } elseif (!$authed) {
        // Anything else needs the key first.
    } elseif ($action === 'run') {
        $result = Installer::run();
        $_SESSION['_setup_flash'] = $result['messages'];
        $_SESSION['_setup_more']  = $result['more'];
    } elseif ($action === 'admin') {
        $field = static fn (string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
        $errors = Installer::createFirstAdmin($field('email'), $field('name'), $field('password'), $field('confirm'));
        if ($errors === []) {
            $_SESSION['_setup_flash'] = [['type' => 'ok', 'text' => 'Admin account created. You can now log in at /admin.']];
        } elseif (isset($errors['form'])) {
            // Not about a field (e.g. an admin already exists, so the form may not even be shown): show it up top.
            $_SESSION['_setup_flash'] = [['type' => 'error', 'text' => $errors['form']]];
        } else {
            $_SESSION['_setup_admin'] = [
                'errors' => $errors,
                'email'  => mb_substr(trim($field('email')), 0, 191),
                'name'   => mb_substr(trim($field('name')), 0, 100),
            ];
        }
    } elseif ($action === 'lock') {
        unset($_SESSION['_setup']);
        Session::regenerate();
    }

    redirect(SETUP_URL);
}

$flash = $_SESSION['_setup_flash'] ?? [];
$more  = (bool) ($_SESSION['_setup_more'] ?? false);
$admin = $_SESSION['_setup_admin'] ?? ['errors' => [], 'email' => '', 'name' => ''];
unset($_SESSION['_setup_flash'], $_SESSION['_setup_more'], $_SESSION['_setup_admin']);

if (!$authed) {
    $render(['mode' => 'unlock', 'flash' => $flash, 'csrf' => Session::csrfToken()]);
    exit;
}

$steps = Installer::status();
$state = array_column($steps, 'state', 'id');

// "Run setup" handles folders, migrations and photos; it's offered when one of those has work to do
// and nothing before it needs fixing by hand.
$canRun = false;
foreach ($steps as $step) {
    if ($step['state'] === 'fail' && !in_array($step['id'], ['photos', 'admin'], true)) {
        break;
    }
    if (in_array($step['id'], ['folders', 'migrations', 'photos'], true) && in_array($step['state'], ['todo', 'fail'], true)) {
        $canRun = true;
    }
}

$render([
    'mode'      => 'steps',
    'flash'     => $flash,
    'csrf'      => Session::csrfToken(),
    'steps'     => $steps,
    'canRun'    => $canRun,
    'more'      => $more && $canRun,
    'needAdmin' => ($state['admin'] ?? '') === 'todo',
    'admin'     => $admin,
    'complete'  => array_diff(array_values($state), ['done', 'warn']) === [],
]);
