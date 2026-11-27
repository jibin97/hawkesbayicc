<?php

/** GET /admin/contacts: contact form messages, with status filter, search and pagination. */

declare(strict_types=1);

use App\Auth\Auth;
use App\Contact\ContactRepository;
use App\Http\Session;
use App\View;

if (!defined('APP_ROOT')) {
    http_response_code(404);
    exit;
}

Session::start();
admin_headers();
$user = Auth::requireLogin();

// Whitelisted / normalised filters. No status = inbox (everything except archived).
$rawStatus = $_GET['status'] ?? null;
$status    = is_string($rawStatus) && ($rawStatus === 'all' || in_array($rawStatus, ContactRepository::STATUSES, true)) ? $rawStatus : null;
$q         = is_string($_GET['q'] ?? null) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', $_GET['q'])), 0, 100) : '';
$page      = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]) ?: 1;

$perPage = 25;
$dbError = null;
try {
    $result = ContactRepository::paginate($status, $q, $page, $perPage);
    $counts = ContactRepository::statusCounts();
} catch (PDOException $e) {
    error_log('Contact list: ' . $e->getMessage());
    $result  = ['rows' => [], 'total' => 0];
    $counts  = array_fill_keys(ContactRepository::STATUSES, 0);
    $dbError = "Contact requests can't be loaded. Is migration 006 applied? (php bin/migrate.php)";
}

echo View::render('admin/contacts', [
    'title'   => 'Contact requests',
    'user'    => $user,
    'csrf'    => Session::csrfToken(),
    'active'  => 'contacts',
    'rows'    => $result['rows'],
    'total'   => $result['total'],
    'page'    => $page,
    'pages'   => max(1, (int) ceil($result['total'] / $perPage)),
    'status'  => $status,
    'q'       => $q,
    'counts'  => $counts,
    'notice'  => Session::pullFlash(),
    'dbError' => $dbError,
], 'admin/layout');
