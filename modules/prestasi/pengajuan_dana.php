<?php
/**
 * Modul Prestasi & Delegasi Lomba: Pengajuan Dana & Rincian Anggaran
 * - Mahasiswa: Pengajuan dana delegasi & CRUD item rincian_anggaran (total_dana dihitung ulang di PHP)
 * - Admin Prodi: Persetujuan status_persetujuan dan input nominal_disetujui (kolom dana_cair)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_check.php';
require_role(['mahasiswa', 'admin_prodi']);

$page_title = 'Pengajuan Dana Delegasi';
$page_subtitle = 'Kelola pengajuan anggaran delegasi lomba, rincian item biaya, dan persetujuan dana';
$active_menu = 'prestasi_dana';

$userRole = (string) ($activeUser['role'] ?? 'mahasiswa');
$userRefId = (string) ($activeUser['ref_id'] ?? '');
$isAdmin = ($userRole === 'admin_prodi');
$selfUrl = app_base_url('modules/prestasi/pengajuan_dana.php');

function recalc_total_dana(mysqli $conn, int $idPengajuan): void
{
    if ($idPengajuan <= 0) {
        return;
    }

    $stmtSum = mysqli_prepare(
        $conn,
        'SELECT COALESCE(SUM(nominal_biaya), 0.00) AS total_item FROM rincian_anggaran WHERE id_pengajuan_dana = ?'
    );
    mysqli_stmt_bind_param($stmtSum, 'i', $idPengajuan);
    mysqli_stmt_execute($stmtSum);
    $sumRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtSum));
    mysqli_stmt_close($stmtSum);

    $totalBaru = (float) ($sumRow['total_item'] ?? 0.00);

    $stmtUpd = mysqli_prepare(
        $conn,
        'UPDATE pengajuan_dana SET total_dana = ? WHERE id_pengajuan_dana = ?'
    );
    mysqli_stmt_bind_param($stmtUpd, 'di', $totalBaru, $idPengajuan);
    mysqli_stmt_execute($stmtUpd);
    mysqli_stmt_close($stmtUpd);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        header('Location: ' . $selfUrl);
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'buat_pengajuan') {
            $idTim = (int) ($_POST['id_tim'] ?? 0);
            $namaItemAwal = trim((string) ($_POST['nama_item_awal'] ?? ''));
            $nominalAwal = (float) ($_POST['nominal_awal'] ?? 0);

            if ($idTim <= 0) {
                set_flash('error', 'Pilih tim lomba untuk pengajuan dana.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if (!$isAdmin) {
                $stmt = mysqli_prepare($conn, 'SELECT id_anggota FROM anggota_tim_lomba WHERE id_tim = ? AND nim = ? LIMIT 1');
                mysqli_stmt_bind_param($stmt, 'is', $idTim, $userRefId);
                mysqli_stmt_execute($stmt);
                $isMember = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);
                if (!$isMember) {
                    set_flash('error', 'Anda hanya dapat mengajukan dana untuk tim lomba yang Anda ikuti.');
                    header('Location: ' . $selfUrl);
                    exit;
                }
            }

            mysqli_begin_transaction($conn);
            $statusInit = 'Menunggu';
            $zero = 0.00;
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO pengajuan_dana (id_tim, id_admin, total_dana, dana_cair, status_persetujuan) VALUES (?, NULL, ?, ?, ?)'
            );
            mysqli_stmt_bind_param($stmt, 'idds', $idTim, $zero, $zero, $statusInit);
            mysqli_stmt_execute($stmt);
            $newPengajuanId = (int) mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);

            if ($namaItemAwal !== '' && $nominalAwal > 0 && $newPengajuanId > 0) {
                $stmt = mysqli_prepare(
                    $conn,
                    'INSERT INTO rincian_anggaran (id_pengajuan_dana, nama_item, nominal_biaya) VALUES (?, ?, ?)'
                );
                mysqli_stmt_bind_param($stmt, 'isd', $newPengajuanId, $namaItemAwal, $nominalAwal);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                recalc_total_dana($conn, $newPengajuanId);
            }
            mysqli_commit($conn);

            set_flash('success', 'Pengajuan dana delegasi berhasil dibuat.');
        } elseif ($action === 'hapus_pengajuan') {
            $idPengajuan = (int) ($_POST['id_pengajuan_dana'] ?? 0);
            if ($idPengajuan <= 0) {
                set_flash('error', 'ID pengajuan dana tidak valid.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'SELECT id_tim, status_persetujuan FROM pengajuan_dana WHERE id_pengajuan_dana = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'i', $idPengajuan);
            mysqli_stmt_execute($stmt);
            $pdRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$pdRow) {
                set_flash('error', 'Data pengajuan dana tidak ditemukan.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if (!$isAdmin) {
                $stmt = mysqli_prepare($conn, 'SELECT id_anggota FROM anggota_tim_lomba WHERE id_tim = ? AND nim = ? LIMIT 1');
                $tIdCheck = (int) $pdRow['id_tim'];
                mysqli_stmt_bind_param($stmt, 'is', $tIdCheck, $userRefId);
                mysqli_stmt_execute($stmt);
                $isMember = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);
                if (!$isMember || $pdRow['status_persetujuan'] !== 'Menunggu') {
                    set_flash('error', 'Hanya pengajuan milik tim Anda berstatus Menunggu yang dapat dihapus.');
                    header('Location: ' . $selfUrl);
                    exit;
                }
            }

            $stmt = mysqli_prepare($conn, 'SELECT id_lpj FROM lpj_delegasi WHERE id_pengajuan_dana = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'i', $idPengajuan);
            mysqli_stmt_execute($stmt);
            $hasLpj = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if ($hasLpj) {
                set_flash('error', 'Pengajuan dana tidak dapat dihapus karena sudah memiliki LPJ delegasi.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'DELETE FROM pengajuan_dana WHERE id_pengajuan_dana = ?');
            mysqli_stmt_bind_param($stmt, 'i', $idPengajuan);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Pengajuan dana berhasil dihapus.');
        } elseif ($action === 'tambah_rincian' || $action === 'edit_rincian') {
            $idPengajuan = (int) ($_POST['id_pengajuan_dana'] ?? 0);
            $idRincian = (int) ($_POST['id_rincian'] ?? 0);
            $namaItem = trim((string) ($_POST['nama_item'] ?? ''));
            $nominal = (float) ($_POST['nominal_biaya'] ?? 0);

            if ($namaItem === '' || $nominal <= 0) {
                set_flash('error', 'Nama item anggaran dan nominal biaya (> 0) wajib diisi.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ($action === 'edit_rincian') {
                $stmt = mysqli_prepare($conn, 'SELECT id_pengajuan_dana FROM rincian_anggaran WHERE id_rincian = ? LIMIT 1');
                mysqli_stmt_bind_param($stmt, 'i', $idRincian);
                mysqli_stmt_execute($stmt);
                $rRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);
                $idPengajuan = (int) ($rRow['id_pengajuan_dana'] ?? 0);
            }

            $stmt = mysqli_prepare($conn, 'SELECT id_tim, status_persetujuan FROM pengajuan_dana WHERE id_pengajuan_dana = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'i', $idPengajuan);
            mysqli_stmt_execute($stmt);
            $pdRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$pdRow) {
                set_flash('error', 'Pengajuan dana tidak ditemukan.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if (!$isAdmin) {
                $stmt = mysqli_prepare($conn, 'SELECT id_anggota FROM anggota_tim_lomba WHERE id_tim = ? AND nim = ? LIMIT 1');
                $tIdCheck = (int) $pdRow['id_tim'];
                mysqli_stmt_bind_param($stmt, 'is', $tIdCheck, $userRefId);
                mysqli_stmt_execute($stmt);
                $isMember = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);
                if (!$isMember || $pdRow['status_persetujuan'] !== 'Menunggu') {
                    set_flash('error', 'Rincian anggaran hanya bisa diubah ketika status pengajuan masih Menunggu.');
                    header('Location: ' . $selfUrl);
                    exit;
                }
            }

            mysqli_begin_transaction($conn);
            if ($action === 'tambah_rincian') {
                $stmt = mysqli_prepare(
                    $conn,
                    'INSERT INTO rincian_anggaran (id_pengajuan_dana, nama_item, nominal_biaya) VALUES (?, ?, ?)'
                );
                mysqli_stmt_bind_param($stmt, 'isd', $idPengajuan, $namaItem, $nominal);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                recalc_total_dana($conn, $idPengajuan);
                mysqli_commit($conn);
                set_flash('success', 'Item rincian anggaran ditambahkan dan total dana diperbarui.');
            } else {
                $stmt = mysqli_prepare(
                    $conn,
                    'UPDATE rincian_anggaran SET nama_item = ?, nominal_biaya = ? WHERE id_rincian = ?'
                );
                mysqli_stmt_bind_param($stmt, 'sdi', $namaItem, $nominal, $idRincian);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                recalc_total_dana($conn, $idPengajuan);
                mysqli_commit($conn);
                set_flash('success', 'Item rincian anggaran diperbarui dan total dana diperbarui.');
            }
        } elseif ($action === 'hapus_rincian') {
            $idRincian = (int) ($_POST['id_rincian'] ?? 0);
            $stmt = mysqli_prepare(
                $conn,
                'SELECT ra.id_rincian, ra.id_pengajuan_dana, pd.id_tim, pd.status_persetujuan
                 FROM rincian_anggaran ra
                 INNER JOIN pengajuan_dana pd ON ra.id_pengajuan_dana = pd.id_pengajuan_dana
                 WHERE ra.id_rincian = ? LIMIT 1'
            );
            mysqli_stmt_bind_param($stmt, 'i', $idRincian);
            mysqli_stmt_execute($stmt);
            $rRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$rRow) {
                set_flash('error', 'Item rincian anggaran tidak ditemukan.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if (!$isAdmin) {
                $stmt = mysqli_prepare($conn, 'SELECT id_anggota FROM anggota_tim_lomba WHERE id_tim = ? AND nim = ? LIMIT 1');
                $tIdCheck = (int) $rRow['id_tim'];
                mysqli_stmt_bind_param($stmt, 'is', $tIdCheck, $userRefId);
                mysqli_stmt_execute($stmt);
                $isMember = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);
                if (!$isMember || $rRow['status_persetujuan'] !== 'Menunggu') {
                    set_flash('error', 'Anda tidak dapat menghapus item pada pengajuan yang sudah diproses.');
                    header('Location: ' . $selfUrl);
                    exit;
                }
            }

            $idPengajuan = (int) $rRow['id_pengajuan_dana'];
            mysqli_begin_transaction($conn);
            $stmt = mysqli_prepare($conn, 'DELETE FROM rincian_anggaran WHERE id_rincian = ?');
            mysqli_stmt_bind_param($stmt, 'i', $idRincian);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            recalc_total_dana($conn, $idPengajuan);
            mysqli_commit($conn);

            set_flash('success', 'Item rincian anggaran berhasil dihapus dan total dana diperbarui.');
        } elseif ($action === 'proses_persetujuan' && $isAdmin) {
            $idPengajuan = (int) ($_POST['id_pengajuan_dana'] ?? 0);
            $status = (string) ($_POST['status_persetujuan'] ?? '');
            $nominalDisetujui = (float) ($_POST['nominal_disetujui'] ?? 0);
            $allowedStatuses = ['Menunggu', 'Disetujui', 'Ditolak', 'Dicairkan'];

            if ($idPengajuan <= 0 || !in_array($status, $allowedStatuses, true) || $nominalDisetujui < 0) {
                set_flash('error', 'Parameter persetujuan dana tidak valid.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if (in_array($status, ['Menunggu', 'Ditolak'], true)) {
                $nominalDisetujui = 0.00;
            }

            $adminId = current_admin_id($activeUser);
            $stmt = mysqli_prepare(
                $conn,
                'UPDATE pengajuan_dana SET id_admin = ?, dana_cair = ?, status_persetujuan = ? WHERE id_pengajuan_dana = ?'
            );
            mysqli_stmt_bind_param($stmt, 'idsi', $adminId, $nominalDisetujui, $status, $idPengajuan);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Persetujuan dana delegasi berhasil diperbarui menjadi ' . $status . '.');
        }
    } catch (mysqli_sql_exception $e) {
        if ($conn instanceof mysqli) {
            @mysqli_rollback($conn);
        }
        error_log('Error modul pengajuan dana: ' . $e->getMessage());
        set_flash('error', 'Terjadi kesalahan basis data saat memproses pengajuan dana.');
    }

    header('Location: ' . $selfUrl);
    exit;
}

$timOptions = [];
$pengajuanList = [];
$rincianByPengajuan = [];

try {
    $sqlTimOpt = 'SELECT tl.id_tim, tl.nama_tim, km.nama_kompetisi, kl.nama_kategori
                  FROM tim_lomba tl
                  INNER JOIN kategori_lomba kl ON tl.id_kategori_lomba = kl.id_kategori_lomba
                  INNER JOIN kompetisi km ON kl.id_kompetisi = km.id_kompetisi';
    if (!$isAdmin) {
        $sqlTimOpt .= ' WHERE EXISTS (SELECT 1 FROM anggota_tim_lomba atl WHERE atl.id_tim = tl.id_tim AND atl.nim = ?)';
    }
    $sqlTimOpt .= ' ORDER BY tl.id_tim DESC';
    $stmt = mysqli_prepare($conn, $sqlTimOpt);
    if (!$isAdmin) {
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $timOptions[] = $row;
    }
    mysqli_stmt_close($stmt);

    $sqlList = 'SELECT pd.id_pengajuan_dana, pd.id_tim, pd.id_admin,
                       COALESCE(ra_sum.total_item, pd.total_dana) AS total_dana,
                       pd.dana_cair, pd.status_persetujuan,
                       tl.nama_tim, kl.nama_kategori, km.nama_kompetisi, km.tgl_pelaksanaan,
                       pl.tingkat_instansi, ap.nama_admin
                FROM pengajuan_dana pd
                INNER JOIN tim_lomba tl ON pd.id_tim = tl.id_tim
                INNER JOIN kategori_lomba kl ON tl.id_kategori_lomba = kl.id_kategori_lomba
                INNER JOIN kompetisi km ON kl.id_kompetisi = km.id_kompetisi
                INNER JOIN penyelenggara_lomba pl ON km.id_penyelenggara = pl.id_penyelenggara
                LEFT JOIN (
                    SELECT id_pengajuan_dana, SUM(nominal_biaya) AS total_item
                    FROM rincian_anggaran
                    GROUP BY id_pengajuan_dana
                ) ra_sum ON ra_sum.id_pengajuan_dana = pd.id_pengajuan_dana
                LEFT JOIN admin_prodi ap ON pd.id_admin = ap.id_admin';

    if (!$isAdmin) {
        $sqlList .= ' WHERE EXISTS (SELECT 1 FROM anggota_tim_lomba atl WHERE atl.id_tim = pd.id_tim AND atl.nim = ?)';
    }
    $sqlList .= ' ORDER BY pd.id_pengajuan_dana DESC';

    $stmt = mysqli_prepare($conn, $sqlList);
    if (!$isAdmin) {
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $pengajuanList[] = $row;
    }
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, 'SELECT id_rincian, id_pengajuan_dana, nama_item, nominal_biaya FROM rincian_anggaran ORDER BY id_rincian ASC');
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $rincianByPengajuan[(int) $row['id_pengajuan_dana']][] = $row;
    }
    mysqli_stmt_close($stmt);
} catch (mysqli_sql_exception $e) {
    error_log('Gagal memuat pengajuan dana: ' . $e->getMessage());
    set_flash('error', 'Gagal memuat data pengajuan dana.');
}

$totalDiajukan = array_reduce($pengajuanList, static fn(float $c, array $r): float => $c + (float) $r['total_dana'], 0.0);
$totalDisetujui = array_reduce($pengajuanList, static fn(float $c, array $r): float => $c + (float) $r['dana_cair'], 0.0);
$menungguCount = count(array_filter($pengajuanList, static fn(array $r): bool => $r['status_persetujuan'] === 'Menunggu'));

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="space-y-6 pb-6">
  <!-- Ringkasan Anggaran -->
  <section class="grid grid-cols-1 sm:grid-cols-3 gap-5">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Total Dana Diajukan</p>
      <p class="text-2xl font-extrabold text-slate-900 mt-1.5"><?= e(format_rupiah($totalDiajukan)) ?></p>
      <p class="text-[11px] text-slate-400 mt-1">Akumulasi rencana anggaran delegasi</p>
    </div>

    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Total Disetujui / Cair</p>
      <p class="text-2xl font-extrabold text-emerald-700 mt-1.5"><?= e(format_rupiah($totalDisetujui)) ?></p>
      <p class="text-[11px] text-slate-400 mt-1">Dana disetujui oleh admin prodi</p>
    </div>

    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Menunggu Persetujuan</p>
      <p class="text-2xl font-extrabold text-amber-500 mt-1.5"><?= e((string) $menungguCount) ?></p>
      <p class="text-[11px] text-slate-400 mt-1">Pengajuan dalam antrean verifikasi</p>
    </div>
  </section>

  <!-- Tabel Ringkas Pengajuan Dana + Accordion Rincian Anggaran -->
  <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] overflow-hidden">
    <div class="p-5 sm:p-6 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3.5">
      <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
        <div class="relative sm:w-72">
          <input type="text" id="danaSearchInput" placeholder="Cari tim, kompetisi, tingkat..."
                 class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
        </div>

        <select id="danaStatusFilter"
                class="px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="">Semua Status</option>
          <option value="Menunggu">Menunggu</option>
          <option value="Disetujui">Disetujui</option>
          <option value="Dicairkan">Dicairkan</option>
          <option value="Ditolak">Ditolak</option>
        </select>
      </div>

      <button type="button" id="openAddDanaBtn"
              class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-bold bg-[#800000] hover:bg-[#660000] text-white shadow-sm transition-colors">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
        </svg>
        <span>Ajukan Dana</span>
      </button>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse" id="danaTable">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="py-3.5 px-5">Tim &amp; Kompetisi</th>
            <th class="py-3.5 px-4 text-right">Dana Diajukan</th>
            <th class="py-3.5 px-4 text-right">Dana Disetujui</th>
            <th class="py-3.5 px-4">Status</th>
            <th class="py-3.5 px-4 text-center">Rincian</th>
            <th class="py-3.5 px-5 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 text-sm">
          <?php if (empty($pengajuanList)): ?>
            <tr>
              <td colspan="6" class="py-10 px-4 text-center text-slate-500">Belum ada pengajuan dana delegasi lomba.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($pengajuanList as $pd): ?>
              <?php
              $pdId = (int) $pd['id_pengajuan_dana'];
              $items = $rincianByPengajuan[$pdId] ?? [];
              $status = (string) $pd['status_persetujuan'];
              $canEditItems = $isAdmin || ($status === 'Menunggu');
              ?>
              <tr class="hover:bg-slate-50/80 transition-colors dana-row" data-status="<?= e($status) ?>" data-pd-id="<?= e((string) $pdId) ?>">
                <td class="py-4 px-5 align-top">
                  <p class="font-bold text-slate-900"><?= e($pd['nama_tim']) ?></p>
                  <p class="text-xs text-slate-500 mt-0.5">
                    <?= e($pd['nama_kompetisi']) ?> &bull;
                    <span class="font-semibold text-[#800000]"><?= e($pd['tingkat_instansi']) ?></span>
                  </p>
                </td>
                <td class="py-4 px-4 text-right whitespace-nowrap align-top">
                  <p class="font-extrabold text-slate-900"><?= e(format_rupiah($pd['total_dana'])) ?></p>
                  <p class="text-[11px] text-slate-400 mt-0.5"><?= e((string) count($items)) ?> item biaya</p>
                </td>
                <td class="py-4 px-4 text-right whitespace-nowrap font-extrabold text-emerald-700 align-top">
                  <?= e(format_rupiah($pd['dana_cair'])) ?>
                </td>
                <td class="py-4 px-4 whitespace-nowrap align-top">
                  <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold border <?= e(status_badge_class($status)) ?>">
                    <?= e($status) ?>
                  </span>
                  <?php if (!empty($pd['nama_admin'])): ?>
                    <p class="text-[11px] text-slate-400 mt-1"><?= e($pd['nama_admin']) ?></p>
                  <?php endif; ?>
                </td>
                <td class="py-4 px-4 text-center whitespace-nowrap align-top">
                  <button type="button"
                          class="btn-toggle-rincian inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 transition-colors"
                          data-target="rincianRow_<?= e((string) $pdId) ?>">
                    <span>Lihat (<?= e((string) count($items)) ?>)</span>
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                  </button>
                </td>
                <td class="py-4 px-5 text-right whitespace-nowrap align-top">
                  <div class="inline-flex items-center gap-1.5">
                    <?php if ($isAdmin && $status === 'Menunggu'): ?>
                      <form method="POST" action="<?= e($selfUrl) ?>" class="inline">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="proses_persetujuan">
                        <input type="hidden" name="id_pengajuan_dana" value="<?= e((string) $pdId) ?>">
                        <input type="hidden" name="status_persetujuan" value="Disetujui">
                        <input type="hidden" name="nominal_disetujui" value="<?= e((string) $pd['total_dana']) ?>">
                        <button type="submit" class="px-2.5 py-1.5 rounded-lg text-xs font-bold bg-emerald-700 hover:bg-emerald-800 text-white shadow-sm transition-colors">
                          Setujui
                        </button>
                      </form>
                    <?php endif; ?>

                    <?php if ($isAdmin): ?>
                      <button type="button"
                              class="btn-approve-dana px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 transition-colors"
                              data-id="<?= e((string) $pdId) ?>"
                              data-tim="<?= e($pd['nama_tim']) ?>"
                              data-total="<?= e((string) $pd['total_dana']) ?>"
                              data-cair="<?= e((string) ($pd['dana_cair'] > 0 ? $pd['dana_cair'] : $pd['total_dana'])) ?>"
                              data-status="<?= e($status) ?>">
                        Proses
                      </button>
                    <?php endif; ?>

                    <?php if ($canEditItems): ?>
                      <button type="button"
                              class="btn-add-item px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-amber-50 text-amber-800 hover:bg-amber-100 border border-amber-200 transition-colors"
                              data-id-pengajuan="<?= e((string) $pdId) ?>"
                              data-tim="<?= e($pd['nama_tim']) ?>">
                        + Item
                      </button>
                    <?php endif; ?>

                    <?php if ($isAdmin || $status === 'Menunggu'): ?>
                      <form method="POST" action="<?= e($selfUrl) ?>" class="inline form-delete-confirm"
                            data-confirm-message="Hapus pengajuan dana untuk tim <?= e($pd['nama_tim']) ?>?">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="hapus_pengajuan">
                        <input type="hidden" name="id_pengajuan_dana" value="<?= e((string) $pdId) ?>">
                        <button type="submit" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-red-50 text-red-700 hover:bg-red-100 border border-red-200 transition-colors">
                          Hapus
                        </button>
                      </form>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>

              <!-- Baris Accordion Rincian Anggaran -->
              <tr id="rincianRow_<?= e((string) $pdId) ?>" class="hidden bg-slate-50/70 rincian-accordion" data-parent-id="<?= e((string) $pdId) ?>">
                <td colspan="6" class="px-5 sm:px-6 py-4">
                  <div class="bg-white border border-slate-200/90 rounded-xl p-4 shadow-sm">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-2.5 mb-2.5 border-b border-slate-100">
                      <p class="text-xs font-extrabold uppercase tracking-wider text-slate-700">
                        Rincian Item Anggaran &mdash; <span class="text-[#800000]"><?= e($pd['nama_tim']) ?></span>
                      </p>
                      <?php if ($canEditItems): ?>
                        <button type="button"
                                class="btn-add-item inline-flex items-center gap-1 text-xs font-bold text-[#800000] hover:underline"
                                data-id-pengajuan="<?= e((string) $pdId) ?>"
                                data-tim="<?= e($pd['nama_tim']) ?>">
                          <span>+ Tambah Item Biaya</span>
                        </button>
                      <?php endif; ?>
                    </div>

                    <?php if (empty($items)): ?>
                      <p class="text-xs italic text-slate-400 py-1">Belum ada item rincian anggaran.</p>
                    <?php else: ?>
                      <table class="w-full text-left text-xs">
                        <thead>
                          <tr class="text-[11px] font-bold uppercase tracking-wider text-slate-400 border-b border-slate-200">
                            <th class="py-2">Nama Item Anggaran</th>
                            <th class="py-2 text-right">Nominal Biaya</th>
                            <?php if ($canEditItems): ?>
                              <th class="py-2 text-right w-28">Aksi</th>
                            <?php endif; ?>
                          </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                          <?php foreach ($items as $it): ?>
                            <tr>
                              <td class="py-2.5 font-medium text-slate-700"><?= e($it['nama_item']) ?></td>
                              <td class="py-2.5 text-right font-bold text-slate-900"><?= e(format_rupiah($it['nominal_biaya'])) ?></td>
                              <?php if ($canEditItems): ?>
                                <td class="py-2.5 text-right whitespace-nowrap">
                                  <button type="button"
                                          class="btn-edit-item text-amber-700 hover:underline font-semibold mr-2.5"
                                          data-id-rincian="<?= e((string) $it['id_rincian']) ?>"
                                          data-nama="<?= e($it['nama_item']) ?>"
                                          data-nominal="<?= e((string) $it['nominal_biaya']) ?>">
                                    Edit
                                  </button>
                                  <form method="POST" action="<?= e($selfUrl) ?>" class="inline form-delete-confirm"
                                        data-confirm-message="Hapus item '<?= e($it['nama_item']) ?>'?">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="hapus_rincian">
                                    <input type="hidden" name="id_rincian" value="<?= e((string) $it['id_rincian']) ?>">
                                    <button type="submit" class="text-red-600 hover:underline font-semibold">Hapus</button>
                                  </form>
                                </td>
                              <?php endif; ?>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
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

<!-- Modal Buat Pengajuan Dana Baru -->
<div id="addDanaModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-md w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Ajukan Dana Delegasi Lomba</h3>
        <p class="text-xs text-slate-500 mt-0.5">Buat usulan anggaran untuk tim delegasi kompetisi</p>
      </div>
      <button type="button" id="closeAddDanaModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <?php if (empty($timOptions)): ?>
      <p class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-xl p-3.5">
        Anda belum terdaftar pada tim lomba mana pun.
      </p>
      <div class="mt-4 pt-3 border-t border-slate-100 flex justify-end">
        <button type="button" id="cancelAddDanaModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Tutup</button>
      </div>
    <?php else: ?>
      <form method="POST" action="<?= e($selfUrl) ?>" class="space-y-4">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="buat_pengajuan">

        <div>
          <label for="danaTim" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Tim Lomba</label>
          <select id="danaTim" name="id_tim" required
                  class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
            <option value="">-- Pilih Tim Lomba --</option>
            <?php foreach ($timOptions as $opt): ?>
              <option value="<?= e((string) $opt['id_tim']) ?>">
                <?= e($opt['nama_tim'] . ' — ' . $opt['nama_kompetisi']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label for="itemAwal" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Item Anggaran Awal (Opsional)</label>
          <input type="text" id="itemAwal" name="nama_item_awal" maxlength="120"
                 placeholder="Contoh: Biaya Registrasi & Transportasi"
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
        </div>

        <div>
          <label for="nominalAwal" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Nominal Biaya (Rp)</label>
          <input type="number" id="nominalAwal" name="nominal_awal" min="0" step="1000" placeholder="0"
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
        </div>

        <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
          <button type="button" id="cancelAddDanaModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
          <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Ajukan Dana</button>
        </div>
      </form>
    <?php endif; ?>
  </div>
</div>

<!-- Modal Tambah / Edit Item Rincian Anggaran -->
<div id="itemModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-md w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 id="itemModalTitle" class="text-base font-extrabold text-slate-900">Tambah Item Anggaran</h3>
        <p id="itemModalSub" class="text-xs font-medium text-[#800000] mt-0.5">-</p>
      </div>
      <button type="button" id="closeItemModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <form method="POST" action="<?= e($selfUrl) ?>" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" id="itemAction" value="tambah_rincian">
      <input type="hidden" name="id_pengajuan_dana" id="itemPengajuanId" value="0">
      <input type="hidden" name="id_rincian" id="itemRincianId" value="0">

      <div>
        <label for="itemNama" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Nama Item Anggaran</label>
        <input type="text" id="itemNama" name="nama_item" required maxlength="120"
               placeholder="Contoh: Tiket Kereta PP Bandung - Surabaya"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div>
        <label for="itemNominal" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Nominal Biaya (Rp)</label>
        <input type="number" id="itemNominal" name="nominal_biaya" min="1000" step="500" required
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
        <button type="button" id="cancelItemModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
        <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Simpan Item</button>
      </div>
    </form>
  </div>
</div>

<?php if ($isAdmin): ?>
<!-- Modal Persetujuan Dana Admin Prodi -->
<div id="approveModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-md w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Persetujuan Dana Delegasi</h3>
        <p id="approveTimLabel" class="text-xs font-medium text-[#800000] mt-0.5">-</p>
      </div>
      <button type="button" id="closeApproveModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <form method="POST" action="<?= e($selfUrl) ?>" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="proses_persetujuan">
      <input type="hidden" name="id_pengajuan_dana" id="approvePengajuanId" value="0">

      <div class="p-3.5 rounded-xl bg-red-50/70 border border-red-200/80 text-xs text-slate-700 flex items-center justify-between">
        <span>Total Dana Diajukan:</span>
        <strong id="approveTotalLabel" class="text-sm font-extrabold text-[#800000]">Rp 0</strong>
      </div>

      <div>
        <label for="approveStatus" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Status Persetujuan</label>
        <select id="approveStatus" name="status_persetujuan" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="Menunggu">Menunggu</option>
          <option value="Disetujui">Disetujui</option>
          <option value="Dicairkan">Dicairkan</option>
          <option value="Ditolak">Ditolak</option>
        </select>
      </div>

      <div>
        <label for="approveNominal" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Nominal Disetujui / Dana Cair (Rp)</label>
        <input type="number" id="approveNominal" name="nominal_disetujui" min="0" step="1000" required
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
        <button type="button" id="cancelApproveModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
        <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Simpan Keputusan</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
  (function () {
    const searchInput = document.getElementById('danaSearchInput');
    const statusFilter = document.getElementById('danaStatusFilter');
    const rows = document.querySelectorAll('#danaTable .dana-row');

    function filterRows() {
      const kw = (searchInput ? searchInput.value : '').trim().toLowerCase();
      const st = statusFilter ? statusFilter.value : '';
      rows.forEach(function (row) {
        const cardSt = row.getAttribute('data-status') || '';
        const text = (row.textContent || '').toLowerCase();
        const visible = ((!st || cardSt === st) && (!kw || text.indexOf(kw) !== -1));
        row.style.display = visible ? '' : 'none';
        const pdId = row.getAttribute('data-pd-id');
        const acc = document.getElementById('rincianRow_' + pdId);
        if (acc && !visible) acc.classList.add('hidden');
      });
    }

    if (searchInput) searchInput.addEventListener('input', filterRows);
    if (statusFilter) statusFilter.addEventListener('change', filterRows);

    document.querySelectorAll('.btn-toggle-rincian').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const target = document.getElementById(btn.getAttribute('data-target'));
        if (target) target.classList.toggle('hidden');
      });
    });

    const addDanaModal = document.getElementById('addDanaModal');
    const openAddDanaBtn = document.getElementById('openAddDanaBtn');
    const closeAddDanaBtn = document.getElementById('closeAddDanaModal');
    const cancelAddDanaBtn = document.getElementById('cancelAddDanaModal');
    if (openAddDanaBtn) openAddDanaBtn.addEventListener('click', function () { window.toggleAppModal(addDanaModal, true); });
    if (closeAddDanaBtn) closeAddDanaBtn.addEventListener('click', function () { window.toggleAppModal(addDanaModal, false); });
    if (cancelAddDanaBtn) cancelAddDanaBtn.addEventListener('click', function () { window.toggleAppModal(addDanaModal, false); });

    const itemModal = document.getElementById('itemModal');
    const closeItemBtn = document.getElementById('closeItemModal');
    const cancelItemBtn = document.getElementById('cancelItemModal');
    if (closeItemBtn) closeItemBtn.addEventListener('click', function () { window.toggleAppModal(itemModal, false); });
    if (cancelItemBtn) cancelItemBtn.addEventListener('click', function () { window.toggleAppModal(itemModal, false); });

    document.querySelectorAll('.btn-add-item').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('itemModalTitle').textContent = 'Tambah Item Anggaran';
        document.getElementById('itemModalSub').textContent = 'Tim: ' + (btn.getAttribute('data-tim') || '-');
        document.getElementById('itemAction').value = 'tambah_rincian';
        document.getElementById('itemPengajuanId').value = btn.getAttribute('data-id-pengajuan') || '0';
        document.getElementById('itemRincianId').value = '0';
        document.getElementById('itemNama').value = '';
        document.getElementById('itemNominal').value = '';
        window.toggleAppModal(itemModal, true);
      });
    });

    document.querySelectorAll('.btn-edit-item').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('itemModalTitle').textContent = 'Edit Item Anggaran';
        document.getElementById('itemModalSub').textContent = 'Perbarui rincian item biaya';
        document.getElementById('itemAction').value = 'edit_rincian';
        document.getElementById('itemRincianId').value = btn.getAttribute('data-id-rincian') || '0';
        document.getElementById('itemNama').value = btn.getAttribute('data-nama') || '';
        document.getElementById('itemNominal').value = btn.getAttribute('data-nominal') || '0';
        window.toggleAppModal(itemModal, true);
      });
    });

    const approveModal = document.getElementById('approveModal');
    if (approveModal) {
      const closeApproveBtn = document.getElementById('closeApproveModal');
      const cancelApproveBtn = document.getElementById('cancelApproveModal');
      if (closeApproveBtn) closeApproveBtn.addEventListener('click', function () { window.toggleAppModal(approveModal, false); });
      if (cancelApproveBtn) cancelApproveBtn.addEventListener('click', function () { window.toggleAppModal(approveModal, false); });

      document.querySelectorAll('.btn-approve-dana').forEach(function (btn) {
        btn.addEventListener('click', function () {
          const totalVal = parseFloat(btn.getAttribute('data-total') || '0');
          document.getElementById('approvePengajuanId').value = btn.getAttribute('data-id') || '0';
          document.getElementById('approveTimLabel').textContent = 'Tim: ' + (btn.getAttribute('data-tim') || '-');
          document.getElementById('approveTotalLabel').textContent = 'Rp ' + totalVal.toLocaleString('id-ID');
          document.getElementById('approveStatus').value = btn.getAttribute('data-status') || 'Disetujui';
          document.getElementById('approveNominal').value = btn.getAttribute('data-cair') || '0';
          window.toggleAppModal(approveModal, true);
        });
      });
    }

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