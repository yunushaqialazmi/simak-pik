<?php
/**
 * Modul P3K: Manajemen Perangkat Ajar (RPP / Modul Ajar / Silabus / LKPD)
 * - Validasi upload berkas PDF / DOCX dan penyimpanan ke /uploads/perangkat_ajar/
 * - Mahasiswa & Admin Prodi: CRUD penuh (Mahasiswa terbatas pada penempatan miliknya)
 * - Dosen & Guru Pamong: Tinjau dan unduh perangkat ajar mahasiswa binaan
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_check.php';
require_role(['mahasiswa', 'dosen', 'guru_pamong', 'admin_prodi']);

$page_title = 'Perangkat Ajar P3K';
$page_subtitle = 'Unggah dan kelola RPP, Modul Ajar, Silabus, LKPD, serta instrumen evaluasi';
$active_menu = 'p3k_perangkat';

$userRole = (string) ($activeUser['role'] ?? 'mahasiswa');
$userRefId = (string) ($activeUser['ref_id'] ?? '');
$canManage = in_array($userRole, ['mahasiswa', 'admin_prodi'], true);
$selfUrl = app_base_url('modules/p3k/perangkat_ajar.php');

$allowedJenis = ['Modul Ajar', 'RPP', 'Silabus', 'LKPD', 'Media Pembelajaran', 'Instrumen Evaluasi'];
$allowedFileMap = [
    'pdf'  => ['application/pdf', 'application/x-pdf'],
    'docx' => [
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/zip',
        'application/octet-stream',
    ],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        header('Location: ' . $selfUrl);
        exit;
    }

    if (!$canManage) {
        set_flash('error', 'Anda tidak memiliki hak untuk mengubah perangkat ajar.');
        header('Location: ' . $selfUrl);
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'tambah_perangkat') {
            $idPenempatan = (int) ($_POST['id_penempatan'] ?? 0);
            $judul = trim((string) ($_POST['judul_perangkat'] ?? ''));
            $jenis = (string) ($_POST['jenis_dokumen'] ?? '');

            if ($idPenempatan <= 0 || $judul === '' || !in_array($jenis, $allowedJenis, true)) {
                set_flash('error', 'Lengkapi penempatan, judul perangkat, dan jenis dokumen.');
                header('Location: ' . $selfUrl);
                exit;
            }

            // Verifikasi kepemilikan penempatan jika mahasiswa
            $sqlCheck = 'SELECT pn.id_penempatan FROM penempatan_p3k pn INNER JOIN pendaftaran_p3k df ON pn.id_pendaftaran = df.id_pendaftaran WHERE pn.id_penempatan = ?';
            if ($userRole === 'mahasiswa') {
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
                set_flash('error', 'Data penempatan P3K tidak valid atau bukan milik Anda.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $upload = handle_file_upload($_FILES['file_perangkat'] ?? [], 'perangkat_ajar', $allowedFileMap, 'pa', 10485760);
            if (!$upload['ok']) {
                set_flash('error', (string) ($upload['error'] ?? 'Gagal mengunggah berkas.'));
                header('Location: ' . $selfUrl);
                exit;
            }

            $filePath = (string) $upload['path'];
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO perangkat_ajar (id_penempatan, judul_perangkat, jenis_dokumen, file_path) VALUES (?, ?, ?, ?)'
            );
            mysqli_stmt_bind_param($stmt, 'isss', $idPenempatan, $judul, $jenis, $filePath);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Dokumen perangkat ajar berhasil diunggah.');
        } elseif ($action === 'edit_perangkat') {
            $idPerangkat = (int) ($_POST['id_perangkat'] ?? 0);
            $judul = trim((string) ($_POST['judul_perangkat'] ?? ''));
            $jenis = (string) ($_POST['jenis_dokumen'] ?? '');

            if ($idPerangkat <= 0 || $judul === '' || !in_array($jenis, $allowedJenis, true)) {
                set_flash('error', 'Data pembaruan perangkat ajar tidak lengkap.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $sqlOld = 'SELECT pa.id_perangkat, pa.file_path, df.nim
                       FROM perangkat_ajar pa
                       INNER JOIN penempatan_p3k pn ON pa.id_penempatan = pn.id_penempatan
                       INNER JOIN pendaftaran_p3k df ON pn.id_pendaftaran = df.id_pendaftaran
                       WHERE pa.id_perangkat = ? LIMIT 1';
            $stmt = mysqli_prepare($conn, $sqlOld);
            mysqli_stmt_bind_param($stmt, 'i', $idPerangkat);
            mysqli_stmt_execute($stmt);
            $oldRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$oldRow || ($userRole === 'mahasiswa' && $oldRow['nim'] !== $userRefId)) {
                set_flash('error', 'Dokumen perangkat ajar tidak ditemukan atau bukan milik Anda.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $newFilePath = (string) $oldRow['file_path'];
            $hasNewFile = isset($_FILES['file_perangkat']) && (int) ($_FILES['file_perangkat']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

            if ($hasNewFile) {
                $upload = handle_file_upload($_FILES['file_perangkat'], 'perangkat_ajar', $allowedFileMap, 'pa', 10485760);
                if (!$upload['ok']) {
                    set_flash('error', (string) ($upload['error'] ?? 'Gagal mengunggah berkas baru.'));
                    header('Location: ' . $selfUrl);
                    exit;
                }
                $newFilePath = (string) $upload['path'];
            }

            $stmt = mysqli_prepare(
                $conn,
                'UPDATE perangkat_ajar SET judul_perangkat = ?, jenis_dokumen = ?, file_path = ? WHERE id_perangkat = ?'
            );
            mysqli_stmt_bind_param($stmt, 'sssi', $judul, $jenis, $newFilePath, $idPerangkat);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            if ($hasNewFile && $newFilePath !== $oldRow['file_path']) {
                delete_uploaded_file((string) $oldRow['file_path']);
            }

            set_flash('success', 'Perangkat ajar berhasil diperbarui.');
        } elseif ($action === 'hapus_perangkat') {
            $idPerangkat = (int) ($_POST['id_perangkat'] ?? 0);
            if ($idPerangkat <= 0) {
                set_flash('error', 'ID perangkat ajar tidak valid.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare(
                $conn,
                'SELECT pa.id_perangkat, pa.file_path, df.nim
                 FROM perangkat_ajar pa
                 INNER JOIN penempatan_p3k pn ON pa.id_penempatan = pn.id_penempatan
                 INNER JOIN pendaftaran_p3k df ON pn.id_pendaftaran = df.id_pendaftaran
                 WHERE pa.id_perangkat = ? LIMIT 1'
            );
            mysqli_stmt_bind_param($stmt, 'i', $idPerangkat);
            mysqli_stmt_execute($stmt);
            $oldRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$oldRow || ($userRole === 'mahasiswa' && $oldRow['nim'] !== $userRefId)) {
                set_flash('error', 'Dokumen perangkat ajar tidak ditemukan atau akses ditolak.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'DELETE FROM perangkat_ajar WHERE id_perangkat = ?');
            mysqli_stmt_bind_param($stmt, 'i', $idPerangkat);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            delete_uploaded_file((string) $oldRow['file_path']);
            set_flash('success', 'Perangkat ajar berhasil dihapus.');
        }
    } catch (mysqli_sql_exception $e) {
        error_log('Error modul perangkat ajar: ' . $e->getMessage());
        set_flash('error', 'Terjadi gangguan basis data saat memproses perangkat ajar.');
    }

    header('Location: ' . $selfUrl);
    exit;
}

$penempatanOptions = [];
$perangkatList = [];

try {
    if ($canManage) {
        $sqlOpt = 'SELECT pn.id_penempatan, m.nim, m.nama_mahasiswa, s.nama_sekolah, pr.nama_periode
                   FROM penempatan_p3k pn
                   INNER JOIN pendaftaran_p3k df ON pn.id_pendaftaran = df.id_pendaftaran
                   INNER JOIN mahasiswa m ON df.nim = m.nim
                   INNER JOIN sekolah_mitra s ON pn.id_sekolah = s.id_sekolah
                   INNER JOIN periode_p3k pr ON df.id_periode_p3k = pr.id_periode_p3k';
        if ($userRole === 'mahasiswa') {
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

    $sqlList = 'SELECT pa.id_perangkat, pa.id_penempatan, pa.judul_perangkat, pa.jenis_dokumen, pa.file_path,
                       m.nim, m.nama_mahasiswa, s.nama_sekolah, d.nama_dosen, gp.nama_guru, pr.nama_periode
                FROM perangkat_ajar pa
                INNER JOIN penempatan_p3k pn ON pa.id_penempatan = pn.id_penempatan
                INNER JOIN pendaftaran_p3k df ON pn.id_pendaftaran = df.id_pendaftaran
                INNER JOIN mahasiswa m ON df.nim = m.nim
                INNER JOIN sekolah_mitra s ON pn.id_sekolah = s.id_sekolah
                INNER JOIN dosen d ON pn.nip = d.nip
                INNER JOIN guru_pamong gp ON pn.id_guru_pamong = gp.id_guru_pamong
                INNER JOIN periode_p3k pr ON df.id_periode_p3k = pr.id_periode_p3k';

    if ($userRole === 'mahasiswa') {
        $sqlList .= ' WHERE df.nim = ? ORDER BY pa.id_perangkat DESC';
        $stmt = mysqli_prepare($conn, $sqlList);
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
    } elseif ($userRole === 'dosen') {
        $sqlList .= ' WHERE pn.nip = ? ORDER BY pa.id_perangkat DESC';
        $stmt = mysqli_prepare($conn, $sqlList);
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
    } elseif ($userRole === 'guru_pamong') {
        $gpId = (int) $userRefId;
        $sqlList .= ' WHERE pn.id_guru_pamong = ? ORDER BY pa.id_perangkat DESC';
        $stmt = mysqli_prepare($conn, $sqlList);
        mysqli_stmt_bind_param($stmt, 'i', $gpId);
    } else {
        $sqlList .= ' ORDER BY pa.id_perangkat DESC';
        $stmt = mysqli_prepare($conn, $sqlList);
    }

    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $perangkatList[] = $row;
    }
    mysqli_stmt_close($stmt);
} catch (mysqli_sql_exception $e) {
    error_log('Gagal memuat perangkat ajar: ' . $e->getMessage());
    set_flash('error', 'Gagal memuat daftar perangkat ajar.');
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="space-y-6 pb-6">
  <!-- Tabel Daftar Perangkat Ajar -->
  <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] overflow-hidden">
    <div class="p-5 sm:p-6 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3.5">
      <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
        <div class="relative sm:w-72">
          <input type="text" id="paSearchInput" placeholder="Cari judul, mahasiswa, sekolah..."
                 class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
        </div>

        <select id="paJenisFilter"
                class="px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="">Semua Jenis Dokumen</option>
          <?php foreach ($allowedJenis as $jns): ?>
            <option value="<?= e($jns) ?>"><?= e($jns) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <?php if ($canManage): ?>
        <button type="button" id="openAddPaBtn"
                class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-bold bg-[#800000] hover:bg-[#660000] text-white shadow-sm transition-colors">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
          </svg>
          <span>Unggah Perangkat Ajar</span>
        </button>
      <?php endif; ?>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse" id="paTable">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="py-3.5 px-5">Judul Perangkat</th>
            <th class="py-3.5 px-4">Jenis</th>
            <th class="py-3.5 px-4">Mahasiswa</th>
            <th class="py-3.5 px-4">Sekolah &amp; Pembimbing</th>
            <th class="py-3.5 px-4">Berkas</th>
            <?php if ($canManage): ?>
              <th class="py-3.5 px-5 text-right">Aksi</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 text-sm">
          <?php if (empty($perangkatList)): ?>
            <tr>
              <td colspan="<?= $canManage ? '6' : '5' ?>" class="py-10 px-4 text-center text-slate-500">Belum ada perangkat ajar yang diunggah.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($perangkatList as $row): ?>
              <?php
              $ext = strtoupper(pathinfo((string) $row['file_path'], PATHINFO_EXTENSION));
              $extBadgeClass = ($ext === 'PDF')
                  ? 'bg-red-50 text-red-700 border-red-200'
                  : 'bg-emerald-50 text-emerald-700 border-emerald-200';
              ?>
              <tr class="hover:bg-slate-50/80 transition-colors pa-row" data-jenis="<?= e($row['jenis_dokumen']) ?>">
                <td class="py-4 px-5 align-top">
                  <p class="font-bold text-slate-900 leading-snug"><?= e($row['judul_perangkat']) ?></p>
                  <p class="text-xs text-slate-500 mt-0.5"><?= e($row['nama_periode']) ?></p>
                </td>
                <td class="py-4 px-4 whitespace-nowrap align-top">
                  <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold bg-red-50 text-[#800000] border border-red-200/80">
                    <?= e($row['jenis_dokumen']) ?>
                  </span>
                </td>
                <td class="py-4 px-4 align-top">
                  <p class="font-bold text-slate-800"><?= e($row['nama_mahasiswa']) ?></p>
                  <p class="text-xs text-slate-500 mt-0.5"><?= e($row['nim']) ?></p>
                </td>
                <td class="py-4 px-4 align-top">
                  <p class="text-xs font-bold text-[#800000]"><?= e($row['nama_sekolah']) ?></p>
                  <p class="text-xs text-slate-500 mt-0.5">GP: <?= e($row['nama_guru']) ?></p>
                </td>
                <td class="py-4 px-4 whitespace-nowrap align-top">
                  <a href="<?= e(app_base_url($row['file_path'])) ?>" target="_blank" rel="noopener noreferrer"
                     class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 transition-colors">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                    </svg>
                    <span>Unduh</span>
                    <?php if ($ext !== ''): ?>
                      <span class="px-1.5 py-0.2 rounded text-[10px] font-extrabold border <?= e($extBadgeClass) ?>"><?= e($ext) ?></span>
                    <?php endif; ?>
                  </a>
                </td>
                <?php if ($canManage): ?>
                  <td class="py-4 px-5 text-right whitespace-nowrap align-top">
                    <div class="inline-flex items-center gap-1.5">
                      <button type="button"
                              class="btn-edit-pa px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 transition-colors"
                              data-id="<?= e((string) $row['id_perangkat']) ?>"
                              data-judul="<?= e($row['judul_perangkat']) ?>"
                              data-jenis="<?= e($row['jenis_dokumen']) ?>">
                        Edit
                      </button>
                      <form method="POST" action="<?= e($selfUrl) ?>" class="inline form-delete-confirm"
                            data-confirm-message="Hapus dokumen perangkat ajar '<?= e($row['judul_perangkat']) ?>'?">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="hapus_perangkat">
                        <input type="hidden" name="id_perangkat" value="<?= e((string) $row['id_perangkat']) ?>">
                        <button type="submit" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-red-50 text-red-700 hover:bg-red-100 border border-red-200 transition-colors">
                          Hapus
                        </button>
                      </form>
                    </div>
                  </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<?php if ($canManage): ?>
<!-- Modal Tambah Perangkat Ajar -->
<div id="addPaModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-md w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Unggah Perangkat Ajar</h3>
        <p class="text-xs text-slate-500 mt-0.5">Tambahkan RPP, Modul Ajar, Silabus, atau instrumen P3K</p>
      </div>
      <button type="button" id="closeAddPaModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <?php if (empty($penempatanOptions)): ?>
      <p class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-xl p-3.5">
        Belum ada data penempatan P3K aktif untuk mengunggah perangkat ajar.
      </p>
      <div class="mt-4 pt-3 border-t border-slate-100 flex justify-end">
        <button type="button" id="cancelAddPaModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Tutup</button>
      </div>
    <?php else: ?>
      <form method="POST" action="<?= e($selfUrl) ?>" enctype="multipart/form-data" class="space-y-4">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="tambah_perangkat">

        <div>
          <label for="idPenempatan" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Penempatan P3K</label>
          <select id="idPenempatan" name="id_penempatan" required
                  class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
            <?php foreach ($penempatanOptions as $opt): ?>
              <option value="<?= e((string) $opt['id_penempatan']) ?>">
                <?= e($opt['nama_mahasiswa'] . ' — ' . $opt['nama_sekolah'] . ' (' . $opt['nama_periode'] . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label for="judulPerangkat" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Judul Dokumen</label>
          <input type="text" id="judulPerangkat" name="judul_perangkat" required maxlength="150"
                 placeholder="Contoh: Modul Ajar Basis Data Fase F"
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
        </div>

        <div>
          <label for="jenisDokumen" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Jenis Dokumen</label>
          <select id="jenisDokumen" name="jenis_dokumen" required
                  class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
            <?php foreach ($allowedJenis as $jns): ?>
              <option value="<?= e($jns) ?>"><?= e($jns) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label for="filePerangkat" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Berkas (PDF / DOCX, Maks 10 MB)</label>
          <input type="file" id="filePerangkat" name="file_perangkat" accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required
                 class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-red-50 file:text-[#800000] hover:file:bg-red-100 border border-slate-200 rounded-xl p-1.5 bg-white">
        </div>

        <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
          <button type="button" id="cancelAddPaModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
          <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Unggah Dokumen</button>
        </div>
      </form>
    <?php endif; ?>
  </div>
</div>

<!-- Modal Edit Perangkat Ajar -->
<div id="editPaModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-md w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Edit Perangkat Ajar</h3>
        <p class="text-xs text-slate-500 mt-0.5">Perbarui metadata atau ganti berkas dokumen</p>
      </div>
      <button type="button" id="closeEditPaModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <form method="POST" action="<?= e($selfUrl) ?>" enctype="multipart/form-data" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="edit_perangkat">
      <input type="hidden" name="id_perangkat" id="editPaId" value="0">

      <div>
        <label for="editPaJudul" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Judul Dokumen</label>
        <input type="text" id="editPaJudul" name="judul_perangkat" required maxlength="150"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div>
        <label for="editPaJenis" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Jenis Dokumen</label>
        <select id="editPaJenis" name="jenis_dokumen" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <?php foreach ($allowedJenis as $jns): ?>
            <option value="<?= e($jns) ?>"><?= e($jns) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="editPaFile" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Ganti Berkas (Opsional, PDF/DOCX)</label>
        <input type="file" id="editPaFile" name="file_perangkat" accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
               class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-red-50 file:text-[#800000] hover:file:bg-red-100 border border-slate-200 rounded-xl p-1.5 bg-white">
      </div>

      <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
        <button type="button" id="cancelEditPaModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
        <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
  (function () {
    const searchInput = document.getElementById('paSearchInput');
    const jenisSelect = document.getElementById('paJenisFilter');
    const rows = document.querySelectorAll('#paTable .pa-row');

    function filterRows() {
      const kw = (searchInput ? searchInput.value : '').trim().toLowerCase();
      const jns = jenisSelect ? jenisSelect.value : '';
      rows.forEach(function (row) {
        const rowJenis = row.getAttribute('data-jenis') || '';
        const text = (row.textContent || '').toLowerCase();
        row.style.display = ((!jns || rowJenis === jns) && (!kw || text.indexOf(kw) !== -1)) ? '' : 'none';
      });
    }

    if (searchInput) searchInput.addEventListener('input', filterRows);
    if (jenisSelect) jenisSelect.addEventListener('change', filterRows);

    const addPaModal = document.getElementById('addPaModal');
    const openAddPaBtn = document.getElementById('openAddPaBtn');
    const closeAddPaBtn = document.getElementById('closeAddPaModal');
    const cancelAddPaBtn = document.getElementById('cancelAddPaModal');
    if (openAddPaBtn) openAddPaBtn.addEventListener('click', function () { window.toggleAppModal(addPaModal, true); });
    if (closeAddPaBtn) closeAddPaBtn.addEventListener('click', function () { window.toggleAppModal(addPaModal, false); });
    if (cancelAddPaBtn) cancelAddPaBtn.addEventListener('click', function () { window.toggleAppModal(addPaModal, false); });

    const editModal = document.getElementById('editPaModal');
    const closeEditBtn = document.getElementById('closeEditPaModal');
    const cancelEditBtn = document.getElementById('cancelEditPaModal');

    if (closeEditBtn) closeEditBtn.addEventListener('click', function () { window.toggleAppModal(editModal, false); });
    if (cancelEditBtn) cancelEditBtn.addEventListener('click', function () { window.toggleAppModal(editModal, false); });

    document.querySelectorAll('.btn-edit-pa').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (!editModal) return;
        document.getElementById('editPaId').value = btn.getAttribute('data-id') || '0';
        document.getElementById('editPaJudul').value = btn.getAttribute('data-judul') || '';
        document.getElementById('editPaJenis').value = btn.getAttribute('data-jenis') || 'Modul Ajar';
        document.getElementById('editPaFile').value = '';
        window.toggleAppModal(editModal, true);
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