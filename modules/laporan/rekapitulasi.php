<?php
/**
 * Modul Laporan & Rekapitulasi Terpadu SIMAK-PIK
 * Menampilkan 3 laporan analitik berbasis JOIN multi-tabel & agregasi SQL (COUNT, SUM, AVG, GROUP BY):
 * 1. Sebaran & Kinerja P3K per Sekolah Mitra
 * 2. Rekapitulasi Anggaran Delegasi & Prestasi
 * 3. Audit Poin & Kelayakan SKPI Mahasiswa (ambang batas minimal 60 poin)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_check.php';
require_role(['dosen', 'admin_prodi']);

$page_title = 'Laporan & Rekapitulasi';
$page_subtitle = 'Analitik sebaran kinerja P3K, anggaran delegasi & prestasi, serta audit kelayakan SKPI';
$active_menu = 'laporan_terpadu';

$userRole = (string) ($activeUser['role'] ?? 'dosen');
$isAdmin = ($userRole === 'admin_prodi');
$selfUrl = app_base_url('modules/laporan/rekapitulasi.php');
$skpiThreshold = 60;

$filterTaId = (int) ($_GET['id_tahun_akademik'] ?? 0);
$filterAngkatan = (int) ($_GET['angkatan'] ?? 0);

$tahunList = [];
$angkatanList = [];
$selectedTa = null;
$taDateStart = null;
$taDateEnd = null;

$laporanP3k = [];
$laporanPrestasi = [];
$laporanSkpi = [];

try {
    // 1. Data Filter: Tahun Akademik
    $stmt = mysqli_prepare(
        $conn,
        'SELECT id_tahun_akademik, tahun_ajaran, semester, status_aktif
         FROM tahun_akademik
         ORDER BY id_tahun_akademik DESC'
    );
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $tahunList[] = $r;
        if ($filterTaId > 0 && (int) $r['id_tahun_akademik'] === $filterTaId) {
            $selectedTa = $r;
        }
    }
    mysqli_stmt_close($stmt);

    if ($filterTaId > 0 && $selectedTa === null) {
        $filterTaId = 0;
    }

    if ($selectedTa !== null) {
        $parts = explode('/', (string) $selectedTa['tahun_ajaran']);
        $yearStart = (int) ($parts[0] ?? date('Y'));
        $yearEnd = (int) ($parts[1] ?? ($yearStart + 1));
        if ((string) $selectedTa['semester'] === 'Ganjil') {
            $taDateStart = sprintf('%04d-07-01', $yearStart);
            $taDateEnd = sprintf('%04d-12-31', $yearStart);
        } else {
            $taDateStart = sprintf('%04d-01-01', $yearEnd);
            $taDateEnd = sprintf('%04d-06-30', $yearEnd);
        }
    }

    // 2. Data Filter: Angkatan Mahasiswa
    $stmt = mysqli_prepare($conn, 'SELECT DISTINCT angkatan FROM mahasiswa ORDER BY angkatan DESC');
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $angkatanList[] = (int) $r['angkatan'];
    }
    mysqli_stmt_close($stmt);

    if ($filterAngkatan > 0 && !in_array($filterAngkatan, $angkatanList, true)) {
        $filterAngkatan = 0;
    }

    // =========================================================================
    // LAPORAN 1: SEBARAN & KINERJA P3K PER SEKOLAH MITRA
    // Multi-table JOIN + COUNT + SUM + AVG + GROUP BY
    // =========================================================================
    $p3kFilterClauses = [];
    $p3kTypes = '';
    $p3kParams = [];

    if ($filterTaId > 0) {
        $p3kFilterClauses[] = 'pr.id_tahun_akademik = ?';
        $p3kTypes .= 'i';
        $p3kParams[] = $filterTaId;
    }
    if ($filterAngkatan > 0) {
        $p3kFilterClauses[] = 'm.angkatan = ?';
        $p3kTypes .= 'i';
        $p3kParams[] = $filterAngkatan;
    }
    $p3kWhereSql = empty($p3kFilterClauses) ? '' : ('WHERE ' . implode(' AND ', $p3kFilterClauses));

    $sqlLap1 = "
        SELECT
            s.id_sekolah,
            s.nama_sekolah,
            s.alamat_sekolah,
            s.kuota,
            COALESCE(pb.dosen_pembina, '-') AS dosen_pembina,
            COUNT(pn.id_penempatan) AS jumlah_ditempatkan,
            COALESCE(SUM(lb.logbook_valid), 0) AS total_logbook_valid,
            COALESCE(SUM(lb.jam_valid), 0) AS total_jam_valid,
            ROUND(AVG(nl.nilai_akhir), 2) AS rata_nilai_akhir,
            COUNT(nl.nilai_akhir) AS jumlah_ternilai
        FROM sekolah_mitra s
        LEFT JOIN (
            SELECT
                pb2.id_sekolah,
                GROUP_CONCAT(DISTINCT d.nama_dosen ORDER BY pb2.tahun_mulai DESC SEPARATOR '; ') AS dosen_pembina
            FROM pembinaan_sekolah pb2
            INNER JOIN dosen d ON pb2.nip = d.nip
            GROUP BY pb2.id_sekolah
        ) pb ON pb.id_sekolah = s.id_sekolah
        LEFT JOIN (
            SELECT
                pn2.id_penempatan,
                pn2.id_sekolah
            FROM penempatan_p3k pn2
            INNER JOIN pendaftaran_p3k df ON pn2.id_pendaftaran = df.id_pendaftaran
            INNER JOIN periode_p3k pr ON df.id_periode_p3k = pr.id_periode_p3k
            INNER JOIN mahasiswa m ON df.nim = m.nim
            {$p3kWhereSql}
        ) pn ON pn.id_sekolah = s.id_sekolah
        LEFT JOIN (
            SELECT
                lb2.id_penempatan,
                COUNT(*) AS logbook_valid,
                COALESCE(SUM(lb2.jam_mengajar), 0) AS jam_valid
            FROM logbook_p3k lb2
            WHERE lb2.status_validasi = 'Disetujui'
            GROUP BY lb2.id_penempatan
        ) lb ON lb.id_penempatan = pn.id_penempatan
        LEFT JOIN (
            SELECT
                np.id_penempatan,
                ROUND(SUM(np.skor_nilai * kn.bobot_persen / 100), 2) AS nilai_akhir
            FROM nilai_p3k np
            INNER JOIN komponen_nilai_p3k kn ON np.id_komponen = kn.id_komponen
            GROUP BY np.id_penempatan
        ) nl ON nl.id_penempatan = pn.id_penempatan
        GROUP BY s.id_sekolah, s.nama_sekolah, s.alamat_sekolah, s.kuota, pb.dosen_pembina
        ORDER BY jumlah_ditempatkan DESC, s.nama_sekolah ASC
    ";

    $stmt = mysqli_prepare($conn, $sqlLap1);
    if ($p3kTypes !== '') {
        mysqli_stmt_bind_param($stmt, $p3kTypes, ...$p3kParams);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $laporanP3k[] = $r;
    }
    mysqli_stmt_close($stmt);

    // =========================================================================
    // LAPORAN 2: REKAPITULASI ANGGARAN DELEGASI & PRESTASI
    // Multi-table JOIN + COUNT + SUM + GROUP BY tingkat_instansi
    // =========================================================================
    $presJoinConditions = [];
    $presTypes = '';
    $presParams = [];

    if ($taDateStart !== null && $taDateEnd !== null) {
        $presJoinConditions[] = 'km.tgl_pelaksanaan BETWEEN ? AND ?';
        $presTypes .= 'ss';
        $presParams[] = $taDateStart;
        $presParams[] = $taDateEnd;
    }
    if ($filterAngkatan > 0) {
        $presJoinConditions[] = 'EXISTS (
            SELECT 1
            FROM anggota_tim_lomba atl
            INNER JOIN mahasiswa m ON atl.nim = m.nim
            WHERE atl.id_tim = tl.id_tim AND m.angkatan = ?
        )';
        $presTypes .= 'i';
        $presParams[] = $filterAngkatan;
    }
    $presWhereSql = empty($presJoinConditions) ? '' : ('WHERE ' . implode(' AND ', $presJoinConditions));

    $sqlLap2 = "
        SELECT
            pl.tingkat_instansi,
            COUNT(DISTINCT tim_data.id_tim) AS jumlah_tim,
            COALESCE(SUM(tim_data.sum_diajukan), 0) AS total_diajukan,
            COALESCE(SUM(tim_data.sum_dicairkan), 0) AS total_dicairkan,
            COALESCE(SUM(tim_data.sum_realisasi), 0) AS total_realisasi,
            COALESCE(SUM(tim_data.jml_prestasi), 0) AS jumlah_prestasi
        FROM penyelenggara_lomba pl
        LEFT JOIN (
            SELECT
                km.id_penyelenggara,
                tl.id_tim,
                COALESCE(da.sum_diajukan, 0) AS sum_diajukan,
                COALESCE(da.sum_dicairkan, 0) AS sum_dicairkan,
                COALESCE(da.sum_realisasi, 0) AS sum_realisasi,
                COALESCE(pa.jml_prestasi, 0) AS jml_prestasi
            FROM tim_lomba tl
            INNER JOIN kategori_lomba kl ON tl.id_kategori_lomba = kl.id_kategori_lomba
            INNER JOIN kompetisi km ON kl.id_kompetisi = km.id_kompetisi
            LEFT JOIN (
                SELECT
                    pd.id_tim,
                    COALESCE(SUM(COALESCE(ra_sum.total_item, pd.total_dana)), 0) AS sum_diajukan,
                    COALESCE(SUM(pd.dana_cair), 0) AS sum_dicairkan,
                    COALESCE(SUM(lpj.total_realisasi), 0) AS sum_realisasi
                FROM pengajuan_dana pd
                LEFT JOIN (
                    SELECT id_pengajuan_dana, SUM(nominal_biaya) AS total_item
                    FROM rincian_anggaran
                    GROUP BY id_pengajuan_dana
                ) ra_sum ON ra_sum.id_pengajuan_dana = pd.id_pengajuan_dana
                LEFT JOIN lpj_delegasi lpj ON lpj.id_pengajuan_dana = pd.id_pengajuan_dana
                GROUP BY pd.id_tim
            ) da ON da.id_tim = tl.id_tim
            LEFT JOIN (
                SELECT
                    p.id_tim,
                    COUNT(*) AS jml_prestasi
                FROM prestasi p
                GROUP BY p.id_tim
            ) pa ON pa.id_tim = tl.id_tim
            {$presWhereSql}
        ) tim_data ON tim_data.id_penyelenggara = pl.id_penyelenggara
        GROUP BY pl.tingkat_instansi
        ORDER BY FIELD(pl.tingkat_instansi, 'Internasional', 'Nasional', 'Regional', 'Universitas')
    ";

    $stmt = mysqli_prepare($conn, $sqlLap2);
    if ($presTypes !== '') {
        mysqli_stmt_bind_param($stmt, $presTypes, ...$presParams);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $laporanPrestasi[] = $r;
    }
    mysqli_stmt_close($stmt);

    // =========================================================================
    // LAPORAN 3: AUDIT POIN & KELAYAKAN SKPI MAHASISWA
    // Multi-table JOIN + SUM + GROUP BY + Kelayakan minimal 60 poin + Nomor SKPI
    // =========================================================================
    $skpiTypes = '';
    $skpiParams = [];
    $dokWhereSql = '';
    $mhsWhereSql = '';

    if ($filterTaId > 0) {
        $dokWhereSql = 'WHERE ds.id_tahun_akademik = ?';
        $skpiTypes .= 'i';
        $skpiParams[] = $filterTaId;
    }
    if ($filterAngkatan > 0) {
        $mhsWhereSql = 'WHERE m.angkatan = ?';
        $skpiTypes .= 'i';
        $skpiParams[] = $filterAngkatan;
    }

    $sqlLap3 = "
        SELECT
            m.nim,
            m.nama_mahasiswa,
            m.angkatan,
            COALESCE(org.poin_org, 0) AS poin_organisasi,
            COALESCE(pan.poin_pan, 0) AS poin_kepanitiaan,
            COALESCE(klm.poin_klaim, 0) AS poin_klaim_valid,
            (COALESCE(org.poin_org, 0) + COALESCE(pan.poin_pan, 0) + COALESCE(klm.poin_klaim, 0)) AS total_poin_skpi,
            dok.nomor_skpi,
            dok.tgl_terbit_terakhir
        FROM mahasiswa m
        LEFT JOIN (
            SELECT ko.nim, COALESCE(SUM(jo.bobot_poin_jabatan), 0) AS poin_org
            FROM keanggotaan_organisasi ko
            INNER JOIN jabatan_organisasi jo ON ko.id_jabatan = jo.id_jabatan
            GROUP BY ko.nim
        ) org ON org.nim = m.nim
        LEFT JOIN (
            SELECT km.nim, COALESCE(SUM(pp.bobot_poin_peran), 0) AS poin_pan
            FROM kepanitiaan_mahasiswa km
            INNER JOIN peran_panitia pp ON km.id_peran = pp.id_peran
            GROUP BY km.nim
        ) pan ON pan.nim = m.nim
        LEFT JOIN (
            SELECT ks.nim, COALESCE(SUM(ks.poin_diklaim), 0) AS poin_klaim
            FROM klaim_skpi ks
            WHERE ks.status_validasi = 'Disetujui'
            GROUP BY ks.nim
        ) klm ON klm.nim = m.nim
        LEFT JOIN (
            SELECT
                ds.nim,
                GROUP_CONCAT(ds.nomor_skpi ORDER BY ds.tgl_terbit DESC, ds.id_dokumen_skpi DESC SEPARATOR ', ') AS nomor_skpi,
                MAX(ds.tgl_terbit) AS tgl_terbit_terakhir
            FROM dokumen_skpi ds
            {$dokWhereSql}
            GROUP BY ds.nim
        ) dok ON dok.nim = m.nim
        {$mhsWhereSql}
        ORDER BY total_poin_skpi DESC, m.angkatan ASC, m.nim ASC
    ";

    $stmt = mysqli_prepare($conn, $sqlLap3);
    if ($skpiTypes !== '') {
        mysqli_stmt_bind_param($stmt, $skpiTypes, ...$skpiParams);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $laporanSkpi[] = $r;
    }
    mysqli_stmt_close($stmt);
} catch (mysqli_sql_exception $e) {
    error_log('Gagal memuat laporan rekapitulasi SIMAK-PIK: ' . $e->getMessage());
    set_flash('error', 'Terjadi kesalahan basis data saat memuat laporan rekapitulasi.');
}

// Ringkasan KPI Agregat Lintas 3 Laporan
$sumP3kPlaced = 0;
$sumP3kKuota = 0;
$sumP3kLogbook = 0;
$sumNilaiWeighted = 0.0;
$sumNilaiCount = 0;

foreach ($laporanP3k as $row) {
    $sumP3kPlaced += (int) $row['jumlah_ditempatkan'];
    $sumP3kKuota += (int) $row['kuota'];
    $sumP3kLogbook += (int) $row['total_logbook_valid'];
    $cntNilai = (int) $row['jumlah_ternilai'];
    if ($cntNilai > 0 && $row['rata_nilai_akhir'] !== null) {
        $sumNilaiWeighted += ((float) $row['rata_nilai_akhir'] * $cntNilai);
        $sumNilaiCount += $cntNilai;
    }
}
$avgNilaiGlobal = $sumNilaiCount > 0 ? ($sumNilaiWeighted / $sumNilaiCount) : 0.0;

$sumTim = 0;
$sumDiajukan = 0.0;
$sumDicairkan = 0.0;
$sumRealisasi = 0.0;
$sumPrestasi = 0;

foreach ($laporanPrestasi as $row) {
    $sumTim += (int) $row['jumlah_tim'];
    $sumDiajukan += (float) $row['total_diajukan'];
    $sumDicairkan += (float) $row['total_dicairkan'];
    $sumRealisasi += (float) $row['total_realisasi'];
    $sumPrestasi += (int) $row['jumlah_prestasi'];
}

$totalMhsSkpi = count($laporanSkpi);
$memenuhiSkpiCount = 0;
$terbitSkpiCount = 0;

foreach ($laporanSkpi as $row) {
    if ((int) $row['total_poin_skpi'] >= $skpiThreshold) {
        $memenuhiSkpiCount++;
    }
    if (!empty($row['nomor_skpi'])) {
        $terbitSkpiCount++;
    }
}

$filterTaLabel = $selectedTa !== null
    ? ($selectedTa['tahun_ajaran'] . ' (' . $selectedTa['semester'] . ')')
    : 'Semua Tahun Akademik';
$filterAngkatanLabel = $filterAngkatan > 0 ? ('Angkatan ' . $filterAngkatan) : 'Semua Angkatan';

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
  @media print {
    #appSidebar, #sidebarBackdrop, header, footer, .no-print { display: none !important; }
    .lg\:pl-64, .lg\:pl-72 { padding-left: 0 !important; }
    main { padding: 0 !important; max-width: 100% !important; }
    body { background: #ffffff !important; color: #0f172a !important; }
    .print-card { border: 1px solid #cbd5e1 !important; box-shadow: none !important; break-inside: avoid; }
    .print-table th, .print-table td { padding: 6px 8px !important; font-size: 11px !important; }
  }
</style>

<div class="space-y-7 pb-6">
  <!-- Kop Laporan Khusus Mode Cetak -->
  <section class="hidden print:block border-b-2 border-[#800000] pb-4 mb-6">
    <div class="flex items-start justify-between gap-4">
      <div>
        <p class="text-[11px] font-bold uppercase tracking-widest text-[#800000]">Program Studi Pendidikan Ilmu Komputer &bull; FPMIPA UPI</p>
        <h2 class="text-xl font-extrabold text-slate-900 mt-0.5">LAPORAN REKAPITULASI TERPADU SIMAK-PIK</h2>
        <p class="text-xs text-slate-600 mt-1">
          Filter Tahun Akademik: <strong><?= e($filterTaLabel) ?></strong> &bull;
          Filter Mahasiswa: <strong><?= e($filterAngkatanLabel) ?></strong>
        </p>
      </div>
      <div class="text-right text-xs text-slate-600">
        <p>Dicetak pada: <strong><?= e(date('d/m/Y H:i')) ?></strong></p>
        <p>Oleh: <strong><?= e((string) ($activeUser['nama_lengkap'] ?? $activeUser['username'] ?? '-')) ?></strong></p>
      </div>
    </div>
  </section>

  <!-- Bar Filter & Tombol Cetak -->
  <section class="no-print bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-6">
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4">
      <form method="GET" action="<?= e($selfUrl) ?>" class="grid grid-cols-1 sm:grid-cols-12 gap-3.5 flex-1 items-end">
        <div class="sm:col-span-5">
          <label for="filterTa" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">
            Filter Tahun Akademik
          </label>
          <select id="filterTa" name="id_tahun_akademik"
                  class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
            <option value="0">Semua Tahun Akademik</option>
            <?php foreach ($tahunList as $ta): ?>
              <?php $taId = (int) $ta['id_tahun_akademik']; ?>
              <option value="<?= e((string) $taId) ?>" <?= ($filterTaId === $taId) ? 'selected' : '' ?>>
                <?= e($ta['tahun_ajaran'] . ' — ' . $ta['semester'] . ((int) $ta['status_aktif'] === 1 ? ' (Aktif)' : '')) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="sm:col-span-4">
          <label for="filterAngkatan" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">
            Filter Angkatan Mahasiswa
          </label>
          <select id="filterAngkatan" name="angkatan"
                  class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
            <option value="0">Semua Angkatan</option>
            <?php foreach ($angkatanList as $angk): ?>
              <option value="<?= e((string) $angk) ?>" <?= ($filterAngkatan === $angk) ? 'selected' : '' ?>>
                Angkatan <?= e((string) $angk) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="sm:col-span-3 flex items-center gap-2">
          <button type="submit"
                  class="flex-1 px-4 py-2.5 rounded-xl bg-[#800000] hover:bg-[#660000] text-white text-sm font-bold shadow-sm transition-colors">
            Terapkan
          </button>
          <?php if ($filterTaId > 0 || $filterAngkatan > 0): ?>
            <a href="<?= e($selfUrl) ?>"
               class="px-3.5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-semibold border border-slate-200 transition-colors">
              Reset
            </a>
          <?php endif; ?>
        </div>
      </form>

      <div class="flex flex-wrap items-center gap-2.5 shrink-0">
        <button type="button" onclick="window.print()"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-bold shadow-sm transition-colors">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
          </svg>
          <span>Cetak Laporan</span>
        </button>
      </div>
    </div>

    <!-- Navigasi Cepat Antar Laporan + Info Filter Aktif -->
    <div class="mt-5 pt-4 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs">
      <div class="flex flex-wrap items-center gap-2">
        <span class="text-slate-500 font-medium">Filter aktif:</span>
        <span class="px-2.5 py-1 rounded-full bg-red-50 text-[#800000] border border-red-200 font-bold">
          <?= e($filterTaLabel) ?>
        </span>
        <span class="px-2.5 py-1 rounded-full bg-amber-50 text-amber-800 border border-amber-200 font-bold">
          <?= e($filterAngkatanLabel) ?>
        </span>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <a href="#laporan-p3k" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-red-50 text-slate-700 hover:text-[#800000] font-bold transition-colors">1. Sebaran P3K</a>
        <a href="#laporan-prestasi" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-red-50 text-slate-700 hover:text-[#800000] font-bold transition-colors">2. Anggaran &amp; Prestasi</a>
        <a href="#laporan-skpi" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-red-50 text-slate-700 hover:text-[#800000] font-bold transition-colors">3. Audit SKPI</a>
      </div>
    </div>
  </section>

  <!-- 4 Kartu Ringkasan Eksekutif -->
  <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-6">
    <div class="print-card bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-6">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Penempatan P3K vs Kuota</p>
      <p class="text-2xl font-extrabold text-[#800000] mt-2">
        <?= e((string) $sumP3kPlaced) ?>
        <span class="text-sm font-semibold text-slate-400">/ <?= e((string) $sumP3kKuota) ?> Kuota</span>
      </p>
      <p class="text-xs text-slate-500 mt-2.5">
        <?= e((string) $sumP3kLogbook) ?> logbook valid &bull; Rata-rata nilai:
        <strong class="text-slate-700"><?= $sumNilaiCount > 0 ? e(number_format($avgNilaiGlobal, 2)) : '-' ?></strong>
      </p>
    </div>

    <div class="print-card bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-6">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Dana Delegasi Dicairkan</p>
      <p class="text-2xl font-extrabold text-slate-900 mt-2"><?= e(format_rupiah($sumDicairkan)) ?></p>
      <p class="text-xs text-slate-500 mt-2.5">
        Diajukan: <strong class="text-slate-700"><?= e(format_rupiah($sumDiajukan)) ?></strong>
      </p>
    </div>

    <div class="print-card bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-6">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Realisasi LPJ &amp; Prestasi</p>
      <p class="text-2xl font-extrabold text-amber-600 mt-2">
        <?= e((string) $sumPrestasi) ?> <span class="text-sm font-semibold text-slate-500">Prestasi</span>
      </p>
      <p class="text-xs text-slate-500 mt-2.5">
        <?= e((string) $sumTim) ?> tim &bull; LPJ: <strong class="text-slate-800"><?= e(format_rupiah($sumRealisasi)) ?></strong>
      </p>
    </div>

    <div class="print-card bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-6">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Kelayakan Lulus SKPI</p>
      <p class="text-2xl font-extrabold text-emerald-700 mt-2">
        <?= e((string) $memenuhiSkpiCount) ?>
        <span class="text-sm font-semibold text-slate-400">/ <?= e((string) $totalMhsSkpi) ?> Mhs</span>
      </p>
      <p class="text-xs text-slate-500 mt-2.5">
        Ambang &ge; <?= e((string) $skpiThreshold) ?> poin &bull; Terbit dokumen: <strong class="text-slate-700"><?= e((string) $terbitSkpiCount) ?></strong>
      </p>
    </div>
  </section>

  <!-- ======================================================================= -->
  <!-- LAPORAN 1: SEBARAN & KINERJA P3K PER SEKOLAH MITRA                      -->
  <!-- ======================================================================= -->
  <section id="laporan-p3k" class="print-card bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] overflow-hidden">
    <div class="p-6 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
      <div>
        <div class="flex items-center gap-2.5">
          <span class="px-2.5 py-0.5 rounded-md bg-[#800000] text-white text-[10px] font-bold uppercase tracking-wider">Laporan 1</span>
          <h3 class="text-base font-extrabold text-slate-900">Sebaran &amp; Kinerja P3K per Sekolah Mitra</h3>
        </div>
        <p class="text-xs text-slate-500 mt-1">
          Rekapitulasi jumlah mahasiswa ditempatkan terhadap kuota sekolah, dosen pembina, logbook tervalidasi, dan rata-rata nilai akhir berbobot.
        </p>
      </div>
      <span class="text-xs font-bold text-slate-600 bg-slate-100 px-3 py-1 rounded-full shrink-0"><?= e((string) count($laporanP3k)) ?> Sekolah Mitra</span>
    </div>

    <div class="overflow-x-auto">
      <table class="print-table w-full text-left border-collapse">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="py-3.5 px-5">Sekolah Mitra</th>
            <th class="py-3.5 px-4">Dosen Pembina</th>
            <th class="py-3.5 px-4 text-center">Ditempatkan / Kuota</th>
            <th class="py-3.5 px-4 text-center">Logbook Tervalidasi</th>
            <th class="py-3.5 px-5 text-center">Rata-rata Nilai Akhir</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 text-sm">
          <?php if (empty($laporanP3k)): ?>
            <tr>
              <td colspan="5" class="py-8 px-4 text-center text-slate-500">Belum ada data sekolah mitra yang tercatat.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($laporanP3k as $row): ?>
              <?php
              $placed = (int) $row['jumlah_ditempatkan'];
              $kuota = (int) $row['kuota'];
              $ratio = $kuota > 0 ? min(100, (int) round(($placed / $kuota) * 100)) : 0;
              $avgScore = $row['rata_nilai_akhir'] !== null ? (float) $row['rata_nilai_akhir'] : null;
              ?>
              <tr class="hover:bg-slate-50/80 transition-colors">
                <td class="py-4 px-5">
                  <p class="font-bold text-slate-900"><?= e((string) $row['nama_sekolah']) ?></p>
                  <p class="text-xs text-slate-500 mt-0.5"><?= e((string) $row['alamat_sekolah']) ?></p>
                </td>
                <td class="py-4 px-4 text-slate-700 text-xs sm:text-sm">
                  <?= e((string) $row['dosen_pembina']) ?>
                </td>
                <td class="py-4 px-4 text-center">
                  <div class="inline-flex flex-col items-center min-w-[100px]">
                    <span class="font-bold text-slate-800">
                      <span class="text-[#800000]"><?= e((string) $placed) ?></span>
                      <span class="text-slate-400 font-medium">/ <?= e((string) $kuota) ?> Mhs</span>
                    </span>
                    <div class="no-print w-24 h-1.5 bg-slate-100 rounded-full overflow-hidden mt-1.5">
                      <div class="h-full <?= $placed > $kuota ? 'bg-amber-500' : 'bg-[#800000]' ?>" style="width: <?= e((string) $ratio) ?>%"></div>
                    </div>
                  </div>
                </td>
                <td class="py-4 px-4 text-center whitespace-nowrap">
                  <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-bold bg-red-50 text-[#800000] border border-red-200">
                    <?= e((string) $row['total_logbook_valid']) ?> Entri
                  </span>
                  <p class="text-[11px] text-slate-500 mt-1"><?= e(number_format((float) $row['total_jam_valid'], 1)) ?> JP</p>
                </td>
                <td class="py-4 px-5 text-center whitespace-nowrap">
                  <?php if ($avgScore !== null): ?>
                    <span class="text-base font-extrabold text-emerald-700"><?= e(number_format($avgScore, 2)) ?></span>
                    <p class="text-[11px] text-slate-500"><?= e((string) $row['jumlah_ternilai']) ?> mhs dinilai</p>
                  <?php else: ?>
                    <span class="text-xs italic text-slate-400">Belum dinilai</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
        <?php if (!empty($laporanP3k)): ?>
          <tfoot>
            <tr class="bg-slate-50 border-t-2 border-slate-200 text-xs font-extrabold text-slate-800">
              <td colspan="2" class="py-3.5 px-5 uppercase tracking-wider">Total Keseluruhan</td>
              <td class="py-3.5 px-4 text-center text-[#800000]"><?= e((string) $sumP3kPlaced) ?> / <?= e((string) $sumP3kKuota) ?> Mhs</td>
              <td class="py-3.5 px-4 text-center text-[#800000]"><?= e((string) $sumP3kLogbook) ?> Entri Valid</td>
              <td class="py-3.5 px-5 text-center text-emerald-700">
                <?= $sumNilaiCount > 0 ? e(number_format($avgNilaiGlobal, 2)) : '-' ?>
              </td>
            </tr>
          </tfoot>
        <?php endif; ?>
      </table>
    </div>
  </section>

  <!-- ======================================================================= -->
  <!-- LAPORAN 2: REKAPITULASI ANGGARAN DELEGASI & PRESTASI                    -->
  <!-- ======================================================================= -->
  <section id="laporan-prestasi" class="print-card bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] overflow-hidden">
    <div class="p-6 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
      <div>
        <div class="flex items-center gap-2.5">
          <span class="px-2.5 py-0.5 rounded-md bg-amber-500 text-red-950 text-[10px] font-extrabold uppercase tracking-wider">Laporan 2</span>
          <h3 class="text-base font-extrabold text-slate-900">Rekapitulasi Anggaran Delegasi &amp; Prestasi</h3>
        </div>
        <p class="text-xs text-slate-500 mt-1">
          Agregasi jumlah tim delegasi, dana diajukan vs dicairkan, realisasi LPJ, serta capaian prestasi berdasarkan tingkat kompetisi.
        </p>
      </div>
      <span class="text-xs font-bold text-slate-600 bg-slate-100 px-3 py-1 rounded-full shrink-0"><?= e((string) $sumTim) ?> Tim Delegasi</span>
    </div>

    <div class="overflow-x-auto">
      <table class="print-table w-full text-left border-collapse">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="py-3.5 px-5">Tingkat Kompetisi</th>
            <th class="py-3.5 px-4 text-center">Jumlah Tim Delegasi</th>
            <th class="py-3.5 px-4 text-right">Dana Diajukan</th>
            <th class="py-3.5 px-4 text-right">Dana Dicairkan</th>
            <th class="py-3.5 px-4 text-right">Realisasi LPJ</th>
            <th class="py-3.5 px-5 text-center">Prestasi Diraih</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 text-sm">
          <?php if (empty($laporanPrestasi)): ?>
            <tr>
              <td colspan="6" class="py-8 px-4 text-center text-slate-500">Belum ada data kompetisi dan pengajuan anggaran delegasi.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($laporanPrestasi as $row): ?>
              <?php
              $tingkat = (string) $row['tingkat_instansi'];
              $diajukan = (float) $row['total_diajukan'];
              $dicairkan = (float) $row['total_dicairkan'];
              $realisasi = (float) $row['total_realisasi'];
              $serapan = $dicairkan > 0 ? min(100, round(($realisasi / $dicairkan) * 100, 1)) : 0.0;
              ?>
              <tr class="hover:bg-slate-50/80 transition-colors">
                <td class="py-4 px-5 whitespace-nowrap">
                  <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-bold <?= $tingkat === 'Internasional' ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-red-50 text-[#800000] border border-red-200' ?>">
                    <?= e($tingkat) ?>
                  </span>
                </td>
                <td class="py-4 px-4 text-center font-bold text-slate-800">
                  <?= e((string) $row['jumlah_tim']) ?> Tim
                </td>
                <td class="py-4 px-4 text-right font-medium text-slate-700 whitespace-nowrap">
                  <?= e(format_rupiah($diajukan)) ?>
                </td>
                <td class="py-4 px-4 text-right font-bold text-[#800000] whitespace-nowrap">
                  <?= e(format_rupiah($dicairkan)) ?>
                </td>
                <td class="py-4 px-4 text-right whitespace-nowrap">
                  <p class="font-bold text-slate-800"><?= e(format_rupiah($realisasi)) ?></p>
                  <?php if ($dicairkan > 0): ?>
                    <p class="text-[11px] text-slate-500">Serapan <?= e(number_format($serapan, 1)) ?>%</p>
                  <?php endif; ?>
                </td>
                <td class="py-4 px-5 text-center whitespace-nowrap">
                  <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold bg-amber-50 text-amber-800 border border-amber-200">
                    <?= e((string) $row['jumlah_prestasi']) ?> Capaian
                  </span>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
        <?php if (!empty($laporanPrestasi)): ?>
          <tfoot>
            <tr class="bg-slate-50 border-t-2 border-slate-200 text-xs font-extrabold text-slate-800">
              <td class="py-3.5 px-5 uppercase tracking-wider">Total Anggaran &amp; Prestasi</td>
              <td class="py-3.5 px-4 text-center"><?= e((string) $sumTim) ?> Tim</td>
              <td class="py-3.5 px-4 text-right"><?= e(format_rupiah($sumDiajukan)) ?></td>
              <td class="py-3.5 px-4 text-right text-[#800000]"><?= e(format_rupiah($sumDicairkan)) ?></td>
              <td class="py-3.5 px-4 text-right text-slate-800"><?= e(format_rupiah($sumRealisasi)) ?></td>
              <td class="py-3.5 px-5 text-center text-amber-700"><?= e((string) $sumPrestasi) ?> Capaian</td>
            </tr>
          </tfoot>
        <?php endif; ?>
      </table>
    </div>
  </section>

  <!-- ======================================================================= -->
  <!-- LAPORAN 3: AUDIT POIN & KELAYAKAN SKPI MAHASISWA                        -->
  <!-- ======================================================================= -->
  <section id="laporan-skpi" class="print-card bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] overflow-hidden">
    <div class="p-6 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
      <div>
        <div class="flex items-center gap-2.5">
          <span class="px-2.5 py-0.5 rounded-md bg-[#800000] text-white text-[10px] font-bold uppercase tracking-wider">Laporan 3</span>
          <h3 class="text-base font-extrabold text-slate-900">Audit Poin &amp; Kelayakan SKPI Mahasiswa</h3>
        </div>
        <p class="text-xs text-slate-500 mt-1">
          Akumulasi poin keanggotaan organisasi, kepanitiaan kegiatan, dan klaim SKPI tervalidasi (syarat kelayakan minimal <?= e((string) $skpiThreshold) ?> poin).
        </p>
      </div>

      <div class="no-print flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
        <input type="text" id="skpiAuditSearch" placeholder="Cari NIM, nama, nomor SKPI..."
               class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
        <select id="skpiAuditStatusFilter"
                class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="">Semua Kelayakan</option>
          <option value="Memenuhi">Memenuhi (&ge; 60)</option>
          <option value="Belum Memenuhi">Belum Memenuhi (&lt; 60)</option>
        </select>
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="print-table w-full text-left border-collapse" id="skpiAuditTable">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="py-3.5 px-5">NIM &amp; Mahasiswa</th>
            <th class="py-3.5 px-4 text-center">Poin Organisasi</th>
            <th class="py-3.5 px-4 text-center">Poin Kepanitiaan</th>
            <th class="py-3.5 px-4 text-center">Klaim SKPI Valid</th>
            <th class="py-3.5 px-4 text-center">Total Poin</th>
            <th class="py-3.5 px-4 text-center">Status Kelayakan</th>
            <th class="py-3.5 px-5">Nomor Dokumen SKPI</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 text-sm">
          <?php if (empty($laporanSkpi)): ?>
            <tr>
              <td colspan="7" class="py-8 px-4 text-center text-slate-500">Belum ada data mahasiswa untuk audit SKPI.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($laporanSkpi as $row): ?>
              <?php
              $totalPoin = (int) $row['total_poin_skpi'];
              $statusKelayakan = ($totalPoin >= $skpiThreshold) ? 'Memenuhi' : 'Belum Memenuhi';
              $nomorSkpi = trim((string) ($row['nomor_skpi'] ?? ''));
              $hasDoc = ($nomorSkpi !== '');
              ?>
              <tr class="hover:bg-slate-50/80 transition-colors skpi-audit-row" data-kelayakan="<?= e($statusKelayakan) ?>">
                <td class="py-4 px-5">
                  <p class="font-bold text-slate-900"><?= e((string) $row['nama_mahasiswa']) ?></p>
                  <p class="text-xs text-slate-500 mt-0.5">NIM: <?= e((string) $row['nim']) ?> &bull; Angk. <?= e((string) $row['angkatan']) ?></p>
                </td>
                <td class="py-4 px-4 text-center font-medium text-slate-700">
                  <?= e((string) $row['poin_organisasi']) ?>
                </td>
                <td class="py-4 px-4 text-center font-medium text-slate-700">
                  <?= e((string) $row['poin_kepanitiaan']) ?>
                </td>
                <td class="py-4 px-4 text-center font-medium text-slate-700">
                  <?= e((string) $row['poin_klaim_valid']) ?>
                </td>
                <td class="py-4 px-4 text-center">
                  <span class="text-base font-extrabold <?= $totalPoin >= $skpiThreshold ? 'text-emerald-700' : 'text-amber-600' ?>">
                    <?= e((string) $totalPoin) ?>
                  </span>
                </td>
                <td class="py-4 px-4 text-center whitespace-nowrap">
                  <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border <?= e(status_badge_class($statusKelayakan)) ?>">
                    <?= e($statusKelayakan) ?>
                  </span>
                </td>
                <td class="py-4 px-5">
                  <?php if ($hasDoc): ?>
                    <p class="font-mono text-xs font-bold text-[#800000]"><?= e($nomorSkpi) ?></p>
                    <p class="text-[11px] text-slate-500 mt-0.5">Terbit: <?= e((string) ($row['tgl_terbit_terakhir'] ?? '-')) ?></p>
                    <?php if ($isAdmin): ?>
                      <a href="<?= e(app_base_url('modules/skpi/dokumen_skpi.php?print_nim=' . rawurlencode((string) $row['nim']))) ?>"
                         class="no-print inline-block mt-1 text-[11px] font-bold text-[#800000] hover:underline">
                        Lihat Transkrip &rarr;
                      </a>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold border <?= e(status_badge_class('Belum Terbit')) ?>">
                      Belum Terbit
                    </span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <!-- Blok Tanda Tangan Khusus Mode Cetak -->
  <section class="hidden print:flex justify-end mt-8 pt-4 text-xs text-slate-700">
    <div class="text-center w-64">
      <p>Bandung, <?= e(date('d F Y')) ?></p>
      <p class="font-bold text-slate-800 mt-1">Ketua Program Studi Pendidikan Ilmu Komputer</p>
      <div class="h-14"></div>
      <p class="font-bold text-slate-800 border-t border-slate-400 pt-1">Dr. Ahmad Fauzi, M.Kom.</p>
      <p class="text-slate-500">NIP. 197904122005011001</p>
    </div>
  </section>
</div>

<script>
  (function () {
    const searchInput = document.getElementById('skpiAuditSearch');
    const statusFilter = document.getElementById('skpiAuditStatusFilter');
    const rows = document.querySelectorAll('#skpiAuditTable .skpi-audit-row');

    function filterSkpiAudit() {
      const kw = (searchInput ? searchInput.value : '').trim().toLowerCase();
      const st = statusFilter ? statusFilter.value : '';

      rows.forEach(function (row) {
        const rowSt = row.getAttribute('data-kelayakan') || '';
        const text = (row.textContent || '').toLowerCase();
        const matchStatus = !st || rowSt === st;
        const matchKeyword = !kw || text.indexOf(kw) !== -1;
        row.style.display = (matchStatus && matchKeyword) ? '' : 'none';
      });
    }

    if (searchInput) searchInput.addEventListener('input', filterSkpiAudit);
    if (statusFilter) statusFilter.addEventListener('change', filterSkpiAudit);
  })();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>