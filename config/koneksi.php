<?php
/**
 * Konfigurasi & Koneksi Terpusat Database SIMAK-PIK
 * Prioritas: config/koneksi.local.php (opsional, gitignored) -> Env Variables -> fallback lokal.
 */

declare(strict_types=1);

$localConfig = __DIR__ . '/koneksi.local.php';
if (is_file($localConfig)) {
    require_once $localConfig;
}

$envHost = getenv('MYSQLHOST') ?: getenv('DB_HOST');
$envPort = getenv('MYSQLPORT') ?: getenv('DB_PORT');
$envUser = getenv('MYSQLUSER') ?: getenv('DB_USER');
$envPass = getenv('MYSQLPASSWORD') ?: getenv('DB_PASS');
$envName = getenv('MYSQLDATABASE') ?: getenv('DB_NAME');

if (!defined('DB_HOST')) {
    define('DB_HOST', ($envHost !== false && $envHost !== '') ? $envHost : '127.0.0.1');
}
if (!defined('DB_PORT')) {
    define('DB_PORT', ($envPort !== false && $envPort !== '') ? (int) $envPort : 3306);
}
if (!defined('DB_USER')) {
    define('DB_USER', ($envUser !== false && $envUser !== '') ? $envUser : 'root');
}
if (!defined('DB_PASS')) {
    define('DB_PASS', ($envPass !== false) ? $envPass : '');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', ($envName !== false && $envName !== '') ? $envName : 'simak_pik');
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', 'utf8mb4');
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = mysqli_init();
    if ($conn === false) {
        throw new mysqli_sql_exception('Gagal menginisialisasi MySQLi.');
    }

    mysqli_options($conn, MYSQLI_OPT_CONNECT_TIMEOUT, 5);
    mysqli_real_connect($conn, DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    mysqli_set_charset($conn, DB_CHARSET);
} catch (mysqli_sql_exception $e) {
    error_log('Koneksi database SIMAK-PIK gagal: ' . $e->getMessage());
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Gangguan Koneksi - SIMAK-PIK</title>';
    echo '<script src="https://cdn.tailwindcss.com"></script></head>';
    echo '<body class="bg-slate-50 text-slate-800 min-h-screen flex items-center justify-center p-6">';
    echo '<div class="max-w-md w-full bg-white border border-slate-200 rounded-xl shadow-sm p-6 text-center">';
    echo '<div class="w-12 h-12 mx-auto mb-4 rounded-full bg-amber-50 text-amber-500 flex items-center justify-center font-bold text-xl">!</div>';
    echo '<h1 class="text-lg font-bold text-slate-800 mb-2">Koneksi Basis Data Gagal</h1>';
    echo '<p class="text-sm text-slate-600">Sistem belum dapat terhubung ke database <strong>' . htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') . '</strong>. Pastikan layanan MySQL dan konfigurasi sudah benar.</p>';
    echo '</div></body></html>';
    exit;
}

/** @var \mysqli $conn */

function app_base_url(string $path = ''): string
{
    static $base = null;

    if ($base === null) {
        $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
        $appRoot = realpath(dirname(__DIR__));

        if ($docRoot !== false && $appRoot !== false) {
            $docRootNorm = str_replace('\\', '/', $docRoot);
            $appRootNorm = str_replace('\\', '/', $appRoot);

            if (stripos($appRootNorm, $docRootNorm) === 0) {
                $rel = substr($appRootNorm, strlen($docRootNorm));
                $rel = '/' . ltrim($rel, '/');
                $segments = array_map('rawurlencode', array_filter(explode('/', trim($rel, '/')), 'strlen'));
                $base = empty($segments) ? '' : '/' . implode('/', $segments);
            } else {
                $base = '';
            }
        } else {
            $base = '';
        }
    }

    $cleanPath = ltrim($path, '/');
    if ($cleanPath === '') {
        return $base === '' ? '/' : $base . '/';
    }

    return ($base === '' ? '' : $base) . '/' . $cleanPath;
}

function get_active_academic_period(mysqli $conn): array
{
    $default = [
        'id_tahun_akademik' => 0,
        'tahun_ajaran' => '-',
        'semester' => '-',
    ];

    try {
        $stmt = mysqli_prepare(
            $conn,
            "SELECT id_tahun_akademik, tahun_ajaran, semester FROM tahun_akademik WHERE status_aktif = 1 ORDER BY id_tahun_akademik DESC LIMIT 1"
        );
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        return $row ?: $default;
    } catch (mysqli_sql_exception $e) {
        error_log('Gagal memuat tahun akademik aktif: ' . $e->getMessage());
        return $default;
    }
}