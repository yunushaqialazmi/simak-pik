<?php
/**
 * Halaman Autentikasi & Quick Login Demo SIMAK-PIK
 * Layout: Side-by-Side (Hero Brand UPI Besar di Kiri + Kartu Login Gaya SAUPI di Kanan)
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/koneksi.php';

if (!empty($_SESSION['user']['id_user'])) {
    header('Location: ' . app_base_url('index.php'));
    exit;
}

if (empty($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

/**
 * Mengambil nama lengkap user dari tabel master sesuai role menggunakan Prepared Statement.
 */
function fetch_user_display_name(mysqli $conn, string $role, string $refId, string $fallback): string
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
        error_log('Gagal mengambil nama tampilan user: ' . $e->getMessage());
        return $fallback;
    }
}

/**
 * Menyimpan sesi login yang valid dan mengarahkan ke dashboard.
 */
function complete_login(mysqli $conn, array $userRow): void
{
    $namaLengkap = fetch_user_display_name(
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
        'nama_lengkap' => $namaLengkap,
    ];
    $_SESSION['flash_message'] = [
        'type'    => 'success',
        'message' => 'Selamat datang kembali, ' . $namaLengkap . '.',
    ];
    unset($_SESSION['login_csrf']);

    header('Location: ' . app_base_url('index.php'));
    exit;
}

$demoAccounts = [
    'mahasiswa' => [
        'username' => 'mhs_2507885',
        'role'     => 'mahasiswa',
        'title'    => 'Mahasiswa',
        'subtitle' => 'Yunus (2507885)',
        'badge'    => 'MHS',
    ],
    'dosen' => [
        'username' => 'dosen_ahmad',
        'role'     => 'dosen',
        'title'    => 'Dosen Pembimbing',
        'subtitle' => 'Dr. Ahmad Fauzi',
        'badge'    => 'DPL',
    ],
    'guru_pamong' => [
        'username' => 'gp_endang',
        'role'     => 'guru_pamong',
        'title'    => 'Guru Pamong',
        'subtitle' => 'Dra. Endang Sulastri',
        'badge'    => 'MITRA',
    ],
    'admin_prodi' => [
        'username' => 'admin_rina',
        'role'     => 'admin_prodi',
        'title'    => 'Admin Prodi',
        'subtitle' => 'Rina Kartikasari',
        'badge'    => 'ADMIN',
    ],
];

$errorMessage = '';
$infoMessage = isset($_GET['logged_out']) ? 'Sesi Anda telah berakhir dengan aman.' : '';
$inputUsername = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals((string) $_SESSION['login_csrf'], $csrfToken)) {
        $errorMessage = 'Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } elseif (isset($_POST['quick_demo_role'])) {
        $demoKey = (string) $_POST['quick_demo_role'];
        if (!isset($demoAccounts[$demoKey])) {
            $errorMessage = 'Akun demo yang dipilih tidak tersedia.';
        } else {
            $demoUsername = $demoAccounts[$demoKey]['username'];
            $demoRole = $demoAccounts[$demoKey]['role'];

            try {
                $stmt = mysqli_prepare(
                    $conn,
                    'SELECT id_user, username, password, role, ref_id FROM users WHERE username = ? AND role = ? LIMIT 1'
                );
                mysqli_stmt_bind_param($stmt, 'ss', $demoUsername, $demoRole);
                mysqli_stmt_execute($stmt);
                $res = mysqli_stmt_get_result($stmt);
                $userRow = mysqli_fetch_assoc($res);
                mysqli_stmt_close($stmt);

                if ($userRow) {
                    complete_login($conn, $userRow);
                } else {
                    $errorMessage = 'Akun demo (' . $demoUsername . ') belum ditemukan di tabel users.';
                }
            } catch (mysqli_sql_exception $e) {
                error_log('Kesalahan Quick Login Demo: ' . $e->getMessage());
                $errorMessage = 'Terjadi gangguan saat memproses Quick Login Demo.';
            }
        }
    } else {
        $inputUsername = trim((string) ($_POST['username'] ?? ''));
        $inputPassword = (string) ($_POST['password'] ?? '');

        if ($inputUsername === '' || $inputPassword === '') {
            $errorMessage = 'Akun SSO / Username dan kata sandi wajib diisi.';
        } else {
            try {
                $stmt = mysqli_prepare(
                    $conn,
                    'SELECT id_user, username, password, role, ref_id FROM users WHERE username = ? LIMIT 1'
                );
                mysqli_stmt_bind_param($stmt, 's', $inputUsername);
                mysqli_stmt_execute($stmt);
                $res = mysqli_stmt_get_result($stmt);
                $userRow = mysqli_fetch_assoc($res);
                mysqli_stmt_close($stmt);

                if ($userRow && password_verify($inputPassword, (string) $userRow['password'])) {
                    complete_login($conn, $userRow);
                } else {
                    $errorMessage = 'Akun SSO atau kata sandi tidak sesuai.';
                }
            } catch (mysqli_sql_exception $e) {
                error_log('Kesalahan login reguler: ' . $e->getMessage());
                $errorMessage = 'Terjadi gangguan pada server saat memverifikasi akun.';
            }
        }
    }
}

$activePeriod = get_active_academic_period($conn);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Masuk — SIMAK-PIK UPI</title>
  <link rel="icon" type="image/png" href="<?= htmlspecialchars(app_base_url('image/logo.png'), ENT_QUOTES, 'UTF-8') ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: {
            sans: ['"Plus Jakarta Sans"', 'ui-sans-serif', 'system-ui', 'sans-serif']
          }
        }
      }
    };
  </script>
</head>
<body class="min-h-screen bg-[#800000] text-slate-800 font-sans antialiased relative overflow-x-hidden flex items-center">
  <!-- Latar Merah Marun Geometris Melengkung Penuh ala SAUPI UPI -->
  <div class="pointer-events-none fixed inset-0 overflow-hidden z-0">
    <div class="absolute inset-0 bg-gradient-to-br from-[#9e0b0f] via-[#7a0000] to-[#4d0000]"></div>
    <div class="absolute -left-28 -top-28 w-[580px] h-[580px] rounded-full border border-white/10"></div>
    <div class="absolute -left-12 -top-12 w-[420px] h-[420px] rounded-full bg-white/[0.04]"></div>
    <div class="absolute right-[-120px] top-[12%] w-[640px] h-[640px] rounded-full bg-black/15"></div>
    <div class="absolute left-[22%] -bottom-44 w-[560px] h-[560px] rounded-full bg-amber-400/[0.07]"></div>
  </div>

  <!-- Kontainer Utama Side-by-Side (Lebar Luas & Seimbang) -->
  <div class="relative z-10 w-full max-w-[1380px] mx-auto px-6 sm:px-12 lg:px-16 py-10 grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-14 items-center">

    <!-- SISI KIRI (7 Kolom): Teks & Informasi Brand UPI Lebih Besar & Tegas -->
    <div class="lg:col-span-7 text-white flex flex-col justify-between space-y-10 lg:pr-6">
      <!-- Baris Atas: Identitas Institusi UPI -->
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-4">
          <div class="w-14 h-14 rounded-full bg-amber-400 text-red-950 flex items-center justify-center shadow-lg shrink-0">
            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 14l9-5-9-5-9 5 9 5z" />
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 14l6.16-3.422A12.083 12.083 0 0112 20.055a12.083 12.083 0 01-6.16-9.477L12 14z" />
            </svg>
          </div>
          <div>
            <p class="text-sm sm:text-base font-extrabold tracking-widest uppercase text-amber-300">
              Universitas Pendidikan Indonesia
            </p>
            <p class="text-xs sm:text-sm text-red-100/90 font-medium mt-0.5">
              FPMIPA &bull; Program Studi Pendidikan Ilmu Komputer
            </p>
          </div>
        </div>

        <span class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-white/10 border border-white/15 text-xs font-semibold text-amber-300">
          <span class="w-2 h-2 rounded-full bg-amber-400"></span>
          TA <?= htmlspecialchars((string) $activePeriod['tahun_ajaran'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string) $activePeriod['semester'], ENT_QUOTES, 'UTF-8') ?>)
        </span>
      </div>

      <!-- Bagian Tengah: Headline Tipografi Besar -->
      <div class="max-w-2xl">
        <p class="text-xs sm:text-sm font-bold uppercase tracking-[0.22em] text-amber-300 mb-3.5">
          SIMAK-PIK PORTAL
        </p>
        <h1 class="text-4xl sm:text-5xl xl:text-[54px] font-extrabold leading-[1.12] tracking-tight text-white">
          Satu Portal Akademik.
          <span class="block text-amber-300 mt-2">Untuk Semua Aktivitas Mahasiswa PIK.</span>
        </h1>
        <p class="text-base sm:text-lg text-red-100/90 leading-relaxed mt-6 max-w-xl">
          Sistem terpadu pengelolaan magang kependidikan (P3K), delegasi prestasi lomba, dan validasi poin kelulusan SKPI dalam satu akses tunggal.
        </p>

        <!-- 3 Pilar Layanan -->
        <div class="flex flex-wrap items-center gap-3 mt-8">
          <span class="px-4 py-2 rounded-full bg-white/10 border border-white/15 text-xs sm:text-sm font-semibold text-white">
            Monitoring P3K
          </span>
          <span class="px-4 py-2 rounded-full bg-white/10 border border-white/15 text-xs sm:text-sm font-semibold text-white">
            Delegasi &amp; Prestasi
          </span>
          <span class="px-4 py-2 rounded-full bg-white/10 border border-white/15 text-xs sm:text-sm font-semibold text-amber-300">
            Transkrip SKPI
          </span>
        </div>
      </div>

      <!-- Baris Bawah: Copyright -->
      <div class="pt-6 border-t border-white/15 flex flex-wrap items-center justify-between gap-3 text-xs sm:text-sm text-red-200/85">
        <span>&copy; <?= date('Y') ?> Prodi Pendidikan Ilmu Komputer — UPI</span>
        <span class="text-amber-300/95 font-semibold">Single Sign-On Service</span>
      </div>
    </div>

    <!-- SISI KANAN (5 Kolom): Kartu Login Putih Gaya SAUPI UPI -->
    <div class="lg:col-span-5 flex justify-center lg:justify-end">
      <div class="w-full max-w-[440px] bg-white rounded-[26px] shadow-[0_24px_60px_rgba(0,0,0,0.38)] px-7 py-8 sm:px-9 sm:py-8">
        <!-- Logo Utama SIMAK-PIK UPI (Transparan di Tengah Atas) -->
        <div class="flex flex-col items-center text-center mb-5">
          <img src="<?= htmlspecialchars(app_base_url('image/logo.png'), ENT_QUOTES, 'UTF-8') ?>"
               alt="Logo SIMAK-PIK UPI"
               class="w-36 h-36 object-contain">
        </div>

        <?php if ($errorMessage !== ''): ?>
          <div class="mb-4 px-3.5 py-2.5 rounded-xl bg-red-50 border border-red-200 text-xs text-red-700 flex items-center gap-2">
            <span class="w-4 h-4 rounded-full bg-red-600 text-white text-[10px] font-bold flex items-center justify-center shrink-0">!</span>
            <span><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></span>
          </div>
        <?php endif; ?>

        <?php if ($infoMessage !== ''): ?>
          <div class="mb-4 px-3.5 py-2.5 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-800 flex items-center gap-2">
            <span class="w-4 h-4 rounded-full bg-emerald-600 text-white text-[10px] font-bold flex items-center justify-center shrink-0">&#10003;</span>
            <span><?= htmlspecialchars($infoMessage, ENT_QUOTES, 'UTF-8') ?></span>
          </div>
        <?php endif; ?>

        <!-- Form Login Gaya SAUPI -->
        <form method="POST" action="<?= htmlspecialchars(app_base_url('login.php'), ENT_QUOTES, 'UTF-8') ?>" class="space-y-3.5">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) $_SESSION['login_csrf'], ENT_QUOTES, 'UTF-8') ?>">

          <!-- Input Akun SSO / Username -->
          <div>
            <label for="username" class="block text-[13px] font-bold text-slate-900 mb-1.5">
              Akun SSO / Username
            </label>
            <input type="text" id="username" name="username" required
                   value="<?= htmlspecialchars($inputUsername, ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="Contoh: mhs_2507885"
                   class="w-full px-3.5 py-2.5 rounded-lg border border-slate-400/80 bg-[#eaf2ff]/65 focus:bg-white text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-red-700/20 focus:border-[#d60000] transition-all">
          </div>

          <!-- Input Kata Sandi dengan Ikon Mata di Kanan -->
          <div>
            <div class="flex items-center justify-between mb-1.5">
              <label for="password" class="block text-[13px] font-bold text-slate-900">
                Kata sandi
              </label>
              <span class="text-[11px] text-slate-400">Demo: <strong class="text-slate-600">password</strong></span>
            </div>
            <div class="relative flex items-stretch rounded-lg border border-slate-400/80 bg-[#eaf2ff]/65 focus-within:bg-white focus-within:ring-2 focus-within:ring-red-700/20 focus-within:border-[#d60000] overflow-hidden transition-all">
              <input type="password" id="password" name="password" required
                     placeholder="••••••••"
                     class="w-full px-3.5 py-2.5 bg-transparent text-sm text-slate-900 placeholder-slate-400 focus:outline-none">
              <button type="button" id="togglePasswordBtn" aria-label="Tampilkan atau sembunyikan kata sandi"
                      class="px-3.5 bg-white border-l border-slate-300 text-slate-600 hover:text-[#d60000] flex items-center justify-center transition-colors shrink-0">
                <svg id="eyeOpenIcon" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                </svg>
                <svg id="eyeClosedIcon" class="w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                </svg>
              </button>
            </div>
          </div>

          <!-- Indikator Verifikasi Sesi Aman -->
          <div class="px-3.5 py-2 rounded-lg border border-slate-200 bg-[#fafafa] flex items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
              <span class="w-6 h-6 rounded-full bg-[#1b7f37] text-white flex items-center justify-center shrink-0">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.6" d="M5 13l4 4L19 7" />
                </svg>
              </span>
              <span class="text-xs font-medium text-slate-700">Sesi Aman Terverifikasi</span>
            </div>
            <div class="text-right leading-tight">
              <p class="text-[10px] font-extrabold tracking-tight text-slate-700">SIMAK-PIK</p>
              <p class="text-[9px] text-slate-400">SSO UPI</p>
            </div>
          </div>

          <!-- Tombol Utama Merah Menyala Pill Penuh ala SAUPI -->
          <button type="submit"
                  class="w-full py-2.5 px-5 rounded-full bg-[#d60000] hover:bg-[#b50000] active:scale-[0.99] text-white text-sm font-bold shadow-sm transition-all">
            Masuk
          </button>
        </form>

        <!-- Garis Pemisah Tipis -->
        <div class="border-t border-slate-200/90 my-4"></div>

        <!-- Akses Cepat Simulasi 4 Peran -->
        <div class="space-y-2">
          <p class="text-center text-xs font-medium text-slate-500">
            Pilih akun simulasi cepat (1-klik):
          </p>

          <div class="grid grid-cols-2 gap-2">
            <?php foreach ($demoAccounts as $key => $acc): ?>
              <form method="POST" action="<?= htmlspecialchars(app_base_url('login.php'), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) $_SESSION['login_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="quick_demo_role" value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit"
                        class="w-full text-left px-3 py-2 rounded-full border border-slate-300 hover:border-[#d60000] bg-white hover:bg-red-50/50 transition-all flex items-center justify-between gap-1.5">
                  <div class="min-w-0">
                    <p class="text-[11px] font-bold text-[#d60000] truncate">
                      <?= htmlspecialchars($acc['title'], ENT_QUOTES, 'UTF-8') ?>
                    </p>
                    <p class="text-[10px] text-slate-500 truncate">
                      <?= htmlspecialchars($acc['subtitle'], ENT_QUOTES, 'UTF-8') ?>
                    </p>
                  </div>
                  <span class="px-1.5 py-0.5 rounded-full bg-red-50 text-[#d60000] text-[9px] font-extrabold shrink-0">
                    <?= htmlspecialchars($acc['badge'], ENT_QUOTES, 'UTF-8') ?>
                  </span>
                </button>
              </form>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- Banner Peringatan Keamanan Bawah Persis Gaya SAUPI -->
        <div class="mt-4 px-3.5 py-2 rounded-xl bg-[#f3f4f6] flex items-center gap-2.5 text-slate-600">
          <svg class="w-4 h-4 text-[#d60000] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
          </svg>
          <span class="text-[11px] font-medium">
            Jangan bagikan kata sandi atau kode verifikasi Anda.
          </span>
        </div>
      </div>
    </div>

  </div>

  <script>
    (function () {
      const pwInput = document.getElementById('password');
      const toggleBtn = document.getElementById('togglePasswordBtn');
      const eyeOpen = document.getElementById('eyeOpenIcon');
      const eyeClosed = document.getElementById('eyeClosedIcon');

      if (pwInput && toggleBtn && eyeOpen && eyeClosed) {
        toggleBtn.addEventListener('click', function () {
          const isPassword = pwInput.type === 'password';
          pwInput.type = isPassword ? 'text' : 'password';
          eyeOpen.classList.toggle('hidden', isPassword);
          eyeClosed.classList.toggle('hidden', !isPassword);
        });
      }
    })();
  </script>
</body>
</html>