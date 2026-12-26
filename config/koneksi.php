<?php
/**
 * Konfigurasi & Koneksi Terpusat Database SIMAK-PIK
 *
 * Prioritas konfigurasi:
 * 1. config/koneksi.local.php (jika ada, untuk kredensial hosting InfinityFree / lokal)
 * 2. Environment variables (DB_HOST, DB_PORT, DB_USER, DB_PASS, DB_NAME, DB_CHARSET)
 * 3. Fallback default lokal Laragon
 */

declare(strict_types=1);

$localConfig = __DIR__ . '/koneksi.local.php';
if (is_file($localConfig)) {
    require_once $localConfig;
}

/**
 * Membaca nilai environment variable secara aman tanpa bergantung pada satu sumber saja.
 */
function simak_env_value(string $key): ?string
{
    $val = getenv($key);
    if ($val !== false) {
        return (string) $val;
    }
    if (isset($_ENV[$key])) {
        return (string) $_ENV[$key];
    }
    if (isset($_SERVER[$key])) {
        return (string) $_SERVER[$key];
    }
    return null;
}

if (!defined('DB_HOST')) {
    $envHost = simak_env_value('DB_HOST');
    define('DB_HOST', ($envHost !== null && $envHost !== '') ? $envHost : 'localhost');
}
if (!defined('DB_PORT')) {
    $envPort = simak_env_value('DB_PORT');
    define('DB_PORT', ($envPort !== null && $envPort !== '' && (int) $envPort > 0) ? (int) $envPort : 3306);
}
if (!defined('DB_USER')) {
    $envUser = simak_env_value('DB_USER');
    define('DB_USER', ($envUser !== null && $envUser !== '') ? $envUser : 'user_simakpik');
}
if (!defined('DB_PASS')) {
    $envPass = simak_env_value('DB_PASS');
    define('DB_PASS', $envPass !== null ? $envPass : 'simakpik2026');
}
if (!defined('DB_NAME')) {
    $envName = simak_env_value('DB_NAME');
    define('DB_NAME', ($envName !== null && $envName !== '') ? $envName : 'db_simak_pik');
}
if (!defined('DB_CHARSET')) {
    $envCharset = simak_env_value('DB_CHARSET');
    define('DB_CHARSET', ($envCharset !== null && $envCharset !== '') ? $envCharset : 'utf8mb4');
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = mysqli_init();
    if ($conn === false) {
        throw new mysqli_sql_exception('Gagal menginisialisasi ekstensi MySQLi.');
    }

    mysqli_options($conn, MYSQLI_OPT_CONNECT_TIMEOUT, 10);
    mysqli_real_connect($conn, (string) DB_HOST, (string) DB_USER, (string) DB_PASS, (string) DB_NAME, (int) DB_PORT);
    mysqli_set_charset($conn, (string) DB_CHARSET);
} catch (mysqli_sql_exception $e) {
    $errCode = (int) $e->getCode();
    error_log('Koneksi database SIMAK-PIK gagal [' . $errCode . ']: ' . $e->getMessage());

    $safeHint = 'Periksa kembali konfigurasi koneksi pada server atau hubungi administrator.';
    if ($errCode === 1045) {
        $safeHint = 'Autentikasi basis data ditolak. Periksa kecocokan username dan password database hosting Anda.';
    } elseif ($errCode === 1044 || $errCode === 1049) {
        $safeHint = 'Basis data tujuan tidak ditemukan atau tidak dapat diakses oleh user tersebut. Periksa nama database (format if0_..._...).';
    } elseif ($errCode === 2002 || $errCode === 2003 || $errCode === 2006) {
        $safeHint = 'Server basis data tidak dapat dijangkau. Periksa host MySQL atau pastikan aplikasi dijalankan dari server hosting (bukan localhost ke host remote InfinityFree).';
    }

    http_response_code(500);
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">';
    echo '<title>Gangguan Koneksi - SIMAK-PIK</title>';
    echo '<script src="https://cdn.tailwindcss.com"></script></head>';
    echo '<body class="bg-slate-50 text-slate-800 min-h-screen flex items-center justify-center p-6">';
    echo '<div class="max-w-md w-full bg-white border border-slate-200 rounded-xl shadow-sm p-6 text-center">';
    echo '<div class="w-12 h-12 mx-auto mb-4 rounded-full bg-amber-50 text-amber-500 flex items-center justify-center font-bold text-xl">!</div>';
    echo '<h1 class="text-lg font-bold text-slate-800 mb-2">Koneksi Basis Data Gagal</h1>';
    echo '<p class="text-sm text-slate-600">' . htmlspecialchars($safeHint, ENT_QUOTES, 'UTF-8') . '</p>';
    echo '<p class="text-xs text-slate-400 mt-3 font-mono">Kode Galat MySQL: ' . $errCode . '</p>';
    echo '</div></body></html>';
    exit;
}

/** @var \mysqli $conn */

/**
 * Menghasilkan URL absolut terhadap root aplikasi SIMAK-PIK,
 * aman baik di root domain (/htdocs InfinityFree) maupun subfolder (Laragon /SIMAK_PIK).
 */
function app_base_url(string $path = ''): string
{
    static $base = null;

    if ($base === null) {
        $base = '';
        $resolved = false;
        $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string) $_SERVER['DOCUMENT_ROOT']) : false;
        $appRoot = realpath(dirname(__DIR__));

        if ($docRoot !== false && $appRoot !== false) {
            $docRootNorm = rtrim(str_replace('\\', '/', $docRoot), '/');
            $appRootNorm = rtrim(str_replace('\\', '/', $appRoot), '/');

            $isSameOrSub = ($appRootNorm === $docRootNorm)
                || (stripos($appRootNorm, $docRootNorm . '/') === 0);

            if ($isSameOrSub) {
                $rel = substr($appRootNorm, strlen($docRootNorm));
                $segments = array_map('rawurlencode', array_filter(explode('/', trim((string) $rel, '/')), 'strlen'));
                $base = empty($segments) ? '' : '/' . implode('/', $segments);
                $resolved = true;
            }
        }

        if (!$resolved && $appRoot !== false && !empty($_SERVER['SCRIPT_FILENAME']) && !empty($_SERVER['SCRIPT_NAME'])) {
            $appRootNorm = rtrim(str_replace('\\', '/', $appRoot), '/');
            $scriptFile = realpath((string) $_SERVER['SCRIPT_FILENAME']);
            if ($scriptFile !== false) {
                $scriptFileNorm = str_replace('\\', '/', $scriptFile);
                if (stripos($scriptFileNorm, $appRootNorm . '/') === 0) {
                    $relScript = substr($scriptFileNorm, strlen($appRootNorm));
                    $scriptName = str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']);
                    if ($relScript !== '' && substr($scriptName, -strlen($relScript)) === $relScript) {
                        $prefix = substr($scriptName, 0, -strlen($relScript));
                        $base = rtrim($prefix, '/');
                    }
                }
            }
        }
    }

    $cleanPath = ltrim($path, '/');
    if ($cleanPath === '') {
        return $base === '' ? '/' : $base . '/';
    }

    return ($base === '' ? '' : $base) . '/' . $cleanPath;
}

/**
 * Mengambil periode tahun akademik yang berstatus aktif.
 */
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
