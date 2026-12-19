<?php

/**
 * Web installer for hosting without SSH: open https://your-site/initialize.php (see INSTALL.md).
 * Needs SETUP_KEY in .env. Delete this file, or empty SETUP_KEY, once the site is set up.
 *
 * This file uses only old PHP syntax, so a server on PHP 7 shows the message below instead of a blank error page.
 */

if (PHP_VERSION_ID < 80000) {
    header('Content-Type: text/plain; charset=utf-8', true, 500);
    echo 'This site needs PHP 8.0 or newer, but this server runs PHP ' . PHP_VERSION . ".\n"
        . "Choose a newer PHP version in your hosting control panel (e.g. cPanel > MultiPHP Manager), then reload.\n";
    exit;
}

define('APP_ROOT', dirname(__DIR__));

require APP_ROOT . '/src/Setup/page.php';
