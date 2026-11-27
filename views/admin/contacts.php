<?php
/**
 * @var list<array<string,mixed>> $rows
 * @var int               $total
 * @var int               $page
 * @var int               $pages
 * @var string|null       $status null = inbox, 'all', or one status
 * @var string            $q
 * @var array<string,int> $counts per status
 * @var string|null       $notice
 * @var string|null       $dbError
 */
$statusLabels = ['new' => 'New', 'read' => 'Read', 'replied' => 'Replied', 'archived' => 'Archived'];
$inboxCount   = $counts['new'] + $counts['read'] + $counts['replied'];
$filters      = [['', 'Inbox', $inboxCount]];
foreach ($statusLabels as $key => $label) {
    $filters[] = [$key, $label, $counts[$key]];
}
$filters[] = ['all', 'All', array_sum($counts)];

$url = static function (array $params) use ($status, $q): string {
    $query = array_merge(['status' => $status, 'q' => $q], $params);
    $query = array_filter($query, static fn ($v) => $v !== null && $v !== '' && $v !== 1);
    return '/admin/contacts' . ($query === [] ? '' : '?' . http_build_query($query));
};
?>
<section>
    <h1>Contact requests</h1>
    <p class="text-muted">Messages sent with the website's contact form. Enrolments and band bookings are in <a href="/admin/inquiries">Inquiries</a>.</p>

    <?php if ($notice !== null): ?>
        <p class="notice" role="status"><?= e($notice) ?></p>
    <?php endif; ?>
    <?php if ($dbError !== null): ?>
        <p class="notice notice--error" role="alert"><?= e($dbError) ?></p>
    <?php endif; ?>

    <nav class="admin-filters" aria-label="Filter by status">
        <?php foreach ($filters as [$key, $label, $n]):
            $current = ($status ?? '') === $key; ?>
            <a href="<?= e($url(['status' => $key, 'page' => null])) ?>" <?= $current ? 'aria-current="page"' : '' ?>>
                <?= e($label) ?> <span class="count<?= $key === 'new' && $n > 0 ? '' : ' count--muted' ?>"><?= (int) $n ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <form class="admin-search" method="get" action="/admin/contacts" role="search">
        <?php if ($status !== null): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
        <label for="contact-q" class="visually-hidden">Search contact requests</label>
        <input id="contact-q" name="q" type="search" value="<?= e($q) ?>" maxlength="100" placeholder="Search name, email, phone or message" autocomplete="off">
        <button type="submit" class="button--outline">Search</button>
        <?php if ($q !== ''): ?><a class="admin-search__clear" href="<?= e($url(['q' => null, 'page' => null])) ?>">Clear</a><?php endif; ?>
    </form>

    <?php if ($rows === []): ?>
        <p class="card empty"><?= $q !== '' ? 'No contact requests match “' . e($q) . '”.' : 'No contact requests here.' ?></p>
    <?php else: ?>
        <p class="text-muted text-small"><?= (int) $total ?> request<?= $total === 1 ? '' : 's' ?><?= $q !== '' ? ' matching “' . e($q) . '”' : '' ?></p>
        <ul class="inbox">
            <?php foreach ($rows as $r): ?>
                <li class="inbox__item<?= $r['status'] === 'new' ? ' inbox__item--new' : '' ?>">
                    <a class="inbox__link" href="/admin/contact?id=<?= (int) $r['id'] ?>">
                        <span class="inbox__top">
                            <span class="badge"><?= e($r['topic']) ?></span>
                            <?php if ($r['status'] !== 'read'): ?>
                                <span class="badge badge--<?= e($r['status']) ?>"><?= e($statusLabels[$r['status']]) ?></span>
                            <?php endif; ?>
                            <time class="inbox__time" datetime="<?= e(str_replace(' ', 'T', (string) $r['created_at'])) ?>"><?= e(date('j M Y, g:ia', strtotime((string) $r['created_at']))) ?></time>
                        </span>
                        <span class="inbox__subject"><?= e($r['name']) ?></span>
                        <span class="inbox__from"><?= e($r['email']) ?><?= $r['phone'] !== null ? ' · ' . e($r['phone']) : '' ?></span>
                        <span class="inbox__preview"><?= e(mb_strimwidth((string) $r['preview'], 0, 140, '…')) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php if ($pages > 1): ?>
            <nav class="pager" aria-label="Pages">
                <?php if ($page > 1): ?><a href="<?= e($url(['page' => $page - 1])) ?>">← Newer</a><?php endif; ?>
                <span>Page <?= (int) $page ?> of <?= (int) $pages ?></span>
                <?php if ($page < $pages): ?><a href="<?= e($url(['page' => $page + 1])) ?>">Older →</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
