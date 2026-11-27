<?php

/** POST /admin/contact/action: change a contact message's status, or save the private admin note. */

declare(strict_types=1);

use App\Auth\Auth;
use App\Contact\ContactRepository;
use App\Http\Session;

if (!defined('APP_ROOT')) {
    http_response_code(404);
    exit;
}

Session::start();
admin_headers();
Auth::requireLogin();

if (!Session::verifyCsrf($_POST['csrf'] ?? null)) {
    Session::setFlash('Your session expired. Please try again.');
    redirect('/admin/contacts');
}

$id     = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';

if (!is_int($id) || !in_array($action, ['status', 'note'], true) || ContactRepository::find($id) === null) {
    http_response_code(400);
    Session::setFlash('That change could not be made.');
    redirect('/admin/contacts');
}

if ($action === 'note') {
    $note = is_string($_POST['note'] ?? null) ? trim(str_replace("\r\n", "\n", $_POST['note'])) : null;
    if ($note === null || mb_strlen($note) > 2000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $note) === 1) {
        Session::setFlash('The note could not be saved: keep it under 2000 characters.');
        redirect('/admin/contact?id=' . $id . '#note');
    }
    ContactRepository::setNote($id, $note === '' ? null : $note);
    Session::setFlash($note === '' ? 'Note removed.' : 'Note saved.');
    redirect('/admin/contact?id=' . $id . '#note');
}

$status = is_string($_POST['status'] ?? null) ? $_POST['status'] : '';
if (!in_array($status, ContactRepository::STATUSES, true)) {
    http_response_code(400);
    Session::setFlash('That change could not be made.');
    redirect('/admin/contact?id=' . $id);
}

ContactRepository::setStatus($id, $status);
$labels = ['new' => 'marked as unread', 'read' => 'moved back to the inbox', 'replied' => 'marked as replied', 'archived' => 'archived'];
Session::setFlash("Contact request #{$id} {$labels[$status]}.");

// Unread and archived: back to the list (the item has left this view); otherwise stay on it.
redirect(in_array($status, ['new', 'archived'], true) ? '/admin/contacts' : '/admin/contact?id=' . $id);
