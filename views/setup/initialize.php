<?php
/**
 * Web installer page (public/initialize.php → src/Setup/page.php).
 *
 * @var string $mode 'locked' | 'unlock' | 'steps'
 * locked: @var bool $keyTooShort, @var string $suggestedKey
 * unlock: @var list<array{type:string,text:string}> $flash, @var string $csrf
 * steps:  plus @var list<array{id:string,title:string,state:string,items:list<array{state:string,text:string}>}> $steps,
 *         @var bool $canRun, @var bool $more, @var bool $needAdmin, @var bool $complete,
 *         @var array{errors:array<string,string>,email:string,name:string} $admin
 */
$flash ??= [];
$marks = [
    'done' => ['✓', 'Done'],
    'todo' => ['○', 'To do'],
    'warn' => ['!', 'Warning'],
    'fail' => ['✗', 'Needs fixing'],
    'wait' => ['…', 'Waiting'],
];
$mark = static function (string $state) use ($marks): string {
    [$symbol, $label] = $marks[$state] ?? $marks['wait'];

    return '<span class="setup-mark setup-mark--' . e($state) . '" aria-hidden="true">' . e($symbol) . '</span>'
        . '<span class="visually-hidden">' . e($label) . ': </span>';
};
$fieldError = static function (string $field) use (&$admin): string {
    $msg = $admin['errors'][$field] ?? null;

    return $msg === null ? '' : '<p class="field__error" id="' . e($field) . '-error">' . e($msg) . '</p>';
};
$invalid = static function (string $field) use (&$admin): string {
    return isset($admin['errors'][$field]) ? ' aria-invalid="true" aria-describedby="' . e($field) . '-error"' : '';
};
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Set up · <?= e(site_name()) ?></title>
    <meta name="theme-color" content="#0A0809">
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="stylesheet" href="<?= e(asset('/assets/css/theme.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('/assets/css/site.css')) ?>">
    <script src="<?= e(asset('/assets/js/admin.js')) ?>" defer></script>
</head>
<body class="admin">
    <a class="skip-link" href="#main">Skip to content</a>
    <header class="site-header">
        <div class="wrap header-row">
            <span class="brand"><?= e(site_name()) ?> <small>Set up</small></span>
            <?php if ($mode === 'steps'): ?>
                <form method="post" action="/initialize.php" class="logout">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <button type="submit" name="action" value="lock">Lock this page</button>
                </form>
            <?php endif; ?>
        </div>
    </header>

    <main id="main" class="wrap setup">
        <?php if ($mode === 'locked'): ?>
            <section class="card setup-card">
                <h1>Set up this website</h1>
                <?php if ($keyTooShort): ?>
                    <p class="error" role="alert">SETUP_KEY in .env is too short: it must be at least <?= App\Setup\Installer::MIN_KEY_LENGTH ?> characters.</p>
                <?php endif; ?>
                <p>This page sets up the database, photos and first admin account. To protect it, it only works once
                    you have added a setup key to the site's <code>.env</code> file:</p>
                <ol class="setup-howto">
                    <li>In your hosting file manager, open the folder <em>above</em> <code>public</code>.
                        If there is no <code>.env</code> file, copy <code>.env.example</code> and name the copy <code>.env</code>.</li>
                    <li>Fill in <code>DB_HOST</code>, <code>DB_PORT</code>, <code>DB_NAME</code>, <code>DB_USERNAME</code> and
                        <code>DB_PASSWORD</code> with the database you created in your hosting panel.</li>
                    <li>Add a line with a long random key, for example this one (made just now, shown only on this screen):
                        <code class="setup-key">SETUP_KEY=<?= e($suggestedKey) ?></code></li>
                    <li>Save the file and reload this page.</li>
                </ol>
            </section>

        <?php elseif ($mode === 'unlock'): ?>
            <section class="card login">
                <h1>Set up this website</h1>
                <?php foreach ($flash as $msg): ?>
                    <p class="<?= $msg['type'] === 'error' ? 'error' : 'notice' ?>" role="alert"><?= e($msg['text']) ?></p>
                <?php endforeach; ?>
                <form method="post" action="/initialize.php">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <label for="key">Setup key</label>
                    <p class="field__help">The value of <code>SETUP_KEY</code> in the site's <code>.env</code> file.</p>
                    <input id="key" name="key" type="password" autocomplete="off" autocapitalize="off" spellcheck="false" required autofocus>
                    <button type="submit" name="action" value="unlock">Continue</button>
                </form>
            </section>

        <?php else: ?>
            <h1>Set up this website</h1>

            <?php if ($flash !== []): ?>
                <div class="setup-messages" role="status">
                    <?php foreach ($flash as $msg): ?>
                        <p class="<?= $msg['type'] === 'error' ? 'error' : 'notice' ?>"><?= e($msg['text']) ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($complete): ?>
                <div class="card setup-done">
                    <h2>Setup is complete</h2>
                    <p>The website is ready. <strong>Now delete <code>public/initialize.php</code></strong> in the file manager,
                        or empty <code>SETUP_KEY</code> in <code>.env</code>, so nobody else can use this page.
                        (Keep a copy if you'd like to run it again after uploading a new version of the site:
                        it applies any new database changes.)</p>
                    <div class="button-row">
                        <a class="button" href="/admin">Go to the admin</a>
                        <a class="button button--outline" href="/">View the site</a>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($more): ?>
                <form method="post" action="/initialize.php" class="card setup-continue" data-autocontinue>
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <p>Loading photos in small batches so the server doesn't time out. This continues by itself;
                        if it stops, press the button.</p>
                    <button type="submit" name="action" value="run">Continue loading photos</button>
                </form>
            <?php elseif ($canRun): ?>
                <form method="post" action="/initialize.php" class="setup-run" data-busy-text="Working…">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <p>Runs every step marked ○ below, in order, and skips what is already done.</p>
                    <button type="submit" name="action" value="run">Run setup</button>
                </form>
            <?php endif; ?>

            <ol class="setup-steps">
                <?php foreach ($steps as $step): ?>
                    <li class="setup-step setup-step--<?= e($step['state']) ?>">
                        <h2 class="setup-step__title"><?= $mark($step['state']) ?><?= e($step['title']) ?></h2>
                        <ul class="setup-items">
                            <?php foreach ($step['items'] as $item): ?>
                                <li><?= $mark($item['state']) ?><?= e($item['text']) ?></li>
                            <?php endforeach; ?>
                        </ul>

                        <?php if ($step['id'] === 'admin' && $needAdmin): ?>
                            <form method="post" action="/initialize.php" class="setup-admin" novalidate>
                                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                <div class="field">
                                    <label for="email">Email</label>
                                    <?= $fieldError('email') ?>
                                    <input id="email" name="email" type="email" autocomplete="username" inputmode="email" maxlength="191"
                                           value="<?= e($admin['email']) ?>" required<?= $invalid('email') ?>>
                                </div>
                                <div class="field">
                                    <label for="name">Name</label>
                                    <?= $fieldError('name') ?>
                                    <input id="name" name="name" type="text" autocomplete="name" maxlength="100"
                                           value="<?= e($admin['name']) ?>" required<?= $invalid('name') ?>>
                                </div>
                                <div class="field">
                                    <label for="password">Password</label>
                                    <p class="field__help">At least <?= App\Auth\AdminAccount::MIN_PASSWORD_LENGTH ?> characters.</p>
                                    <?= $fieldError('password') ?>
                                    <input id="password" name="password" type="password" autocomplete="new-password"
                                           minlength="<?= App\Auth\AdminAccount::MIN_PASSWORD_LENGTH ?>" required<?= $invalid('password') ?>>
                                </div>
                                <div class="field">
                                    <label for="confirm">Confirm password</label>
                                    <?= $fieldError('confirm') ?>
                                    <input id="confirm" name="confirm" type="password" autocomplete="new-password" required<?= $invalid('confirm') ?>>
                                </div>
                                <button type="submit" name="action" value="admin">Create admin account</button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </main>
</body>
</html>
