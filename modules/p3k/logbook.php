<?php
/**
 * Modul P3K: Logbook Kegiatan Harian & Validasi Evaluasi
 * - Mahasiswa: CRUD catatan aktivitas harian P3K & upload opsional bukti foto ke /uploads/logbook/
 * - Dosen Pembimbing & Guru Pamong: Validasi status (Disetujui / Revisi) dan input catatan evaluasi
 * - Admin Prodi: Monitoring penuh & kelola seluruh logbook
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_check.php';
require_role(['mahasiswa', 'dosen', 'guru_pamong', 'admin_prodi']);

$page_title = 'Logbook Kegiatan P3K';
$page_subtitle = 'Catatan harian praktik mengajar mahasiswa dan validasi evaluasi DPL & Guru Pamong';
$active_menu = 'p3k_logbook';

$userRole = (string) ($activeUser['role'] ?? 'mahasiswa');
$userRefId = (string) ($activeUser['ref_id'] ?? '');
$isMahasiswa = ($userRole === 'mahasiswa');
$isAdmin = ($userRole === 'admin_prodi');
$canValidate = in_array($userRole, ['dosen', 'guru_pamong', 'admin_prodi'], true);
$selfUrl = app_base_url('modules/p3k/logbook.php');

$allowedFotoMap = [
    'jpg'  => ['image/jpeg', 'image/pjpeg'],
    'jpeg' => ['image/jpeg', 'image/pjpeg'],
    'png'  => ['image/png'],
    'webp' => ['image/webp'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        header('Location: ' . $selfUrl);
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'tambah_logbook' && ($isMahasiswa || $isAdmin)) {
            $idPenempatan = (int) ($_POST['id_penempatan'] ?? 0);
            $tglKegiatan = trim((string) ($_POST['tanggal_kegiatan'] ?? ''));
            $jamMengajar = (float) ($_POST['jam_mengajar'] ?? 0);
            $uraian = trim((string) ($_POST['uraian_aktivitas'] ?? ''));

            if ($idPenempatan <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglKegiatan) || $jamMengajar <= 0 || $jamMengajar > 24 || $uraian === '') {
                set_flash('error', 'Lengkapi penempatan, tanggal, jam mengajar (0.5 - 24), dan uraian aktivitas.');
                header('Location: ' . $selfUrl);
                exit;
            }

            // Pastikan penempatan valid & milik mahasiswa jika role mahasiswa
            $sqlCheck = 'SELECT pn.id_penempatan FROM penempatan_p3k pn INNER JOIN pendaftaran_p3k df ON pn.id_pendaftaran = df.id_pendaftaran WHERE pn.id_penempatan = ?';
            if ($isMahasiswa) {
                $sqlCheck .= ' AND df.nim = ? LIMIT 1';
                $stmt = mysqli_prepare($conn, $sqlCheck);
                mysqli_stmt_bind_param($stmt, 'is', $idPenempatan, $userRefId);
            } else {
                $sqlCheck .= ' LIMIT 1';
                $stmt = mysqli_prepare($conn, $sqlCheck);
                mysqli_stmt_bind_param($stmt, 'i', $idPenempatan);
            }
            mysqli_stmt_execute($stmt);
            $validPlacement = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$validPlacement) {
                set_flash('error', 'Penempatan P3K tidak ditemukan atau bukan milik Anda.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $buktiFoto = null;
            $hasFile = isset($_FILES['bukti_foto']) && (int) ($_FILES['bukti_foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            if ($hasFile) {
                $upload = handle_file_upload($_FILES['bukti_foto'], 'logbook', $allowedFotoMap, 'lb', 5242880);
                if (!$upload['ok']) {
                    set_flash('error', (string) ($upload['error'] ?? 'Gagal mengunggah foto bukti.'));
                    header('Location: ' . $selfUrl);
                    exit;
                }
                $buktiFoto = (string) $upload['path'];
            }

            $statusInit = 'Menunggu';
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO logbook_p3k (id_penempatan, tanggal_kegiatan, jam_mengajar, uraian_aktivitas, bukti_foto, status_validasi)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            mysqli_stmt_bind_param($stmt, 'isdsss', $idPenempatan, $tglKegiatan, $jamMengajar, $uraian, $buktiFoto, $statusInit);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Catatan logbook harian berhasil disimpan.');
        } elseif ($action === 'edit_logbook' && ($isMahasiswa || $isAdmin)) {
            $idLogbook = (int) ($_POST['id_logbook'] ?? 0);
            $tglKegiatan = trim((string) ($_POST['tanggal_kegiatan'] ?? ''));
            $jamMengajar = (float) ($_POST['jam_mengajar'] ?? 0);
            $uraian = trim((string) ($_POST['uraian_aktivitas'] ?? ''));

            if ($idLogbook <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglKegiatan) || $jamMengajar <= 0 || $jamMengajar > 24 || $uraian === '') {
                set_flash('error', 'Data pembaruan logbook tidak valid.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare(
                $conn,
                'SELECT lb.id_logbook, lb.bukti_foto, lb.status_validasi, df.nim
                 FROM logbook_p3k lb
                 INNER JOIN penempatan_p3k pn ON lb.id_penempatan = pn.id_penempatan
                 INNER JOIN pendaftaran_p3k df ON pn.id_pendaftaran = df.id_pendaftaran
                 WHERE lb.id_logbook = ? LIMIT 1'
            );
            mysqli_stmt_bind_param($stmt, 'i', $idLogbook);
            mysqli_stmt_execute($stmt);
            $oldRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$oldRow) {
                set_flash('error', 'Catatan logbook tidak ditemukan.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ($isMahasiswa && ($oldRow['nim'] !== $userRefId || $oldRow['status_validasi'] === 'Disetujui')) {
                set_flash('error', 'Anda tidak dapat mengubah logbook yang sudah disetujui atau bukan milik Anda.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $newFoto = $oldRow['bukti_foto'];
            $hasNewFile = isset($_FILES['bukti_foto']) && (int) ($_FILES['bukti_foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            if ($hasNewFile) {
                $upload = handle_file_upload($_FILES['bukti_foto'], 'logbook', $allowedFotoMap, 'lb', 5242880);
                if (!$upload['ok']) {
                    set_flash('error', (string) ($upload['error'] ?? 'Gagal mengunggah foto baru.'));
                    header('Location: ' . $selfUrl);
                    exit;
                }
                $newFoto = (string) $upload['path'];
            }

            // Jika mahasiswa mengedit logbook status Revisi, kembalikan menjadi Menunggu
            $nextStatus = ($isMahasiswa && $oldRow['status_validasi'] === 'Revisi') ? 'Menunggu' : (string) $oldRow['status_validasi'];

            $stmt = mysqli_prepare(
                $conn,
                'UPDATE logbook_p3k SET tanggal_kegiatan = ?, jam_mengajar = ?, uraian_aktivitas = ?, bukti_foto = ?, status_validasi = ? WHERE id_logbook = ?'
            );
            mysqli_stmt_bind_param($stmt, 'sdsssi', $tglKegiatan, $jamMengajar, $uraian, $newFoto, $nextStatus, $idLogbook);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            if ($hasNewFile && !empty($oldRow['bukti_foto']) && $newFoto !== $oldRow['bukti_foto']) {
                delete_uploaded_file((string) $oldRow['bukti_foto']);
            }

            set_flash('success', 'Catatan logbook berhasil diperbarui.');
        } elseif ($action === 'hapus_logbook' && ($isMahasiswa || $isAdmin)) {
            $idLogbook = (int) ($_POST['id_logbook'] ?? 0);
            $stmt = mysqli_prepare(
                $conn,
                'SELECT lb.id_logbook, lb.bukti_foto, lb.status_validasi, df.nim
                 FROM logbook_p3k lb
                 INNER JOIN penempatan_p3k pn ON lb.id_penempatan = pn.id_penempatan
                 INNER JOIN pendaftaran_p3k df ON pn.id_pendaftaran = df.id_pendaftaran
                 WHERE lb.id_logbook = ? LIMIT 1'
            );
            mysqli_stmt_bind_param($stmt, 'i', $idLogbook);
            mysqli_stmt_execute($stmt);
            $oldRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$oldRow) {
                set_flash('error', 'Catatan logbook tidak ditemukan.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ($isMahasiswa && ($oldRow['nim'] !== $userRefId || $oldRow['status_validasi'] === 'Disetujui')) {
                set_flash('error', 'Logbook yang sudah Disetujui atau bukan milik Anda tidak dapat dihapus.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'DELETE FROM logbook_p3k WHERE id_logbook = ?');
            mysqli_stmt_bind_param($stmt, 'i', $idLogbook);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            delete_uploaded_file((string) ($oldRow['bukti_foto'] ?? ''));
            set_flash('success', 'Catatan logbook berhasil dihapus.');
        } elseif ($action === 'validasi_logbook' && $canValidate) {
            $idLogbook = (int) ($_POST['id_logbook'] ?? 0);
            $statusValidasi = (string) ($_POST['status_validasi'] ?? '');
            $catatan = trim((string) ($_POST['catatan_evaluasi'] ?? ''));
            $allowedStatuses = ['Menunggu', 'Disetujui', 'Revisi'];

            if ($idLogbook <= 0 || !in_array($statusValidasi, $allowedStatuses, true)) {
                set_flash('error', 'Status validasi tidak valid.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ($statusValidasi === 'Revisi' && $catatan === '') {
                set_flash('error', 'Mohon isi catatan evaluasi jika status logbook dikembalikan untuk Revisi.');
                header('Location: ' . $selfUrl);
                exit;
            }

            // Pastikan dosen / guru pamong hanya memvalidasi mahasiswa binaannya
            $sqlAuth = 'SELECT lb.id_logbook FROM logbook_p3k lb INNER JOIN penempatan_p3k pn ON lb.id_penempatan = pn.id_penempatan WHERE lb.id_logbook = ?';
            if ($userRole === 'dosen') {
                $sqlAuth .= ' AND pn.nip = ? LIMIT 1';
                $stmt = mysqli_prepare($conn, $sqlAuth);
                mysqli_stmt_bind_param($stmt, 'is', $idLogbook, $userRefId);
            } elseif ($userRole === 'guru_pamong') {
                $gpId = (int) $userRefId;
                $sqlAuth .= ' AND pn.id_guru_pamong = ? LIMIT 1';
                $stmt = mysqli_prepare($conn, $sqlAuth);
                mysqli_stmt_bind_param($stmt, 'ii', $idLogbook, $gpId);
            } else {
                $sqlAuth .= ' LIMIT 1';
                $stmt = mysqli_prepare($conn, $sqlAuth);
                mysqli_stmt_bind_param($stmt, 'i', $idLogbook);
            }
            mysqli_stmt_execute($stmt);
            $authRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$authRow) {
                set_flash('error', 'Anda tidak memiliki otorisasi untuk memvalidasi logbook ini.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $catatanVal = $catatan !== '' ? $catatan : null;
            $stmt = mysqli_prepare(
                $conn,
                'UPDATE logbook_p3k SET status_validasi = ?, catatan_evaluasi = ? WHERE id_logbook = ?'
            );
            mysqli_stmt_bind_param($stmt, 'ssi', $statusValidasi, $catatanVal, $idLogbook);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Status logbook berhasil diperbarui menjadi ' . $statusValidasi . '.');
        }
    } catch (mysqli_sql_exception $e) {
        error_log('Error modul logbook P3K: ' . $e->getMessage());
        set_flash('error', 'Terjadi kesalahan basis data saat memproses logbook.');
    }

    header('Location: ' . $selfUrl);
    exit;
}

$penempatanOptions = [];
$logbookList = [];

try {
    if ($isMahasiswa || $isAdmin) {
        $sqlOpt = 'SELECT pn.id_penempatan, m.nim, m.nama_mahasiswa, s.nama_sekolah, pr.nama_periode
                   FROM penempatan_p3k pn
                   INNER JOIN pendaftaran_p3k df ON pn.id_pendaftaran = df.id_pendaftaran
                   INNER JOIN mahasiswa m ON df.nim = m.nim
                   INNER JOIN sekolah_mitra s ON pn.id_sekolah = s.id_sekolah
                   INNER JOIN periode_p3k pr ON df.id_periode_p3k = pr.id_periode_p3k';
        if ($isMahasiswa) {
            $sqlOpt .= ' WHERE df.nim = ? ORDER BY pn.id_penempatan DESC';
            $stmt = mysqli_prepare($conn, $sqlOpt);
            mysqli_stmt_bind_param($stmt, 's', $userRefId);
        } else {
            $sqlOpt .= ' ORDER BY pn.id_penempatan DESC';
            $stmt = mysqli_prepare($conn, $sqlOpt);
        }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($res)) {
            $penempatanOptions[] = $row;
        }
        mysqli_stmt_close($stmt);
    }

    $sqlList = 'SELECT lb.id_logbook, lb.id_penempatan, lb.tanggal_kegiatan, lb.jam_mengajar, lb.uraian_aktivitas,
                       lb.bukti_foto, lb.status_validasi, lb.catatan_evaluasi,
                       m.nim, m.nama_mahasiswa, s.nama_sekolah, d.nama_dosen, gp.nama_guru, pr.nama_periode
                FROM logbook_p3k lb
                INNER JOIN penempatan_p3k pn ON lb.id_penempatan = pn.id_penempatan
                INNER JOIN pendaftaran_p3k df ON pn.id_pendaftaran = df.id_pendaftaran
                INNER JOIN mahasiswa m ON df.nim = m.nim
                INNER JOIN sekolah_mitra s ON pn.id_sekolah = s.id_sekolah
                INNER JOIN dosen d ON pn.nip = d.nip
                INNER JOIN guru_pamong gp ON pn.id_guru_pamong = gp.id_guru_pamong
                INNER JOIN periode_p3k pr ON df.id_periode_p3k = pr.id_periode_p3k';

    if ($isMahasiswa) {
        $sqlList .= ' WHERE df.nim = ? ORDER BY lb.tanggal_kegiatan DESC, lb.id_logbook DESC';
        $stmt = mysqli_prepare($conn, $sqlList);
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
    } elseif ($userRole === 'dosen') {
        $sqlList .= ' WHERE pn.nip = ? ORDER BY lb.tanggal_kegiatan DESC, lb.id_logbook DESC';
        $stmt = mysqli_prepare($conn, $sqlList);
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
    } elseif ($userRole === 'guru_pamong') {
        $gpId = (int) $userRefId;
        $sqlList .= ' WHERE pn.id_guru_pamong = ? ORDER BY lb.tanggal_kegiatan DESC, lb.id_logbook DESC';
        $stmt = mysqli_prepare($conn, $sqlList);
        mysqli_stmt_bind_param($stmt, 'i', $gpId);
    } else {
        $sqlList .= ' ORDER BY lb.tanggal_kegiatan DESC, lb.id_logbook DESC';
        $stmt = mysqli_prepare($conn, $sqlList);
    }

    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $logbookList[] = $row;
    }
    mysqli_stmt_close($stmt);
} catch (mysqli_sql_exception $e) {
    error_log('Gagal memuat data logbook: ' . $e->getMessage());
    set_flash('error', 'Gagal memuat data logbook P3K.');
}

$totalLb = count($logbookList);
$validLb = count(array_filter($logbookList, static fn(array $r): bool => $r['status_validasi'] === 'Disetujui'));
$pendingLb = count(array_filter($logbookList, static fn(array $r): bool => $r['status_validasi'] !== 'Disetujui'));
$totalJamValid = array_reduce($logbookList, static function (float $carry, array $r): float {
    return $carry + ($r['status_validasi'] === 'Disetujui' ? (float) $r['jam_mengajar'] : 0.0);
}, 0.0);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="space-y-6 pb-6">
  <!-- Ringkasan Statistik Logbook -->
  <section class="grid grid-cols-2 lg:grid-cols-4 gap-5">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Total Catatan</p>
      <p class="text-2xl font-extrabold text-slate-900 mt-1.5"><?= e((string) $totalLb) ?></p>
      <p class="text-[11px] text-slate-400 mt-1">Seluruh entri logbook</p>
    </div>

    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Disetujui</p>
      <p class="text-2xl font-extrabold text-emerald-700 mt-1.5"><?= e((string) $validLb) ?></p>
      <p class="text-[11px] text-slate-400 mt-1">Tervalidasi pembimbing</p>
    </div>

    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Menunggu / Revisi</p>
      <p class="text-2xl font-extrabold text-amber-500 mt-1.5"><?= e((string) $pendingLb) ?></p>
      <p class="text-[11px] text-slate-400 mt-1">Perlu tinjauan / perbaikan</p>
    </div>

    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Total Jam Valid</p>
      <p class="text-2xl font-extrabold text-[#800000] mt-1.5">
        <?= e(number_format($totalJamValid, 1)) ?> <span class="text-xs font-bold text-slate-500">JP</span>
      </p>
      <p class="text-[11px] text-slate-400 mt-1">Akumulasi jam mengajar</p>
    </div>
  </section>

  <!-- Tabel Logbook P3K -->
  <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] overflow-hidden">
    <div class="p-5 sm:p-6 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3.5">
      <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
        <div class="relative sm:w-72">
          <input type="text" id="lbSearchInput" placeholder="Cari mahasiswa, sekolah, aktivitas..."
                 class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
        </div>

        <select id="lbStatusFilter"
                class="px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="">Semua Status</option>
          <option value="Menunggu">Menunggu</option>
          <option value="Disetujui">Disetujui</option>
          <option value="Revisi">Revisi</option>
        </select>
      </div>

      <?php if ($isMahasiswa || $isAdmin): ?>
        <button type="button" id="openAddLbBtn"
                class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-[#800000] hover:bg-[#660000] text-white shadow-sm transition-colors">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
          </svg>
          <span>Tambah Logbook</span>
        </button>
      <?php endif; ?>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse" id="lbTable">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="py-3.5 px-5">Tanggal &amp; Jam</th>
            <th class="py-3.5 px-4">Mahasiswa &amp; Sekolah</th>
            <th class="py-3.5 px-4">Uraian Aktivitas</th>
            <th class="py-3.5 px-4">Catatan Evaluasi</th>
            <th class="py-3.5 px-4">Status</th>
            <th class="py-3.5 px-5 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 text-sm">
          <?php if (empty($logbookList)): ?>
            <tr>
              <td colspan="6" class="py-10 px-4 text-center text-slate-500">Belum ada catatan logbook P3K yang tersimpan.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($logbookList as $row): ?>
              <?php
              $st = (string) $row['status_validasi'];
              $canOwnerEdit = $isAdmin || ($isMahasiswa && $row['nim'] === $userRefId && $st !== 'Disetujui');
              ?>
              <tr class="hover:bg-slate-50/80 transition-colors lb-row" data-status="<?= e($st) ?>">
                <td class="py-4 px-5 whitespace-nowrap align-top">
                  <p class="font-bold text-slate-900"><?= e($row['tanggal_kegiatan']) ?></p>
                  <span class="inline-block mt-1 px-2 py-0.5 rounded-md text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                    <?= e((string) $row['jam_mengajar']) ?> JP
                  </span>
                </td>
                <td class="py-4 px-4 align-top">
                  <p class="font-bold text-slate-900"><?= e($row['nama_mahasiswa']) ?></p>
                  <p class="text-xs text-slate-500 mt-0.5"><?= e($row['nama_sekolah']) ?></p>
                </td>
                <td class="py-4 px-4 max-w-md align-top">
                  <p class="text-slate-700 leading-relaxed line-clamp-2"><?= e($row['uraian_aktivitas']) ?></p>
                  <?php if (!empty($row['bukti_foto'])): ?>
                    <a href="<?= e(app_base_url((string) $row['bukti_foto'])) ?>" target="_blank" rel="noopener noreferrer"
                       class="inline-flex items-center gap-1 mt-1.5 text-xs font-bold text-[#800000] hover:underline">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                      </svg>
                      <span>Lihat Bukti Foto</span>
                    </a>
                  <?php endif; ?>
                </td>
                <td class="py-4 px-4 max-w-xs align-top">
                  <?php if (!empty($row['catatan_evaluasi'])): ?>
                    <p class="text-xs text-slate-600 leading-relaxed line-clamp-2"><?= e((string) $row['catatan_evaluasi']) ?></p>
                  <?php else: ?>
                    <span class="text-xs italic text-slate-400">Belum ada catatan</span>
                  <?php endif; ?>
                </td>
                <td class="py-4 px-4 whitespace-nowrap align-top">
                  <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold border <?= e(status_badge_class($st)) ?>">
                    <?= e($st) ?>
                  </span>
                </td>
                <td class="py-4 px-5 text-right whitespace-nowrap align-top">
                  <div class="inline-flex items-center gap-1.5">
                    <?php if ($canValidate): ?>
                      <?php if ($st !== 'Disetujui'): ?>
                        <form method="POST" action="<?= e($selfUrl) ?>" class="inline">
                          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                          <input type="hidden" name="action" value="validasi_logbook">
                          <input type="hidden" name="id_logbook" value="<?= e((string) $row['id_logbook']) ?>">
                          <input type="hidden" name="status_validasi" value="Disetujui">
                          <input type="hidden" name="catatan_evaluasi" value="<?= e((string) ($row['catatan_evaluasi'] ?? '')) ?>">
                          <button type="submit" class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-emerald-700 hover:bg-emerald-800 text-white shadow-sm transition-colors">
                            Setujui
                          </button>
                        </form>
                      <?php endif; ?>
                      <button type="button"
                              class="btn-validate-lb px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 transition-colors"
                              data-id="<?= e((string) $row['id_logbook']) ?>"
                              data-mhs="<?= e($row['nama_mahasiswa'] . ' • ' . $row['tanggal_kegiatan'] . ' (' . $row['jam_mengajar'] . ' JP)') ?>"
                              data-uraian="<?= e($row['uraian_aktivitas']) ?>"
                              data-status="<?= e($st) ?>"
                              data-catatan="<?= e((string) ($row['catatan_evaluasi'] ?? '')) ?>">
                        Evaluasi
                      </button>
                    <?php endif; ?>

                    <?php if ($canOwnerEdit): ?>
                      <button type="button"
                              class="btn-edit-lb px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-amber-50 text-amber-800 hover:bg-amber-100 border border-amber-200 transition-colors"
                              data-id="<?= e((string) $row['id_logbook']) ?>"
                              data-tgl="<?= e($row['tanggal_kegiatan']) ?>"
                              data-jam="<?= e((string) $row['jam_mengajar']) ?>"
                              data-uraian="<?= e($row['uraian_aktivitas']) ?>">
                        Edit
                      </button>
                      <form method="POST" action="<?= e($selfUrl) ?>" class="inline form-delete-confirm"
                            data-confirm-message="Hapus catatan logbook tanggal <?= e($row['tanggal_kegiatan']) ?>?">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="hapus_logbook">
                        <input type="hidden" name="id_logbook" value="<?= e((string) $row['id_logbook']) ?>">
                        <button type="submit" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-red-50 text-red-700 hover:bg-red-100 border border-red-200 transition-colors">
                          Hapus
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

<?php if ($isMahasiswa || $isAdmin): ?>
<!-- Modal Tambah Logbook Harian -->
<div id="addLbModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-lg w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Tambah Catatan Logbook</h3>
        <p class="text-xs text-slate-500 mt-0.5">Catat aktivitas praktik mengajar harian Anda</p>
      </div>
      <button type="button" id="closeAddLbModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <?php if (empty($penempatanOptions)): ?>
      <p class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-xl p-4">
        Belum ada penempatan P3K aktif untuk mengisi logbook.
      </p>
      <div class="mt-5 flex justify-end">
        <button type="button" id="cancelAddLbModal" class="px-4 py-2 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200">Tutup</button>
      </div>
    <?php else: ?>
      <form method="POST" action="<?= e($selfUrl) ?>" enctype="multipart/form-data" class="space-y-4">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="tambah_logbook">

        <div>
          <label for="lbPenempatan" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Penempatan P3K</label>
          <select id="lbPenempatan" name="id_penempatan" required
                  class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
            <?php foreach ($penempatanOptions as $opt): ?>
              <option value="<?= e((string) $opt['id_penempatan']) ?>">
                <?= e($opt['nama_mahasiswa'] . ' — ' . $opt['nama_sekolah'] . ' (' . $opt['nama_periode'] . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="grid grid-cols-2 gap-4">
          <div>
            <label for="lbTanggal" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Tanggal</label>
            <input type="date" id="lbTanggal" name="tanggal_kegiatan" value="<?= e(date('Y-m-d')) ?>" required
                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          </div>
          <div>
            <label for="lbJam" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Jam Mengajar (JP)</label>
            <input type="number" id="lbJam" name="jam_mengajar" step="0.5" min="0.5" max="24" value="4.0" required
                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          </div>
        </div>

        <div>
          <label for="lbUraian" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Uraian Aktivitas</label>
          <textarea id="lbUraian" name="uraian_aktivitas" rows="3" required
                    placeholder="Materi yang diajarkan, kelas, metode pembelajaran..."
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]"></textarea>
        </div>

        <div>
          <label for="lbFoto" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Bukti Foto (Opsional, Maks. 5 MB)</label>
          <input type="file" id="lbFoto" name="bukti_foto" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                 class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-red-50 file:text-[#800000] hover:file:bg-red-100 border border-slate-200 rounded-xl p-1 bg-white">
        </div>

        <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
          <button type="button" id="cancelAddLbModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
          <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Simpan Logbook</button>
        </div>
      </form>
    <?php endif; ?>
  </div>
</div>

<!-- Modal Edit Logbook -->
<div id="editLbModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-lg w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Edit Catatan Logbook</h3>
        <p class="text-xs text-slate-500 mt-0.5">Perbarui rincian aktivitas atau unggah bukti foto pengganti</p>
      </div>
      <button type="button" id="closeEditLbModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <form method="POST" action="<?= e($selfUrl) ?>" enctype="multipart/form-data" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="edit_logbook">
      <input type="hidden" name="id_logbook" id="editLbId" value="0">

      <div class="grid grid-cols-2 gap-4">
        <div>
          <label for="editLbTgl" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Tanggal</label>
          <input type="date" id="editLbTgl" name="tanggal_kegiatan" required
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
        </div>
        <div>
          <label for="editLbJam" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Jam Mengajar (JP)</label>
          <input type="number" id="editLbJam" name="jam_mengajar" step="0.5" min="0.5" max="24" required
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
        </div>
      </div>

      <div>
        <label for="editLbUraian" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Uraian Aktivitas</label>
        <textarea id="editLbUraian" name="uraian_aktivitas" rows="3" required
                  class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]"></textarea>
      </div>

      <div>
        <label for="editLbFoto" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Ganti Bukti Foto (Opsional)</label>
        <input type="file" id="editLbFoto" name="bukti_foto" accept=".jpg,.jpeg,.png,.webp"
               class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-red-50 file:text-[#800000] hover:file:bg-red-100 border border-slate-200 rounded-xl p-1 bg-white">
      </div>

      <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
        <button type="button" id="cancelEditLbModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
        <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php if ($canValidate): ?>
<!-- Modal Validasi & Catatan Evaluasi -->
<div id="validateLbModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-lg w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Validasi &amp; Evaluasi Logbook</h3>
        <p id="valLbMeta" class="text-xs font-medium text-[#800000] mt-0.5">-</p>
      </div>
      <button type="button" id="closeValLbModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <div class="mb-4 p-3.5 rounded-xl bg-slate-50 border border-slate-200/80">
      <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Uraian Aktivitas Mahasiswa</p>
      <p id="valLbUraianPreview" class="text-xs text-slate-700 leading-relaxed max-h-28 overflow-y-auto">-</p>
    </div>

    <form method="POST" action="<?= e($selfUrl) ?>" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="validasi_logbook">
      <input type="hidden" name="id_logbook" id="valLbId" value="0">

      <div>
        <label for="valLbStatus" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Status Validasi</label>
        <select id="valLbStatus" name="status_validasi" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="Disetujui">Disetujui</option>
          <option value="Revisi">Revisi (Perlu Perbaikan)</option>
          <option value="Menunggu">Menunggu</option>
        </select>
      </div>

      <div>
        <label for="valLbCatatan" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Catatan Evaluasi Pembimbing</label>
        <textarea id="valLbCatatan" name="catatan_evaluasi" rows="3"
                  placeholder="Berikan apresiasi atau arahan perbaikan (wajib diisi jika status Revisi)..."
                  class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]"></textarea>
      </div>

      <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
        <button type="button" id="cancelValLbModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
        <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Simpan Validasi</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
  (function () {
    const searchInput = document.getElementById('lbSearchInput');
    const statusSelect = document.getElementById('lbStatusFilter');
    const rows = document.querySelectorAll('#lbTable .lb-row');

    function filterRows() {
      const kw = (searchInput ? searchInput.value : '').trim().toLowerCase();
      const st = statusSelect ? statusSelect.value : '';
      rows.forEach(function (row) {
        const rowSt = row.getAttribute('data-status') || '';
        const text = (row.textContent || '').toLowerCase();
        row.style.display = ((!st || rowSt === st) && (!kw || text.indexOf(kw) !== -1)) ? '' : 'none';
      });
    }

    if (searchInput) searchInput.addEventListener('input', filterRows);
    if (statusSelect) statusSelect.addEventListener('change', filterRows);

    function toggleModal(modal, show) {
      if (typeof window.toggleAppModal === 'function') {
        window.toggleAppModal(modal, show);
        return;
      }
      if (!modal) return;
      modal.classList.toggle('hidden', !show);
      modal.classList.toggle('flex', show);
    }

    const addLbModal = document.getElementById('addLbModal');
    const openAddLbBtn = document.getElementById('openAddLbBtn');
    const closeAddLbBtn = document.getElementById('closeAddLbModal');
    const cancelAddLbBtn = document.getElementById('cancelAddLbModal');
    if (openAddLbBtn) openAddLbBtn.addEventListener('click', function () { toggleModal(addLbModal, true); });
    if (closeAddLbBtn) closeAddLbBtn.addEventListener('click', function () { toggleModal(addLbModal, false); });
    if (cancelAddLbBtn) cancelAddLbBtn.addEventListener('click', function () { toggleModal(addLbModal, false); });

    const editModal = document.getElementById('editLbModal');
    const closeEditBtn = document.getElementById('closeEditLbModal');
    const cancelEditBtn = document.getElementById('cancelEditLbModal');
    if (closeEditBtn) closeEditBtn.addEventListener('click', function () { toggleModal(editModal, false); });
    if (cancelEditBtn) cancelEditBtn.addEventListener('click', function () { toggleModal(editModal, false); });

    document.querySelectorAll('.btn-edit-lb').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('editLbId').value = btn.getAttribute('data-id') || '0';
        document.getElementById('editLbTgl').value = btn.getAttribute('data-tgl') || '';
        document.getElementById('editLbJam').value = btn.getAttribute('data-jam') || '1';
        document.getElementById('editLbUraian').value = btn.getAttribute('data-uraian') || '';
        document.getElementById('editLbFoto').value = '';
        toggleModal(editModal, true);
      });
    });

    const valModal = document.getElementById('validateLbModal');
    const closeValBtn = document.getElementById('closeValLbModal');
    const cancelValBtn = document.getElementById('cancelValLbModal');
    if (closeValBtn) closeValBtn.addEventListener('click', function () { toggleModal(valModal, false); });
    if (cancelValBtn) cancelValBtn.addEventListener('click', function () { toggleModal(valModal, false); });

    document.querySelectorAll('.btn-validate-lb').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('valLbId').value = btn.getAttribute('data-id') || '0';
        document.getElementById('valLbMeta').textContent = btn.getAttribute('data-mhs') || '-';
        document.getElementById('valLbUraianPreview').textContent = btn.getAttribute('data-uraian') || '-';
        document.getElementById('valLbStatus').value = btn.getAttribute('data-status') || 'Disetujui';
        document.getElementById('valLbCatatan').value = btn.getAttribute('data-catatan') || '';
        toggleModal(valModal, true);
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