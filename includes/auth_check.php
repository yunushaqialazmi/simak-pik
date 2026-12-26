<?php
/**
 * Middleware Autentikasi & Otorisasi Berbasis PHP Session
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/koneksi.php';

if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || empty($_SESSION['user']['id_user'])) {
    header('Location: ' . app_base_url('login.php'));
    exit;
}

/**
 * Mengembalikan data user aktif dari session.
 */
function current_user(): array
{
    return $_SESSION['user'];
}

/**
 * Membatasi akses halaman hanya untuk role tertentu.
 *
 * @param string[] $allowedRoles
 */
function require_role(array $allowedRoles): void
{
    $user = current_user();
    if (!in_array($user['role'] ?? '', $allowedRoles, true)) {
        http_response_code(403);
        set_flash('error', 'Anda tidak memiliki hak akses untuk membuka halaman tersebut.');
        header('Location: ' . app_base_url('index.php'));
        exit;
    }
}

/**
 * Label human-readable untuk role pengguna.
 */
function role_label(string $role): string
{
    $labels = [
        'mahasiswa'   => 'Mahasiswa',
        'dosen'       => 'Dosen Pembimbing',
        'guru_pamong' => 'Guru Pamong',
        'admin_prodi' => 'Admin Prodi',
    ];

    return $labels[$role] ?? 'Pengguna';
}

/**
 * Menyimpan pesan flash untuk ditampilkan sebagai toast notification.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash_message'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Mengambil dan menghapus pesan flash dari session.
 */
function get_flash(): ?array
{
    if (!isset($_SESSION['flash_message']) || !is_array($_SESSION['flash_message'])) {
        return null;
    }

    $flash = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
    return $flash;
}

$activeUser = current_user();
$activePeriod = get_active_academic_period($conn);

/**
 * Helper escaping XSS standar SIMAK-PIK.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Mengambil atau membuat CSRF token sesi untuk semua form POST.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return (string) $_SESSION['csrf_token'];
}

/**
 * Memvalidasi CSRF token yang dikirimkan form POST.
 */
function verify_csrf(?string $token): bool
{
    if ($token === null || $token === '') {
        return false;
    }

    return hash_equals(csrf_token(), $token);
}

/**
 * Mengambil nama tampilan user dari tabel master sesuai role (Prepared Statement).
 */
function resolve_user_display_name(mysqli $conn, string $role, string $refId, string $fallback): string
{
    $sqlMap = [
        'mahasiswa'   => 'SELECT nama_mahasiswa AS nama FROM mahasiswa WHERE nim = ? LIMIT 1',
        'dosen'       => 'SELECT nama_dosen AS nama FROM dosen WHERE nip = ? LIMIT 1',
        'guru_pamong' => 'SELECT nama_guru AS nama FROM guru_pamong WHERE id_guru_pamong = ? LIMIT 1',
        'admin_prodi' => 'SELECT nama_admin AS nama FROM admin_prodi WHERE id_admin = ? LIMIT 1',
    ];

    if (!isset($sqlMap[$role])) {
        return $fallback;
    }

    try {
        $stmt = mysqli_prepare($conn, $sqlMap[$role]);
        mysqli_stmt_bind_param($stmt, 's', $refId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        return !empty($row['nama']) ? (string) $row['nama'] : $fallback;
    } catch (mysqli_sql_exception $e) {
        error_log('Gagal mengambil nama user quick-switch: ' . $e->getMessage());
        return $fallback;
    }
}

/**
 * Daftar akun demo untuk Role Quick-Switcher di Topbar.
 *
 * @return array<int, array{username: string, role_label: string, subtitle: string}>
 */
function demo_switch_accounts(): array
{
    return [
        [
            'username'   => 'admin_rina',
            'role_label' => 'Admin Prodi',
            'subtitle'   => 'Rina Kartikasari, S.Kom.',
        ],
        [
            'username'   => 'dosen_ahmad',
            'role_label' => 'Dosen Pembimbing',
            'subtitle'   => 'Dr. Ahmad Fauzi, M.Kom.',
        ],
        [
            'username'   => 'gp_endang',
            'role_label' => 'Guru Pamong',
            'subtitle'   => 'Dra. Endang Sulastri',
        ],
        [
            'username'   => 'mhs_2507885',
            'role_label' => 'Mahasiswa',
            'subtitle'   => 'Yunus (NIM 2507885)',
        ],
    ];
}

// Tangani Role Quick-Switcher 1-Klik dari Topbar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'quick_switch_role') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid saat beralih sesi.');
        header('Location: ' . app_base_url('index.php'));
        exit;
    }

    $targetUsername = trim((string) ($_POST['switch_username'] ?? ''));
    $allowedDemoUsernames = array_column(demo_switch_accounts(), 'username');

    if (!in_array($targetUsername, $allowedDemoUsernames, true)) {
        set_flash('error', 'Akun quick-switch tidak tersedia.');
        header('Location: ' . app_base_url('index.php'));
        exit;
    }

    try {
        $stmt = mysqli_prepare(
            $conn,
            'SELECT id_user, username, role, ref_id FROM users WHERE username = ? LIMIT 1'
        );
        mysqli_stmt_bind_param($stmt, 's', $targetUsername);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $userRow = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if ($userRow) {
            $displayName = resolve_user_display_name(
                $conn,
                (string) $userRow['role'],
                (string) $userRow['ref_id'],
                (string) $userRow['username']
            );
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id_user'      => (int) $userRow['id_user'],
                'username'     => (string) $userRow['username'],
                'role'         => (string) $userRow['role'],
                'ref_id'       => (string) $userRow['ref_id'],
                'nama_lengkap' => $displayName,
            ];
            set_flash('success', 'Sesi aktif beralih ke ' . role_label((string) $userRow['role']) . ' (' . $displayName . ').');
        } else {
            set_flash('error', 'Akun demo "' . $targetUsername . '" tidak ditemukan di database.');
        }
    } catch (mysqli_sql_exception $e) {
        error_log('Kesalahan Role Quick-Switcher: ' . $e->getMessage());
        set_flash('error', 'Gagal memproses perpindahan sesi.');
    }

    header('Location: ' . app_base_url('index.php'));
    exit;
}

/**
 * Mengembalikan kelas badge Tailwind sesuai palet Emerald & Amber.
 */
if (!function_exists('status_badge_class')) {
    function status_badge_class(string $status): string
    {
        switch ($status) {
            case 'Disetujui':
            case 'Dicairkan':
            case 'Memenuhi':
            case 'Sudah Terbit':
                return 'bg-emerald-50 text-emerald-700 border-emerald-200';
            case 'Menunggu':
            case 'Revisi':
            case 'Belum Terbit':
                return 'bg-amber-50 text-amber-700 border-amber-200';
            case 'Ditolak':
            case 'Belum Memenuhi':
                return 'bg-red-50 text-red-700 border-red-200';
            default:
                return 'bg-slate-100 text-slate-700 border-slate-200';
        }
    }
}

/**
 * Memformat angka nominal ke format Rupiah Indonesia.
 */
function format_rupiah(float|int|string $amount): string
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

/**
 * Mengembalikan id_admin apabila user aktif adalah admin_prodi.
 */
function current_admin_id(array $user): ?int
{
    if (($user['role'] ?? '') !== 'admin_prodi') {
        return null;
    }

    $id = (int) ($user['ref_id'] ?? 0);
    return $id > 0 ? $id : null;
}

/**
 * Menangani upload file secara aman (validasi error, ukuran, ekstensi, dan MIME type).
 *
 * @param array<string, string[]> $allowedExtMap Mapping ekstensi => daftar MIME type yang diizinkan.
 * @return array{ok: bool, path?: string, error?: string}
 */
function handle_file_upload(
    array $file,
    string $subDir,
    array $allowedExtMap,
    string $prefix = 'file',
    int $maxSizeBytes = 10485760
): array {
    $errCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode !== UPLOAD_ERR_OK) {
        $errorMessages = [
            UPLOAD_ERR_INI_SIZE   => 'Ukuran berkas melebihi batas maksimal server.',
            UPLOAD_ERR_FORM_SIZE  => 'Ukuran berkas melebihi batas maksimal formulir.',
            UPLOAD_ERR_PARTIAL    => 'Berkas hanya terunggah sebagian. Silakan coba lagi.',
            UPLOAD_ERR_NO_FILE    => 'Berkas wajib dipilih sebelum mengunggah.',
            UPLOAD_ERR_NO_TMP_DIR => 'Direktori sementara server tidak tersedia.',
            UPLOAD_ERR_CANT_WRITE => 'Gagal menulis berkas ke penyimpanan server.',
        ];
        return ['ok' => false, 'error' => $errorMessages[$errCode] ?? 'Terjadi kesalahan saat mengunggah berkas.'];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    $origName = (string) ($file['name'] ?? '');
    $size = (int) ($file['size'] ?? 0);

    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'Berkas unggahan tidak valid.'];
    }

    if ($size <= 0 || $size > $maxSizeBytes) {
        $maxMb = round($maxSizeBytes / 1048576, 1);
        return ['ok' => false, 'error' => "Ukuran berkas harus antara 1 byte hingga {$maxMb} MB."];
    }

    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if ($ext === '' || !isset($allowedExtMap[$ext])) {
        $allowedList = strtoupper(implode(', ', array_keys($allowedExtMap)));
        return ['ok' => false, 'error' => "Format berkas tidak diizinkan. Gunakan format: {$allowedList}."];
    }

    $detectedMime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $detectedMime = (string) finfo_file($finfo, $tmpPath);
            finfo_close($finfo);
        }
    } elseif (function_exists('mime_content_type')) {
        $detectedMime = (string) mime_content_type($tmpPath);
    }

    $allowedMimes = $allowedExtMap[$ext];
    if ($detectedMime !== '') {
        if (!in_array($detectedMime, $allowedMimes, true)) {
            return ['ok' => false, 'error' => 'Tipe konten berkas tidak sesuai dengan ekstensi yang diunggah.'];
        }
    } else {
        // Fallback aman jika ekstensi fileinfo tidak aktif di server
        $isValidMagic = false;
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $isValidMagic = @getimagesize($tmpPath) !== false;
        } elseif ($ext === 'pdf') {
            $head = @file_get_contents($tmpPath, false, null, 0, 5);
            $isValidMagic = ($head === '%PDF-');
        } elseif ($ext === 'docx') {
            $head = @file_get_contents($tmpPath, false, null, 0, 2);
            $isValidMagic = ($head === 'PK');
        }
        if (!$isValidMagic) {
            return ['ok' => false, 'error' => 'Tipe konten berkas tidak sesuai dengan ekstensi yang diunggah.'];
        }
    }

    $cleanSubDir = trim(str_replace(['..', '\\'], ['', '/'], $subDir), '/');
    $targetDir = dirname(__DIR__) . '/uploads/' . $cleanSubDir;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
        return ['ok' => false, 'error' => 'Gagal menyiapkan folder penyimpanan unggahan.'];
    }

    $safePrefix = preg_replace('/[^a-zA-Z0-9_-]/', '_', $prefix) ?: 'file';
    $newFilename = $safePrefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destPath = $targetDir . '/' . $newFilename;

    if (!move_uploaded_file($tmpPath, $destPath)) {
        return ['ok' => false, 'error' => 'Gagal memindahkan berkas ke folder tujuan.'];
    }

    return [
        'ok'   => true,
        'path' => 'uploads/' . $cleanSubDir . '/' . $newFilename,
    ];
}

/**
 * Menghapus berkas lokal di folder uploads secara aman (tidak gagal jika berkas dummy tidak ada).
 */
function delete_uploaded_file(?string $relativePath): void
{
    $rel = ltrim(str_replace('\\', '/', (string) ($relativePath ?? '')), '/');
    if ($rel === '' || strpos($rel, 'uploads/') !== 0 || strpos($rel, '..') !== false) {
        return;
    }

    $fullPath = dirname(__DIR__) . '/' . $rel;
    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}
