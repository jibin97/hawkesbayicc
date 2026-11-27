<?php
/**
 * @var array<string,mixed> $request
 * @var string              $csrf
 * @var string|null         $notice
 */
$r      = $request;
$id     = (int) $r['id'];
$labels = ['new' => 'New', 'read' => 'Read', 'replied' => 'Replied', 'archived' => 'Archived'];
$when   = static fn (?string $t): string => $t === null ? '' : date('j M Y, g:ia', strtotime($t));

// Status buttons offered for each current status.
$actions = match ($r['status']) {
    'replied'  => ['new' => 'Mark as unread', 'archived' => 'Archive'],
    'archived' => ['read' => 'Move back to inbox'],
    default    => ['replied' => 'Mark as replied', 'new' => 'Mark as unread', 'archived' => 'Archive'],
};
$statusForm = static function (string $status, string $label, bool $primary = false) use ($csrf, $id): string {
    return '<form method="post" action="/admin/contact/action">'
        . '<input type="hidden" name="csrf" value="' . e($csrf) . '">'
        . '<input type="hidden" name="id" value="' . $id . '">'
        . '<input type="hidden" name="action" value="status">'
        . '<input type="hidden" name="status" value="' . e($status) . '">'
        . '<button type="submit"' . ($primary ? '' : ' class="button--outline"') . '>' . e($label) . '</button></form>';
};
?>
<section>
    <p><a href="/admin/contacts">← All contact requests</a></p>

    <?php if ($notice !== null): ?>
        <p class="notice" role="status"><?= e($notice) ?></p>
    <?php endif; ?>

    <header class="inquiry-head">
        <span class="badge"><?= e($r['topic']) ?></span>
        <span class="badge badge--<?= e($r['status']) ?>"><?= e($labels[$r['status']]) ?></span>
        <h1><?= e($r['name']) ?></h1>
        <p class="text-muted">
            Received <?= e(date('l j F Y, g:ia', strtotime((string) $r['created_at']))) ?>
            <?php if ($r['replied_at'] !== null): ?> · Marked replied <?= e($when($r['replied_at'])) ?><?php endif; ?>
        </p>
    </header>

    <div class="inquiry-actions">
        <a class="button" href="mailto:<?= e($r['email']) ?>?subject=<?= rawurlencode('Re: your message to ' . site_name()) ?>">Reply by email</a>
        <?php if (!empty($r['phone'])): ?>
            <a class="button button--outline" href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) $r['phone'])) ?>">Call <?= e($r['phone']) ?></a>
        <?php endif; ?>
        <?php foreach ($actions as $status => $label): ?>
            <?= $statusForm($status, $label) ?>
        <?php endforeach; ?>
    </div>

    <div class="card">
        <dl class="details details--wide">
            <dt>Name</dt><dd><?= e($r['name']) ?></dd>
            <dt>Email</dt><dd class="break"><a href="mailto:<?= e($r['email']) ?>"><?= e($r['email']) ?></a></dd>
            <dt>Phone</dt><dd><?= $r['phone'] !== null ? e($r['phone']) : '—' ?></dd>
            <dt>Topic</dt><dd><?= e($r['topic']) ?></dd>
            <dt>Message</dt><dd class="pre-wrap break"><?= e($r['message']) ?></dd>
        </dl>
    </div>

    <form class="card admin-note" method="post" action="/admin/contact/action" id="note">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="action" value="note">
        <label for="note-text">Private note</label>
        <p class="form__help" id="note-help">Only admins see this, e.g. "Called back 3 Dec, sending timetable".</p>
        <textarea id="note-text" name="note" rows="4" maxlength="2000" aria-describedby="note-help"><?= e((string) $r['admin_note']) ?></textarea>
        <button type="submit" class="button--outline">Save note</button>
    </form>

    <p class="text-muted text-small">
        Email alert to the centre:
        <?php if ($r['alert_sent_at'] !== null): ?>
            sent <?= e($when($r['alert_sent_at'])) ?>.
        <?php else: ?>
            not sent<?= $r['alert_error'] !== null ? ' (' . e($r['alert_error']) . ')' : '' ?>.
        <?php endif; ?>
        Acknowledgement to the sender:
        <?= $r['ack_sent_at'] !== null ? 'sent ' . e($when($r['ack_sent_at']))
            : (\App\Config\Env::bool('CONTACT_ACK_ENABLED', false) ? 'not sent' : 'turned off (CONTACT_ACK_ENABLED)') ?>.
    </p>
</section>
