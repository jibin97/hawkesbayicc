<?php
/**
 * Public site layout.
 *
 * @var string|null $title       Page title (null on home: uses the full site title)
 * @var string      $description Meta description
 * @var string      $path        Current route path, for active nav state
 * @var array       $site        content/site.php
 * @var string      $content     Rendered (already escaped) page HTML
 */
use App\Config\Env;
use App\Seo;
use App\View;

$is404     = $path === '' && $title === 'Page not found';
$fullTitle = $title !== null
    ? $title . ' · ' . $site['short_name']
    : $site['name'] . ' · Indian Classical Dance, Theatre & Music in Hawke\'s Bay';

// Home page splash (partials/splash.php): SPLASH_ENABLED turns it off; it replays only after
// SPLASH_REPLAY_MINUTES (default 2; 0 = every load) since this browser last saw it.
$splash        = $path === '/' && Env::bool('SPLASH_ENABLED', true);
$splashMinutes = max(0, min(1440, (int) (Env::get('SPLASH_REPLAY_MINUTES', '2') ?? '2')));
?>
<!doctype html>
<html lang="en-NZ" class="no-js">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($fullTitle) ?></title>
    <?php if ($description !== ''): ?>
        <meta name="description" content="<?= e($description) ?>">
    <?php endif; ?>
    <meta name="theme-color" content="#111114">
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" href="/assets/brand/icon-192.png" type="image/png" sizes="192x192">
    <link rel="apple-touch-icon" href="/assets/brand/apple-touch-icon.png">
    <?php if (!$is404): ?>
        <link rel="canonical" href="<?= e(Seo::canonical($path)) ?>">
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="<?= e($site['name']) ?>">
        <meta property="og:locale" content="en_NZ">
        <meta property="og:title" content="<?= e($title ?? $site['name']) ?>">
        <?php if ($description !== ''): ?><meta property="og:description" content="<?= e($description) ?>"><?php endif; ?>
        <meta property="og:url" content="<?= e(Seo::canonical($path)) ?>">
        <meta property="og:image" content="<?= e(Seo::ogImage($path)) ?>">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta name="twitter:card" content="summary_large_image">
        <?php foreach (Seo::jsonLd($path, $site) as $block): ?>
            <script type="application/ld+json"><?= Seo::encode($block) ?></script>
        <?php endforeach; ?>
    <?php else: ?>
        <meta name="robots" content="noindex">
    <?php endif; ?>
    <script>document.documentElement.classList.replace('no-js', 'js');</script>
    <?php if ($splash): ?>
        <script>
            // Decide before first paint, so there is never a flash of the splash when it shouldn't show.
            (function (h, wait) {
                try {
                    var key = 'hbicc-splash', now = Date.now(), last = Number(localStorage.getItem(key)) || 0;
                    if (matchMedia('(prefers-reduced-motion: reduce)').matches || (wait > 0 && last <= now && now - last < wait)) return;
                    localStorage.setItem(key, String(now));
                    h.classList.add('splash-on');
                } catch (e) { /* storage blocked: skip the splash */ }
            })(document.documentElement, <?= $splashMinutes * 60000 ?>);
        </script>
    <?php endif; ?>
    <link rel="preload" href="/assets/fonts/plus-jakarta-sans-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="/assets/fonts/cormorant-garamond-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= e(asset('/assets/css/theme.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('/assets/css/site.css')) ?>">
    <script src="<?= e(asset('/assets/js/site.js')) ?>" defer></script>
</head>
<body class="public">
    <?php if ($splash): ?>
        <?= View::partial('public/partials/splash', ['site' => $site]) ?>
    <?php endif; ?>
    <a class="skip-link" href="#main">Skip to content</a>

    <?= View::partial('public/partials/header', ['site' => $site, 'path' => $path]) ?>

    <main id="main" tabindex="-1">
        <?= $content ?>
    </main>

    <?= View::partial('public/partials/footer', ['site' => $site]) ?>
    <?= View::partial('public/partials/mobile-bar', ['site' => $site, 'path' => $path]) ?>
</body>
</html>
