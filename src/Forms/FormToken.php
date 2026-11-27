<?php

declare(strict_types=1);

namespace App\Forms;

use App\Config\Env;
use RuntimeException;

/**
 * Stateless, signed form token: proves the form was rendered by this site for this form, and when.
 * Used instead of a session-based CSRF token so public pages stay session-free and cacheable.
 * Format: "<form>.<issued unix time>.<hmac>"
 */
final class FormToken
{
    public const MIN_SECONDS = 3;          // faster than this is almost certainly a bot
    public const MAX_SECONDS = 6 * 3600;   // older than this: ask the visitor to resubmit

    public static function issue(string $form, ?int $now = null): string
    {
        $issued = (string) ($now ?? time());

        return $form . '.' . $issued . '.' . self::sign($form, $issued);
    }

    /** @return 'ok'|'too_fast'|'expired'|'invalid' */
    public static function check(mixed $token, string $form, ?int $now = null): string
    {
        if (!is_string($token) || substr_count($token, '.') !== 2) {
            return 'invalid';
        }
        [$tForm, $issued, $sig] = explode('.', $token);
        if ($tForm !== $form || preg_match('/^\d{10}$/', $issued) !== 1
            || !hash_equals(self::sign($form, $issued), $sig)) {
            return 'invalid';
        }

        $age = ($now ?? time()) - (int) $issued;
        if ($age < self::MIN_SECONDS) {
            return 'too_fast';
        }
        if ($age > self::MAX_SECONDS) {
            return 'expired';
        }

        return 'ok';
    }

    /** Keyed hash of a visitor IP for rate limiting (the raw IP is never stored). */
    public static function hashIp(string $ip): string
    {
        return hash_hmac('sha256', 'ip|' . $ip, self::key());
    }

    private static function sign(string $form, string $issued): string
    {
        return hash_hmac('sha256', $form . '|' . $issued, self::key());
    }

    /**
     * Signing key: APP_KEY from .env if set; otherwise a random key generated once and kept in
     * storage/app.key (outside the web root, gitignored), so the forms work without extra setup.
     */
    private static function key(): string
    {
        static $key = null;
        if ($key !== null) {
            return $key;
        }

        $env = (string) Env::get('APP_KEY', '');
        if ($env !== '') {
            if (strlen($env) < 32) {
                throw new RuntimeException('APP_KEY must be at least 32 characters.');
            }
            return $key = $env;
        }

        $dir  = dirname(__DIR__, 2) . '/storage';
        $file = $dir . '/app.key';
        $saved = is_file($file) ? trim((string) file_get_contents($file)) : '';
        if (strlen($saved) >= 64) {
            return $key = $saved;
        }
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create storage/ for the form key; set APP_KEY in .env instead.');
        }
        // Create-only ("x"): if another request wrote the file first, use theirs.
        $fh = @fopen($file, 'x');
        if ($fh === false) {
            $saved = trim((string) @file_get_contents($file));
            if (strlen($saved) >= 64) {
                return $key = $saved;
            }
            throw new RuntimeException('Cannot write storage/app.key; set APP_KEY in .env instead.');
        }
        $new = bin2hex(random_bytes(32));
        fwrite($fh, $new . "\n");
        fclose($fh);
        @chmod($file, 0600);

        return $key = $new;
    }
}
