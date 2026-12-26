<?php
/**
 * Dashboard Utama SIMAK-PIK
 * Tampilan lega dengan hero banner UPI dan kartu berbayang (elevation shadow).
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth_check.php';

$page_title = 'Dashboard';
$page_subtitle = 'Ringkasan Monitoring P3K, Prestasi & Aktivitas Kemahasiswaan';
$active_menu = 'dashboard';

$userRole = (string) ($activeUser['role'] ?? 'mahasiswa');
$userRefId = (string) ($activeUser['ref_id'] ?? '');
$userName = (string) ($activeUser['nama_lengkap'] ?? $activeUser['nama'] ?? $activeUser['username'] ?? 'Pengguna');
$skpiThreshold = 60;

$stats = [
    'p3k_aktif'          => 0,
    'p3k_total'          => 0,
    'logbook_pending'    => 0,
    'logbook_valid'      => 0,
    'logbook_total'      => 0,
    'penempatan_dinilai' => 0,
    'dana_lomba_count'   => 0,
    'dana_lomba_pending' => 0,
    'dana_lomba_total'   => 0.0,
    'siap_skpi'          => 0,
    'total_mahasiswa'    => 0,
    'dokumen_skpi_terbit'=> 0,
];

$quickActions = [];
$progressData = [
    'p3k_sekolah'       => '-',
    'p3k_nilai'         => 0.0,
    'p3k_logbook_valid' => 0,
    'p3k_logbook_total' => 0,
    'skpi_org'          => 0,
    'skpi_pan'          => 0,
    'skpi_klaim'        => 0,
    'skpi_total'        => 0,
    'skpi_dokumen'      => 0,
];

try {
    $statusMenunggu = 'Menunggu';

    // 1. Statistik P3K
    $stmt = mysqli_prepare(
        $conn,
        'SELECT
            SUM(CASE WHEN ta.status_aktif = 1 THEN 1 ELSE 0 END) AS p3k_aktif,
            COUNT(*) AS p3k_total
         FROM penempatan_p3k pn
         INNER JOIN pendaftaran_p3k df ON pn.id_pendaftaran = df.id_pendaftaran
         INNER JOIN periode_p3k pr ON df.id_periode_p3k = pr.id_periode_p3k
         INNER JOIN tahun_akademik ta ON pr.id_tahun_akademik = ta.id_tahun_akademik'
    );
    mysqli_stmt_execute($stmt);
    if ($row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
        $stats['p3k_aktif'] = (int) ($row['p3k_aktif'] ?? 0);
        $stats['p3k_total'] = (int) ($row['p3k_total'] ?? 0);
    }
    mysqli_stmt_close($stmt);

    // 2. Statistik Logbook
    $stmt = mysqli_prepare(
        $conn,
        "SELECT
            COUNT(*) AS total_lb,
            SUM(CASE WHEN status_validasi = 'Disetujui' THEN 1 ELSE 0 END) AS valid_lb,
            SUM(CASE WHEN status_validasi <> 'Disetujui' THEN 1 ELSE 0 END) AS pending_lb
         FROM logbook_p3k"
    );
    mysqli_stmt_execute($stmt);
    if ($row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
        $stats['logbook_total'] = (int) ($row['total_lb'] ?? 0);
        $stats['logbook_valid'] = (int) ($row['valid_lb'] ?? 0);
        $stats['logbook_pending'] = (int) ($row['pending_lb'] ?? 0);
    }
    mysqli_stmt_close($stmt);

    // 3. Penempatan Sudah Dinilai
    $stmt = mysqli_prepare($conn, 'SELECT COUNT(DISTINCT id_penempatan) AS total FROM nilai_p3k');
    mysqli_stmt_execute($stmt);
    if ($row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
        $stats['penempatan_dinilai'] = (int) ($row['total'] ?? 0);
    }
    mysqli_stmt_close($stmt);

    // 4. Pengajuan Dana Lomba (sinkron meski trigger tidak aktif saat import)
    $stmt = mysqli_prepare(
        $conn,
        "SELECT
            COUNT(*) AS total_pengajuan,
            SUM(CASE WHEN pd.status_persetujuan = ? THEN 1 ELSE 0 END) AS menunggu,
            COALESCE(SUM(COALESCE(ra_sum.total_item, pd.total_dana)), 0) AS nominal_total
         FROM pengajuan_dana pd
         LEFT JOIN (
            SELECT id_pengajuan_dana, SUM(nominal_biaya) AS total_item
            FROM rincian_anggaran
            GROUP BY id_pengajuan_dana
         ) ra_sum ON ra_sum.id_pengajuan_dana = pd.id_pengajuan_dana"
    );
    mysqli_stmt_bind_param($stmt, 's', $statusMenunggu);
    mysqli_stmt_execute($stmt);
    if ($row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
        $stats['dana_lomba_count'] = (int) ($row['total_pengajuan'] ?? 0);
        $stats['dana_lomba_pending'] = (int) ($row['menunggu'] ?? 0);
        $stats['dana_lomba_total'] = (float) ($row['nominal_total'] ?? 0);
    }
    mysqli_stmt_close($stmt);

    // 5. Kelayakan SKPI (query langsung tanpa bergantung pada VIEW v_rekap_poin_skpi)
    $stmt = mysqli_prepare(
        $conn,
        "SELECT
            COUNT(*) AS total_mhs,
            SUM(CASE WHEN (COALESCE(org.poin_org, 0) + COALESCE(pan.poin_pan, 0) + COALESCE(klm.poin_klaim, 0)) >= ? THEN 1 ELSE 0 END) AS siap_skpi,
            SUM(CASE WHEN COALESCE(dok.jml_dok, 0) > 0 THEN 1 ELSE 0 END) AS terbit_dok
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
            SELECT ds.nim, COUNT(*) AS jml_dok
            FROM dokumen_skpi ds
            GROUP BY ds.nim
         ) dok ON dok.nim = m.nim"
    );
    mysqli_stmt_bind_param($stmt, 'i', $skpiThreshold);
    mysqli_stmt_execute($stmt);
    if ($row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
        $stats['total_mahasiswa'] = (int) ($row['total_mhs'] ?? 0);
        $stats['siap_skpi'] = (int) ($row['siap_skpi'] ?? 0);
        $stats['dokumen_skpi_terbit'] = (int) ($row['terbit_dok'] ?? 0);
    }
    mysqli_stmt_close($stmt);

    // 6. Data Antrean & Progres Sesuai Role Aktif
    if ($userRole === 'admin_prodi') {
        $stmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS total FROM pendaftaran_p3k WHERE status_verifikasi = ?');
        mysqli_stmt_bind_param($stmt, 's', $statusMenunggu);
        mysqli_stmt_execute($stmt);
        $p3kDaftarPending = (int) ((mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)))['total'] ?? 0);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS total FROM klaim_skpi WHERE status_validasi = ?');
        mysqli_stmt_bind_param($stmt, 's', $statusMenunggu);
        mysqli_stmt_execute($stmt);
        $skpiPending = (int) ((mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)))['total'] ?? 0);
        mysqli_stmt_close($stmt);

        $quickActions = [
            [
                'title' => 'Verifikasi & Penempatan P3K',
                'sub'   => 'Persetujuan & plotting sekolah mitra',
                'count' => $p3kDaftarPending,
                'href'  => app_base_url('modules/p3k/pendaftaran.php'),
                'cta'   => 'Kelola P3K',
                'tint'  => 'bg-red-50 text-red-700',
                'icon'  => 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z',
            ],
            [
                'title' => 'Validasi Logbook P3K',
                'sub'   => 'Catatan harian Menunggu / Revisi',
                'count' => $stats['logbook_pending'],
                'href'  => app_base_url('modules/p3k/logbook.php'),
                'cta'   => 'Tinjau Logbook',
                'tint'  => 'bg-amber-50 text-amber-700',
                'icon'  => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
            ],
            [
                'title' => 'Persetujuan Dana Delegasi',
                'sub'   => 'Pengajuan anggaran tim lomba',
                'count' => $stats['dana_lomba_pending'],
                'href'  => app_base_url('modules/prestasi/pengajuan_dana.php'),
                'cta'   => 'Proses Dana',
                'tint'  => 'bg-blue-50 text-blue-700',
                'icon'  => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
            ],
            [
                'title' => 'Validasi Klaim Poin SKPI',
                'sub'   => 'Verifikasi sertifikat aktivitas mahasiswa',
                'count' => $skpiPending,
                'href'  => app_base_url('modules/skpi/klaim_skpi.php'),
                'cta'   => 'Validasi Klaim',
                'tint'  => 'bg-emerald-50 text-emerald-700',
                'icon'  => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
            ],
        ];
    } elseif ($userRole === 'dosen') {
        $stmt = mysqli_prepare(
            $conn,
            "SELECT COUNT(*) AS total
             FROM logbook_p3k lb
             INNER JOIN penempatan_p3k pn ON lb.id_penempatan = pn.id_penempatan
             WHERE pn.nip = ? AND lb.status_validasi <> 'Disetujui'"
        );
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
        mysqli_stmt_execute($stmt);
        $lbDplPending = (int) ((mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)))['total'] ?? 0);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare(
            $conn,
            'SELECT COUNT(*) AS total
             FROM penempatan_p3k pn
             WHERE pn.nip = ?
               AND NOT EXISTS (SELECT 1 FROM nilai_p3k np WHERE np.id_penempatan = pn.id_penempatan)'
        );
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
        mysqli_stmt_execute($stmt);
        $ungradedCount = (int) ((mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)))['total'] ?? 0);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS total FROM tim_lomba WHERE nip = ?');
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
        mysqli_stmt_execute($stmt);
        $timBinaan = (int) ((mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)))['total'] ?? 0);
        mysqli_stmt_close($stmt);

        $quickActions = [
            [
                'title' => 'Validasi Logbook Binaan',
                'sub'   => 'Entri logbook DPL yang perlu ditinjau',
                'count' => $lbDplPending,
                'href'  => app_base_url('modules/p3k/logbook.php'),
                'cta'   => 'Validasi',
                'tint'  => 'bg-red-50 text-red-700',
                'icon'  => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
            ],
            [
                'title' => 'Input Penilaian Akhir P3K',
                'sub'   => 'Penempatan bimbingan belum dinilai',
                'count' => $ungradedCount,
                'href'  => app_base_url('modules/p3k/penilaian.php'),
                'cta'   => 'Beri Nilai',
                'tint'  => 'bg-amber-50 text-amber-700',
                'icon'  => 'M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z',
            ],
            [
                'title' => 'Monitoring Tim Lomba',
                'sub'   => 'Tim kompetisi mahasiswa bimbingan',
                'count' => $timBinaan,
                'href'  => app_base_url('modules/prestasi/tim_lomba.php'),
                'cta'   => 'Lihat Tim',
                'tint'  => 'bg-blue-50 text-blue-700',
                'icon'  => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z',
            ],
            [
                'title' => 'Laporan Rekapitulasi',
                'sub'   => 'Rekap sebaran P3K, dana & audit SKPI',
                'count' => 0,
                'href'  => app_base_url('modules/laporan/rekapitulasi.php'),
                'cta'   => 'Buka Laporan',
                'tint'  => 'bg-emerald-50 text-emerald-700',
                'icon'  => 'M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
            ],
        ];
    } elseif ($userRole === 'guru_pamong') {
        $gpId = (int) $userRefId;
        $stmt = mysqli_prepare(
            $conn,
            "SELECT COUNT(*) AS total
             FROM logbook_p3k lb
             INNER JOIN penempatan_p3k pn ON lb.id_penempatan = pn.id_penempatan
             WHERE pn.id_guru_pamong = ? AND lb.status_validasi <> 'Disetujui'"
        );
        mysqli_stmt_bind_param($stmt, 'i', $gpId);
        mysqli_stmt_execute($stmt);
        $lbGpPending = (int) ((mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)))['total'] ?? 0);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare(
            $conn,
            'SELECT COUNT(*) AS total
             FROM penempatan_p3k pn
             WHERE pn.id_guru_pamong = ?
               AND NOT EXISTS (SELECT 1 FROM nilai_p3k np WHERE np.id_penempatan = pn.id_penempatan)'
        );
        mysqli_stmt_bind_param($stmt, 'i', $gpId);
        mysqli_stmt_execute($stmt);
        $gpUngraded = (int) ((mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)))['total'] ?? 0);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare(
            $conn,
            'SELECT COUNT(*) AS total
             FROM perangkat_ajar pa
             INNER JOIN penempatan_p3k pn ON pa.id_penempatan = pn.id_penempatan
             WHERE pn.id_guru_pamong = ?'
        );
        mysqli_stmt_bind_param($stmt, 'i', $gpId);
        mysqli_stmt_execute($stmt);
        $paCount = (int) ((mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)))['total'] ?? 0);
        mysqli_stmt_close($stmt);

        $quickActions = [
            [
                'title' => 'Validasi Logbook Harian',
                'sub'   => 'Catatan mengajar di sekolah mitra',
                'count' => $lbGpPending,
                'href'  => app_base_url('modules/p3k/logbook.php'),
                'cta'   => 'Validasi',
                'tint'  => 'bg-red-50 text-red-700',
                'icon'  => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
            ],
            [
                'title' => 'Penilaian Praktik Mengajar',
                'sub'   => 'Mahasiswa binaan belum dinilai',
                'count' => $gpUngraded,
                'href'  => app_base_url('modules/p3k/penilaian.php'),
                'cta'   => 'Input Nilai',
                'tint'  => 'bg-amber-50 text-amber-700',
                'icon'  => 'M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z',
            ],
            [
                'title' => 'Tinjau Perangkat Ajar',
                'sub'   => 'Dokumen RPP, Modul Ajar & LKPD',
                'count' => $paCount,
                'href'  => app_base_url('modules/p3k/perangkat_ajar.php'),
                'cta'   => 'Lihat Berkas',
                'tint'  => 'bg-emerald-50 text-emerald-700',
                'icon'  => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
            ],
        ];
    } else {
        // Mahasiswa (query langsung tanpa bergantung pada VIEW)
        $stmt = mysqli_prepare(
            $conn,
            "SELECT
                COALESCE((SELECT SUM(jo.bobot_poin_jabatan) FROM keanggotaan_organisasi ko INNER JOIN jabatan_organisasi jo ON ko.id_jabatan = jo.id_jabatan WHERE ko.nim = m.nim), 0) AS poin_organisasi,
                COALESCE((SELECT SUM(pp.bobot_poin_peran) FROM kepanitiaan_mahasiswa km INNER JOIN peran_panitia pp ON km.id_peran = pp.id_peran WHERE km.nim = m.nim), 0) AS poin_kepanitiaan,
                COALESCE((SELECT SUM(ks.poin_diklaim) FROM klaim_skpi ks WHERE ks.nim = m.nim AND ks.status_validasi = 'Disetujui'), 0) AS poin_klaim_disetujui,
                (
                    COALESCE((SELECT SUM(jo.bobot_poin_jabatan) FROM keanggotaan_organisasi ko INNER JOIN jabatan_organisasi jo ON ko.id_jabatan = jo.id_jabatan WHERE ko.nim = m.nim), 0) +
                    COALESCE((SELECT SUM(pp.bobot_poin_peran) FROM kepanitiaan_mahasiswa km INNER JOIN peran_panitia pp ON km.id_peran = pp.id_peran WHERE km.nim = m.nim), 0) +
                    COALESCE((SELECT SUM(ks.poin_diklaim) FROM klaim_skpi ks WHERE ks.nim = m.nim AND ks.status_validasi = 'Disetujui'), 0)
                ) AS total_poin_skpi,
                (SELECT COUNT(*) FROM dokumen_skpi ds WHERE ds.nim = m.nim) AS jumlah_dokumen_skpi
             FROM mahasiswa m WHERE m.nim = ? LIMIT 1"
        );
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
        mysqli_stmt_execute($stmt);
        if ($r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
            $progressData['skpi_org'] = (int) ($r['poin_organisasi'] ?? 0);
            $progressData['skpi_pan'] = (int) ($r['poin_kepanitiaan'] ?? 0);
            $progressData['skpi_klaim'] = (int) ($r['poin_klaim_disetujui'] ?? 0);
            $progressData['skpi_total'] = (int) ($r['total_poin_skpi'] ?? 0);
            $progressData['skpi_dokumen'] = (int) ($r['jumlah_dokumen_skpi'] ?? 0);
        }
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare(
            $conn,
            "SELECT
                s.nama_sekolah,
                (SELECT COUNT(*) FROM logbook_p3k lb WHERE lb.id_penempatan = pn.id_penempatan) AS total_logbook,
                (SELECT COUNT(*) FROM logbook_p3k lb WHERE lb.id_penempatan = pn.id_penempatan AND lb.status_validasi = 'Disetujui') AS logbook_disetujui,
                (SELECT ROUND(COALESCE(SUM(np.skor_nilai * kn.bobot_persen / 100), 0), 2)
                 FROM nilai_p3k np
                 INNER JOIN komponen_nilai_p3k kn ON np.id_komponen = kn.id_komponen
                 WHERE np.id_penempatan = pn.id_penempatan) AS nilai_akhir_terbobot
             FROM penempatan_p3k pn
             INNER JOIN pendaftaran_p3k df ON pn.id_pendaftaran = df.id_pendaftaran
             INNER JOIN sekolah_mitra s ON pn.id_sekolah = s.id_sekolah
             WHERE df.nim = ?
             ORDER BY pn.id_penempatan DESC
             LIMIT 1"
        );
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
        mysqli_stmt_execute($stmt);
        if ($r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
            $progressData['p3k_sekolah'] = (string) ($r['nama_sekolah'] ?? '-');
            $progressData['p3k_logbook_total'] = (int) ($r['total_logbook'] ?? 0);
            $progressData['p3k_logbook_valid'] = (int) ($r['logbook_disetujui'] ?? 0);
            $progressData['p3k_nilai'] = (float) ($r['nilai_akhir_terbobot'] ?? 0);
        }
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare(
            $conn,
            "SELECT COUNT(*) AS total
             FROM logbook_p3k lb
             INNER JOIN penempatan_p3k pn ON lb.id_penempatan = pn.id_penempatan
             INNER JOIN pendaftaran_p3k df ON pn.id_pendaftaran = df.id_pendaftaran
             WHERE df.nim = ? AND lb.status_validasi <> 'Disetujui'"
        );
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
        mysqli_stmt_execute($stmt);
        $myLbPending = (int) ((mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)))['total'] ?? 0);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS total FROM klaim_skpi WHERE nim = ? AND status_validasi = ?');
        mysqli_stmt_bind_param($stmt, 'ss', $userRefId, $statusMenunggu);
        mysqli_stmt_execute($stmt);
        $myKlaimPending = (int) ((mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)))['total'] ?? 0);
        mysqli_stmt_close($stmt);

        $quickActions = [
            [
                'title' => 'Logbook Kegiatan P3K',
                'sub'   => 'Catat aktivitas harian magang',
                'count' => $myLbPending,
                'href'  => app_base_url('modules/p3k/logbook.php'),
                'cta'   => 'Isi Logbook',
                'tint'  => 'bg-red-50 text-red-700',
                'icon'  => 'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z',
            ],
            [
                'title' => 'Unggah Perangkat Ajar',
                'sub'   => 'Lengkapi RPP, Modul Ajar & LKPD',
                'count' => 0,
                'href'  => app_base_url('modules/p3k/perangkat_ajar.php'),
                'cta'   => 'Kelola Berkas',
                'tint'  => 'bg-amber-50 text-amber-700',
                'icon'  => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
            ],
            [
                'title' => 'Klaim Poin SKPI',
                'sub'   => 'Ajukan validasi sertifikat kegiatan',
                'count' => $myKlaimPending,
                'href'  => app_base_url('modules/skpi/klaim_skpi.php'),
                'cta'   => 'Ajukan Klaim',
                'tint'  => 'bg-emerald-50 text-emerald-700',
                'icon'  => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
            ],
            [
                'title' => 'Transkrip & Dokumen SKPI',
                'sub'   => 'Cek kelayakan poin kelulusan',
                'count' => $progressData['skpi_dokumen'],
                'href'  => app_base_url('modules/skpi/dokumen_skpi.php'),
                'cta'   => 'Cek Transkrip',
                'tint'  => 'bg-blue-50 text-blue-700',
                'icon'  => 'M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
            ],
        ];
    }
} catch (mysqli_sql_exception $e) {
    error_log('Gagal memuat data dashboard SIMAK-PIK: ' . $e->getMessage());
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="space-y-8 pb-6">
  <!-- Hero Banner Bernuansa UPI dengan Shadow & Aksen Emas agar Tidak Monoton Putih -->
  <section class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-[#800000] via-[#961115] to-[#630000] text-white p-7 sm:p-8 shadow-[0_14px_30px_-8px_rgba(128,0,0,0.38)] border-l-4 border-amber-400">
    <div class="pointer-events-none absolute -right-12 -top-12 w-56 h-56 rounded-full bg-white/[0.06]"></div>
    <div class="pointer-events-none absolute right-24 -bottom-16 w-40 h-40 rounded-full bg-amber-400/10"></div>

    <div class="relative z-10 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
      <div class="space-y-2 max-w-2xl">
        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 border border-white/15 text-[11px] font-bold tracking-wider uppercase text-amber-300">
          <span>Universitas Pendidikan Indonesia</span>
          <span>&bull;</span>
          <span>Pendidikan Ilmu Komputer</span>
        </div>
        <h2 class="text-2xl sm:text-[28px] font-extrabold tracking-tight text-white">
          Halo, <?= e($userName) ?>
        </h2>
        <p class="text-sm text-red-100/90 leading-relaxed">
          Pantau status kegiatan P3K, pengajuan delegasi lomba, dan akumulasi poin kelulusan SKPI dalam satu ringkasan terpadu.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-3 shrink-0">
        <div class="px-4 py-2.5 rounded-xl bg-white/10 backdrop-blur-sm border border-white/15">
          <p class="text-[10px] font-semibold uppercase tracking-wider text-red-200">Identitas / ID</p>
          <p class="text-sm font-extrabold font-mono text-white mt-0.5">
            <?= e($userRefId !== '' ? $userRefId : '-') ?>
          </p>
        </div>
        <div class="px-4 py-2.5 rounded-xl bg-amber-400 text-red-950 shadow-sm">
          <p class="text-[10px] font-bold uppercase tracking-wider text-red-900/80">Hak Akses</p>
          <p class="text-sm font-extrabold mt-0.5">
            <?= e(role_label($userRole)) ?>
          </p>
        </div>
      </div>
    </div>
  </section>

  <!-- Baris KPI: 4 Kartu Lega dengan Elevation Shadow & Hover Lift -->
  <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-6">
    <div class="bg-white rounded-2xl border border-slate-200/70 p-6 shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] hover:shadow-[0_14px_30px_-6px_rgba(128,0,0,0.12)] hover:-translate-y-0.5 transition-all duration-200">
      <div class="flex items-center justify-between">
        <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Mahasiswa P3K Aktif</p>
        <span class="w-10 h-10 rounded-xl bg-red-50 text-[#800000] flex items-center justify-center">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
          </svg>
        </span>
      </div>
      <div class="flex items-baseline gap-2 mt-4">
        <p class="text-3xl font-extrabold text-slate-900"><?= e((string) $stats['p3k_aktif']) ?></p>
        <span class="text-xs font-medium text-slate-400">/ <?= e((string) $stats['p3k_total']) ?> penempatan</span>
      </div>
      <p class="text-xs text-slate-500 mt-2">Peserta terdaftar periode aktif</p>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/70 p-6 shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] hover:shadow-[0_14px_30px_-6px_rgba(217,119,6,0.14)] hover:-translate-y-0.5 transition-all duration-200">
      <div class="flex items-center justify-between">
        <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Logbook Menunggu</p>
        <span class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
        </span>
      </div>
      <div class="flex items-baseline gap-2 mt-4">
        <p class="text-3xl font-extrabold text-amber-600"><?= e((string) $stats['logbook_pending']) ?></p>
        <span class="text-xs font-medium text-slate-400">entri</span>
      </div>
      <p class="text-xs text-slate-500 mt-2"><?= e((string) $stats['logbook_valid']) ?> dari <?= e((string) $stats['logbook_total']) ?> disetujui</p>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/70 p-6 shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] hover:shadow-[0_14px_30px_-6px_rgba(15,23,42,0.12)] hover:-translate-y-0.5 transition-all duration-200">
      <div class="flex items-center justify-between">
        <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Dana Lomba</p>
        <span class="w-10 h-10 rounded-xl bg-slate-100 text-slate-700 flex items-center justify-center">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
        </span>
      </div>
      <div class="flex items-baseline gap-2 mt-4">
        <p class="text-3xl font-extrabold text-slate-900"><?= e((string) $stats['dana_lomba_count']) ?></p>
        <span class="text-xs font-medium text-slate-400">proposal</span>
      </div>
      <p class="text-xs text-slate-500 mt-2">Total <?= e(format_rupiah($stats['dana_lomba_total'])) ?></p>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/70 p-6 shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] hover:shadow-[0_14px_30px_-6px_rgba(5,150,105,0.14)] hover:-translate-y-0.5 transition-all duration-200">
      <div class="flex items-center justify-between">
        <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Memenuhi SKPI</p>
        <span class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
        </span>
      </div>
      <div class="flex items-baseline gap-2 mt-4">
        <p class="text-3xl font-extrabold text-emerald-700"><?= e((string) $stats['siap_skpi']) ?></p>
        <span class="text-xs font-medium text-slate-400">/ <?= e((string) $stats['total_mahasiswa']) ?> mhs</span>
      </div>
      <p class="text-xs text-slate-500 mt-2">Ambang kelulusan &ge; <?= e((string) $skpiThreshold) ?> poin</p>
    </div>
  </section>

  <!-- Baris Bawah: 2 Kolom Seimbang & Tidak Padat -->
  <section class="grid grid-cols-1 lg:grid-cols-12 gap-7">
    <!-- Kolom Kiri (7 Kolom): Layanan & Tindakan Cepat (Grid 2x2 Lega) -->
    <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200/70 p-7 shadow-[0_8px_28px_-6px_rgba(15,23,42,0.07)] flex flex-col justify-between">
      <div class="flex items-center justify-between mb-6">
        <div>
          <h3 class="text-lg font-extrabold text-slate-900">Layanan &amp; Tindakan Cepat</h3>
          <p class="text-xs text-slate-500 mt-0.5">Akses langsung ke modul kerja utama Anda</p>
        </div>
        <span class="px-3 py-1 rounded-full text-xs font-bold bg-red-50 text-[#800000] border border-red-100">
          <?= e(role_label($userRole)) ?>
        </span>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <?php foreach ($quickActions as $qa): ?>
          <a href="<?= e($qa['href']) ?>"
             class="group rounded-xl border border-slate-200/80 bg-[#fafbfc] hover:bg-white p-5 shadow-xs hover:shadow-[0_10px_24px_-6px_rgba(128,0,0,0.14)] hover:border-red-200 transition-all duration-200 flex flex-col justify-between gap-4">
            <div class="flex items-start gap-3.5">
              <div class="w-10 h-10 rounded-xl <?= e($qa['tint']) ?> flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="<?= e($qa['icon']) ?>" />
                </svg>
              </div>
              <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2">
                  <p class="text-sm font-bold text-slate-900 group-hover:text-[#800000] transition-colors truncate">
                    <?= e($qa['title']) ?>
                  </p>
                  <?php if ((int) $qa['count'] > 0): ?>
                    <span class="rounded-full px-2 py-0.5 text-[10px] font-extrabold bg-amber-100 text-amber-800 shrink-0">
                      <?= e((string) $qa['count']) ?>
                    </span>
                  <?php endif; ?>
                </div>
                <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                  <?= e($qa['sub']) ?>
                </p>
              </div>
            </div>

            <div class="flex items-center justify-between pt-2.5 border-t border-slate-200/60">
              <span class="text-xs font-bold text-[#800000]">
                <?= e($qa['cta']) ?>
              </span>
              <span class="w-6 h-6 rounded-full bg-white border border-slate-200 group-hover:bg-[#800000] group-hover:border-[#800000] group-hover:text-white text-slate-500 flex items-center justify-center transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 5l7 7-7 7" />
                </svg>
              </span>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Kolom Kanan (5 Kolom): Ringkasan Progres dengan Shadow Lembut -->
    <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200/70 p-7 shadow-[0_8px_28px_-6px_rgba(15,23,42,0.07)] flex flex-col justify-between">
      <div>
        <div class="pb-4 border-b border-slate-100 mb-5 flex items-center justify-between">
          <div>
            <h3 class="text-lg font-extrabold text-slate-900">Capaian P3K &amp; SKPI</h3>
            <p class="text-xs text-slate-500 mt-0.5">
              <?= $userRole === 'mahasiswa' ? 'Progres magang dan poin kelulusan Anda' : 'Ketercapaian program studi saat ini' ?>
            </p>
          </div>
          <?php if ($userRole === 'mahasiswa'): ?>
            <span class="px-2.5 py-1 rounded-lg bg-amber-50 text-amber-800 text-xs font-extrabold border border-amber-200/70">
              <?= e((string) $progressData['skpi_total']) ?> / <?= e((string) $skpiThreshold) ?> Poin
            </span>
          <?php endif; ?>
        </div>

        <?php if ($userRole === 'mahasiswa'): ?>
          <?php
          $lbPct = $progressData['p3k_logbook_total'] > 0
              ? min(100, (int) round(($progressData['p3k_logbook_valid'] / $progressData['p3k_logbook_total']) * 100))
              : 0;
          $skpiPct = min(100, (int) round(($progressData['skpi_total'] / $skpiThreshold) * 100));
          ?>
          <div class="space-y-5">
            <div class="p-4 rounded-xl bg-gradient-to-r from-slate-50 to-red-50/40 border border-slate-200/80 flex items-center justify-between gap-3">
              <div class="min-w-0">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Sekolah Mitra P3K</p>
                <p class="text-sm font-bold text-slate-900 truncate mt-1"><?= e($progressData['p3k_sekolah']) ?></p>
              </div>
              <div class="text-right shrink-0 pl-3 border-l border-slate-200">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Nilai Akhir</p>
                <p class="text-sm font-extrabold text-[#800000] mt-1">
                  <?= $progressData['p3k_nilai'] > 0 ? e(number_format($progressData['p3k_nilai'], 2)) : 'Belum dinilai' ?>
                </p>
              </div>
            </div>

            <div class="space-y-2">
              <div class="flex items-center justify-between text-xs">
                <span class="font-semibold text-slate-700">Logbook P3K Disetujui</span>
                <span class="font-bold text-slate-900"><?= e((string) $progressData['p3k_logbook_valid']) ?> / <?= e((string) $progressData['p3k_logbook_total']) ?> (<?= e((string) $lbPct) ?>%)</span>
              </div>
              <div class="w-full h-2.5 bg-slate-100 rounded-full overflow-hidden shadow-inner">
                <div class="h-full bg-[#800000] rounded-full transition-all duration-300" style="width: <?= e((string) $lbPct) ?>%"></div>
              </div>
            </div>

            <div class="space-y-2">
              <div class="flex items-center justify-between text-xs">
                <span class="font-semibold text-slate-700">Akumulasi Poin SKPI</span>
                <span class="font-bold text-amber-700"><?= e((string) $skpiPct) ?>% dari target</span>
              </div>
              <div class="w-full h-2.5 bg-slate-100 rounded-full overflow-hidden shadow-inner">
                <div class="h-full bg-amber-500 rounded-full transition-all duration-300" style="width: <?= e((string) $skpiPct) ?>%"></div>
              </div>
            </div>

            <div class="grid grid-cols-3 gap-3 pt-2 text-center">
              <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/70">
                <p class="text-[11px] text-slate-500">Organisasi</p>
                <p class="text-base font-extrabold text-slate-900 mt-0.5"><?= e((string) $progressData['skpi_org']) ?></p>
              </div>
              <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/70">
                <p class="text-[11px] text-slate-500">Panitia</p>
                <p class="text-base font-extrabold text-slate-900 mt-0.5"><?= e((string) $progressData['skpi_pan']) ?></p>
              </div>
              <div class="p-3 rounded-xl bg-amber-50/70 border border-amber-200/70">
                <p class="text-[11px] text-amber-800">Klaim</p>
                <p class="text-base font-extrabold text-amber-900 mt-0.5"><?= e((string) $progressData['skpi_klaim']) ?></p>
              </div>
            </div>
          </div>
        <?php else: ?>
          <?php
          $lbPct = $stats['logbook_total'] > 0 ? min(100, (int) round(($stats['logbook_valid'] / $stats['logbook_total']) * 100)) : 0;
          $nilaiPct = $stats['p3k_total'] > 0 ? min(100, (int) round(($stats['penempatan_dinilai'] / $stats['p3k_total']) * 100)) : 0;
          $skpiPct = $stats['total_mahasiswa'] > 0 ? min(100, (int) round(($stats['siap_skpi'] / $stats['total_mahasiswa']) * 100)) : 0;
          ?>
          <div class="space-y-5">
            <div class="space-y-2">
              <div class="flex items-center justify-between text-xs">
                <span class="font-semibold text-slate-700">Logbook P3K Tervalidasi</span>
                <span class="font-bold text-slate-900"><?= e((string) $stats['logbook_valid']) ?> / <?= e((string) $stats['logbook_total']) ?> (<?= e((string) $lbPct) ?>%)</span>
              </div>
              <div class="w-full h-2.5 bg-slate-100 rounded-full overflow-hidden shadow-inner">
                <div class="h-full bg-[#800000] rounded-full" style="width: <?= e((string) $lbPct) ?>%"></div>
              </div>
            </div>

            <div class="space-y-2">
              <div class="flex items-center justify-between text-xs">
                <span class="font-semibold text-slate-700">Penempatan P3K Sudah Dinilai</span>
                <span class="font-bold text-slate-900"><?= e((string) $stats['penempatan_dinilai']) ?> / <?= e((string) $stats['p3k_total']) ?> (<?= e((string) $nilaiPct) ?>%)</span>
              </div>
              <div class="w-full h-2.5 bg-slate-100 rounded-full overflow-hidden shadow-inner">
                <div class="h-full bg-amber-500 rounded-full" style="width: <?= e((string) $nilaiPct) ?>%"></div>
              </div>
            </div>

            <div class="space-y-2">
              <div class="flex items-center justify-between text-xs">
                <span class="font-semibold text-slate-700">Mahasiswa Memenuhi Syarat SKPI</span>
                <span class="font-bold text-slate-900"><?= e((string) $stats['siap_skpi']) ?> / <?= e((string) $stats['total_mahasiswa']) ?> (<?= e((string) $skpiPct) ?>%)</span>
              </div>
              <div class="w-full h-2.5 bg-slate-100 rounded-full overflow-hidden shadow-inner">
                <div class="h-full bg-emerald-600 rounded-full" style="width: <?= e((string) $skpiPct) ?>%"></div>
              </div>
            </div>

            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70 flex items-center justify-between text-xs">
              <span class="font-medium text-slate-600">Dokumen SKPI Resmi Terbit</span>
              <span class="rounded-lg px-2.5 py-1 text-xs font-extrabold bg-white border border-slate-200 text-slate-800 shadow-2xs">
                <?= e((string) $stats['dokumen_skpi_terbit']) ?> Mahasiswa
              </span>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <?php if (in_array($userRole, ['dosen', 'admin_prodi'], true)): ?>
        <div class="mt-6 pt-4 border-t border-slate-100">
          <a href="<?= e(app_base_url('modules/laporan/rekapitulasi.php')) ?>"
             class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold shadow-sm transition-colors">
            Buka Laporan Rekapitulasi Lengkap &rarr;
          </a>
        </div>
      <?php endif; ?>
    </div>
  </section>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>