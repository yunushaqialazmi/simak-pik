<?php
/**
 * Modul SKPI: Pengajuan & Verifikasi Klaim Poin SKPI
 * - Mahasiswa: Pengajuan klaim poin SKPI beserta upload bukti sertifikat/dokumen ke /uploads/sertifikat/
 * - Admin Prodi: Verifikasi validitas klaim (Disetujui / Ditolak) dan penyesuaian poin
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_check.php';
require_role(['mahasiswa', 'admin_prodi']);

$page_title = 'Klaim Poin SKPI';
$page_subtitle = 'Pengajuan klaim aktivitas, sertifikasi, dan verifikasi validitas oleh Admin Prodi';
$active_menu = 'skpi_klaim';

$userRole = (string) ($activeUser['role'] ?? 'mahasiswa');
$userRefId = (string) ($activeUser['ref_id'] ?? '');
$isAdmin = ($userRole === 'admin_prodi');
$selfUrl = app_base_url('modules/skpi/klaim_skpi.php');

$allowedProofMap = [
    'pdf'  => ['application/pdf', 'application/x-pdf'],
    'jpg'  => ['image/jpeg', 'image/pjpeg'],
    'jpeg' => ['image/jpeg', 'image/pjpeg'],
    'png'  => ['image/png'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        header('Location: ' . $selfUrl);
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'tambah_klaim') {
            $nim = $isAdmin ? trim((string) ($_POST['nim'] ?? '')) : $userRefId;
            $idKategori = (int) ($_POST['id_kategori_skpi'] ?? 0);
            $namaAktivitas = trim((string) ($_POST['nama_aktivitas'] ?? ''));
            $poin = (int) ($_POST['poin_diklaim'] ?? 0);

            if ($nim === '' || $idKategori <= 0 || $namaAktivitas === '' || $poin <= 0) {
                set_flash('error', 'Kategori SKPI, nama aktivitas, dan poin (> 0) wajib diisi.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $upload = handle_file_upload($_FILES['file_bukti'] ?? [], 'sertifikat', $allowedProofMap, 'skpi', 10485760);
            if (!$upload['ok']) {
                set_flash('error', (string) ($upload['error'] ?? 'Gagal mengunggah bukti klaim SKPI.'));
                header('Location: ' . $selfUrl);
                exit;
            }

            $filePath = (string) $upload['path'];
            $statusInit = 'Menunggu';
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO klaim_skpi (nim, id_kategori_skpi, id_admin, nama_aktivitas, poin_diklaim, file_bukti, status_validasi)
                 VALUES (?, ?, NULL, ?, ?, ?, ?)'
            );
            mysqli_stmt_bind_param($stmt, 'sisiss', $nim, $idKategori, $namaAktivitas, $poin, $filePath, $statusInit);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Klaim poin SKPI berhasil diajukan untuk diverifikasi Admin Prodi.');
        } elseif ($action === 'edit_klaim') {
            $idKlaim = (int) ($_POST['id_klaim'] ?? 0);
            $idKategori = (int) ($_POST['id_kategori_skpi'] ?? 0);
            $namaAktivitas = trim((string) ($_POST['nama_aktivitas'] ?? ''));
            $poin = (int) ($_POST['poin_diklaim'] ?? 0);

            if ($idKlaim <= 0 || $idKategori <= 0 || $namaAktivitas === '' || $poin <= 0) {
                set_flash('error', 'Data pembaruan klaim SKPI tidak lengkap.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'SELECT nim, file_bukti, status_validasi FROM klaim_skpi WHERE id_klaim = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'i', $idKlaim);
            mysqli_stmt_execute($stmt);
            $oldRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$oldRow || (!$isAdmin && ($oldRow['nim'] !== $userRefId || $oldRow['status_validasi'] !== 'Menunggu'))) {
                set_flash('error', 'Hanya klaim berstatus Menunggu milik Anda yang dapat diubah.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $newPath = (string) $oldRow['file_bukti'];
            $hasNew = isset($_FILES['file_bukti']) && (int) ($_FILES['file_bukti']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            if ($hasNew) {
                $upload = handle_file_upload($_FILES['file_bukti'], 'sertifikat', $allowedProofMap, 'skpi', 10485760);
                if (!$upload['ok']) {
                    set_flash('error', (string) ($upload['error'] ?? 'Gagal mengunggah bukti baru.'));
                    header('Location: ' . $selfUrl);
                    exit;
                }
                $newPath = (string) $upload['path'];
            }

            $stmt = mysqli_prepare(
                $conn,
                'UPDATE klaim_skpi SET id_kategori_skpi = ?, nama_aktivitas = ?, poin_diklaim = ?, file_bukti = ? WHERE id_klaim = ?'
            );
            mysqli_stmt_bind_param($stmt, 'isisi', $idKategori, $namaAktivitas, $poin, $newPath, $idKlaim);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            if ($hasNew && $newPath !== $oldRow['file_bukti']) {
                delete_uploaded_file((string) $oldRow['file_bukti']);
            }
            set_flash('success', 'Data klaim poin SKPI berhasil diperbarui.');
        } elseif ($action === 'hapus_klaim') {
            $idKlaim = (int) ($_POST['id_klaim'] ?? 0);
            $stmt = mysqli_prepare($conn, 'SELECT nim, file_bukti, status_validasi FROM klaim_skpi WHERE id_klaim = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'i', $idKlaim);
            mysqli_stmt_execute($stmt);
            $oldRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$oldRow || (!$isAdmin && ($oldRow['nim'] !== $userRefId || $oldRow['status_validasi'] !== 'Menunggu'))) {
                set_flash('error', 'Klaim SKPI tidak dapat dihapus.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'DELETE FROM klaim_skpi WHERE id_klaim = ?');
            mysqli_stmt_bind_param($stmt, 'i', $idKlaim);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            delete_uploaded_file((string) $oldRow['file_bukti']);
            set_flash('success', 'Klaim poin SKPI berhasil dihapus.');
        } elseif ($action === 'verifikasi_klaim' && $isAdmin) {
            $idKlaim = (int) ($_POST['id_klaim'] ?? 0);
            $status = (string) ($_POST['status_validasi'] ?? '');
            $poinFinal = (int) ($_POST['poin_diklaim'] ?? 0);
            $allowedStatuses = ['Menunggu', 'Disetujui', 'Ditolak'];

            if ($idKlaim <= 0 || !in_array($status, $allowedStatuses, true) || $poinFinal <= 0) {
                set_flash('error', 'Parameter verifikasi klaim SKPI tidak valid.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $adminId = current_admin_id($activeUser);
            $stmt = mysqli_prepare(
                $conn,
                'UPDATE klaim_skpi SET id_admin = ?, poin_diklaim = ?, status_validasi = ? WHERE id_klaim = ?'
            );
            mysqli_stmt_bind_param($stmt, 'iisi', $adminId, $poinFinal, $status, $idKlaim);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Klaim poin SKPI berhasil diverifikasi dengan status ' . $status . '.');
        }
    } catch (mysqli_sql_exception $e) {
        error_log('Error modul klaim SKPI: ' . $e->getMessage());
        set_flash('error', 'Terjadi kesalahan basis data saat memproses klaim SKPI.');
    }

    header('Location: ' . $selfUrl);
    exit;
}

$kategoriList = [];
$mahasiswaList = [];
$klaimList = [];

try {
    $stmt = mysqli_prepare($conn, 'SELECT id_kategori_skpi, nama_kategori_skpi, minimal_poin FROM kategori_skpi ORDER BY id_kategori_skpi ASC');
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $kategoriList[] = $r;
    }
    mysqli_stmt_close($stmt);

    if ($isAdmin) {
        $stmt = mysqli_prepare($conn, 'SELECT nim, nama_mahasiswa, angkatan FROM mahasiswa ORDER BY angkatan DESC, nama_mahasiswa ASC');
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($r = mysqli_fetch_assoc($res)) {
            $mahasiswaList[] = $r;
        }
        mysqli_stmt_close($stmt);
    }

    $sqlKlaim = 'SELECT ks.id_klaim, ks.nim, ks.id_kategori_skpi, ks.id_admin, ks.nama_aktivitas, ks.poin_diklaim,
                        ks.file_bukti, ks.status_validasi,
                        m.nama_mahasiswa, m.angkatan,
                        kat.nama_kategori_skpi, kat.minimal_poin,
                        ap.nama_admin
                 FROM klaim_skpi ks
                 INNER JOIN mahasiswa m ON ks.nim = m.nim
                 INNER JOIN kategori_skpi kat ON ks.id_kategori_skpi = kat.id_kategori_skpi
                 LEFT JOIN admin_prodi ap ON ks.id_admin = ap.id_admin';

    if (!$isAdmin) {
        $sqlKlaim .= ' WHERE ks.nim = ? ORDER BY ks.id_klaim DESC';
        $stmt = mysqli_prepare($conn, $sqlKlaim);
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
    } else {
        $stmt = mysqli_prepare($conn, $sqlKlaim . ' ORDER BY FIELD(ks.status_validasi, \'Menunggu\', \'Disetujui\', \'Ditolak\'), ks.id_klaim DESC');
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $klaimList[] = $r;
    }
    mysqli_stmt_close($stmt);
} catch (mysqli_sql_exception $e) {
    error_log('Gagal memuat data klaim SKPI: ' . $e->getMessage());
    set_flash('error', 'Gagal memuat daftar klaim SKPI.');
}

$totalKlaim = count($klaimList);
$poinDisetujui = array_reduce($klaimList, static fn(int $c, array $r): int => $c + ($r['status_validasi'] === 'Disetujui' ? (int) $r['poin_diklaim'] : 0), 0);
$pendingCount = count(array_filter($klaimList, static fn(array $r): bool => $r['status_validasi'] === 'Menunggu'));

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="space-y-6 pb-6">
  <!-- Ringkasan Klaim SKPI -->
  <section class="grid grid-cols-1 sm:grid-cols-3 gap-5">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Total Pengajuan Klaim</p>
      <p class="text-2xl font-extrabold text-[#800000] mt-1.5"><?= e((string) $totalKlaim) ?></p>
      <p class="text-[11px] text-slate-400 mt-1">Seluruh riwayat pengajuan klaim SKPI</p>
    </div>

    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Menunggu Verifikasi</p>
      <p class="text-2xl font-extrabold text-amber-500 mt-1.5"><?= e((string) $pendingCount) ?></p>
      <p class="text-[11px] text-slate-400 mt-1">Menunggu validasi dari Admin Prodi</p>
    </div>

    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Poin Klaim Disetujui</p>
      <p class="text-2xl font-extrabold text-emerald-700 mt-1.5">
        <?= e((string) $poinDisetujui) ?> <span class="text-xs font-semibold text-slate-500">Poin</span>
      </p>
      <p class="text-[11px] text-slate-400 mt-1">Akumulasi poin klaim yang tervalidasi</p>
    </div>
  </section>

  <!-- Form Ajukan Klaim SKPI -->
  <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-6">
    <h2 class="text-base font-extrabold text-slate-900 mb-1">Ajukan Klaim Poin SKPI</h2>
    <p class="text-xs text-slate-500 mb-5">Unggah bukti sertifikat atau surat keterangan (PDF/JPG/PNG) untuk diverifikasi Admin Prodi.</p>

    <form method="POST" action="<?= e($selfUrl) ?>" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="tambah_klaim">

      <?php if ($isAdmin): ?>
        <div class="md:col-span-3">
          <label for="klaimNim" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Mahasiswa</label>
          <select id="klaimNim" name="nim" required
                  class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
            <option value="">-- Pilih Mahasiswa --</option>
            <?php foreach ($mahasiswaList as $m): ?>
              <option value="<?= e($m['nim']) ?>"><?= e($m['nim'] . ' - ' . $m['nama_mahasiswa']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <div class="md:col-span-<?= $isAdmin ? '3' : '4' ?>">
        <label for="klaimKategori" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Kategori SKPI</label>
        <select id="klaimKategori" name="id_kategori_skpi" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="">-- Pilih Kategori --</option>
          <?php foreach ($kategoriList as $kat): ?>
            <option value="<?= e((string) $kat['id_kategori_skpi']) ?>">
              <?= e($kat['nama_kategori_skpi'] . ' (Min: ' . $kat['minimal_poin'] . ' Poin)') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="md:col-span-<?= $isAdmin ? '3' : '4' ?>">
        <label for="klaimNama" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Nama Aktivitas / Sertifikasi</label>
        <input type="text" id="klaimNama" name="nama_aktivitas" required maxlength="150"
               placeholder="Contoh: Sertifikasi BNSP Junior Web Developer"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div class="md:col-span-1">
        <label for="klaimPoin" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Poin</label>
        <input type="number" id="klaimPoin" name="poin_diklaim" min="1" max="100" value="20" required
               class="w-full px-3 py-2.5 rounded-xl border border-slate-200 text-sm text-center font-extrabold text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div class="md:col-span-<?= $isAdmin ? '2' : '3' ?>">
        <label for="klaimFile" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Bukti (PDF/Img)</label>
        <input type="file" id="klaimFile" name="file_bukti" accept=".pdf,.jpg,.jpeg,.png" required
               class="w-full text-xs text-slate-600 file:mr-2.5 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-[#800000]/10 file:text-[#800000] hover:file:bg-[#800000]/20 border border-slate-200 rounded-xl p-1 bg-white">
      </div>

      <div class="md:col-span-12 flex justify-end pt-1">
        <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#800000] hover:bg-[#660000] text-white text-sm font-bold shadow-sm transition-colors">
          Ajukan Klaim SKPI
        </button>
      </div>
    </form>
  </section>

  <!-- Tabel Klaim SKPI -->
  <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] overflow-hidden">
    <div class="p-5 sm:p-6 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Daftar Pengajuan Klaim Poin SKPI</h3>
        <p class="text-xs text-slate-500 mt-0.5">Verifikasi validitas berkas dan akumulasi poin mahasiswa.</p>
      </div>

      <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
        <div class="relative sm:w-64">
          <input type="text" id="klaimSearchInput" placeholder="Cari mahasiswa, aktivitas, kategori..."
                 class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
        </div>

        <select id="klaimStatusFilter"
                class="px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="">Semua Status</option>
          <option value="Menunggu">Menunggu</option>
          <option value="Disetujui">Disetujui</option>
          <option value="Ditolak">Ditolak</option>
        </select>
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse" id="klaimTable">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="py-3.5 px-5">Mahasiswa</th>
            <th class="py-3.5 px-4">Aktivitas &amp; Kategori</th>
            <th class="py-3.5 px-4 text-center">Poin</th>
            <th class="py-3.5 px-4">Bukti</th>
            <th class="py-3.5 px-4">Status</th>
            <th class="py-3.5 px-5 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 text-sm">
          <?php if (empty($klaimList)): ?>
            <tr><td colspan="6" class="py-10 px-4 text-center text-slate-500">Belum ada klaim SKPI yang diajukan.</td></tr>
          <?php else: ?>
            <?php foreach ($klaimList as $row): ?>
              <?php
              $st = (string) $row['status_validasi'];
              $canOwnerEdit = $isAdmin || ($row['nim'] === $userRefId && $st === 'Menunggu');
              ?>
              <tr class="hover:bg-slate-50/80 transition-colors klaim-row" data-status="<?= e($st) ?>">
                <td class="py-4 px-5">
                  <p class="font-bold text-slate-900"><?= e($row['nama_mahasiswa']) ?></p>
                  <p class="text-xs text-slate-500">NIM: <?= e($row['nim']) ?></p>
                </td>
                <td class="py-4 px-4">
                  <p class="font-semibold text-slate-800"><?= e($row['nama_aktivitas']) ?></p>
                  <p class="text-xs font-semibold text-[#800000] mt-0.5"><?= e($row['nama_kategori_skpi']) ?></p>
                </td>
                <td class="py-4 px-4 text-center whitespace-nowrap">
                  <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-extrabold bg-slate-100 text-slate-800 border border-slate-200">
                    +<?= e((string) $row['poin_diklaim']) ?>
                  </span>
                </td>
                <td class="py-4 px-4 whitespace-nowrap">
                  <a href="<?= e(app_base_url($row['file_bukti'])) ?>" target="_blank" rel="noopener noreferrer"
                     class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-[#800000] text-slate-700 hover:text-white border border-slate-200 hover:border-[#800000] transition-colors">
                    Lihat Bukti
                  </a>
                </td>
                <td class="py-4 px-4 whitespace-nowrap">
                  <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold border <?= e(status_badge_class($st)) ?>">
                    <?= e($st) ?>
                  </span>
                  <?php if (!empty($row['nama_admin'])): ?>
                    <p class="text-[11px] text-slate-400 mt-0.5">Oleh: <?= e($row['nama_admin']) ?></p>
                  <?php endif; ?>
                </td>
                <td class="py-4 px-5 text-right whitespace-nowrap">
                  <div class="inline-flex items-center gap-1.5">
                    <?php if ($isAdmin): ?>
                      <button type="button"
                              class="btn-verif-klaim px-3 py-1.5 rounded-lg text-xs font-bold bg-[#800000] hover:bg-[#660000] text-white shadow-sm transition-colors"
                              data-id="<?= e((string) $row['id_klaim']) ?>"
                              data-mhs="<?= e($row['nama_mahasiswa'] . ' — ' . $row['nama_aktivitas']) ?>"
                              data-poin="<?= e((string) $row['poin_diklaim']) ?>"
                              data-status="<?= e($st) ?>">
                        Verifikasi
                      </button>
                    <?php endif; ?>

                    <?php if ($canOwnerEdit): ?>
                      <button type="button"
                              class="btn-edit-klaim px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 transition-colors"
                              data-id="<?= e((string) $row['id_klaim']) ?>"
                              data-kat="<?= e((string) $row['id_kategori_skpi']) ?>"
                              data-nama="<?= e($row['nama_aktivitas']) ?>"
                              data-poin="<?= e((string) $row['poin_diklaim']) ?>">
                        Edit
                      </button>
                      <form method="POST" action="<?= e($selfUrl) ?>" class="inline form-delete-confirm"
                            data-confirm-message="Hapus klaim SKPI '<?= e($row['nama_aktivitas']) ?>'?">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="hapus_klaim">
                        <input type="hidden" name="id_klaim" value="<?= e((string) $row['id_klaim']) ?>">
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

<!-- Modal Edit Klaim -->
<div id="editKlaimModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-md w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Edit Klaim SKPI</h3>
        <p class="text-xs text-slate-500 mt-0.5">Perbarui rincian aktivitas, poin, atau berkas bukti</p>
      </div>
      <button type="button" id="closeEditKlaimModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <form method="POST" action="<?= e($selfUrl) ?>" enctype="multipart/form-data" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="edit_klaim">
      <input type="hidden" name="id_klaim" id="editKlaimId" value="0">

      <div>
        <label for="editKlaimKat" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Kategori SKPI</label>
        <select id="editKlaimKat" name="id_kategori_skpi" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <?php foreach ($kategoriList as $kat): ?>
            <option value="<?= e((string) $kat['id_kategori_skpi']) ?>"><?= e($kat['nama_kategori_skpi']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="editKlaimNama" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Nama Aktivitas</label>
        <input type="text" id="editKlaimNama" name="nama_aktivitas" required maxlength="150"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div>
        <label for="editKlaimPoin" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Poin Diklaim</label>
        <input type="number" id="editKlaimPoin" name="poin_diklaim" min="1" max="100" required
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div>
        <label for="editKlaimFile" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Ganti Bukti (Opsional)</label>
        <input type="file" id="editKlaimFile" name="file_bukti" accept=".pdf,.jpg,.jpeg,.png"
               class="w-full text-xs text-slate-600 file:mr-2.5 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-[#800000]/10 file:text-[#800000] hover:file:bg-[#800000]/20 border border-slate-200 rounded-xl p-1 bg-white">
      </div>

      <div class="pt-3 border-t border-slate-100 flex justify-end gap-2.5">
        <button type="button" id="cancelEditKlaimModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
        <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<?php if ($isAdmin): ?>
<!-- Modal Verifikasi Klaim (Admin Prodi) -->
<div id="verifKlaimModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-md w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Verifikasi Klaim SKPI</h3>
        <p id="verifKlaimMeta" class="text-xs text-slate-500 mt-0.5">-</p>
      </div>
      <button type="button" id="closeVerifKlaimModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <form method="POST" action="<?= e($selfUrl) ?>" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="verifikasi_klaim">
      <input type="hidden" name="id_klaim" id="verifKlaimId" value="0">

      <div>
        <label for="verifKlaimStatus" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Keputusan Validasi</label>
        <select id="verifKlaimStatus" name="status_validasi" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="Disetujui">Disetujui</option>
          <option value="Ditolak">Ditolak</option>
          <option value="Menunggu">Menunggu</option>
        </select>
      </div>

      <div>
        <label for="verifKlaimPoin" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Poin Ditetapkan</label>
        <input type="number" id="verifKlaimPoin" name="poin_diklaim" min="1" max="100" required
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div class="pt-3 border-t border-slate-100 flex justify-end gap-2.5">
        <button type="button" id="cancelVerifKlaimModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
        <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Simpan Verifikasi</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
  (function () {
    const searchInput = document.getElementById('klaimSearchInput');
    const statusFilter = document.getElementById('klaimStatusFilter');
    const rows = document.querySelectorAll('#klaimTable .klaim-row');

    function filterRows() {
      const kw = (searchInput ? searchInput.value : '').trim().toLowerCase();
      const st = statusFilter ? statusFilter.value : '';
      rows.forEach(function (row) {
        const rowSt = row.getAttribute('data-status') || '';
        const text = (row.textContent || '').toLowerCase();
        row.style.display = ((!st || rowSt === st) && (!kw || text.indexOf(kw) !== -1)) ? '' : 'none';
      });
    }

    if (searchInput) searchInput.addEventListener('input', filterRows);
    if (statusFilter) statusFilter.addEventListener('change', filterRows);

    const editModal = document.getElementById('editKlaimModal');
    const closeEditBtn = document.getElementById('closeEditKlaimModal');
    const cancelEditBtn = document.getElementById('cancelEditKlaimModal');
    if (closeEditBtn) closeEditBtn.addEventListener('click', function () { window.toggleAppModal(editModal, false); });
    if (cancelEditBtn) cancelEditBtn.addEventListener('click', function () { window.toggleAppModal(editModal, false); });
    document.querySelectorAll('.btn-edit-klaim').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('editKlaimId').value = btn.getAttribute('data-id') || '0';
        document.getElementById('editKlaimKat').value = btn.getAttribute('data-kat') || '';
        document.getElementById('editKlaimNama').value = btn.getAttribute('data-nama') || '';
        document.getElementById('editKlaimPoin').value = btn.getAttribute('data-poin') || '1';
        document.getElementById('editKlaimFile').value = '';
        window.toggleAppModal(editModal, true);
      });
    });

    const verifModal = document.getElementById('verifKlaimModal');
    if (verifModal) {
      const closeVerifBtn = document.getElementById('closeVerifKlaimModal');
      const cancelVerifBtn = document.getElementById('cancelVerifKlaimModal');
      if (closeVerifBtn) closeVerifBtn.addEventListener('click', function () { window.toggleAppModal(verifModal, false); });
      if (cancelVerifBtn) cancelVerifBtn.addEventListener('click', function () { window.toggleAppModal(verifModal, false); });
      document.querySelectorAll('.btn-verif-klaim').forEach(function (btn) {
        btn.addEventListener('click', function () {
          document.getElementById('verifKlaimId').value = btn.getAttribute('data-id') || '0';
          document.getElementById('verifKlaimMeta').textContent = btn.getAttribute('data-mhs') || '-';
          document.getElementById('verifKlaimPoin').value = btn.getAttribute('data-poin') || '1';
          document.getElementById('verifKlaimStatus').value = btn.getAttribute('data-status') || 'Disetujui';
          window.toggleAppModal(verifModal, true);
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