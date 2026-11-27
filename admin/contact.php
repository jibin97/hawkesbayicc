<?php

/** GET /admin/contact?id=N: one contact message in full. Opening a new message marks it as read. */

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

$id      = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$request = is_int($id) ? ContactRepository::find($id) : null;

if ($request === null) {
    http_response_code(404);
    echo View::render('admin/not-found', [
        'title' => 'Not found', 'user' => $user, 'csrf' => Session::csrfToken(), 'active' => 'contacts',
    ], 'admin/layout');
    return;
}

if ($request['status'] === 'new') {
    ContactRepository::setStatus($id, 'read');
    $request['status'] = 'read';
}

echo View::render('admin/contact', [
    'title'   => 'Contact request #' . $id,
    'user'    => $user,
    'csrf'    => Session::csrfToken(),
    'active'  => 'contacts',
    'request' => $request,
    'notice'  => Session::pullFlash(),
], 'admin/layout');
