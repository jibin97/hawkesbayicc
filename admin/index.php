<?php

/** GET /admin — admin home (dashboard). */

declare(strict_types=1);

use App\Auth\Auth;
use App\Contact\ContactRepository;
use App\Http\Session;
use App\Inquiries\InquiryRepository;
use App\View;

if (!defined('APP_ROOT')) {
    http_response_code(404);
    exit;
}

Session::start();
admin_headers();
$user = Auth::requireLogin();

try {
    $newCounts = InquiryRepository::newCounts();
} catch (PDOException $e) {
    error_log('Dashboard: inquiries unavailable: ' . $e->getMessage());
    $newCounts = null;
}

try {
    $contactNew = ContactRepository::statusCounts()['new'];
} catch (PDOException $e) {
    error_log('Dashboard: contact requests unavailable: ' . $e->getMessage());
    $contactNew = null;
}

echo View::render('admin/dashboard', [
    'title'     => 'Dashboard',
    'user'      => $user,
    'csrf'      => Session::csrfToken(),
    'active'    => 'dashboard',
    'newCounts' => $newCounts,
    'contactNew' => $contactNew,
], 'admin/layout');
