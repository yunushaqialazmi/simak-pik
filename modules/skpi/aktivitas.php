<?php
/**
 * Modul SKPI: Pencatatan Keanggotaan Organisasi & Kepanitiaan Mahasiswa
 * - CRUD keanggotaan_organisasi dengan tampilan bobot poin jabatan (jabatan_organisasi)
 * - CRUD kepanitiaan_mahasiswa dengan tampilan bobot poin peran (peran_panitia)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_check.php';
require_role(['mahasiswa', 'admin_prodi']);

$page_title = 'Organisasi & Kepanitiaan';
$page_subtitle = 'Pencatatan keanggotaan ormawa dan kepanitiaan kegiatan beserta bobot poin SKPI';
$active_menu = 'skpi_organisasi';

$userRole = (string) ($activeUser['role'] ?? 'mahasiswa');
$userRefId = (string) ($activeUser['ref_id'] ?? '');
$isAdmin = ($userRole === 'admin_prodi');
$selfUrl = app_base_url('modules/skpi/aktivitas.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        header('Location: ' . $selfUrl);
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'tambah_organisasi' || $action === 'edit_organisasi') {
            $idKeanggotaan = (int) ($_POST['id_keanggotaan'] ?? 0);
            $nim = $isAdmin ? trim((string) ($_POST['nim'] ?? '')) : $userRefId;
            $idOrganisasi = (int) ($_POST['id_organisasi'] ?? 0);
            $idJabatan = (int) ($_POST['id_jabatan'] ?? 0);
            $periodeAktif = trim((string) ($_POST['periode_aktif'] ?? ''));

            if ($nim === '' || $idOrganisasi <= 0 || $idJabatan <= 0 || $periodeAktif === '') {
                set_flash('error', 'Lengkapi organisasi, jabatan, dan periode aktif.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ($action === 'edit_organisasi') {
                $stmt = mysqli_prepare($conn, 'SELECT nim FROM keanggotaan_organisasi WHERE id_keanggotaan = ? LIMIT 1');
                mysqli_stmt_bind_param($stmt, 'i', $idKeanggotaan);
                mysqli_stmt_execute($stmt);
                $oldRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);

                if (!$oldRow || (!$isAdmin && $oldRow['nim'] !== $userRefId)) {
                    set_flash('error', 'Data keanggotaan organisasi tidak ditemukan atau akses ditolak.');
                    header('Location: ' . $selfUrl);
                    exit;
                }
                $nim = (string) $oldRow['nim'];
            }

            // Cek duplikasi (nim, id_organisasi, periode_aktif)
            $stmt = mysqli_prepare(
                $conn,
                'SELECT id_keanggotaan FROM keanggotaan_organisasi WHERE nim = ? AND id_organisasi = ? AND periode_aktif = ? AND id_keanggotaan <> ? LIMIT 1'
            );
            mysqli_stmt_bind_param($stmt, 'sisi', $nim, $idOrganisasi, $periodeAktif, $idKeanggotaan);
            mysqli_stmt_execute($stmt);
            $dup = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if ($dup) {
                set_flash('warning', 'Mahasiswa sudah tercatat pada organisasi dan periode aktif tersebut.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ($action === 'tambah_organisasi') {
                $stmt = mysqli_prepare(
                    $conn,
                    'INSERT INTO keanggotaan_organisasi (nim, id_organisasi, id_jabatan, periode_aktif) VALUES (?, ?, ?, ?)'
                );
                mysqli_stmt_bind_param($stmt, 'siis', $nim, $idOrganisasi, $idJabatan, $periodeAktif);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                set_flash('success', 'Keanggotaan organisasi berhasil ditambahkan.');
            } else {
                $stmt = mysqli_prepare(
                    $conn,
                    'UPDATE keanggotaan_organisasi SET id_organisasi = ?, id_jabatan = ?, periode_aktif = ? WHERE id_keanggotaan = ?'
                );
                mysqli_stmt_bind_param($stmt, 'iisi', $idOrganisasi, $idJabatan, $periodeAktif, $idKeanggotaan);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                set_flash('success', 'Data keanggotaan organisasi berhasil diperbarui.');
            }
        } elseif ($action === 'hapus_organisasi') {
            $idKeanggotaan = (int) ($_POST['id_keanggotaan'] ?? 0);
            $stmt = mysqli_prepare($conn, 'SELECT nim FROM keanggotaan_organisasi WHERE id_keanggotaan = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'i', $idKeanggotaan);
            mysqli_stmt_execute($stmt);
            $oldRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$oldRow || (!$isAdmin && $oldRow['nim'] !== $userRefId)) {
                set_flash('error', 'Data keanggotaan organisasi tidak ditemukan atau akses ditolak.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'DELETE FROM keanggotaan_organisasi WHERE id_keanggotaan = ?');
            mysqli_stmt_bind_param($stmt, 'i', $idKeanggotaan);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            set_flash('success', 'Keanggotaan organisasi berhasil dihapus.');
        } elseif ($action === 'tambah_kepanitiaan' || $action === 'edit_kepanitiaan') {
            $idKepanitiaan = (int) ($_POST['id_kepanitiaan'] ?? 0);
            $nim = $isAdmin ? trim((string) ($_POST['nim'] ?? '')) : $userRefId;
            $idKegiatan = (int) ($_POST['id_kegiatan'] ?? 0);
            $idPeran = (int) ($_POST['id_peran'] ?? 0);

            if ($nim === '' || $idKegiatan <= 0 || $idPeran <= 0) {
                set_flash('error', 'Lengkapi kegiatan kemahasiswaan dan peran panitia.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ($action === 'edit_kepanitiaan') {
                $stmt = mysqli_prepare($conn, 'SELECT nim FROM kepanitiaan_mahasiswa WHERE id_kepanitiaan = ? LIMIT 1');
                mysqli_stmt_bind_param($stmt, 'i', $idKepanitiaan);
                mysqli_stmt_execute($stmt);
                $oldRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);

                if (!$oldRow || (!$isAdmin && $oldRow['nim'] !== $userRefId)) {
                    set_flash('error', 'Data kepanitiaan tidak ditemukan atau akses ditolak.');
                    header('Location: ' . $selfUrl);
                    exit;
                }
                $nim = (string) $oldRow['nim'];
            }

            $stmt = mysqli_prepare(
                $conn,
                'SELECT id_kepanitiaan FROM kepanitiaan_mahasiswa WHERE nim = ? AND id_kegiatan = ? AND id_kepanitiaan <> ? LIMIT 1'
            );
            mysqli_stmt_bind_param($stmt, 'sii', $nim, $idKegiatan, $idKepanitiaan);
            mysqli_stmt_execute($stmt);
            $dup = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if ($dup) {
                set_flash('warning', 'Mahasiswa sudah tercatat dalam kepanitiaan kegiatan tersebut.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ($action === 'tambah_kepanitiaan') {
                $stmt = mysqli_prepare(
                    $conn,
                    'INSERT INTO kepanitiaan_mahasiswa (nim, id_kegiatan, id_peran) VALUES (?, ?, ?)'
                );
                mysqli_stmt_bind_param($stmt, 'sii', $nim, $idKegiatan, $idPeran);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                set_flash('success', 'Data kepanitiaan berhasil ditambahkan.');
            } else {
                $stmt = mysqli_prepare(
                    $conn,
                    'UPDATE kepanitiaan_mahasiswa SET id_kegiatan = ?, id_peran = ? WHERE id_kepanitiaan = ?'
                );
                mysqli_stmt_bind_param($stmt, 'iii', $idKegiatan, $idPeran, $idKepanitiaan);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                set_flash('success', 'Data kepanitiaan berhasil diperbarui.');
            }
        } elseif ($action === 'hapus_kepanitiaan') {
            $idKepanitiaan = (int) ($_POST['id_kepanitiaan'] ?? 0);
            $stmt = mysqli_prepare($conn, 'SELECT nim FROM kepanitiaan_mahasiswa WHERE id_kepanitiaan = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'i', $idKepanitiaan);
            mysqli_stmt_execute($stmt);
            $oldRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$oldRow || (!$isAdmin && $oldRow['nim'] !== $userRefId)) {
                set_flash('error', 'Data kepanitiaan tidak ditemukan atau akses ditolak.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'DELETE FROM kepanitiaan_mahasiswa WHERE id_kepanitiaan = ?');
            mysqli_stmt_bind_param($stmt, 'i', $idKepanitiaan);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            set_flash('success', 'Data kepanitiaan berhasil dihapus.');
        }
    } catch (mysqli_sql_exception $e) {
        error_log('Error modul aktivitas SKPI: ' . $e->getMessage());
        set_flash('error', 'Terjadi kesalahan basis data saat memproses aktivitas SKPI.');
    }

    header('Location: ' . $selfUrl);
    exit;
}

$mahasiswaList = [];
$organisasiOptions = [];
$jabatanOptions = [];
$kegiatanOptions = [];
$peranOptions = [];
$keanggotaanList = [];
$kepanitiaanList = [];

try {
    if ($isAdmin) {
        $stmt = mysqli_prepare($conn, 'SELECT nim, nama_mahasiswa, angkatan FROM mahasiswa ORDER BY angkatan DESC, nama_mahasiswa ASC');
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($r = mysqli_fetch_assoc($res)) {
            $mahasiswaList[] = $r;
        }
        mysqli_stmt_close($stmt);
    }

    $stmt = mysqli_prepare($conn, 'SELECT id_organisasi, nama_organisasi, jenis_ormawa FROM organisasi ORDER BY nama_organisasi ASC');
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $organisasiOptions[] = $r;
    }
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, 'SELECT id_jabatan, nama_jabatan, bobot_poin_jabatan FROM jabatan_organisasi ORDER BY bobot_poin_jabatan DESC');
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $jabatanOptions[] = $r;
    }
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare(
        $conn,
        'SELECT kk.id_kegiatan, kk.nama_kegiatan, kk.tgl_kegiatan, o.nama_organisasi
         FROM kegiatan_kemahasiswaan kk
         INNER JOIN organisasi o ON kk.id_organisasi = o.id_organisasi
         ORDER BY kk.tgl_kegiatan DESC'
    );
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $kegiatanOptions[] = $r;
    }
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, 'SELECT id_peran, nama_peran, bobot_poin_peran FROM peran_panitia ORDER BY bobot_poin_peran DESC');
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $peranOptions[] = $r;
    }
    mysqli_stmt_close($stmt);

    $sqlOrg = 'SELECT ko.id_keanggotaan, ko.nim, ko.id_organisasi, ko.id_jabatan, ko.periode_aktif,
                      m.nama_mahasiswa, m.angkatan,
                      o.nama_organisasi, o.jenis_ormawa,
                      jo.nama_jabatan, jo.bobot_poin_jabatan
               FROM keanggotaan_organisasi ko
               INNER JOIN mahasiswa m ON ko.nim = m.nim
               INNER JOIN organisasi o ON ko.id_organisasi = o.id_organisasi
               INNER JOIN jabatan_organisasi jo ON ko.id_jabatan = jo.id_jabatan';
    if (!$isAdmin) {
        $sqlOrg .= ' WHERE ko.nim = ? ORDER BY ko.periode_aktif DESC';
        $stmt = mysqli_prepare($conn, $sqlOrg);
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
    } else {
        $stmt = mysqli_prepare($conn, $sqlOrg . ' ORDER BY ko.id_keanggotaan DESC');
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $keanggotaanList[] = $r;
    }
    mysqli_stmt_close($stmt);

    $sqlPan = 'SELECT km.id_kepanitiaan, km.nim, km.id_kegiatan, km.id_peran,
                      m.nama_mahasiswa, m.angkatan,
                      kk.nama_kegiatan, kk.tgl_kegiatan,
                      o.nama_organisasi,
                      pp.nama_peran, pp.bobot_poin_peran
               FROM kepanitiaan_mahasiswa km
               INNER JOIN mahasiswa m ON km.nim = m.nim
               INNER JOIN kegiatan_kemahasiswaan kk ON km.id_kegiatan = kk.id_kegiatan
               INNER JOIN organisasi o ON kk.id_organisasi = o.id_organisasi
               INNER JOIN peran_panitia pp ON km.id_peran = pp.id_peran';
    if (!$isAdmin) {
        $sqlPan .= ' WHERE km.nim = ? ORDER BY kk.tgl_kegiatan DESC';
        $stmt = mysqli_prepare($conn, $sqlPan);
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
    } else {
        $stmt = mysqli_prepare($conn, $sqlPan . ' ORDER BY km.id_kepanitiaan DESC');
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $kepanitiaanList[] = $r;
    }
    mysqli_stmt_close($stmt);
} catch (mysqli_sql_exception $e) {
    error_log('Gagal memuat data organisasi & kepanitiaan: ' . $e->getMessage());
    set_flash('error', 'Gagal memuat data organisasi dan kepanitiaan.');
}

$totalPoinOrg = array_reduce($keanggotaanList, static fn(int $c, array $r): int => $c + (int) $r['bobot_poin_jabatan'], 0);
$totalPoinPan = array_reduce($kepanitiaanList, static fn(int $c, array $r): int => $c + (int) $r['bobot_poin_peran'], 0);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="space-y-6 pb-6">
  <!-- Ringkasan Poin -->
  <section class="grid grid-cols-1 sm:grid-cols-3 gap-5">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Poin Organisasi</p>
      <p class="text-2xl font-extrabold text-emerald-700 mt-1.5">
        <?= e((string) $totalPoinOrg) ?>
        <span class="text-xs font-semibold text-slate-500">Poin (<?= e((string) count($keanggotaanList)) ?> Riwayat)</span>
      </p>
      <p class="text-[11px] text-slate-400 mt-1">Akumulasi bobot jabatan ormawa</p>
    </div>

    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Poin Kepanitiaan</p>
      <p class="text-2xl font-extrabold text-amber-500 mt-1.5">
        <?= e((string) $totalPoinPan) ?>
        <span class="text-xs font-semibold text-slate-500">Poin (<?= e((string) count($kepanitiaanList)) ?> Riwayat)</span>
      </p>
      <p class="text-[11px] text-slate-400 mt-1">Akumulasi peran kepanitiaan kegiatan</p>
    </div>

    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Akumulasi Ormawa &amp; Panitia</p>
      <p class="text-2xl font-extrabold text-[#800000] mt-1.5">
        <?= e((string) ($totalPoinOrg + $totalPoinPan)) ?>
        <span class="text-xs font-semibold text-slate-500">Poin SKPI</span>
      </p>
      <p class="text-[11px] text-slate-400 mt-1">Total poin keaktifan kemahasiswaan</p>
    </div>
  </section>

  <!-- Tab Switcher -->
  <div class="flex flex-wrap items-center gap-2.5 border-b border-slate-200 pb-3.5">
    <button type="button" data-tab-target="tabOrganisasi"
            class="tab-btn inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-extrabold bg-[#800000] text-white shadow-sm transition-colors">
      <span>Keanggotaan Organisasi</span>
      <span class="tab-badge px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-white/20 text-white"><?= e((string) count($keanggotaanList)) ?></span>
    </button>
    <button type="button" data-tab-target="tabKepanitiaan"
            class="tab-btn inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-white text-slate-600 border border-slate-200 hover:bg-slate-100 transition-colors">
      <span>Kepanitiaan Kegiatan</span>
      <span class="tab-badge px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600"><?= e((string) count($kepanitiaanList)) ?></span>
    </button>
  </div>

  <!-- TAB 1: KEANGGOTAAN ORGANISASI -->
  <div id="tabOrganisasi" class="tab-panel space-y-6">
    <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-6">
      <h2 class="text-base font-extrabold text-slate-900 mb-1">Catat Keanggotaan Organisasi</h2>
      <p class="text-xs text-slate-500 mb-5">Setiap jabatan organisasi memiliki bobot poin SKPI yang otomatis diakumulasi ke transkrip.</p>

      <form method="POST" action="<?= e($selfUrl) ?>" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="tambah_organisasi">

        <?php if ($isAdmin): ?>
          <div class="md:col-span-3">
            <label for="orgNim" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Mahasiswa</label>
            <select id="orgNim" name="nim" required
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
              <option value="">-- Pilih Mahasiswa --</option>
              <?php foreach ($mahasiswaList as $m): ?>
                <option value="<?= e($m['nim']) ?>"><?= e($m['nim'] . ' - ' . $m['nama_mahasiswa']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>

        <div class="md:col-span-<?= $isAdmin ? '4' : '5' ?>">
          <label for="orgId" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Organisasi Kemahasiswaan</label>
          <select id="orgId" name="id_organisasi" required
                  class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
            <option value="">-- Pilih Organisasi --</option>
            <?php foreach ($organisasiOptions as $org): ?>
              <option value="<?= e((string) $org['id_organisasi']) ?>"><?= e($org['nama_organisasi'] . ' [' . $org['jenis_ormawa'] . ']') ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="md:col-span-<?= $isAdmin ? '3' : '4' ?>">
          <label for="orgJabatan" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Jabatan (Bobot Poin)</label>
          <select id="orgJabatan" name="id_jabatan" required
                  class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
            <option value="">-- Pilih Jabatan --</option>
            <?php foreach ($jabatanOptions as $jab): ?>
              <option value="<?= e((string) $jab['id_jabatan']) ?>"><?= e($jab['nama_jabatan'] . ' (+' . $jab['bobot_poin_jabatan'] . ' Poin)') ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="md:col-span-<?= $isAdmin ? '2' : '3' ?>">
          <label for="orgPeriode" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Periode Aktif</label>
          <input type="text" id="orgPeriode" name="periode_aktif" required maxlength="20" value="2026/2027" placeholder="2026/2027"
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
        </div>

        <div class="md:col-span-12 flex justify-end pt-1">
          <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#800000] hover:bg-[#660000] text-white text-sm font-bold shadow-sm transition-colors">
            Simpan Keanggotaan
          </button>
        </div>
      </form>
    </section>

    <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] overflow-hidden">
      <div class="p-5 sm:p-6 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h3 class="text-base font-extrabold text-slate-900">Daftar Keanggotaan Organisasi</h3>
          <p class="text-xs text-slate-500 mt-0.5">Riwayat keaktifan organisasi kemahasiswaan</p>
        </div>
        <div class="relative sm:w-72">
          <input type="text" id="orgSearchInput" placeholder="Cari mahasiswa, ormawa, jabatan..."
                 class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse" id="orgTable">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
              <th class="py-3.5 px-5">Mahasiswa</th>
              <th class="py-3.5 px-4">Organisasi &amp; Jenis</th>
              <th class="py-3.5 px-4">Jabatan</th>
              <th class="py-3.5 px-4">Periode</th>
              <th class="py-3.5 px-4 text-center">Bobot SKPI</th>
              <th class="py-3.5 px-5 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-200 text-sm">
            <?php if (empty($keanggotaanList)): ?>
              <tr><td colspan="6" class="py-10 px-4 text-center text-slate-500">Belum ada riwayat keanggotaan organisasi.</td></tr>
            <?php else: ?>
              <?php foreach ($keanggotaanList as $row): ?>
                <tr class="hover:bg-slate-50/80 transition-colors org-row">
                  <td class="py-4 px-5">
                    <p class="font-bold text-slate-900"><?= e($row['nama_mahasiswa']) ?></p>
                    <p class="text-xs text-slate-500">NIM: <?= e($row['nim']) ?></p>
                  </td>
                  <td class="py-4 px-4">
                    <p class="font-semibold text-slate-800"><?= e($row['nama_organisasi']) ?></p>
                    <span class="inline-block mt-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200"><?= e($row['jenis_ormawa']) ?></span>
                  </td>
                  <td class="py-4 px-4 font-semibold text-slate-700"><?= e($row['nama_jabatan']) ?></td>
                  <td class="py-4 px-4 whitespace-nowrap text-xs sm:text-sm text-slate-600"><?= e($row['periode_aktif']) ?></td>
                  <td class="py-4 px-4 text-center whitespace-nowrap">
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200">
                      +<?= e((string) $row['bobot_poin_jabatan']) ?> Poin
                    </span>
                  </td>
                  <td class="py-4 px-5 text-right whitespace-nowrap">
                    <div class="inline-flex items-center gap-1.5">
                      <button type="button"
                              class="btn-edit-org px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 transition-colors"
                              data-id="<?= e((string) $row['id_keanggotaan']) ?>"
                              data-org="<?= e((string) $row['id_organisasi']) ?>"
                              data-jabatan="<?= e((string) $row['id_jabatan']) ?>"
                              data-periode="<?= e($row['periode_aktif']) ?>">
                        Edit
                      </button>
                      <form method="POST" action="<?= e($selfUrl) ?>" class="inline form-delete-confirm"
                            data-confirm-message="Hapus keanggotaan di <?= e($row['nama_organisasi']) ?>?">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="hapus_organisasi">
                        <input type="hidden" name="id_keanggotaan" value="<?= e((string) $row['id_keanggotaan']) ?>">
                        <button type="submit" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-red-50 text-red-700 hover:bg-red-100 border border-red-200 transition-colors">
                          Hapus
                        </button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>

  <!-- TAB 2: KEPANITIAAN MAHASISWA -->
  <div id="tabKepanitiaan" class="tab-panel hidden space-y-6">
    <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-6">
      <h2 class="text-base font-extrabold text-slate-900 mb-1">Catat Kepanitiaan Kegiatan</h2>
      <p class="text-xs text-slate-500 mb-5">Pilih kegiatan kemahasiswaan dan peran panitia untuk mendapatkan bobot poin SKPI.</p>

      <form method="POST" action="<?= e($selfUrl) ?>" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="tambah_kepanitiaan">

        <?php if ($isAdmin): ?>
          <div class="md:col-span-3">
            <label for="panNim" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Mahasiswa</label>
            <select id="panNim" name="nim" required
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
              <option value="">-- Pilih Mahasiswa --</option>
              <?php foreach ($mahasiswaList as $m): ?>
                <option value="<?= e($m['nim']) ?>"><?= e($m['nim'] . ' - ' . $m['nama_mahasiswa']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>

        <div class="md:col-span-<?= $isAdmin ? '5' : '6' ?>">
          <label for="panKegiatan" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Kegiatan Kemahasiswaan</label>
          <select id="panKegiatan" name="id_kegiatan" required
                  class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
            <option value="">-- Pilih Kegiatan --</option>
            <?php foreach ($kegiatanOptions as $keg): ?>
              <option value="<?= e((string) $keg['id_kegiatan']) ?>">
                <?= e($keg['nama_kegiatan'] . ' (' . $keg['tgl_kegiatan'] . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="md:col-span-<?= $isAdmin ? '4' : '6' ?>">
          <label for="panPeran" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Peran Panitia (Bobot Poin)</label>
          <select id="panPeran" name="id_peran" required
                  class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
            <option value="">-- Pilih Peran --</option>
            <?php foreach ($peranOptions as $per): ?>
              <option value="<?= e((string) $per['id_peran']) ?>"><?= e($per['nama_peran'] . ' (+' . $per['bobot_poin_peran'] . ' Poin)') ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="md:col-span-12 flex justify-end pt-1">
          <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#800000] hover:bg-[#660000] text-white text-sm font-bold shadow-sm transition-colors">
            Simpan Kepanitiaan
          </button>
        </div>
      </form>
    </section>

    <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] overflow-hidden">
      <div class="p-5 sm:p-6 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h3 class="text-base font-extrabold text-slate-900">Daftar Kepanitiaan Mahasiswa</h3>
          <p class="text-xs text-slate-500 mt-0.5">Riwayat kontribusi kepanitiaan kegiatan kampus</p>
        </div>
        <div class="relative sm:w-72">
          <input type="text" id="panSearchInput" placeholder="Cari mahasiswa, kegiatan, peran..."
                 class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse" id="panTable">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
              <th class="py-3.5 px-5">Mahasiswa</th>
              <th class="py-3.5 px-4">Kegiatan &amp; Ormawa</th>
              <th class="py-3.5 px-4">Tanggal</th>
              <th class="py-3.5 px-4">Peran Panitia</th>
              <th class="py-3.5 px-4 text-center">Bobot SKPI</th>
              <th class="py-3.5 px-5 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-200 text-sm">
            <?php if (empty($kepanitiaanList)): ?>
              <tr><td colspan="6" class="py-10 px-4 text-center text-slate-500">Belum ada riwayat kepanitiaan tercatat.</td></tr>
            <?php else: ?>
              <?php foreach ($kepanitiaanList as $row): ?>
                <tr class="hover:bg-slate-50/80 transition-colors pan-row">
                  <td class="py-4 px-5">
                    <p class="font-bold text-slate-900"><?= e($row['nama_mahasiswa']) ?></p>
                    <p class="text-xs text-slate-500">NIM: <?= e($row['nim']) ?></p>
                  </td>
                  <td class="py-4 px-4">
                    <p class="font-semibold text-slate-800"><?= e($row['nama_kegiatan']) ?></p>
                    <p class="text-xs text-slate-500 mt-0.5"><?= e($row['nama_organisasi']) ?></p>
                  </td>
                  <td class="py-4 px-4 whitespace-nowrap text-xs sm:text-sm text-slate-600"><?= e($row['tgl_kegiatan']) ?></td>
                  <td class="py-4 px-4 font-semibold text-slate-700"><?= e($row['nama_peran']) ?></td>
                  <td class="py-4 px-4 text-center whitespace-nowrap">
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-extrabold bg-amber-50 text-amber-800 border border-amber-200">
                      +<?= e((string) $row['bobot_poin_peran']) ?> Poin
                    </span>
                  </td>
                  <td class="py-4 px-5 text-right whitespace-nowrap">
                    <div class="inline-flex items-center gap-1.5">
                      <button type="button"
                              class="btn-edit-pan px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 transition-colors"
                              data-id="<?= e((string) $row['id_kepanitiaan']) ?>"
                              data-kegiatan="<?= e((string) $row['id_kegiatan']) ?>"
                              data-peran="<?= e((string) $row['id_peran']) ?>">
                        Edit
                      </button>
                      <form method="POST" action="<?= e($selfUrl) ?>" class="inline form-delete-confirm"
                            data-confirm-message="Hapus kepanitiaan pada kegiatan <?= e($row['nama_kegiatan']) ?>?">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="hapus_kepanitiaan">
                        <input type="hidden" name="id_kepanitiaan" value="<?= e((string) $row['id_kepanitiaan']) ?>">
                        <button type="submit" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-red-50 text-red-700 hover:bg-red-100 border border-red-200 transition-colors">
                          Hapus
                        </button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</div>

<!-- Modal Edit Organisasi -->
<div id="editOrgModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-md w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Edit Keanggotaan Organisasi</h3>
        <p class="text-xs text-slate-500 mt-0.5">Perbarui organisasi, jabatan, atau periode aktif</p>
      </div>
      <button type="button" id="closeEditOrgModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <form method="POST" action="<?= e($selfUrl) ?>" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="edit_organisasi">
      <input type="hidden" name="id_keanggotaan" id="editOrgId" value="0">

      <div>
        <label for="editOrgSelect" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Organisasi</label>
        <select id="editOrgSelect" name="id_organisasi" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <?php foreach ($organisasiOptions as $org): ?>
            <option value="<?= e((string) $org['id_organisasi']) ?>"><?= e($org['nama_organisasi']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="editOrgJabatan" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Jabatan</label>
        <select id="editOrgJabatan" name="id_jabatan" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <?php foreach ($jabatanOptions as $jab): ?>
            <option value="<?= e((string) $jab['id_jabatan']) ?>"><?= e($jab['nama_jabatan'] . ' (+' . $jab['bobot_poin_jabatan'] . ' Poin)') ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="editOrgPeriode" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Periode Aktif</label>
        <input type="text" id="editOrgPeriode" name="periode_aktif" required maxlength="20"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div class="pt-3 border-t border-slate-100 flex justify-end gap-2.5">
        <button type="button" id="cancelEditOrgModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
        <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Edit Kepanitiaan -->
<div id="editPanModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-md w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Edit Kepanitiaan</h3>
        <p class="text-xs text-slate-500 mt-0.5">Perbarui kegiatan atau peran kepanitiaan</p>
      </div>
      <button type="button" id="closeEditPanModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <form method="POST" action="<?= e($selfUrl) ?>" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="edit_kepanitiaan">
      <input type="hidden" name="id_kepanitiaan" id="editPanId" value="0">

      <div>
        <label for="editPanKegiatan" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Kegiatan</label>
        <select id="editPanKegiatan" name="id_kegiatan" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <?php foreach ($kegiatanOptions as $keg): ?>
            <option value="<?= e((string) $keg['id_kegiatan']) ?>"><?= e($keg['nama_kegiatan']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="editPanPeran" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Peran Panitia</label>
        <select id="editPanPeran" name="id_peran" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <?php foreach ($peranOptions as $per): ?>
            <option value="<?= e((string) $per['id_peran']) ?>"><?= e($per['nama_peran'] . ' (+' . $per['bobot_poin_peran'] . ' Poin)') ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="pt-3 border-t border-slate-100 flex justify-end gap-2.5">
        <button type="button" id="cancelEditPanModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
        <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<script>
  (function () {
    const tabBtns = document.querySelectorAll('.tab-btn');
    const tabPanels = document.querySelectorAll('.tab-panel');
    tabBtns.forEach(function (btn) {
      btn.addEventListener('click', function () {
        const target = btn.getAttribute('data-tab-target');
        tabBtns.forEach(function (b) {
          const active = b === btn;
          const badge = b.querySelector('.tab-badge');
          b.className = active
            ? 'tab-btn inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-extrabold bg-[#800000] text-white shadow-sm transition-colors'
            : 'tab-btn inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-white text-slate-600 border border-slate-200 hover:bg-slate-100 transition-colors';
          if (badge) {
            badge.className = active
              ? 'tab-badge px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-white/20 text-white'
              : 'tab-badge px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600';
          }
        });
        tabPanels.forEach(function (p) { p.classList.toggle('hidden', p.id !== target); });
      });
    });

    function bindSearch(inputId, rowSelector) {
      const inp = document.getElementById(inputId);
      if (!inp) return;
      inp.addEventListener('input', function () {
        const kw = inp.value.trim().toLowerCase();
        document.querySelectorAll(rowSelector).forEach(function (row) {
          row.style.display = (!kw || (row.textContent || '').toLowerCase().indexOf(kw) !== -1) ? '' : 'none';
        });
      });
    }
    bindSearch('orgSearchInput', '#orgTable .org-row');
    bindSearch('panSearchInput', '#panTable .pan-row');

    const orgModal = document.getElementById('editOrgModal');
    const closeOrgBtn = document.getElementById('closeEditOrgModal');
    const cancelOrgBtn = document.getElementById('cancelEditOrgModal');
    if (closeOrgBtn) closeOrgBtn.addEventListener('click', function () { window.toggleAppModal(orgModal, false); });
    if (cancelOrgBtn) cancelOrgBtn.addEventListener('click', function () { window.toggleAppModal(orgModal, false); });
    document.querySelectorAll('.btn-edit-org').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('editOrgId').value = btn.getAttribute('data-id') || '0';
        document.getElementById('editOrgSelect').value = btn.getAttribute('data-org') || '';
        document.getElementById('editOrgJabatan').value = btn.getAttribute('data-jabatan') || '';
        document.getElementById('editOrgPeriode').value = btn.getAttribute('data-periode') || '';
        window.toggleAppModal(orgModal, true);
      });
    });

    const panModal = document.getElementById('editPanModal');
    const closePanBtn = document.getElementById('closeEditPanModal');
    const cancelPanBtn = document.getElementById('cancelEditPanModal');
    if (closePanBtn) closePanBtn.addEventListener('click', function () { window.toggleAppModal(panModal, false); });
    if (cancelPanBtn) cancelPanBtn.addEventListener('click', function () { window.toggleAppModal(panModal, false); });
    document.querySelectorAll('.btn-edit-pan').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('editPanId').value = btn.getAttribute('data-id') || '0';
        document.getElementById('editPanKegiatan').value = btn.getAttribute('data-kegiatan') || '';
        document.getElementById('editPanPeran').value = btn.getAttribute('data-peran') || '';
        window.toggleAppModal(panModal, true);
      });
    });

    document.querySelectorAll('.form-delete-confirm').forEach(function (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        window.openConfirmModal(form.getAttribute('data-confirm-message'), function () {
          form.submit();
        });
      });
    });
  })();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>