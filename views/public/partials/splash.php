<?php
/**
 * Home page splash: the HBICC rising sun drawn as one continuous gold line, then the centre's name.
 *
 * Decorative only (aria-hidden): the page loads underneath and stays fully usable. Shown only when the inline head
 * script in layout.php adds `splash-on` to <html> (JS on, motion allowed, not seen in the last
 * SPLASH_REPLAY_MINUTES). Timing and fade-out are pure CSS, so it disappears even if site.js never runs;
 * site.js only adds tap/key-to-skip and removes the element afterwards.
 *
 * @var array $site
 */

// One path, one pen stroke: in from the right along the horizon, zig-zag out and back around the sun as rays
// (long and short alternating, with a gap at the top like the logo), over the sun's arc, out to the left.
$pt = static fn (float $r, float $deg): string => sprintf('%.1f %.1f', $r * cos(deg2rad($deg)), -$r * sin(deg2rad($deg)));

$sun   = 50;    // sun radius
$base  = 62;    // where the rays start
$rays  = [8, 20, 32, 44, 56, 68, 80, 100, 112, 124, 136, 148, 160, 172];
$d     = 'M170 0 L' . $base . ' 0';
foreach ($rays as $i => $deg) {
    $tip = ($i % 2 === 0) ? 124 : 98;   // alternate long and short rays
    $d  .= ' L' . $pt($base, $deg - 3.2) . ' L' . $pt($tip, $deg) . ' L' . $pt($base, $deg + 3.2);
}
$d .= " L-{$base} 0 L-{$sun} 0 A{$sun} {$sun} 0 0 1 {$sun} 0 L-170 0";
?>
<div class="splash" aria-hidden="true" data-splash>
    <div class="splash__inner">
        <svg class="splash__art" viewBox="-180 -136 360 148" width="360" height="148" focusable="false">
            <path class="splash__line" d="<?= e($d) ?>" pathLength="1"/>
        </svg>
        <p class="splash__eyebrow">Dance · Theatre · Music</p>
        <p class="splash__name"><?= e($site['name']) ?></p>
    </div>
</div>
