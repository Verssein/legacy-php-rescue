<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/view.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/proposals.php';
require_once __DIR__ . '/inventory.php';
require_once __DIR__ . '/freight.php';

ini_set('display_errors', '0');
// Pages are buffered so that a failure halfway through can still become a clean error page.
ob_start();
set_exception_handler(function (Throwable $e): void {
    error_log((string) $e);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    render_error(500, 'Something went wrong on our side. The details have been logged.');
});

session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax', 'use_strict_mode' => true]);
$db = db_connect();
