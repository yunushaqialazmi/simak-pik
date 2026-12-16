<?php
/**
 * Penghancur Sesi (Logout) SIMAK-PIK
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/koneksi.php';

// 1. Kosongkan seluruh data sesi di memori server
$_SESSION = [];

// 2. Hapus cookie sesi di browser pengguna
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        [
            'expires'  => time() - 42000,
            'path'     => $params['path'] ?: '/',
            'domain'   => $params['domain'] ?? '',
            'secure'   => (bool) ($params['secure'] ?? false),
            'httponly' => (bool) ($params['httponly'] ?? true),
            'samesite' => 'Lax',
        ]
    );
}

// 3. Hancurkan sesi di penyimpanan server
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}

// 4. Cegah browser menyimpan cache halaman terproteksi
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');

// 5. Arahkan kembali ke halaman login dengan status keluar aman
header('Location: ' . app_base_url('login.php?logged_out=1'));
exit;