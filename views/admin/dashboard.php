<?php
/**
 * @var array{id:int,email:string,name:string,role:string} $user
 * @var array<string,int>|null $newCounts  null if the inquiries table isn't available yet
 * @var int|null               $contactNew null if the contact_requests table isn't available yet
 */
$labels = ['enrolment' => 'Enrolments', 'booking' => 'Band bookings'];
?>
<section>
    <h1>Dashboard</h1>
    <p>Welcome, <?= e($user['name']) ?>.</p>

    <h2 class="admin-subhead">New messages</h2>
    <?php if ($contactNew === null): ?>
        <p class="error">The contact requests table isn't set up yet. Run <code>php bin/migrate.php</code> (see INSTALL.md).</p>
    <?php endif; ?>
    <?php if ($newCounts === null): ?>
        <p class="error">The inquiries table isn't set up yet. Run migration 004 (see INSTALL.md).</p>
    <?php else: ?>
        <ul class="admin-stats">
            <?php if ($contactNew !== null): ?>
                <li>
                    <a class="card card--link" href="/admin/contacts?status=new">
                        <span class="admin-stats__n"><?= (int) $contactNew ?></span>
                        <span class="text-muted">Contact requests</span>
                    </a>
                </li>
            <?php endif; ?>
            <?php foreach ($labels as $type => $label): ?>
                <li>
                    <a class="card card--link" href="/admin/inquiries?type=<?= e($type) ?>&amp;status=new">
                        <span class="admin-stats__n"><?= (int) $newCounts[$type] ?></span>
                        <span class="text-muted"><?= e($label) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
        <p class="button-row"><a class="button" href="/admin/contacts">Contact requests</a> <a class="button button--outline" href="/admin/inquiries">Inquiries</a></p>
    <?php endif; ?>

    <h2 class="admin-subhead">Your account</h2>
    <dl class="details">
        <dt>Email</dt>
        <dd><?= e($user['email']) ?></dd>
        <dt>Role</dt>
        <dd><?= e(ucfirst($user['role'])) ?></dd>
    </dl>
</section>
