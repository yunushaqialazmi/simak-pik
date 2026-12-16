<?php
/**
 * Modul P3K: Pendaftaran & Penempatan P3K
 * - Mahasiswa: Mendaftar P3K per periode, melihat status verifikasi & detail penempatan.
 * - Admin Prodi: Verifikasi pendaftaran & CRUD Penempatan P3K (Sekolah Mitra, Dosen, Guru Pamong).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_check.php';
require_role(['mahasiswa', 'admin_prodi']);

$page_title = 'Pendaftaran & Penempatan P3K';
$page_subtitle = 'Kelola pendaftaran peserta P3K dan penempatan pada sekolah mitra';
$active_menu = 'p3k_pendaftaran';

$userRole = (string) ($activeUser['role'] ?? 'mahasiswa');
$userRefId = (string) ($activeUser['ref_id'] ?? '');
$isAdmin = ($userRole === 'admin_prodi');
$selfUrl = app_base_url('modules/p3k/pendaftaran.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid. Silakan coba lagi.');
        header('Location: ' . $selfUrl);
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'daftar_p3k') {
            $nim = $isAdmin ? trim((string) ($_POST['nim'] ?? '')) : $userRefId;
            $idPeriode = (int) ($_POST['id_periode_p3k'] ?? 0);
            $tglDaftar = trim((string) ($_POST['tgl_daftar'] ?? date('Y-m-d')));

            if ($nim === '' || $idPeriode <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglDaftar)) {
                set_flash('error', 'Lengkapi seluruh data pendaftaran P3K dengan benar.');
                header('Location: ' . $selfUrl);
                exit;
            }

            // Cek mahasiswa & periode ada
            $stmt = mysqli_prepare($conn, 'SELECT nim FROM mahasiswa WHERE nim = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 's', $nim);
            mysqli_stmt_execute($stmt);
            $mhsExists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            $stmt = mysqli_prepare($conn, 'SELECT id_periode_p3k FROM periode_p3k WHERE id_periode_p3k = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'i', $idPeriode);
            mysqli_stmt_execute($stmt);
            $perExists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$mhsExists || !$perExists) {
                set_flash('error', 'Data mahasiswa atau periode P3K tidak ditemukan.');
                header('Location: ' . $selfUrl);
                exit;
            }

            // Cek duplikasi mahasiswa pada periode yang sama
            $stmt = mysqli_prepare($conn, 'SELECT id_pendaftaran FROM pendaftaran_p3k WHERE nim = ? AND id_periode_p3k = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'si', $nim, $idPeriode);
            mysqli_stmt_execute($stmt);
            $dup = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if ($dup) {
                set_flash('warning', 'Mahasiswa tersebut sudah terdaftar pada periode P3K yang dipilih.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $statusInit = 'Menunggu';
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO pendaftaran_p3k (nim, id_periode_p3k, tgl_daftar, status_verifikasi) VALUES (?, ?, ?, ?)'
            );
            mysqli_stmt_bind_param($stmt, 'siss', $nim, $idPeriode, $tglDaftar, $statusInit);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Pendaftaran P3K berhasil diajukan dengan status Menunggu verifikasi.');
        } elseif ($action === 'hapus_pendaftaran') {
            $idPendaftaran = (int) ($_POST['id_pendaftaran'] ?? 0);
            if ($idPendaftaran <= 0) {
                set_flash('error', 'ID pendaftaran tidak valid.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'SELECT nim, status_verifikasi FROM pendaftaran_p3k WHERE id_pendaftaran = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'i', $idPendaftaran);
            mysqli_stmt_execute($stmt);
            $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$row) {
                set_flash('error', 'Data pendaftaran tidak ditemukan.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if (!$isAdmin && ($row['nim'] !== $userRefId || $row['status_verifikasi'] !== 'Menunggu')) {
                set_flash('error', 'Anda hanya dapat membatalkan pendaftaran milik sendiri yang masih Menunggu.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'SELECT id_penempatan FROM penempatan_p3k WHERE id_pendaftaran = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'i', $idPendaftaran);
            mysqli_stmt_execute($stmt);
            $hasPlacement = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if ($hasPlacement) {
                set_flash('error', 'Pendaftaran tidak dapat dihapus karena sudah memiliki data penempatan. Hapus penempatan terlebih dahulu.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'DELETE FROM pendaftaran_p3k WHERE id_pendaftaran = ?');
            mysqli_stmt_bind_param($stmt, 'i', $idPendaftaran);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Data pendaftaran P3K berhasil dihapus.');
        } elseif ($action === 'update_status_pendaftaran' && $isAdmin) {
            $idPendaftaran = (int) ($_POST['id_pendaftaran'] ?? 0);
            $status = (string) ($_POST['status_verifikasi'] ?? '');
            $allowedStatuses = ['Menunggu', 'Disetujui', 'Ditolak'];

            if ($idPendaftaran <= 0 || !in_array($status, $allowedStatuses, true)) {
                set_flash('error', 'Parameter pembaruan status tidak valid.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ($status === 'Ditolak') {
                $stmt = mysqli_prepare($conn, 'SELECT id_penempatan FROM penempatan_p3k WHERE id_pendaftaran = ? LIMIT 1');
                mysqli_stmt_bind_param($stmt, 'i', $idPendaftaran);
                mysqli_stmt_execute($stmt);
                $hasPlacement = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);

                if ($hasPlacement) {
                    set_flash('error', 'Tidak dapat menolak pendaftaran yang sudah ditempatkan. Hapus penempatan terlebih dahulu.');
                    header('Location: ' . $selfUrl);
                    exit;
                }
            }

            $stmt = mysqli_prepare($conn, 'UPDATE pendaftaran_p3k SET status_verifikasi = ? WHERE id_pendaftaran = ?');
            mysqli_stmt_bind_param($stmt, 'si', $status, $idPendaftaran);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Status verifikasi pendaftaran berhasil diperbarui menjadi ' . $status . '.');
        } elseif ($action === 'simpan_penempatan' && $isAdmin) {
            $idPenempatan = (int) ($_POST['id_penempatan'] ?? 0);
            $idPendaftaran = (int) ($_POST['id_pendaftaran'] ?? 0);
            $idSekolah = (int) ($_POST['id_sekolah'] ?? 0);
            $nip = trim((string) ($_POST['nip'] ?? ''));
            $idGuruPamong = (int) ($_POST['id_guru_pamong'] ?? 0);
            $tglPenempatan = trim((string) ($_POST['tgl_penempatan'] ?? date('Y-m-d')));

            if ($idPendaftaran <= 0 || $idSekolah <= 0 || $nip === '' || $idGuruPamong <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglPenempatan)) {
                set_flash('error', 'Semua kolom penempatan P3K wajib diisi dengan benar.');
                header('Location: ' . $selfUrl);
                exit;
            }

            // Validasi pendaftaran & ambil id_periode_p3k
            $stmt = mysqli_prepare($conn, 'SELECT id_pendaftaran, id_periode_p3k FROM pendaftaran_p3k WHERE id_pendaftaran = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'i', $idPendaftaran);
            mysqli_stmt_execute($stmt);
            $daftarRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$daftarRow) {
                set_flash('error', 'Data pendaftaran tidak ditemukan.');
                header('Location: ' . $selfUrl);
                exit;
            }

            // Validasi guru pamong berasal dari sekolah yang dipilih
            $stmt = mysqli_prepare($conn, 'SELECT id_guru_pamong FROM guru_pamong WHERE id_guru_pamong = ? AND id_sekolah = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'ii', $idGuruPamong, $idSekolah);
            mysqli_stmt_execute($stmt);
            $gpValid = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$gpValid) {
                set_flash('error', 'Guru pamong yang dipilih tidak terdaftar pada sekolah mitra tersebut.');
                header('Location: ' . $selfUrl);
                exit;
            }

            // Cek kuota sekolah mitra pada periode yang sama (kecuali record yang sedang diedit)
            $idPeriodeRef = (int) $daftarRow['id_periode_p3k'];
            $stmt = mysqli_prepare(
                $conn,
                'SELECT s.kuota,
                        (SELECT COUNT(*)
                         FROM penempatan_p3k pn2
                         INNER JOIN pendaftaran_p3k df2 ON pn2.id_pendaftaran = df2.id_pendaftaran
                         WHERE pn2.id_sekolah = s.id_sekolah
                           AND df2.id_periode_p3k = ?
                           AND pn2.id_penempatan <> ?) AS terisi
                 FROM sekolah_mitra s
                 WHERE s.id_sekolah = ?
                 LIMIT 1'
            );
            mysqli_stmt_bind_param($stmt, 'iii', $idPeriodeRef, $idPenempatan, $idSekolah);
            mysqli_stmt_execute($stmt);
            $kuotaRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$kuotaRow) {
                set_flash('error', 'Sekolah mitra tidak ditemukan.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ((int) $kuotaRow['terisi'] >= (int) $kuotaRow['kuota']) {
                set_flash('error', 'Kuota sekolah mitra untuk periode ini sudah penuh (' . $kuotaRow['terisi'] . '/' . $kuotaRow['kuota'] . ').');
                header('Location: ' . $selfUrl);
                exit;
            }

            mysqli_begin_transaction($conn);
            if ($idPenempatan > 0) {
                $stmt = mysqli_prepare(
                    $conn,
                    'UPDATE penempatan_p3k SET id_sekolah = ?, nip = ?, id_guru_pamong = ?, tgl_penempatan = ? WHERE id_penempatan = ?'
                );
                mysqli_stmt_bind_param($stmt, 'isisi', $idSekolah, $nip, $idGuruPamong, $tglPenempatan, $idPenempatan);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            } else {
                $stmt = mysqli_prepare(
                    $conn,
                    'INSERT INTO penempatan_p3k (id_pendaftaran, id_sekolah, nip, id_guru_pamong, tgl_penempatan) VALUES (?, ?, ?, ?, ?)'
                );
                mysqli_stmt_bind_param($stmt, 'iisis', $idPendaftaran, $idSekolah, $nip, $idGuruPamong, $tglPenempatan);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }

            $statusApproved = 'Disetujui';
            $stmt = mysqli_prepare($conn, 'UPDATE pendaftaran_p3k SET status_verifikasi = ? WHERE id_pendaftaran = ?');
            mysqli_stmt_bind_param($stmt, 'si', $statusApproved, $idPendaftaran);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            mysqli_commit($conn);
            set_flash('success', $idPenempatan > 0 ? 'Data penempatan P3K berhasil diperbarui.' : 'Penempatan P3K berhasil ditetapkan dan pendaftaran disetujui.');
        } elseif ($action === 'hapus_penempatan' && $isAdmin) {
            $idPenempatan = (int) ($_POST['id_penempatan'] ?? 0);
            if ($idPenempatan <= 0) {
                set_flash('error', 'ID penempatan tidak valid.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'DELETE FROM penempatan_p3k WHERE id_penempatan = ?');
            mysqli_stmt_bind_param($stmt, 'i', $idPenempatan);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Data penempatan P3K berhasil dihapus.');
        }
    } catch (mysqli_sql_exception $e) {
        if ($conn instanceof mysqli) {
            @mysqli_rollback($conn);
        }
        error_log('Error modul pendaftaran P3K: ' . $e->getMessage());
        set_flash('error', 'Terjadi kesalahan basis data saat memproses data P3K.');
    }

    header('Location: ' . $selfUrl);
    exit;
}

// Memuat data dropdown dan tabel utama
$periodeList = [];
$mahasiswaList = [];
$sekolahList = [];
$dosenList = [];
$guruPamongList = [];
$pendaftaranList = [];
$unplacedList = [];

try {
    $stmt = mysqli_prepare(
        $conn,
        'SELECT pr.id_periode_p3k, pr.nama_periode, pr.tgl_mulai, pr.tgl_selesai, ta.tahun_ajaran, ta.semester, ta.status_aktif
         FROM periode_p3k pr
         INNER JOIN tahun_akademik ta ON pr.id_tahun_akademik = ta.id_tahun_akademik
         ORDER BY pr.tgl_mulai DESC'
    );
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $periodeList[] = $row;
    }
    mysqli_stmt_close($stmt);

    if ($isAdmin) {
        $stmt = mysqli_prepare($conn, 'SELECT nim, nama_mahasiswa, angkatan FROM mahasiswa ORDER BY angkatan DESC, nama_mahasiswa ASC');
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($res)) {
            $mahasiswaList[] = $row;
        }
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare(
            $conn,
            'SELECT s.id_sekolah, s.nama_sekolah, s.alamat_sekolah, s.kuota,
                    (SELECT COUNT(*) FROM penempatan_p3k pn
                     INNER JOIN pendaftaran_p3k df ON pn.id_pendaftaran = df.id_pendaftaran
                     INNER JOIN periode_p3k pr ON df.id_periode_p3k = pr.id_periode_p3k
                     INNER JOIN tahun_akademik ta ON pr.id_tahun_akademik = ta.id_tahun_akademik
                     WHERE pn.id_sekolah = s.id_sekolah AND ta.status_aktif = 1) AS terisi_aktif
             FROM sekolah_mitra s
             ORDER BY s.nama_sekolah ASC'
        );
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($res)) {
            $sekolahList[] = $row;
        }
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, 'SELECT nip, nama_dosen, bidang_keahlian FROM dosen ORDER BY nama_dosen ASC');
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($res)) {
            $dosenList[] = $row;
        }
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare(
            $conn,
            'SELECT gp.id_guru_pamong, gp.id_sekolah, gp.nama_guru, gp.mata_pelajaran, s.nama_sekolah
             FROM guru_pamong gp
             INNER JOIN sekolah_mitra s ON gp.id_sekolah = s.id_sekolah
             ORDER BY s.nama_sekolah ASC, gp.nama_guru ASC'
        );
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($res)) {
            $guruPamongList[] = $row;
        }
        mysqli_stmt_close($stmt);
    }

    $sqlDaftar = "SELECT
            df.id_pendaftaran,
            df.nim,
            m.nama_mahasiswa,
            m.angkatan,
            df.id_periode_p3k,
            pr.nama_periode,
            ta.tahun_ajaran,
            ta.semester,
            df.tgl_daftar,
            df.status_verifikasi,
            pn.id_penempatan,
            pn.id_sekolah,
            pn.nip,
            pn.id_guru_pamong,
            pn.tgl_penempatan,
            s.nama_sekolah,
            s.alamat_sekolah,
            d.nama_dosen,
            gp.nama_guru,
            gp.mata_pelajaran
        FROM pendaftaran_p3k df
        INNER JOIN mahasiswa m ON df.nim = m.nim
        INNER JOIN periode_p3k pr ON df.id_periode_p3k = pr.id_periode_p3k
        INNER JOIN tahun_akademik ta ON pr.id_tahun_akademik = ta.id_tahun_akademik
        LEFT JOIN penempatan_p3k pn ON df.id_pendaftaran = pn.id_pendaftaran
        LEFT JOIN sekolah_mitra s ON pn.id_sekolah = s.id_sekolah
        LEFT JOIN dosen d ON pn.nip = d.nip
        LEFT JOIN guru_pamong gp ON pn.id_guru_pamong = gp.id_guru_pamong";

    if ($isAdmin) {
        $sqlDaftar .= ' ORDER BY df.tgl_daftar DESC, df.id_pendaftaran DESC';
        $stmt = mysqli_prepare($conn, $sqlDaftar);
    } else {
        $sqlDaftar .= ' WHERE df.nim = ? ORDER BY df.tgl_daftar DESC, df.id_pendaftaran DESC';
        $stmt = mysqli_prepare($conn, $sqlDaftar);
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
    }

    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $pendaftaranList[] = $row;
        if ($isAdmin && empty($row['id_penempatan']) && $row['status_verifikasi'] !== 'Ditolak') {
            $unplacedList[] = $row;
        }
    }
    mysqli_stmt_close($stmt);
} catch (mysqli_sql_exception $e) {
    error_log('Gagal memuat data pendaftaran P3K: ' . $e->getMessage());
    set_flash('error', 'Gagal memuat data pendaftaran & penempatan P3K.');
}

$totalDaftar = count($pendaftaranList);
$totalPlaced = count(array_filter($pendaftaranList, static fn(array $r): bool => !empty($r['id_penempatan'])));
$totalMenunggu = count(array_filter($pendaftaranList, static fn(array $r): bool => $r['status_verifikasi'] === 'Menunggu'));

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="space-y-6 pb-6">
  <!-- Ringkasan KPI -->
  <section class="grid grid-cols-1 sm:grid-cols-3 gap-5">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Total Pendaftaran</p>
      <p class="text-2xl font-extrabold text-slate-900 mt-1.5"><?= e((string) $totalDaftar) ?></p>
      <p class="text-[11px] text-slate-400 mt-1">Seluruh peserta terdaftar</p>
    </div>

    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Menunggu Verifikasi</p>
      <p class="text-2xl font-extrabold text-amber-500 mt-1.5"><?= e((string) $totalMenunggu) ?></p>
      <p class="text-[11px] text-slate-400 mt-1">Perlu persetujuan admin prodi</p>
    </div>

    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Sudah Ditempatkan</p>
      <p class="text-2xl font-extrabold text-emerald-700 mt-1.5"><?= e((string) $totalPlaced) ?></p>
      <p class="text-[11px] text-slate-400 mt-1">Terplotting di sekolah mitra</p>
    </div>
  </section>

  <!-- Tabel Daftar Pendaftaran & Penempatan P3K -->
  <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] overflow-hidden">
    <div class="p-5 sm:p-6 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3.5">
      <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
        <div class="relative sm:w-72">
          <input type="text" id="p3kSearchInput" placeholder="Cari mahasiswa, sekolah, dosen..."
                 class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
        </div>

        <select id="p3kStatusFilter"
                class="px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="">Semua Status</option>
          <option value="Menunggu">Menunggu</option>
          <option value="Disetujui">Disetujui</option>
          <option value="Ditolak">Ditolak</option>
        </select>
      </div>

      <div class="flex flex-wrap items-center justify-end gap-2.5">
        <?php if ($isAdmin): ?>
          <button type="button" id="openNewPlacementBtn"
                  class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-extrabold bg-amber-500 hover:bg-amber-600 text-red-950 shadow-sm transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
            <span>Tetapkan Penempatan (<?= e((string) count($unplacedList)) ?>)</span>
          </button>
        <?php endif; ?>

        <button type="button" id="openAddDaftarBtn"
                class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-bold bg-[#800000] hover:bg-[#660000] text-white shadow-sm transition-colors">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
          </svg>
          <span><?= $isAdmin ? 'Tambah Pendaftaran' : 'Daftar P3K' ?></span>
        </button>
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse" id="p3kTable">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="py-3.5 px-5">Mahasiswa</th>
            <th class="py-3.5 px-4">Periode &amp; Tgl Daftar</th>
            <th class="py-3.5 px-4">Status</th>
            <th class="py-3.5 px-4">Sekolah Mitra</th>
            <th class="py-3.5 px-4">Pembimbing</th>
            <th class="py-3.5 px-5 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 text-sm">
          <?php if (empty($pendaftaranList)): ?>
            <tr>
              <td colspan="6" class="py-10 px-4 text-center text-slate-500">Belum ada data pendaftaran P3K yang tercatat.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($pendaftaranList as $row): ?>
              <?php
              $status = (string) $row['status_verifikasi'];
              $hasPlacement = !empty($row['id_penempatan']);
              ?>
              <tr class="hover:bg-slate-50/80 transition-colors p3k-row" data-status="<?= e($status) ?>">
                <td class="py-4 px-5 align-top">
                  <p class="font-bold text-slate-900"><?= e($row['nama_mahasiswa']) ?></p>
                  <p class="text-xs text-slate-500 mt-0.5"><?= e($row['nim']) ?> &bull; Angk. <?= e((string) $row['angkatan']) ?></p>
                </td>
                <td class="py-4 px-4 align-top">
                  <p class="font-semibold text-slate-800 text-xs sm:text-sm"><?= e($row['nama_periode']) ?></p>
                  <p class="text-xs text-slate-500 mt-0.5"><?= e($row['tgl_daftar']) ?></p>
                </td>
                <td class="py-4 px-4 whitespace-nowrap align-top">
                  <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold border <?= e(status_badge_class($status)) ?>">
                    <?= e($status) ?>
                  </span>
                </td>
                <td class="py-4 px-4 align-top">
                  <?php if ($hasPlacement): ?>
                    <p class="font-bold text-[#800000] text-xs sm:text-sm"><?= e($row['nama_sekolah']) ?></p>
                    <p class="text-xs text-slate-500 mt-0.5">Sejak <?= e((string) $row['tgl_penempatan']) ?></p>
                  <?php else: ?>
                    <span class="text-xs italic text-slate-400">Belum ditempatkan</span>
                  <?php endif; ?>
                </td>
                <td class="py-4 px-4 align-top">
                  <?php if ($hasPlacement): ?>
                    <p class="text-xs font-bold text-slate-800"><?= e($row['nama_dosen']) ?></p>
                    <p class="text-xs text-slate-500 mt-0.5">GP: <?= e($row['nama_guru']) ?></p>
                  <?php else: ?>
                    <span class="text-xs text-slate-400">-</span>
                  <?php endif; ?>
                </td>
                <td class="py-4 px-5 text-right whitespace-nowrap align-top">
                  <div class="inline-flex items-center gap-1.5">
                    <?php if ($isAdmin): ?>
                      <?php if (!$hasPlacement && $status === 'Menunggu'): ?>
                        <form method="POST" action="<?= e($selfUrl) ?>" class="inline">
                          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                          <input type="hidden" name="action" value="update_status_pendaftaran">
                          <input type="hidden" name="id_pendaftaran" value="<?= e((string) $row['id_pendaftaran']) ?>">
                          <input type="hidden" name="status_verifikasi" value="Disetujui">
                          <button type="submit" class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-emerald-700 hover:bg-emerald-800 text-white shadow-sm transition-colors">
                            Setujui
                          </button>
                        </form>
                      <?php endif; ?>

                      <button type="button"
                              class="btn-open-placement px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors <?= $hasPlacement ? 'bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 font-bold' ?>"
                              data-id-penempatan="<?= e((string) ($row['id_penempatan'] ?? 0)) ?>"
                              data-id-pendaftaran="<?= e((string) $row['id_pendaftaran']) ?>"
                              data-mahasiswa="<?= e($row['nim'] . ' - ' . $row['nama_mahasiswa']) ?>"
                              data-id-sekolah="<?= e((string) ($row['id_sekolah'] ?? '')) ?>"
                              data-nip="<?= e((string) ($row['nip'] ?? '')) ?>"
                              data-id-gp="<?= e((string) ($row['id_guru_pamong'] ?? '')) ?>"
                              data-tgl="<?= e((string) ($row['tgl_penempatan'] ?? date('Y-m-d'))) ?>">
                        <?= $hasPlacement ? 'Ubah' : 'Tempatkan' ?>
                      </button>

                      <?php if (!$hasPlacement): ?>
                        <form method="POST" action="<?= e($selfUrl) ?>" class="inline">
                          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                          <input type="hidden" name="action" value="update_status_pendaftaran">
                          <input type="hidden" name="id_pendaftaran" value="<?= e((string) $row['id_pendaftaran']) ?>">
                          <input type="hidden" name="status_verifikasi" value="<?= $status === 'Ditolak' ? 'Menunggu' : 'Ditolak' ?>">
                          <button type="submit" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-amber-50 text-amber-800 hover:bg-amber-100 border border-amber-200 transition-colors">
                            <?= $status === 'Ditolak' ? 'Pulihkan' : 'Tolak' ?>
                          </button>
                        </form>
                      <?php else: ?>
                        <form method="POST" action="<?= e($selfUrl) ?>" class="inline form-delete-confirm"
                              data-confirm-message="Lepas penempatan P3K untuk <?= e($row['nama_mahasiswa']) ?>?">
                          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                          <input type="hidden" name="action" value="hapus_penempatan">
                          <input type="hidden" name="id_penempatan" value="<?= e((string) $row['id_penempatan']) ?>">
                          <button type="submit" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-red-50 text-red-700 hover:bg-red-100 border border-red-200 transition-colors">
                            Lepas
                          </button>
                        </form>
                      <?php endif; ?>
                    <?php endif; ?>

                    <?php if (!$hasPlacement && ($isAdmin || ($row['nim'] === $userRefId && $status === 'Menunggu'))): ?>
                      <form method="POST" action="<?= e($selfUrl) ?>" class="inline form-delete-confirm"
                            data-confirm-message="Batalkan/hapus pendaftaran P3K untuk <?= e($row['nama_mahasiswa']) ?>?">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="hapus_pendaftaran">
                        <input type="hidden" name="id_pendaftaran" value="<?= e((string) $row['id_pendaftaran']) ?>">
                        <button type="submit" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-red-50 text-red-700 hover:bg-red-100 border border-red-200 transition-colors">
                          <?= $isAdmin ? 'Hapus' : 'Batalkan' ?>
                        </button>
                      </form>
                    <?php endif; ?>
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

<!-- Modal Tambah Pendaftaran P3K -->
<div id="addDaftarModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-md w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900"><?= $isAdmin ? 'Tambah Pendaftaran P3K' : 'Daftar P3K Baru' ?></h3>
        <p class="text-xs text-slate-500 mt-0.5">Ajukan keikutsertaan program P3K pada periode aktif</p>
      </div>
      <button type="button" id="closeAddDaftarModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <form method="POST" action="<?= e($selfUrl) ?>" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="daftar_p3k">

      <?php if ($isAdmin): ?>
        <div>
          <label for="daftarNim" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Mahasiswa</label>
          <select id="daftarNim" name="nim" required
                  class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
            <option value="">-- Pilih Mahasiswa --</option>
            <?php foreach ($mahasiswaList as $mhs): ?>
              <option value="<?= e($mhs['nim']) ?>">
                <?= e($mhs['nim'] . ' - ' . $mhs['nama_mahasiswa'] . ' (Angk. ' . $mhs['angkatan'] . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php else: ?>
        <div class="px-3.5 py-3 rounded-xl bg-red-50/70 border border-red-200/80 text-xs text-slate-700">
          Peserta: <strong class="text-[#800000]"><?= e((string) ($activeUser['nama_lengkap'] ?? $userRefId)) ?></strong> (NIM <?= e($userRefId) ?>)
        </div>
      <?php endif; ?>

      <div>
        <label for="daftarPeriode" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Periode P3K</label>
        <select id="daftarPeriode" name="id_periode_p3k" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="">-- Pilih Periode --</option>
          <?php foreach ($periodeList as $per): ?>
            <option value="<?= e((string) $per['id_periode_p3k']) ?>" <?= ((int) $per['status_aktif'] === 1) ? 'selected' : '' ?>>
              <?= e($per['nama_periode'] . ((int) $per['status_aktif'] === 1 ? ' (Aktif)' : '')) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="tglDaftar" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Tanggal Daftar</label>
        <input type="date" id="tglDaftar" name="tgl_daftar" value="<?= e(date('Y-m-d')) ?>" required
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
        <button type="button" id="cancelAddDaftarModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
        <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Kirim Pendaftaran</button>
      </div>
    </form>
  </div>
</div>

<?php if ($isAdmin): ?>
<!-- Modal Tetapkan Penempatan Baru (dari dropdown pendaftar belum ditempatkan) -->
<div id="newPlacementModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-lg w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Tetapkan Penempatan P3K</h3>
        <p class="text-xs text-slate-500 mt-0.5">Plotting mahasiswa ke sekolah mitra, dosen pembimbing &amp; guru pamong</p>
      </div>
      <button type="button" id="closeNewPlacementModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <?php if (empty($unplacedList)): ?>
      <p class="text-sm text-slate-600 py-4">Seluruh pendaftar aktif sudah memiliki penempatan sekolah mitra.</p>
      <div class="pt-3 border-t border-slate-100 flex justify-end">
        <button type="button" id="cancelNewPlacementModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200">Tutup</button>
      </div>
    <?php else: ?>
      <form method="POST" action="<?= e($selfUrl) ?>" class="space-y-4">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="simpan_penempatan">
        <input type="hidden" name="id_penempatan" value="0">

        <div>
          <label for="placePendaftaran" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Pendaftar</label>
          <select id="placePendaftaran" name="id_pendaftaran" required
                  class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
            <option value="">-- Pilih Pendaftar --</option>
            <?php foreach ($unplacedList as $up): ?>
              <option value="<?= e((string) $up['id_pendaftaran']) ?>">
                <?= e($up['nim'] . ' - ' . $up['nama_mahasiswa'] . ' (' . $up['nama_periode'] . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label for="placeSekolah" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Sekolah Mitra</label>
          <select id="placeSekolah" name="id_sekolah" required data-gp-target="placeGuru"
                  class="sekolah-select w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
            <option value="">-- Pilih Sekolah --</option>
            <?php foreach ($sekolahList as $sk): ?>
              <option value="<?= e((string) $sk['id_sekolah']) ?>">
                <?= e($sk['nama_sekolah'] . ' (Kuota: ' . $sk['terisi_aktif'] . '/' . $sk['kuota'] . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label for="placeDosen" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Dosen Pembimbing</label>
            <select id="placeDosen" name="nip" required
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
              <option value="">-- Pilih Dosen --</option>
              <?php foreach ($dosenList as $ds): ?>
                <option value="<?= e($ds['nip']) ?>"><?= e($ds['nama_dosen']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label for="placeGuru" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Guru Pamong</label>
            <select id="placeGuru" name="id_guru_pamong" required
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
              <option value="">-- Pilih Guru Pamong --</option>
              <?php foreach ($guruPamongList as $gp): ?>
                <option value="<?= e((string) $gp['id_guru_pamong']) ?>" data-sekolah="<?= e((string) $gp['id_sekolah']) ?>">
                  <?= e($gp['nama_guru'] . ' — ' . $gp['nama_sekolah']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div>
          <label for="placeTanggal" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Tanggal Penempatan</label>
          <input type="date" id="placeTanggal" name="tgl_penempatan" value="<?= e(date('Y-m-d')) ?>" required
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
        </div>

        <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
          <button type="button" id="cancelNewPlacementModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
          <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Simpan Penempatan</button>
        </div>
      </form>
    <?php endif; ?>
  </div>
</div>

<!-- Modal Edit / Tetapkan Penempatan per Baris -->
<div id="placementModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-lg w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 id="modalPlacementTitle" class="text-base font-extrabold text-slate-900">Tetapkan Penempatan P3K</h3>
        <p id="modalPlacementStudent" class="text-xs font-medium text-[#800000] mt-0.5">-</p>
      </div>
      <button type="button" id="closePlacementModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <form method="POST" action="<?= e($selfUrl) ?>" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="simpan_penempatan">
      <input type="hidden" name="id_penempatan" id="modalIdPenempatan" value="0">
      <input type="hidden" name="id_pendaftaran" id="modalIdPendaftaran" value="0">

      <div>
        <label for="modalSekolah" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Sekolah Mitra</label>
        <select id="modalSekolah" name="id_sekolah" required data-gp-target="modalGuru"
                class="sekolah-select w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="">-- Pilih Sekolah Mitra --</option>
          <?php foreach ($sekolahList as $sk): ?>
            <option value="<?= e((string) $sk['id_sekolah']) ?>">
              <?= e($sk['nama_sekolah'] . ' (Kuota: ' . $sk['terisi_aktif'] . '/' . $sk['kuota'] . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="modalDosen" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Dosen Pembimbing</label>
        <select id="modalDosen" name="nip" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="">-- Pilih Dosen Pembimbing --</option>
          <?php foreach ($dosenList as $ds): ?>
            <option value="<?= e($ds['nip']) ?>"><?= e($ds['nama_dosen']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="modalGuru" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Guru Pamong</label>
        <select id="modalGuru" name="id_guru_pamong" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="">-- Pilih Guru Pamong --</option>
          <?php foreach ($guruPamongList as $gp): ?>
            <option value="<?= e((string) $gp['id_guru_pamong']) ?>" data-sekolah="<?= e((string) $gp['id_sekolah']) ?>">
              <?= e($gp['nama_guru'] . ' — ' . $gp['nama_sekolah']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="modalTglPenempatan" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Tanggal Penempatan</label>
        <input type="date" id="modalTglPenempatan" name="tgl_penempatan" required
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
        <button type="button" id="cancelPlacementModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
        <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Simpan Penempatan</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
  (function () {
    // Filter tabel pendaftaran
    const searchInput = document.getElementById('p3kSearchInput');
    const statusSelect = document.getElementById('p3kStatusFilter');
    const rows = document.querySelectorAll('#p3kTable .p3k-row');

    function filterTable() {
      const kw = (searchInput ? searchInput.value : '').trim().toLowerCase();
      const st = statusSelect ? statusSelect.value : '';
      rows.forEach(function (row) {
        const rowSt = row.getAttribute('data-status') || '';
        const text = (row.textContent || '').toLowerCase();
        row.style.display = ((!st || rowSt === st) && (!kw || text.indexOf(kw) !== -1)) ? '' : 'none';
      });
    }

    if (searchInput) searchInput.addEventListener('input', filterTable);
    if (statusSelect) statusSelect.addEventListener('change', filterTable);

    // Filter guru pamong berdasarkan sekolah mitra yang dipilih
    function syncGuruPamong(sekolahSelect) {
      const targetId = sekolahSelect.getAttribute('data-gp-target');
      const gpSelect = targetId ? document.getElementById(targetId) : null;
      if (!gpSelect) return;
      const selectedSchool = sekolahSelect.value;
      Array.from(gpSelect.options).forEach(function (opt) {
        if (!opt.value) return;
        const optSchool = opt.getAttribute('data-sekolah') || '';
        const match = !selectedSchool || optSchool === selectedSchool;
        opt.hidden = !match;
        opt.disabled = !match;
      });
      if (gpSelect.selectedOptions[0] && gpSelect.selectedOptions[0].disabled) {
        gpSelect.value = '';
      }
    }

    document.querySelectorAll('.sekolah-select').forEach(function (sel) {
      sel.addEventListener('change', function () {
        syncGuruPamong(sel);
      });
      syncGuruPamong(sel);
    });

    // Modal tambah pendaftaran & modal penempatan baru
    const addDaftarModal = document.getElementById('addDaftarModal');
    const openDaftarBtn = document.getElementById('openAddDaftarBtn');
    const closeDaftarBtn = document.getElementById('closeAddDaftarModal');
    const cancelDaftarBtn = document.getElementById('cancelAddDaftarModal');
    if (openDaftarBtn) openDaftarBtn.addEventListener('click', function () { window.toggleAppModal(addDaftarModal, true); });
    if (closeDaftarBtn) closeDaftarBtn.addEventListener('click', function () { window.toggleAppModal(addDaftarModal, false); });
    if (cancelDaftarBtn) cancelDaftarBtn.addEventListener('click', function () { window.toggleAppModal(addDaftarModal, false); });

    const newPlaceModal = document.getElementById('newPlacementModal');
    const openNewPlaceBtn = document.getElementById('openNewPlacementBtn');
    const closeNewPlaceBtn = document.getElementById('closeNewPlacementModal');
    const cancelNewPlaceBtn = document.getElementById('cancelNewPlacementModal');
    if (openNewPlaceBtn) openNewPlaceBtn.addEventListener('click', function () { window.toggleAppModal(newPlaceModal, true); });
    if (closeNewPlaceBtn) closeNewPlaceBtn.addEventListener('click', function () { window.toggleAppModal(newPlaceModal, false); });
    if (cancelNewPlaceBtn) cancelNewPlaceBtn.addEventListener('click', function () { window.toggleAppModal(newPlaceModal, false); });

    // Modal penempatan per baris
    const modal = document.getElementById('placementModal');
    const closeBtn = document.getElementById('closePlacementModal');
    const cancelBtn = document.getElementById('cancelPlacementModal');
    const modalSekolah = document.getElementById('modalSekolah');

    if (closeBtn) closeBtn.addEventListener('click', function () { window.toggleAppModal(modal, false); });
    if (cancelBtn) cancelBtn.addEventListener('click', function () { window.toggleAppModal(modal, false); });

    document.querySelectorAll('.btn-open-placement').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (!modal) return;
        const idPenempatan = btn.getAttribute('data-id-penempatan') || '0';
        document.getElementById('modalPlacementTitle').textContent = (idPenempatan !== '0') ? 'Ubah Penempatan P3K' : 'Tetapkan Penempatan P3K';
        document.getElementById('modalPlacementStudent').textContent = btn.getAttribute('data-mahasiswa') || '-';
        document.getElementById('modalIdPenempatan').value = idPenempatan;
        document.getElementById('modalIdPendaftaran').value = btn.getAttribute('data-id-pendaftaran') || '0';
        modalSekolah.value = btn.getAttribute('data-id-sekolah') || '';
        syncGuruPamong(modalSekolah);
        document.getElementById('modalDosen').value = btn.getAttribute('data-nip') || '';
        document.getElementById('modalGuru').value = btn.getAttribute('data-id-gp') || '';
        document.getElementById('modalTglPenempatan').value = btn.getAttribute('data-tgl') || '';
        window.toggleAppModal(modal, true);
      });
    });

    // Konfirmasi hapus global
    document.querySelectorAll('.form-delete-confirm').forEach(function (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        const msg = form.getAttribute('data-confirm-message') || 'Yakin ingin menghapus data ini?';
        window.openConfirmModal(msg, function () {
          form.submit();
        });
      });
    });
  })();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>