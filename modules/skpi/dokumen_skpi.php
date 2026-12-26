<?php
/**
 * Modul SKPI: Cek Kelayakan Minimal Poin Per Kategori, Penerbitan Nomor Dokumen SKPI & Print View Transkrip
 * - Mengecek pemenuhan minimal_poin pada setiap kategori_skpi
 * - Admin Prodi: Menerbitkan / mengedit / menghapus nomor dokumen SKPI resmi (dokumen_skpi)
 * - Print View (?print_nim=...): Halaman cetak transkrip SKPI resmi (window.print())
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_check.php';
require_role(['mahasiswa', 'admin_prodi']);

$page_title = 'Dokumen & Transkrip SKPI';
$page_subtitle = 'Pemeriksaan syarat minimal poin per kategori, penerbitan nomor SKPI resmi, dan cetak transkrip';
$active_menu = 'skpi_dokumen';

$userRole = (string) ($activeUser['role'] ?? 'mahasiswa');
$userRefId = (string) ($activeUser['ref_id'] ?? '');
$isAdmin = ($userRole === 'admin_prodi');
$selfUrl = app_base_url('modules/skpi/dokumen_skpi.php');

// Handle POST Actions (Admin Prodi Only)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        header('Location: ' . $selfUrl);
        exit;
    }

    if (!$isAdmin) {
        set_flash('error', 'Hanya Admin Prodi yang dapat menerbitkan atau mengubah dokumen SKPI.');
        header('Location: ' . $selfUrl);
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'terbitkan_skpi' || $action === 'edit_skpi') {
            $idDokumen = (int) ($_POST['id_dokumen_skpi'] ?? 0);
            $nim = trim((string) ($_POST['nim'] ?? ''));
            $idTa = (int) ($_POST['id_tahun_akademik'] ?? 0);
            $nomorSkpi = trim((string) ($_POST['nomor_skpi'] ?? ''));
            $tglTerbit = trim((string) ($_POST['tgl_terbit'] ?? date('Y-m-d')));

            if ($idTa <= 0 || $nomorSkpi === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglTerbit) || ($action === 'terbitkan_skpi' && $nim === '')) {
                set_flash('error', 'Lengkapi mahasiswa, tahun akademik, nomor dokumen SKPI, dan tanggal terbit.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'SELECT id_dokumen_skpi FROM dokumen_skpi WHERE nomor_skpi = ? AND id_dokumen_skpi <> ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'si', $nomorSkpi, $idDokumen);
            mysqli_stmt_execute($stmt);
            $dupNomor = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if ($dupNomor) {
                set_flash('warning', 'Nomor SKPI "' . $nomorSkpi . '" sudah digunakan oleh dokumen lain.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ($action === 'terbitkan_skpi') {
                $stmt = mysqli_prepare(
                    $conn,
                    'INSERT INTO dokumen_skpi (nim, id_tahun_akademik, nomor_skpi, tgl_terbit) VALUES (?, ?, ?, ?)'
                );
                mysqli_stmt_bind_param($stmt, 'siss', $nim, $idTa, $nomorSkpi, $tglTerbit);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                set_flash('success', 'Dokumen SKPI resmi dengan nomor "' . $nomorSkpi . '" berhasil diterbitkan.');
            } else {
                $stmt = mysqli_prepare(
                    $conn,
                    'UPDATE dokumen_skpi SET id_tahun_akademik = ?, nomor_skpi = ?, tgl_terbit = ? WHERE id_dokumen_skpi = ?'
                );
                mysqli_stmt_bind_param($stmt, 'issi', $idTa, $nomorSkpi, $tglTerbit, $idDokumen);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                set_flash('success', 'Dokumen SKPI berhasil diperbarui.');
            }
        } elseif ($action === 'hapus_skpi') {
            $idDokumen = (int) ($_POST['id_dokumen_skpi'] ?? 0);
            $stmt = mysqli_prepare($conn, 'DELETE FROM dokumen_skpi WHERE id_dokumen_skpi = ?');
            mysqli_stmt_bind_param($stmt, 'i', $idDokumen);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            set_flash('success', 'Dokumen SKPI berhasil dihapus.');
        }
    } catch (mysqli_sql_exception $e) {
        error_log('Error modul dokumen SKPI: ' . $e->getMessage());
        set_flash('error', 'Terjadi kesalahan basis data saat memproses dokumen SKPI.');
    }

    header('Location: ' . $selfUrl);
    exit;
}

// ============================================================================
// MODE PRINT VIEW TRANSKRIP SKPI (?print_nim=...)
// ============================================================================
$printNim = trim((string) ($_GET['print_nim'] ?? ''));
$printDocId = (int) ($_GET['print_id'] ?? 0);

if ($printNim !== '') {
    if (!$isAdmin && $printNim !== $userRefId) {
        set_flash('error', 'Anda hanya dapat mencetak transkrip SKPI milik Anda sendiri.');
        header('Location: ' . $selfUrl);
        exit;
    }

    $mhsInfo = null;
    $docInfo = null;
    $kategoriList = [];
    $klaimByKat = [];
    $klaimDetail = [];
    $orgDetail = [];
    $panDetail = [];
    $presDetail = [];
    $rekapView = [];

    try {
        $stmt = mysqli_prepare($conn, 'SELECT nim, nama_mahasiswa, angkatan, email, no_hp FROM mahasiswa WHERE nim = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 's', $printNim);
        mysqli_stmt_execute($stmt);
        $mhsInfo = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$mhsInfo) {
            set_flash('error', 'Data mahasiswa untuk transkrip SKPI tidak ditemukan.');
            header('Location: ' . $selfUrl);
            exit;
        }

        if ($printDocId > 0) {
            $stmt = mysqli_prepare(
                $conn,
                'SELECT ds.id_dokumen_skpi, ds.nomor_skpi, ds.tgl_terbit, ta.tahun_ajaran, ta.semester
                 FROM dokumen_skpi ds
                 INNER JOIN tahun_akademik ta ON ds.id_tahun_akademik = ta.id_tahun_akademik
                 WHERE ds.id_dokumen_skpi = ? AND ds.nim = ? LIMIT 1'
            );
            mysqli_stmt_bind_param($stmt, 'is', $printDocId, $printNim);
        } else {
            $stmt = mysqli_prepare(
                $conn,
                'SELECT ds.id_dokumen_skpi, ds.nomor_skpi, ds.tgl_terbit, ta.tahun_ajaran, ta.semester
                 FROM dokumen_skpi ds
                 INNER JOIN tahun_akademik ta ON ds.id_tahun_akademik = ta.id_tahun_akademik
                 WHERE ds.nim = ? ORDER BY ds.tgl_terbit DESC, ds.id_dokumen_skpi DESC LIMIT 1'
            );
            mysqli_stmt_bind_param($stmt, 's', $printNim);
        }
        mysqli_stmt_execute($stmt);
        $docInfo = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        $sqlRekapPrint = "SELECT
            COALESCE((SELECT SUM(jo.bobot_poin_jabatan) FROM keanggotaan_organisasi ko INNER JOIN jabatan_organisasi jo ON ko.id_jabatan = jo.id_jabatan WHERE ko.nim = m.nim), 0) AS poin_organisasi,
            COALESCE((SELECT SUM(pp.bobot_poin_peran) FROM kepanitiaan_mahasiswa km INNER JOIN peran_panitia pp ON km.id_peran = pp.id_peran WHERE km.nim = m.nim), 0) AS poin_kepanitiaan,
            COALESCE((SELECT SUM(ks.poin_diklaim) FROM klaim_skpi ks WHERE ks.nim = m.nim AND ks.status_validasi = 'Disetujui'), 0) AS poin_klaim_disetujui,
            (
                COALESCE((SELECT SUM(jo.bobot_poin_jabatan) FROM keanggotaan_organisasi ko INNER JOIN jabatan_organisasi jo ON ko.id_jabatan = jo.id_jabatan WHERE ko.nim = m.nim), 0) +
                COALESCE((SELECT SUM(pp.bobot_poin_peran) FROM kepanitiaan_mahasiswa km INNER JOIN peran_panitia pp ON km.id_peran = pp.id_peran WHERE km.nim = m.nim), 0) +
                COALESCE((SELECT SUM(ks.poin_diklaim) FROM klaim_skpi ks WHERE ks.nim = m.nim AND ks.status_validasi = 'Disetujui'), 0)
            ) AS total_poin_skpi
            FROM mahasiswa m
            WHERE m.nim = ?
            LIMIT 1";
        $stmt = mysqli_prepare($conn, $sqlRekapPrint);
        mysqli_stmt_bind_param($stmt, 's', $printNim);
        mysqli_stmt_execute($stmt);
        $rekapView = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: [];
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, 'SELECT id_kategori_skpi, nama_kategori_skpi, minimal_poin FROM kategori_skpi ORDER BY id_kategori_skpi ASC');
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($r = mysqli_fetch_assoc($res)) {
            $kategoriList[] = $r;
        }
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare(
            $conn,
            "SELECT id_kategori_skpi, COALESCE(SUM(poin_diklaim), 0) AS total
             FROM klaim_skpi WHERE nim = ? AND status_validasi = 'Disetujui'
             GROUP BY id_kategori_skpi"
        );
        mysqli_stmt_bind_param($stmt, 's', $printNim);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($r = mysqli_fetch_assoc($res)) {
            $klaimByKat[(int) $r['id_kategori_skpi']] = (int) $r['total'];
        }
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare(
            $conn,
            "SELECT ks.nama_aktivitas, ks.poin_diklaim, kat.nama_kategori_skpi
             FROM klaim_skpi ks
             INNER JOIN kategori_skpi kat ON ks.id_kategori_skpi = kat.id_kategori_skpi
             WHERE ks.nim = ? AND ks.status_validasi = 'Disetujui'
             ORDER BY ks.id_kategori_skpi ASC, ks.id_klaim ASC"
        );
        mysqli_stmt_bind_param($stmt, 's', $printNim);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($r = mysqli_fetch_assoc($res)) {
            $klaimDetail[] = $r;
        }
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare(
            $conn,
            'SELECT o.nama_organisasi, o.jenis_ormawa, jo.nama_jabatan, jo.bobot_poin_jabatan, ko.periode_aktif
             FROM keanggotaan_organisasi ko
             INNER JOIN organisasi o ON ko.id_organisasi = o.id_organisasi
             INNER JOIN jabatan_organisasi jo ON ko.id_jabatan = jo.id_jabatan
             WHERE ko.nim = ? ORDER BY ko.periode_aktif DESC'
        );
        mysqli_stmt_bind_param($stmt, 's', $printNim);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($r = mysqli_fetch_assoc($res)) {
            $orgDetail[] = $r;
        }
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare(
            $conn,
            'SELECT kk.nama_kegiatan, kk.tgl_kegiatan, o.nama_organisasi, pp.nama_peran, pp.bobot_poin_peran
             FROM kepanitiaan_mahasiswa km
             INNER JOIN kegiatan_kemahasiswaan kk ON km.id_kegiatan = kk.id_kegiatan
             INNER JOIN organisasi o ON kk.id_organisasi = o.id_organisasi
             INNER JOIN peran_panitia pp ON km.id_peran = pp.id_peran
             WHERE km.nim = ? ORDER BY kk.tgl_kegiatan DESC'
        );
        mysqli_stmt_bind_param($stmt, 's', $printNim);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($r = mysqli_fetch_assoc($res)) {
            $panDetail[] = $r;
        }
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare(
            $conn,
            'SELECT p.peringkat_juara, p.nomor_sertifikat, km.nama_kompetisi, pl.tingkat_instansi, tl.nama_tim
             FROM anggota_tim_lomba atl
             INNER JOIN tim_lomba tl ON atl.id_tim = tl.id_tim
             INNER JOIN prestasi p ON p.id_tim = tl.id_tim
             INNER JOIN kategori_lomba kl ON tl.id_kategori_lomba = kl.id_kategori_lomba
             INNER JOIN kompetisi km ON kl.id_kompetisi = km.id_kompetisi
             INNER JOIN penyelenggara_lomba pl ON km.id_penyelenggara = pl.id_penyelenggara
             WHERE atl.nim = ? ORDER BY km.tgl_pelaksanaan DESC'
        );
        mysqli_stmt_bind_param($stmt, 's', $printNim);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($r = mysqli_fetch_assoc($res)) {
            $presDetail[] = $r;
        }
        mysqli_stmt_close($stmt);
    } catch (mysqli_sql_exception $e) {
        error_log('Gagal memuat transkrip print SKPI: ' . $e->getMessage());
        set_flash('error', 'Gagal memuat halaman cetak transkrip SKPI.');
        header('Location: ' . $selfUrl);
        exit;
    }

    $page_title = 'Cetak Transkrip SKPI - ' . $mhsInfo['nama_mahasiswa'];
    require_once __DIR__ . '/../../includes/header.php';
    ?>
    <style>
      @media print {
        #appSidebar, #sidebarBackdrop, header, footer, .no-print { display: none !important; }
        .lg\:pl-64, .lg\:pl-72 { padding-left: 0 !important; }
        main { padding: 0 !important; max-width: 100% !important; }
        body { background: #ffffff !important; }
        .print-sheet { border: none !important; box-shadow: none !important; padding: 0 !important; }
      }
    </style>

    <div class="pb-6">
      <!-- Tombol Aksi Cetak -->
      <div class="no-print mb-5 flex flex-wrap items-center justify-between gap-3">
        <a href="<?= e($selfUrl) ?>" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 transition-colors">
          &larr; Kembali ke Daftar SKPI
        </a>
        <button type="button" onclick="window.print()" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold bg-[#800000] hover:bg-[#660000] text-white shadow-sm transition-colors">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
          </svg>
          <span>Cetak Transkrip SKPI</span>
        </button>
      </div>

      <!-- Lembar Transkrip SKPI Resmi -->
      <article class="print-sheet bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-8 sm:p-10 text-slate-800">
        <!-- Kop Surat Akademik -->
        <div class="border-b-2 border-[#800000] pb-5 mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div>
            <p class="text-xs font-extrabold uppercase tracking-widest text-[#800000]">Program Studi Pendidikan Ilmu Komputer &bull; UPI</p>
            <h2 class="text-xl sm:text-2xl font-extrabold text-slate-900 mt-1">TRANSKRIP SURAT KETERANGAN PENDAMPING IJAZAH (SKPI)</h2>
            <p class="text-xs text-slate-500 mt-1">SIMAK-PIK &bull; Dokumen Rekapitulasi Aktivitas Kemahasiswaan &amp; Capaian Kompetensi</p>
          </div>
          <div class="text-left sm:text-right bg-amber-50/80 border border-amber-300/80 rounded-xl px-4 py-3 shrink-0">
            <p class="text-[11px] font-bold uppercase tracking-wider text-amber-800">Nomor Dokumen SKPI</p>
            <p class="text-sm font-extrabold font-mono text-slate-900 mt-0.5">
              <?= e($docInfo ? (string) $docInfo['nomor_skpi'] : 'DRAFT / BELUM TERBIT') ?>
            </p>
            <?php if ($docInfo): ?>
              <p class="text-[11px] text-slate-600 mt-0.5">Terbit: <?= e($docInfo['tgl_terbit']) ?> (<?= e($docInfo['tahun_ajaran'] . ' ' . $docInfo['semester']) ?>)</p>
            <?php endif; ?>
          </div>
        </div>

        <!-- Identitas Mahasiswa -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 bg-slate-50 border border-slate-200 rounded-xl p-4 mb-6 text-sm">
          <div>
            <p class="text-xs text-slate-500">Nama Mahasiswa</p>
            <p class="font-bold text-slate-900"><?= e($mhsInfo['nama_mahasiswa']) ?></p>
            <p class="text-xs text-slate-500 mt-2">NIM / Angkatan</p>
            <p class="font-semibold text-slate-800"><?= e($mhsInfo['nim']) ?> / Angkatan <?= e((string) $mhsInfo['angkatan']) ?></p>
          </div>
          <div>
            <p class="text-xs text-slate-500">Kontak Akademik</p>
            <p class="font-medium text-slate-800"><?= e($mhsInfo['email']) ?> &bull; <?= e($mhsInfo['no_hp']) ?></p>
            <p class="text-xs text-slate-500 mt-2">Akumulasi Total Poin SKPI</p>
            <p class="text-lg font-extrabold text-[#800000]"><?= e((string) ((int) ($rekapView['total_poin_skpi'] ?? 0))) ?> Poin</p>
          </div>
        </div>

        <!-- Pemenuhan Minimal Poin Per Kategori -->
        <h3 class="text-sm font-extrabold uppercase tracking-wider text-slate-800 mb-2">1. Ringkasan Pemenuhan Minimal Poin Per Kategori SKPI</h3>
        <table class="w-full text-left border-collapse border border-slate-200 text-xs mb-6">
          <thead>
            <tr class="bg-slate-100 text-slate-700">
              <th class="p-2.5 border border-slate-200 font-bold">Kategori SKPI</th>
              <th class="p-2.5 border border-slate-200 text-center font-bold">Syarat Minimal</th>
              <th class="p-2.5 border border-slate-200 text-center font-bold">Poin Tervalidasi</th>
              <th class="p-2.5 border border-slate-200 text-center font-bold">Status</th>
            </tr>
          </thead>
          <tbody>
            <?php
            $poinOrgVal = (int) ($rekapView['poin_organisasi'] ?? 0);
            $poinPanVal = (int) ($rekapView['poin_kepanitiaan'] ?? 0);
            ?>
            <?php foreach ($kategoriList as $kat): ?>
              <?php
              $kId = (int) $kat['id_kategori_skpi'];
              $poinKat = $klaimByKat[$kId] ?? 0;
              if (stripos((string) $kat['nama_kategori_skpi'], 'Organisasi') !== false) {
                  $poinKat += $poinOrgVal;
              }
              if (stripos((string) $kat['nama_kategori_skpi'], 'Kepanitiaan') !== false) {
                  $poinKat += $poinPanVal;
              }
              $isMet = $poinKat >= (int) $kat['minimal_poin'];
              ?>
              <tr>
                <td class="p-2.5 border border-slate-200 font-semibold text-slate-800"><?= e($kat['nama_kategori_skpi']) ?></td>
                <td class="p-2.5 border border-slate-200 text-center"><?= e((string) $kat['minimal_poin']) ?> Poin</td>
                <td class="p-2.5 border border-slate-200 text-center font-bold text-slate-900"><?= e((string) $poinKat) ?> Poin</td>
                <td class="p-2.5 border border-slate-200 text-center font-bold <?= $isMet ? 'text-emerald-700' : 'text-amber-600' ?>">
                  <?= $isMet ? 'Memenuhi' : 'Belum Memenuhi' ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>

        <!-- Rincian Prestasi, Organisasi, Kepanitiaan & Klaim -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8 text-xs">
          <div>
            <h3 class="text-sm font-extrabold uppercase tracking-wider text-slate-800 mb-2">2. Riwayat Organisasi &amp; Kepanitiaan</h3>
            <ul class="space-y-1.5 border border-slate-200 rounded-xl p-3.5 bg-slate-50/50">
              <?php if (empty($orgDetail) && empty($panDetail)): ?>
                <li class="text-slate-400 italic">Tidak ada catatan organisasi atau kepanitiaan.</li>
              <?php endif; ?>
              <?php foreach ($orgDetail as $o): ?>
                <li class="flex justify-between gap-2 border-b border-slate-100 pb-1">
                  <span><strong><?= e($o['nama_jabatan']) ?></strong> — <?= e($o['nama_organisasi']) ?> (<?= e($o['periode_aktif']) ?>)</span>
                  <span class="font-bold text-emerald-700 shrink-0">+<?= e((string) $o['bobot_poin_jabatan']) ?></span>
                </li>
              <?php endforeach; ?>
              <?php foreach ($panDetail as $pn): ?>
                <li class="flex justify-between gap-2 border-b border-slate-100 pb-1">
                  <span><strong><?= e($pn['nama_peran']) ?></strong> — <?= e($pn['nama_kegiatan']) ?></span>
                  <span class="font-bold text-emerald-700 shrink-0">+<?= e((string) $pn['bobot_poin_peran']) ?></span>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>

          <div>
            <h3 class="text-sm font-extrabold uppercase tracking-wider text-slate-800 mb-2">3. Klaim Tervalidasi &amp; Prestasi Lomba</h3>
            <ul class="space-y-1.5 border border-slate-200 rounded-xl p-3.5 bg-slate-50/50">
              <?php if (empty($klaimDetail) && empty($presDetail)): ?>
                <li class="text-slate-400 italic">Belum ada klaim SKPI tervalidasi atau prestasi lomba.</li>
              <?php endif; ?>
              <?php foreach ($klaimDetail as $kl): ?>
                <li class="flex justify-between gap-2 border-b border-slate-100 pb-1">
                  <span><strong><?= e($kl['nama_aktivitas']) ?></strong> (<?= e($kl['nama_kategori_skpi']) ?>)</span>
                  <span class="font-bold text-emerald-700 shrink-0">+<?= e((string) $kl['poin_diklaim']) ?></span>
                </li>
              <?php endforeach; ?>
              <?php foreach ($presDetail as $pr): ?>
                <li class="flex justify-between gap-2 border-b border-slate-100 pb-1">
                  <span><strong><?= e($pr['peringkat_juara']) ?></strong> — <?= e($pr['nama_kompetisi']) ?> (Tim <?= e($pr['nama_tim']) ?>)</span>
                  <span class="font-semibold text-[#800000] shrink-0"><?= e($pr['tingkat_instansi']) ?></span>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
        </div>

        <!-- Blok Tanda Tangan Resmi -->
        <div class="pt-6 border-t border-slate-200 flex justify-end text-xs">
          <div class="text-center w-64">
            <p class="text-slate-600">Bandung, <?= e(date('d F Y')) ?></p>
            <p class="font-bold text-slate-800 mt-1">Ketua Program Studi Pendidikan Ilmu Komputer</p>
            <div class="h-16"></div>
            <p class="font-bold text-slate-900 border-t border-slate-400 pt-1">Dr. Ahmad Fauzi, M.Kom.</p>
            <p class="text-slate-500">NIP. 197904122005011001</p>
          </div>
        </div>
      </article>
    </div>
    <?php
    require_once __DIR__ . '/../../includes/footer.php';
    exit;
}

// ============================================================================
// MODE REGULER: DAFTAR KELAYAKAN MINIMAL POIN & DOKUMEN SKPI
// ============================================================================
$kategoriList = [];
$tahunList = [];
$mahasiswaRekap = [];
$dokumenList = [];
$klaimKatMatrix = [];

try {
    $stmt = mysqli_prepare($conn, 'SELECT id_kategori_skpi, nama_kategori_skpi, minimal_poin FROM kategori_skpi ORDER BY id_kategori_skpi ASC');
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $kategoriList[] = $r;
    }
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, 'SELECT id_tahun_akademik, tahun_ajaran, semester, status_aktif FROM tahun_akademik ORDER BY id_tahun_akademik DESC');
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $tahunList[] = $r;
    }
    mysqli_stmt_close($stmt);

    $sqlKlaimSum = "SELECT nim, id_kategori_skpi, COALESCE(SUM(poin_diklaim), 0) AS total
                    FROM klaim_skpi WHERE status_validasi = 'Disetujui'";
    if (!$isAdmin) {
        $sqlKlaimSum .= ' AND nim = ? GROUP BY nim, id_kategori_skpi';
        $stmt = mysqli_prepare($conn, $sqlKlaimSum);
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
    } else {
        $stmt = mysqli_prepare($conn, $sqlKlaimSum . ' GROUP BY nim, id_kategori_skpi');
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $klaimKatMatrix[$r['nim']][(int) $r['id_kategori_skpi']] = (int) $r['total'];
    }
    mysqli_stmt_close($stmt);

    $sqlRekap = "SELECT
        m.nim,
        m.nama_mahasiswa,
        m.angkatan,
        COALESCE((SELECT SUM(jo.bobot_poin_jabatan) FROM keanggotaan_organisasi ko INNER JOIN jabatan_organisasi jo ON ko.id_jabatan = jo.id_jabatan WHERE ko.nim = m.nim), 0) AS poin_organisasi,
        COALESCE((SELECT SUM(pp.bobot_poin_peran) FROM kepanitiaan_mahasiswa km INNER JOIN peran_panitia pp ON km.id_peran = pp.id_peran WHERE km.nim = m.nim), 0) AS poin_kepanitiaan,
        COALESCE((SELECT SUM(ks.poin_diklaim) FROM klaim_skpi ks WHERE ks.nim = m.nim AND ks.status_validasi = 'Disetujui'), 0) AS poin_klaim_disetujui,
        (
            COALESCE((SELECT SUM(jo.bobot_poin_jabatan) FROM keanggotaan_organisasi ko INNER JOIN jabatan_organisasi jo ON ko.id_jabatan = jo.id_jabatan WHERE ko.nim = m.nim), 0) +
            COALESCE((SELECT SUM(pp.bobot_poin_peran) FROM kepanitiaan_mahasiswa km INNER JOIN peran_panitia pp ON km.id_peran = pp.id_peran WHERE km.nim = m.nim), 0) +
            COALESCE((SELECT SUM(ks.poin_diklaim) FROM klaim_skpi ks WHERE ks.nim = m.nim AND ks.status_validasi = 'Disetujui'), 0)
        ) AS total_poin_skpi,
        (SELECT COUNT(*) FROM dokumen_skpi ds WHERE ds.nim = m.nim) AS jumlah_dokumen_skpi
        FROM mahasiswa m";
    if (!$isAdmin) {
        $sqlRekap .= ' WHERE m.nim = ?';
        $stmt = mysqli_prepare($conn, $sqlRekap);
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
    } else {
        $stmt = mysqli_prepare($conn, $sqlRekap . ' ORDER BY total_poin_skpi DESC, m.nim ASC');
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $mahasiswaRekap[] = $r;
    }
    mysqli_stmt_close($stmt);

    $sqlDok = 'SELECT ds.id_dokumen_skpi, ds.nim, ds.id_tahun_akademik, ds.nomor_skpi, ds.tgl_terbit,
                      m.nama_mahasiswa, m.angkatan, ta.tahun_ajaran, ta.semester
               FROM dokumen_skpi ds
               INNER JOIN mahasiswa m ON ds.nim = m.nim
               INNER JOIN tahun_akademik ta ON ds.id_tahun_akademik = ta.id_tahun_akademik';
    if (!$isAdmin) {
        $sqlDok .= ' WHERE ds.nim = ? ORDER BY ds.tgl_terbit DESC';
        $stmt = mysqli_prepare($conn, $sqlDok);
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
    } else {
        $stmt = mysqli_prepare($conn, $sqlDok . ' ORDER BY ds.id_dokumen_skpi DESC');
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $dokumenList[] = $r;
    }
    mysqli_stmt_close($stmt);
} catch (mysqli_sql_exception $e) {
    error_log('Gagal memuat data dokumen SKPI: ' . $e->getMessage());
    set_flash('error', 'Gagal memuat data kelayakan dan dokumen SKPI.');
}

$nextDocSeq = str_pad((string) (count($dokumenList) + 1), 4, '0', STR_PAD_LEFT);
$suggestedNomorSkpi = 'SKPI/PIK/' . date('Y') . '/' . $nextDocSeq;

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="space-y-6 pb-6">
  <!-- Syarat Minimal Poin per Kategori -->
  <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5 sm:p-6">
    <h2 class="text-base font-extrabold text-slate-900 mb-1">Standar Minimal Poin SKPI per Kategori</h2>
    <p class="text-xs text-slate-500 mb-4">Akumulasi poin kategori memperhitungkan klaim SKPI tervalidasi serta bobot poin keanggotaan organisasi dan kepanitiaan.</p>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3.5">
      <?php foreach ($kategoriList as $kat): ?>
        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/90">
          <p class="text-xs font-semibold text-slate-700 leading-snug"><?= e($kat['nama_kategori_skpi']) ?></p>
          <p class="text-base font-extrabold text-[#800000] mt-1.5">Min. <?= e((string) $kat['minimal_poin']) ?> Poin</p>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <?php if ($isAdmin): ?>
  <!-- Form Penerbitan Nomor SKPI Resmi (Admin Prodi) -->
  <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-6">
    <h2 class="text-base font-extrabold text-slate-900 mb-1">Terbitkan Nomor Dokumen SKPI Resmi</h2>
    <p class="text-xs text-slate-500 mb-5">Terbitkan surat keterangan pendamping ijazah resmi bagi mahasiswa setelah mengecek pemenuhan syarat poin.</p>

    <form method="POST" action="<?= e($selfUrl) ?>" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="terbitkan_skpi">

      <div class="md:col-span-4">
        <label for="skpiNim" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Mahasiswa</label>
        <select id="skpiNim" name="nim" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="">-- Pilih Mahasiswa --</option>
          <?php foreach ($mahasiswaRekap as $mr): ?>
            <option value="<?= e($mr['nim']) ?>">
              <?= e($mr['nim'] . ' - ' . $mr['nama_mahasiswa'] . ' (Total: ' . $mr['total_poin_skpi'] . ' Poin)') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="md:col-span-3">
        <label for="skpiTa" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Tahun Akademik</label>
        <select id="skpiTa" name="id_tahun_akademik" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <?php foreach ($tahunList as $ta): ?>
            <option value="<?= e((string) $ta['id_tahun_akademik']) ?>" <?= ((int) $ta['status_aktif'] === 1) ? 'selected' : '' ?>>
              <?= e($ta['tahun_ajaran'] . ' - ' . $ta['semester']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="md:col-span-3">
        <label for="skpiNomor" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Nomor Dokumen SKPI</label>
        <input type="text" id="skpiNomor" name="nomor_skpi" required maxlength="60" value="<?= e($suggestedNomorSkpi) ?>"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm font-mono text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div class="md:col-span-2">
        <label for="skpiTgl" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Tanggal Terbit</label>
        <input type="date" id="skpiTgl" name="tgl_terbit" value="<?= e(date('Y-m-d')) ?>" required
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div class="md:col-span-12 flex justify-end pt-1">
        <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#800000] hover:bg-[#660000] text-white text-sm font-bold shadow-sm transition-colors">
          Terbitkan Dokumen SKPI
        </button>
      </div>
    </form>
  </section>
  <?php endif; ?>

  <!-- Tabel Monitoring Pemenuhan Minimal Poin per Kategori -->
  <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] overflow-hidden">
    <div class="p-5 sm:p-6 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Pengecekan Pemenuhan Minimal Poin Per Kategori</h3>
        <p class="text-xs text-slate-500 mt-0.5">Perbandingan capaian poin mahasiswa terhadap standar minimal setiap kategori SKPI.</p>
      </div>

      <div class="relative sm:w-72">
        <input type="text" id="rekapSkpiSearch" placeholder="Cari NIM atau nama mahasiswa..."
               class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
        <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse" id="rekapSkpiTable">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="py-3.5 px-5">Mahasiswa</th>
            <?php foreach ($kategoriList as $kat): ?>
              <th class="py-3.5 px-3 text-center">
                <span class="block max-w-[120px] mx-auto truncate" title="<?= e($kat['nama_kategori_skpi']) ?>"><?= e($kat['nama_kategori_skpi']) ?></span>
                <span class="text-[10px] font-extrabold text-[#800000]">(Min <?= e((string) $kat['minimal_poin']) ?>)</span>
              </th>
            <?php endforeach; ?>
            <th class="py-3.5 px-4 text-center">Total Poin</th>
            <th class="py-3.5 px-4 text-center">Kelayakan</th>
            <th class="py-3.5 px-5 text-right">Transkrip</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 text-sm">
          <?php foreach ($mahasiswaRekap as $mr): ?>
            <?php
            $nim = (string) $mr['nim'];
            $poinOrg = (int) $mr['poin_organisasi'];
            $poinPan = (int) $mr['poin_kepanitiaan'];
            $metCount = 0;
            ?>
            <tr class="hover:bg-slate-50/80 transition-colors rekap-skpi-row">
              <td class="py-4 px-5">
                <p class="font-bold text-slate-900"><?= e($mr['nama_mahasiswa']) ?></p>
                <p class="text-xs text-slate-500">NIM: <?= e($nim) ?> &bull; Angk. <?= e((string) $mr['angkatan']) ?></p>
              </td>
              <?php foreach ($kategoriList as $kat): ?>
                <?php
                $kId = (int) $kat['id_kategori_skpi'];
                $val = $klaimKatMatrix[$nim][$kId] ?? 0;
                if (stripos((string) $kat['nama_kategori_skpi'], 'Organisasi') !== false) {
                    $val += $poinOrg;
                }
                if (stripos((string) $kat['nama_kategori_skpi'], 'Kepanitiaan') !== false) {
                    $val += $poinPan;
                }
                $ok = $val >= (int) $kat['minimal_poin'];
                if ($ok) {
                    $metCount++;
                }
                ?>
                <td class="py-4 px-3 text-center">
                  <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg text-xs font-extrabold <?= $ok ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600' ?>">
                    <?= e((string) $val) ?>
                  </span>
                </td>
              <?php endforeach; ?>
              <td class="py-4 px-4 text-center font-extrabold text-[#800000]">
                <?= e((string) $mr['total_poin_skpi']) ?>
              </td>
              <td class="py-4 px-4 text-center whitespace-nowrap">
                <?php $allMet = ($metCount === count($kategoriList)) && count($kategoriList) > 0; ?>
                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold border <?= $allMet ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200' ?>">
                  <?= e((string) $metCount . '/' . count($kategoriList)) ?> Kategori
                </span>
              </td>
              <td class="py-4 px-5 text-right whitespace-nowrap">
                <a href="<?= e($selfUrl . '?print_nim=' . rawurlencode($nim)) ?>"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-[#800000] text-slate-700 hover:text-white border border-slate-200 hover:border-[#800000] transition-colors">
                  Print View
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <!-- Daftar Dokumen SKPI Resmi Terbit -->
  <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] overflow-hidden">
    <div class="p-5 sm:p-6 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Arsip Dokumen SKPI Resmi Terbit</h3>
        <p class="text-xs text-slate-500 mt-0.5">Daftar nomor dokumen SKPI yang telah diterbitkan oleh Admin Prodi.</p>
      </div>

      <div class="relative sm:w-72">
        <input type="text" id="dokSearchInput" placeholder="Cari nomor SKPI, NIM, nama..."
               class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
        <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse" id="dokTable">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="py-3.5 px-5">Nomor Dokumen SKPI</th>
            <th class="py-3.5 px-4">Mahasiswa</th>
            <th class="py-3.5 px-4">Tahun Akademik</th>
            <th class="py-3.5 px-4">Tanggal Terbit</th>
            <th class="py-3.5 px-5 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 text-sm">
          <?php if (empty($dokumenList)): ?>
            <tr><td colspan="5" class="py-10 px-4 text-center text-slate-500">Belum ada dokumen SKPI resmi yang diterbitkan.</td></tr>
          <?php else: ?>
            <?php foreach ($dokumenList as $dok): ?>
              <tr class="hover:bg-slate-50/80 transition-colors dok-row">
                <td class="py-4 px-5 font-mono font-extrabold text-[#800000]"><?= e($dok['nomor_skpi']) ?></td>
                <td class="py-4 px-4">
                  <p class="font-bold text-slate-900"><?= e($dok['nama_mahasiswa']) ?></p>
                  <p class="text-xs text-slate-500">NIM: <?= e($dok['nim']) ?></p>
                </td>
                <td class="py-4 px-4 text-slate-700"><?= e($dok['tahun_ajaran'] . ' - ' . $dok['semester']) ?></td>
                <td class="py-4 px-4 whitespace-nowrap text-xs sm:text-sm text-slate-600"><?= e($dok['tgl_terbit']) ?></td>
                <td class="py-4 px-5 text-right whitespace-nowrap">
                  <div class="inline-flex items-center gap-1.5">
                    <a href="<?= e($selfUrl . '?print_nim=' . rawurlencode((string) $dok['nim']) . '&print_id=' . (int) $dok['id_dokumen_skpi']) ?>"
                       class="px-3 py-1.5 rounded-lg text-xs font-bold bg-[#800000] hover:bg-[#660000] text-white shadow-sm transition-colors">
                      Cetak Transkrip
                    </a>
                    <?php if ($isAdmin): ?>
                      <button type="button"
                              class="btn-edit-dok px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 transition-colors"
                              data-id="<?= e((string) $dok['id_dokumen_skpi']) ?>"
                              data-ta="<?= e((string) $dok['id_tahun_akademik']) ?>"
                              data-nomor="<?= e($dok['nomor_skpi']) ?>"
                              data-tgl="<?= e($dok['tgl_terbit']) ?>">
                        Edit
                      </button>
                      <form method="POST" action="<?= e($selfUrl) ?>" class="inline form-delete-confirm"
                            data-confirm-message="Hapus dokumen SKPI nomor <?= e($dok['nomor_skpi']) ?>?">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="hapus_skpi">
                        <input type="hidden" name="id_dokumen_skpi" value="<?= e((string) $dok['id_dokumen_skpi']) ?>">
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

<?php if ($isAdmin): ?>
<!-- Modal Edit Dokumen SKPI -->
<div id="editDokModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-md w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Edit Dokumen SKPI</h3>
        <p class="text-xs text-slate-500 mt-0.5">Perbarui tahun akademik, nomor SKPI, atau tanggal terbit</p>
      </div>
      <button type="button" id="closeEditDokModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <form method="POST" action="<?= e($selfUrl) ?>" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="edit_skpi">
      <input type="hidden" name="id_dokumen_skpi" id="editDokId" value="0">

      <div>
        <label for="editDokTa" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Tahun Akademik</label>
        <select id="editDokTa" name="id_tahun_akademik" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <?php foreach ($tahunList as $ta): ?>
            <option value="<?= e((string) $ta['id_tahun_akademik']) ?>"><?= e($ta['tahun_ajaran'] . ' - ' . $ta['semester']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="editDokNomor" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Nomor SKPI</label>
        <input type="text" id="editDokNomor" name="nomor_skpi" required maxlength="60"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm font-mono text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div>
        <label for="editDokTgl" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Tanggal Terbit</label>
        <input type="date" id="editDokTgl" name="tgl_terbit" required
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div class="pt-3 border-t border-slate-100 flex justify-end gap-2.5">
        <button type="button" id="cancelEditDokModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
        <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
  (function () {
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
    bindSearch('rekapSkpiSearch', '#rekapSkpiTable .rekap-skpi-row');
    bindSearch('dokSearchInput', '#dokTable .dok-row');

    const dokModal = document.getElementById('editDokModal');
    if (dokModal) {
      const closeDokBtn = document.getElementById('closeEditDokModal');
      const cancelDokBtn = document.getElementById('cancelEditDokModal');
      if (closeDokBtn) closeDokBtn.addEventListener('click', function () { window.toggleAppModal(dokModal, false); });
      if (cancelDokBtn) cancelDokBtn.addEventListener('click', function () { window.toggleAppModal(dokModal, false); });
      document.querySelectorAll('.btn-edit-dok').forEach(function (btn) {
        btn.addEventListener('click', function () {
          document.getElementById('editDokId').value = btn.getAttribute('data-id') || '0';
          document.getElementById('editDokTa').value = btn.getAttribute('data-ta') || '';
          document.getElementById('editDokNomor').value = btn.getAttribute('data-nomor') || '';
          document.getElementById('editDokTgl').value = btn.getAttribute('data-tgl') || '';
          window.toggleAppModal(dokModal, true);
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