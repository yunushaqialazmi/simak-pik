<?php
/**
 * Modul Prestasi & Delegasi Lomba: Realisasi LPJ Delegasi & Pencatatan Sertifikat Prestasi
 * - CRUD LPJ Delegasi (lpj_delegasi) + upload bukti LPJ ke /uploads/lpj/
 * - CRUD Prestasi & Sertifikat (prestasi) + upload bukti sertifikat ke /uploads/sertifikat/
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_check.php';
require_role(['mahasiswa', 'dosen', 'admin_prodi']);

$page_title = 'Prestasi & LPJ Delegasi';
$page_subtitle = 'Pelaporan realisasi anggaran LPJ dan arsip sertifikat prestasi kompetisi mahasiswa';
$active_menu = 'prestasi_capaian';

$userRole = (string) ($activeUser['role'] ?? 'mahasiswa');
$userRefId = (string) ($activeUser['ref_id'] ?? '');
$isAdmin = ($userRole === 'admin_prodi');
$isMahasiswa = ($userRole === 'mahasiswa');
$canManage = in_array($userRole, ['mahasiswa', 'admin_prodi'], true);
$selfUrl = app_base_url('modules/prestasi/prestasi_lpj.php');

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

    if (!$canManage) {
        set_flash('error', 'Anda tidak memiliki hak akses untuk mengubah data LPJ atau prestasi.');
        header('Location: ' . $selfUrl);
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'tambah_lpj') {
            $idPengajuan = (int) ($_POST['id_pengajuan_dana'] ?? 0);
            $tglLpj = trim((string) ($_POST['tgl_serah_lpj'] ?? date('Y-m-d')));
            $totalRealisasi = (float) ($_POST['total_realisasi'] ?? 0);

            if ($idPengajuan <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglLpj) || $totalRealisasi < 0) {
                set_flash('error', 'Lengkapi data pengajuan dana, tanggal serah LPJ, dan total realisasi.');
                header('Location: ' . $selfUrl);
                exit;
            }

            // Cek pengajuan valid & belum punya LPJ
            $stmt = mysqli_prepare($conn, 'SELECT id_tim, status_persetujuan FROM pengajuan_dana WHERE id_pengajuan_dana = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'i', $idPengajuan);
            mysqli_stmt_execute($stmt);
            $pdRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$pdRow || !in_array($pdRow['status_persetujuan'], ['Disetujui', 'Dicairkan'], true)) {
                set_flash('error', 'LPJ hanya dapat diunggah untuk pengajuan dana berstatus Disetujui atau Dicairkan.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ($isMahasiswa) {
                $stmt = mysqli_prepare($conn, 'SELECT id_anggota FROM anggota_tim_lomba WHERE id_tim = ? AND nim = ? LIMIT 1');
                $tIdCheck = (int) $pdRow['id_tim'];
                mysqli_stmt_bind_param($stmt, 'is', $tIdCheck, $userRefId);
                mysqli_stmt_execute($stmt);
                $isMember = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);
                if (!$isMember) {
                    set_flash('error', 'Anda bukan anggota tim pada pengajuan dana tersebut.');
                    header('Location: ' . $selfUrl);
                    exit;
                }
            }

            $stmt = mysqli_prepare($conn, 'SELECT id_lpj FROM lpj_delegasi WHERE id_pengajuan_dana = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'i', $idPengajuan);
            mysqli_stmt_execute($stmt);
            $dupLpj = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if ($dupLpj) {
                set_flash('warning', 'LPJ untuk pengajuan dana tersebut sudah tercatat.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $upload = handle_file_upload($_FILES['file_lpj'] ?? [], 'lpj', $allowedProofMap, 'lpj', 10485760);
            if (!$upload['ok']) {
                set_flash('error', (string) ($upload['error'] ?? 'Gagal mengunggah berkas LPJ.'));
                header('Location: ' . $selfUrl);
                exit;
            }

            $filePath = (string) $upload['path'];
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO lpj_delegasi (id_pengajuan_dana, tgl_serah_lpj, total_realisasi, file_lpj) VALUES (?, ?, ?, ?)'
            );
            mysqli_stmt_bind_param($stmt, 'isds', $idPengajuan, $tglLpj, $totalRealisasi, $filePath);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Laporan Pertanggungjawaban (LPJ) delegasi berhasil disimpan.');
        } elseif ($action === 'edit_lpj') {
            $idLpj = (int) ($_POST['id_lpj'] ?? 0);
            $tglLpj = trim((string) ($_POST['tgl_serah_lpj'] ?? ''));
            $totalRealisasi = (float) ($_POST['total_realisasi'] ?? 0);

            if ($idLpj <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglLpj) || $totalRealisasi < 0) {
                set_flash('error', 'Data pembaruan LPJ tidak valid.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare(
                $conn,
                'SELECT lpj.id_lpj, lpj.file_lpj, pd.id_tim
                 FROM lpj_delegasi lpj
                 INNER JOIN pengajuan_dana pd ON lpj.id_pengajuan_dana = pd.id_pengajuan_dana
                 WHERE lpj.id_lpj = ? LIMIT 1'
            );
            mysqli_stmt_bind_param($stmt, 'i', $idLpj);
            mysqli_stmt_execute($stmt);
            $oldRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$oldRow) {
                set_flash('error', 'Data LPJ tidak ditemukan.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ($isMahasiswa) {
                $stmt = mysqli_prepare($conn, 'SELECT id_anggota FROM anggota_tim_lomba WHERE id_tim = ? AND nim = ? LIMIT 1');
                $tIdCheck = (int) $oldRow['id_tim'];
                mysqli_stmt_bind_param($stmt, 'is', $tIdCheck, $userRefId);
                mysqli_stmt_execute($stmt);
                $isMember = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);
                if (!$isMember) {
                    set_flash('error', 'Anda tidak memiliki izin mengubah LPJ tim lain.');
                    header('Location: ' . $selfUrl);
                    exit;
                }
            }

            $newPath = (string) $oldRow['file_lpj'];
            $hasNew = isset($_FILES['file_lpj']) && (int) ($_FILES['file_lpj']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            if ($hasNew) {
                $upload = handle_file_upload($_FILES['file_lpj'], 'lpj', $allowedProofMap, 'lpj', 10485760);
                if (!$upload['ok']) {
                    set_flash('error', (string) ($upload['error'] ?? 'Gagal mengunggah berkas LPJ baru.'));
                    header('Location: ' . $selfUrl);
                    exit;
                }
                $newPath = (string) $upload['path'];
            }

            $stmt = mysqli_prepare(
                $conn,
                'UPDATE lpj_delegasi SET tgl_serah_lpj = ?, total_realisasi = ?, file_lpj = ? WHERE id_lpj = ?'
            );
            mysqli_stmt_bind_param($stmt, 'sdsi', $tglLpj, $totalRealisasi, $newPath, $idLpj);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            if ($hasNew && $newPath !== $oldRow['file_lpj']) {
                delete_uploaded_file((string) $oldRow['file_lpj']);
            }
            set_flash('success', 'Data LPJ delegasi berhasil diperbarui.');
        } elseif ($action === 'hapus_lpj') {
            $idLpj = (int) ($_POST['id_lpj'] ?? 0);
            $stmt = mysqli_prepare(
                $conn,
                'SELECT lpj.id_lpj, lpj.file_lpj, pd.id_tim
                 FROM lpj_delegasi lpj
                 INNER JOIN pengajuan_dana pd ON lpj.id_pengajuan_dana = pd.id_pengajuan_dana
                 WHERE lpj.id_lpj = ? LIMIT 1'
            );
            mysqli_stmt_bind_param($stmt, 'i', $idLpj);
            mysqli_stmt_execute($stmt);
            $oldRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$oldRow) {
                set_flash('error', 'Data LPJ tidak ditemukan.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ($isMahasiswa) {
                $stmt = mysqli_prepare($conn, 'SELECT id_anggota FROM anggota_tim_lomba WHERE id_tim = ? AND nim = ? LIMIT 1');
                $tIdCheck = (int) $oldRow['id_tim'];
                mysqli_stmt_bind_param($stmt, 'is', $tIdCheck, $userRefId);
                mysqli_stmt_execute($stmt);
                $isMember = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);
                if (!$isMember) {
                    set_flash('error', 'Anda tidak berhak menghapus LPJ tim lain.');
                    header('Location: ' . $selfUrl);
                    exit;
                }
            }

            $stmt = mysqli_prepare($conn, 'DELETE FROM lpj_delegasi WHERE id_lpj = ?');
            mysqli_stmt_bind_param($stmt, 'i', $idLpj);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            delete_uploaded_file((string) $oldRow['file_lpj']);
            set_flash('success', 'Data LPJ berhasil dihapus.');
        } elseif ($action === 'tambah_prestasi') {
            $idTim = (int) ($_POST['id_tim'] ?? 0);
            $peringkat = trim((string) ($_POST['peringkat_juara'] ?? ''));
            $noSertifikat = trim((string) ($_POST['nomor_sertifikat'] ?? ''));

            if ($idTim <= 0 || $peringkat === '' || $noSertifikat === '') {
                set_flash('error', 'Tim lomba, peringkat juara, dan nomor sertifikat wajib diisi.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ($isMahasiswa) {
                $stmt = mysqli_prepare($conn, 'SELECT id_anggota FROM anggota_tim_lomba WHERE id_tim = ? AND nim = ? LIMIT 1');
                mysqli_stmt_bind_param($stmt, 'is', $idTim, $userRefId);
                mysqli_stmt_execute($stmt);
                $isMember = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);
                if (!$isMember) {
                    set_flash('error', 'Anda hanya dapat mencatat prestasi untuk tim tempat Anda bergabung.');
                    header('Location: ' . $selfUrl);
                    exit;
                }
            }

            $stmt = mysqli_prepare($conn, 'SELECT id_prestasi FROM prestasi WHERE nomor_sertifikat = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 's', $noSertifikat);
            mysqli_stmt_execute($stmt);
            $dupCert = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if ($dupCert) {
                set_flash('warning', 'Nomor sertifikat "' . $noSertifikat . '" sudah terdaftar sebelumnya.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $upload = handle_file_upload($_FILES['file_sertifikat'] ?? [], 'sertifikat', $allowedProofMap, 'cert', 10485760);
            if (!$upload['ok']) {
                set_flash('error', (string) ($upload['error'] ?? 'Gagal mengunggah sertifikat.'));
                header('Location: ' . $selfUrl);
                exit;
            }

            $filePath = (string) $upload['path'];
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO prestasi (id_tim, peringkat_juara, nomor_sertifikat, file_sertifikat) VALUES (?, ?, ?, ?)'
            );
            mysqli_stmt_bind_param($stmt, 'isss', $idTim, $peringkat, $noSertifikat, $filePath);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Capaian prestasi dan sertifikat berhasil dicatat.');
        } elseif ($action === 'edit_prestasi') {
            $idPrestasi = (int) ($_POST['id_prestasi'] ?? 0);
            $peringkat = trim((string) ($_POST['peringkat_juara'] ?? ''));
            $noSertifikat = trim((string) ($_POST['nomor_sertifikat'] ?? ''));

            if ($idPrestasi <= 0 || $peringkat === '' || $noSertifikat === '') {
                set_flash('error', 'Data pembaruan prestasi tidak lengkap.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'SELECT id_prestasi, id_tim, file_sertifikat FROM prestasi WHERE id_prestasi = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'i', $idPrestasi);
            mysqli_stmt_execute($stmt);
            $oldRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$oldRow) {
                set_flash('error', 'Data prestasi tidak ditemukan.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ($isMahasiswa) {
                $stmt = mysqli_prepare($conn, 'SELECT id_anggota FROM anggota_tim_lomba WHERE id_tim = ? AND nim = ? LIMIT 1');
                $tIdCheck = (int) $oldRow['id_tim'];
                mysqli_stmt_bind_param($stmt, 'is', $tIdCheck, $userRefId);
                mysqli_stmt_execute($stmt);
                $isMember = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);
                if (!$isMember) {
                    set_flash('error', 'Anda tidak berhak mengubah prestasi tim lain.');
                    header('Location: ' . $selfUrl);
                    exit;
                }
            }

            $stmt = mysqli_prepare($conn, 'SELECT id_prestasi FROM prestasi WHERE nomor_sertifikat = ? AND id_prestasi <> ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'si', $noSertifikat, $idPrestasi);
            mysqli_stmt_execute($stmt);
            $dupCert = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);
            if ($dupCert) {
                set_flash('warning', 'Nomor sertifikat sudah digunakan oleh catatan prestasi lain.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $newPath = (string) $oldRow['file_sertifikat'];
            $hasNew = isset($_FILES['file_sertifikat']) && (int) ($_FILES['file_sertifikat']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            if ($hasNew) {
                $upload = handle_file_upload($_FILES['file_sertifikat'], 'sertifikat', $allowedProofMap, 'cert', 10485760);
                if (!$upload['ok']) {
                    set_flash('error', (string) ($upload['error'] ?? 'Gagal mengunggah sertifikat baru.'));
                    header('Location: ' . $selfUrl);
                    exit;
                }
                $newPath = (string) $upload['path'];
            }

            $stmt = mysqli_prepare(
                $conn,
                'UPDATE prestasi SET peringkat_juara = ?, nomor_sertifikat = ?, file_sertifikat = ? WHERE id_prestasi = ?'
            );
            mysqli_stmt_bind_param($stmt, 'sssi', $peringkat, $noSertifikat, $newPath, $idPrestasi);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            if ($hasNew && $newPath !== $oldRow['file_sertifikat']) {
                delete_uploaded_file((string) $oldRow['file_sertifikat']);
            }
            set_flash('success', 'Data prestasi berhasil diperbarui.');
        } elseif ($action === 'hapus_prestasi') {
            $idPrestasi = (int) ($_POST['id_prestasi'] ?? 0);
            $stmt = mysqli_prepare($conn, 'SELECT id_prestasi, id_tim, file_sertifikat FROM prestasi WHERE id_prestasi = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'i', $idPrestasi);
            mysqli_stmt_execute($stmt);
            $oldRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$oldRow) {
                set_flash('error', 'Data prestasi tidak ditemukan.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ($isMahasiswa) {
                $stmt = mysqli_prepare($conn, 'SELECT id_anggota FROM anggota_tim_lomba WHERE id_tim = ? AND nim = ? LIMIT 1');
                $tIdCheck = (int) $oldRow['id_tim'];
                mysqli_stmt_bind_param($stmt, 'is', $tIdCheck, $userRefId);
                mysqli_stmt_execute($stmt);
                $isMember = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);
                if (!$isMember) {
                    set_flash('error', 'Anda tidak berhak menghapus prestasi tim lain.');
                    header('Location: ' . $selfUrl);
                    exit;
                }
            }

            $stmt = mysqli_prepare($conn, 'DELETE FROM prestasi WHERE id_prestasi = ?');
            mysqli_stmt_bind_param($stmt, 'i', $idPrestasi);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            delete_uploaded_file((string) $oldRow['file_sertifikat']);
            set_flash('success', 'Data prestasi berhasil dihapus.');
        }
    } catch (mysqli_sql_exception $e) {
        error_log('Error modul prestasi & LPJ: ' . $e->getMessage());
        set_flash('error', 'Terjadi kesalahan basis data saat memproses LPJ/prestasi.');
    }

    header('Location: ' . $selfUrl);
    exit;
}

$pengajuanTanpaLpj = [];
$lpjList = [];
$timOptions = [];
$prestasiList = [];

try {
    // Dropdown pengajuan dana yang disetujui/dicairkan tapi belum punya LPJ
    if ($canManage) {
        $sqlOptLpj = "SELECT pd.id_pengajuan_dana, pd.dana_cair, tl.nama_tim, km.nama_kompetisi
                      FROM pengajuan_dana pd
                      INNER JOIN tim_lomba tl ON pd.id_tim = tl.id_tim
                      INNER JOIN kategori_lomba kl ON tl.id_kategori_lomba = kl.id_kategori_lomba
                      INNER JOIN kompetisi km ON kl.id_kompetisi = km.id_kompetisi
                      LEFT JOIN lpj_delegasi lpj ON lpj.id_pengajuan_dana = pd.id_pengajuan_dana
                      WHERE pd.status_persetujuan IN ('Disetujui', 'Dicairkan')
                        AND lpj.id_lpj IS NULL";
        if ($isMahasiswa) {
            $sqlOptLpj .= ' AND EXISTS (SELECT 1 FROM anggota_tim_lomba atl WHERE atl.id_tim = tl.id_tim AND atl.nim = ?)';
            $stmt = mysqli_prepare($conn, $sqlOptLpj . ' ORDER BY pd.id_pengajuan_dana DESC');
            mysqli_stmt_bind_param($stmt, 's', $userRefId);
        } else {
            $stmt = mysqli_prepare($conn, $sqlOptLpj . ' ORDER BY pd.id_pengajuan_dana DESC');
        }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($res)) {
            $pengajuanTanpaLpj[] = $row;
        }
        mysqli_stmt_close($stmt);
    }

    // Daftar LPJ
    $sqlLpj = 'SELECT lpj.id_lpj, lpj.id_pengajuan_dana, lpj.tgl_serah_lpj, lpj.total_realisasi, lpj.file_lpj,
                      pd.total_dana, pd.dana_cair, pd.status_persetujuan,
                      tl.nama_tim, km.nama_kompetisi, pl.tingkat_instansi
               FROM lpj_delegasi lpj
               INNER JOIN pengajuan_dana pd ON lpj.id_pengajuan_dana = pd.id_pengajuan_dana
               INNER JOIN tim_lomba tl ON pd.id_tim = tl.id_tim
               INNER JOIN kategori_lomba kl ON tl.id_kategori_lomba = kl.id_kategori_lomba
               INNER JOIN kompetisi km ON kl.id_kompetisi = km.id_kompetisi
               INNER JOIN penyelenggara_lomba pl ON km.id_penyelenggara = pl.id_penyelenggara';
    if ($isMahasiswa) {
        $sqlLpj .= ' WHERE EXISTS (SELECT 1 FROM anggota_tim_lomba atl WHERE atl.id_tim = tl.id_tim AND atl.nim = ?)';
    } elseif ($userRole === 'dosen') {
        $sqlLpj .= ' WHERE tl.nip = ?';
    }
    $sqlLpj .= ' ORDER BY lpj.tgl_serah_lpj DESC, lpj.id_lpj DESC';
    $stmt = mysqli_prepare($conn, $sqlLpj);
    if ($isMahasiswa || $userRole === 'dosen') {
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $lpjList[] = $row;
    }
    mysqli_stmt_close($stmt);

    // Dropdown tim untuk input prestasi
    if ($canManage) {
        $sqlTim = 'SELECT tl.id_tim, tl.nama_tim, km.nama_kompetisi, kl.nama_kategori
                   FROM tim_lomba tl
                   INNER JOIN kategori_lomba kl ON tl.id_kategori_lomba = kl.id_kategori_lomba
                   INNER JOIN kompetisi km ON kl.id_kompetisi = km.id_kompetisi';
        if ($isMahasiswa) {
            $sqlTim .= ' WHERE EXISTS (SELECT 1 FROM anggota_tim_lomba atl WHERE atl.id_tim = tl.id_tim AND atl.nim = ?)';
            $stmt = mysqli_prepare($conn, $sqlTim . ' ORDER BY tl.id_tim DESC');
            mysqli_stmt_bind_param($stmt, 's', $userRefId);
        } else {
            $stmt = mysqli_prepare($conn, $sqlTim . ' ORDER BY tl.id_tim DESC');
        }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($res)) {
            $timOptions[] = $row;
        }
        mysqli_stmt_close($stmt);
    }

    // Daftar Prestasi
    $sqlPres = 'SELECT p.id_prestasi, p.id_tim, p.peringkat_juara, p.nomor_sertifikat, p.file_sertifikat,
                       tl.nama_tim, kl.nama_kategori, km.nama_kompetisi, km.tgl_pelaksanaan,
                       pl.nama_penyelenggara, pl.tingkat_instansi,
                       (SELECT GROUP_CONCAT(CONCAT(m.nama_mahasiswa, \' (\', m.nim, \')\') SEPARATOR \', \')
                        FROM anggota_tim_lomba atl
                        INNER JOIN mahasiswa m ON atl.nim = m.nim
                        WHERE atl.id_tim = tl.id_tim) AS daftar_anggota
                FROM prestasi p
                INNER JOIN tim_lomba tl ON p.id_tim = tl.id_tim
                INNER JOIN kategori_lomba kl ON tl.id_kategori_lomba = kl.id_kategori_lomba
                INNER JOIN kompetisi km ON kl.id_kompetisi = km.id_kompetisi
                INNER JOIN penyelenggara_lomba pl ON km.id_penyelenggara = pl.id_penyelenggara';
    if ($isMahasiswa) {
        $sqlPres .= ' WHERE EXISTS (SELECT 1 FROM anggota_tim_lomba atl WHERE atl.id_tim = tl.id_tim AND atl.nim = ?)';
    } elseif ($userRole === 'dosen') {
        $sqlPres .= ' WHERE tl.nip = ?';
    }
    $sqlPres .= ' ORDER BY p.id_prestasi DESC';
    $stmt = mysqli_prepare($conn, $sqlPres);
    if ($isMahasiswa || $userRole === 'dosen') {
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $prestasiList[] = $row;
    }
    mysqli_stmt_close($stmt);
} catch (mysqli_sql_exception $e) {
    error_log('Gagal memuat data prestasi & LPJ: ' . $e->getMessage());
    set_flash('error', 'Gagal memuat data prestasi & LPJ delegasi.');
}

$totalRealisasi = array_reduce($lpjList, static fn(float $c, array $r): float => $c + (float) $r['total_realisasi'], 0.0);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="space-y-6 pb-6">
  <!-- Ringkasan KPI -->
  <section class="grid grid-cols-1 sm:grid-cols-3 gap-5">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Total Prestasi Tercatat</p>
      <p class="text-2xl font-extrabold text-emerald-700 mt-1.5"><?= e((string) count($prestasiList)) ?></p>
      <p class="text-[11px] text-slate-400 mt-1">Capaian kejuaraan &amp; sertifikat terarsip</p>
    </div>

    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">LPJ Delegasi Masuk</p>
      <p class="text-2xl font-extrabold text-slate-900 mt-1.5"><?= e((string) count($lpjList)) ?></p>
      <p class="text-[11px] text-slate-400 mt-1">Laporan pertanggungjawaban dana</p>
    </div>

    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Total Realisasi LPJ</p>
      <p class="text-2xl font-extrabold text-amber-500 mt-1.5"><?= e(format_rupiah($totalRealisasi)) ?></p>
      <p class="text-[11px] text-slate-400 mt-1">Akumulasi dana terpakai sesuai LPJ</p>
    </div>
  </section>

  <!-- Tab Switcher Vanilla JS -->
  <div class="flex flex-wrap items-center gap-2.5 border-b border-slate-200 pb-3.5">
    <button type="button" data-tab-target="tabPrestasi"
            class="tab-btn inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-extrabold bg-[#800000] text-white shadow-sm transition-colors">
      <span>Sertifikat Prestasi</span>
      <span class="tab-badge px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-white/20 text-white"><?= e((string) count($prestasiList)) ?></span>
    </button>
    <button type="button" data-tab-target="tabLpj"
            class="tab-btn inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-white text-slate-600 border border-slate-200 hover:bg-slate-100 transition-colors">
      <span>Realisasi Dana &amp; LPJ</span>
      <span class="tab-badge px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600"><?= e((string) count($lpjList)) ?></span>
    </button>
  </div>

  <!-- TAB 1: PRESTASI & SERTIFIKAT -->
  <div id="tabPrestasi" class="tab-panel">
    <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] overflow-hidden">
      <div class="p-5 sm:p-6 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3.5">
        <div class="relative sm:w-80">
          <input type="text" id="presSearchInput" placeholder="Cari tim, juara, nomor sertifikat..."
                 class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
        </div>

        <?php if ($canManage): ?>
          <button type="button" id="openAddPresBtn"
                  class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-bold bg-[#800000] hover:bg-[#660000] text-white shadow-sm transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
            </svg>
            <span>Catat Prestasi</span>
          </button>
        <?php endif; ?>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse" id="presTable">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
              <th class="py-3.5 px-5">Peringkat &amp; Tingkat</th>
              <th class="py-3.5 px-4">Tim &amp; Anggota</th>
              <th class="py-3.5 px-4">Kompetisi</th>
              <th class="py-3.5 px-4">No. Sertifikat</th>
              <th class="py-3.5 px-4">Bukti</th>
              <?php if ($canManage): ?>
                <th class="py-3.5 px-5 text-right">Aksi</th>
              <?php endif; ?>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-200 text-sm">
            <?php if (empty($prestasiList)): ?>
              <tr>
                <td colspan="<?= $canManage ? '6' : '5' ?>" class="py-10 px-4 text-center text-slate-500">Belum ada prestasi tercatat.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($prestasiList as $p): ?>
                <?php
                $certExt = strtoupper(pathinfo((string) $p['file_sertifikat'], PATHINFO_EXTENSION));
                $certBadgeClass = ($certExt === 'PDF')
                    ? 'bg-red-50 text-red-700 border-red-200'
                    : 'bg-emerald-50 text-emerald-700 border-emerald-200';
                ?>
                <tr class="hover:bg-slate-50/80 transition-colors pres-row">
                  <td class="py-4 px-5 align-top">
                    <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold bg-amber-50 text-amber-800 border border-amber-200">
                      <?= e($p['peringkat_juara']) ?>
                    </span>
                    <p class="text-[11px] font-semibold text-[#800000] mt-1"><?= e($p['tingkat_instansi']) ?></p>
                  </td>
                  <td class="py-4 px-4 align-top">
                    <p class="font-bold text-slate-900"><?= e($p['nama_tim']) ?></p>
                    <p class="text-xs text-slate-500 max-w-xs truncate mt-0.5" title="<?= e((string) ($p['daftar_anggota'] ?? '-')) ?>">
                      <?= e((string) ($p['daftar_anggota'] ?? '-')) ?>
                    </p>
                  </td>
                  <td class="py-4 px-4 align-top">
                    <p class="font-semibold text-slate-800 text-xs sm:text-sm"><?= e($p['nama_kompetisi']) ?></p>
                    <p class="text-xs text-slate-500 mt-0.5"><?= e($p['nama_kategori']) ?></p>
                  </td>
                  <td class="py-4 px-4 font-mono text-xs font-semibold text-slate-700 align-top"><?= e($p['nomor_sertifikat']) ?></td>
                  <td class="py-4 px-4 whitespace-nowrap align-top">
                    <a href="<?= e(app_base_url($p['file_sertifikat'])) ?>" target="_blank" rel="noopener noreferrer"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 transition-colors">
                      <span>Lihat</span>
                      <?php if ($certExt !== ''): ?>
                        <span class="px-1.5 py-0.2 rounded text-[10px] font-extrabold border <?= e($certBadgeClass) ?>"><?= e($certExt) ?></span>
                      <?php endif; ?>
                    </a>
                  </td>
                  <?php if ($canManage): ?>
                    <td class="py-4 px-5 text-right whitespace-nowrap align-top">
                      <div class="inline-flex items-center gap-1.5">
                        <button type="button"
                                class="btn-edit-pres px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 transition-colors"
                                data-id="<?= e((string) $p['id_prestasi']) ?>"
                                data-peringkat="<?= e($p['peringkat_juara']) ?>"
                                data-nomor="<?= e($p['nomor_sertifikat']) ?>">
                          Edit
                        </button>
                        <form method="POST" action="<?= e($selfUrl) ?>" class="inline form-delete-confirm"
                              data-confirm-message="Hapus catatan prestasi '<?= e($p['peringkat_juara']) ?>'?">
                          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                          <input type="hidden" name="action" value="hapus_prestasi">
                          <input type="hidden" name="id_prestasi" value="<?= e((string) $p['id_prestasi']) ?>">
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

  <!-- TAB 2: LPJ DELEGASI -->
  <div id="tabLpj" class="tab-panel hidden">
    <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] overflow-hidden">
      <div class="p-5 sm:p-6 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3.5">
        <div class="relative sm:w-80">
          <input type="text" id="lpjSearchInput" placeholder="Cari tim, kompetisi, tanggal LPJ..."
                 class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
        </div>

        <?php if ($canManage): ?>
          <button type="button" id="openAddLpjBtn"
                  class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-bold bg-[#800000] hover:bg-[#660000] text-white shadow-sm transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
            </svg>
            <span>Input LPJ</span>
          </button>
        <?php endif; ?>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse" id="lpjTable">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
              <th class="py-3.5 px-5">Tim &amp; Kompetisi</th>
              <th class="py-3.5 px-4">Tgl Serah LPJ</th>
              <th class="py-3.5 px-4 text-right">Dana Disetujui</th>
              <th class="py-3.5 px-4 text-right">Realisasi LPJ</th>
              <th class="py-3.5 px-4 text-right">Selisih</th>
              <th class="py-3.5 px-4">Berkas</th>
              <?php if ($canManage): ?>
                <th class="py-3.5 px-5 text-right">Aksi</th>
              <?php endif; ?>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-200 text-sm">
            <?php if (empty($lpjList)): ?>
              <tr>
                <td colspan="<?= $canManage ? '7' : '6' ?>" class="py-10 px-4 text-center text-slate-500">Belum ada LPJ delegasi yang diunggah.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($lpjList as $lpj): ?>
                <?php
                $selisih = (float) $lpj['dana_cair'] - (float) $lpj['total_realisasi'];
                $lpjExt = strtoupper(pathinfo((string) $lpj['file_lpj'], PATHINFO_EXTENSION));
                $lpjBadgeClass = ($lpjExt === 'PDF')
                    ? 'bg-red-50 text-red-700 border-red-200'
                    : 'bg-emerald-50 text-emerald-700 border-emerald-200';
                ?>
                <tr class="hover:bg-slate-50/80 transition-colors lpj-row">
                  <td class="py-4 px-5 align-top">
                    <p class="font-bold text-slate-900"><?= e($lpj['nama_tim']) ?></p>
                    <p class="text-xs text-slate-500 mt-0.5"><?= e($lpj['nama_kompetisi']) ?></p>
                  </td>
                  <td class="py-4 px-4 whitespace-nowrap text-xs sm:text-sm text-slate-700 align-top"><?= e($lpj['tgl_serah_lpj']) ?></td>
                  <td class="py-4 px-4 text-right font-semibold text-slate-700 whitespace-nowrap align-top"><?= e(format_rupiah($lpj['dana_cair'])) ?></td>
                  <td class="py-4 px-4 text-right font-extrabold text-emerald-700 whitespace-nowrap align-top"><?= e(format_rupiah($lpj['total_realisasi'])) ?></td>
                  <td class="py-4 px-4 text-right font-bold whitespace-nowrap align-top <?= $selisih < 0 ? 'text-red-600' : 'text-slate-600' ?>">
                    <?= e(format_rupiah($selisih)) ?>
                  </td>
                  <td class="py-4 px-4 whitespace-nowrap align-top">
                    <a href="<?= e(app_base_url($lpj['file_lpj'])) ?>" target="_blank" rel="noopener noreferrer"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 transition-colors">
                      <span>Unduh</span>
                      <?php if ($lpjExt !== ''): ?>
                        <span class="px-1.5 py-0.2 rounded text-[10px] font-extrabold border <?= e($lpjBadgeClass) ?>"><?= e($lpjExt) ?></span>
                      <?php endif; ?>
                    </a>
                  </td>
                  <?php if ($canManage): ?>
                    <td class="py-4 px-5 text-right whitespace-nowrap align-top">
                      <div class="inline-flex items-center gap-1.5">
                        <button type="button"
                                class="btn-edit-lpj px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 transition-colors"
                                data-id="<?= e((string) $lpj['id_lpj']) ?>"
                                data-tgl="<?= e($lpj['tgl_serah_lpj']) ?>"
                                data-realisasi="<?= e((string) $lpj['total_realisasi']) ?>">
                          Edit
                        </button>
                        <form method="POST" action="<?= e($selfUrl) ?>" class="inline form-delete-confirm"
                              data-confirm-message="Hapus laporan LPJ untuk tim <?= e($lpj['nama_tim']) ?>?">
                          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                          <input type="hidden" name="action" value="hapus_lpj">
                          <input type="hidden" name="id_lpj" value="<?= e((string) $lpj['id_lpj']) ?>">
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
</div>

<?php if ($canManage): ?>
<!-- Modal Tambah Prestasi -->
<div id="addPresModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-md w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Catat Prestasi &amp; Sertifikat</h3>
        <p class="text-xs text-slate-500 mt-0.5">Arsipkan peringkat kejuaraan &amp; bukti sertifikat tim</p>
      </div>
      <button type="button" id="closeAddPresModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <?php if (empty($timOptions)): ?>
      <p class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-xl p-3.5">Belum ada tim lomba yang tersedia.</p>
      <div class="mt-4 pt-3 border-t border-slate-100 flex justify-end">
        <button type="button" id="cancelAddPresModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Tutup</button>
      </div>
    <?php else: ?>
      <form method="POST" action="<?= e($selfUrl) ?>" enctype="multipart/form-data" class="space-y-4">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="tambah_prestasi">

        <div>
          <label for="presTim" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Tim Lomba</label>
          <select id="presTim" name="id_tim" required
                  class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
            <option value="">-- Pilih Tim Lomba --</option>
            <?php foreach ($timOptions as $t): ?>
              <option value="<?= e((string) $t['id_tim']) ?>"><?= e($t['nama_tim'] . ' — ' . $t['nama_kompetisi']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label for="presPeringkat" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Peringkat / Juara</label>
          <input type="text" id="presPeringkat" name="peringkat_juara" required maxlength="60" placeholder="Contoh: Juara 1 Nasional"
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
        </div>

        <div>
          <label for="presNoCert" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Nomor Sertifikat</label>
          <input type="text" id="presNoCert" name="nomor_sertifikat" required maxlength="80" placeholder="CERT-2026-001"
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
        </div>

        <div>
          <label for="presFile" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">File Sertifikat (PDF/JPG/PNG)</label>
          <input type="file" id="presFile" name="file_sertifikat" accept=".pdf,.jpg,.jpeg,.png" required
                 class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-red-50 file:text-[#800000] hover:file:bg-red-100 border border-slate-200 rounded-xl p-1.5 bg-white">
        </div>

        <div class="pt-3 border-t border-slate-100 flex justify-end gap-2.5">
          <button type="button" id="cancelAddPresModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
          <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Simpan Prestasi</button>
        </div>
      </form>
    <?php endif; ?>
  </div>
</div>

<!-- Modal Tambah LPJ Delegasi -->
<div id="addLpjModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-md w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Input Realisasi &amp; LPJ Delegasi</h3>
        <p class="text-xs text-slate-500 mt-0.5">Unggah laporan penggunaan dana delegasi lomba</p>
      </div>
      <button type="button" id="closeAddLpjModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <?php if (empty($pengajuanTanpaLpj)): ?>
      <p class="text-sm text-slate-600 bg-slate-50 border border-slate-200 rounded-xl p-3.5">
        Seluruh pengajuan dana yang disetujui/dicairkan sudah memiliki LPJ.
      </p>
      <div class="mt-4 pt-3 border-t border-slate-100 flex justify-end">
        <button type="button" id="cancelAddLpjModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Tutup</button>
      </div>
    <?php else: ?>
      <form method="POST" action="<?= e($selfUrl) ?>" enctype="multipart/form-data" class="space-y-4">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="tambah_lpj">

        <div>
          <label for="lpjPengajuan" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Pengajuan Dana</label>
          <select id="lpjPengajuan" name="id_pengajuan_dana" required
                  class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
            <option value="">-- Pilih Pengajuan Dana --</option>
            <?php foreach ($pengajuanTanpaLpj as $opt): ?>
              <option value="<?= e((string) $opt['id_pengajuan_dana']) ?>">
                <?= e($opt['nama_tim'] . ' — ' . $opt['nama_kompetisi'] . ' (Cair: ' . format_rupiah($opt['dana_cair']) . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label for="lpjTgl" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Tanggal Serah LPJ</label>
          <input type="date" id="lpjTgl" name="tgl_serah_lpj" value="<?= e(date('Y-m-d')) ?>" required
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
        </div>

        <div>
          <label for="lpjRealisasi" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Total Realisasi (Rp)</label>
          <input type="number" id="lpjRealisasi" name="total_realisasi" min="0" step="1000" required
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
        </div>

        <div>
          <label for="lpjFile" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Berkas LPJ (PDF/Foto)</label>
          <input type="file" id="lpjFile" name="file_lpj" accept=".pdf,.jpg,.jpeg,.png" required
                 class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-red-50 file:text-[#800000] hover:file:bg-red-100 border border-slate-200 rounded-xl p-1.5 bg-white">
        </div>

        <div class="pt-3 border-t border-slate-100 flex justify-end gap-2.5">
          <button type="button" id="cancelAddLpjModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
          <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Simpan LPJ</button>
        </div>
      </form>
    <?php endif; ?>
  </div>
</div>

<!-- Modal Edit Prestasi -->
<div id="editPresModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-md w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Edit Data Prestasi</h3>
        <p class="text-xs text-slate-500 mt-0.5">Perbarui peringkat, nomor, atau file sertifikat</p>
      </div>
      <button type="button" id="closeEditPresModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <form method="POST" action="<?= e($selfUrl) ?>" enctype="multipart/form-data" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="edit_prestasi">
      <input type="hidden" name="id_prestasi" id="editPresId" value="0">

      <div>
        <label for="editPresPeringkat" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Peringkat / Juara</label>
        <input type="text" id="editPresPeringkat" name="peringkat_juara" required maxlength="60"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div>
        <label for="editPresNomor" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Nomor Sertifikat</label>
        <input type="text" id="editPresNomor" name="nomor_sertifikat" required maxlength="80"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div>
        <label for="editPresFile" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Ganti File Sertifikat (Opsional)</label>
        <input type="file" id="editPresFile" name="file_sertifikat" accept=".pdf,.jpg,.jpeg,.png"
               class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-red-50 file:text-[#800000] hover:file:bg-red-100 border border-slate-200 rounded-xl p-1.5 bg-white">
      </div>

      <div class="pt-3 border-t border-slate-100 flex justify-end gap-2.5">
        <button type="button" id="cancelEditPresModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
        <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Edit LPJ -->
<div id="editLpjModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-md w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Edit Realisasi LPJ</h3>
        <p class="text-xs text-slate-500 mt-0.5">Perbarui tanggal serah, nominal realisasi, atau berkas LPJ</p>
      </div>
      <button type="button" id="closeEditLpjModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <form method="POST" action="<?= e($selfUrl) ?>" enctype="multipart/form-data" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="edit_lpj">
      <input type="hidden" name="id_lpj" id="editLpjId" value="0">

      <div>
        <label for="editLpjTgl" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Tanggal Serah LPJ</label>
        <input type="date" id="editLpjTgl" name="tgl_serah_lpj" required
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div>
        <label for="editLpjRealisasi" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Total Realisasi (Rp)</label>
        <input type="number" id="editLpjRealisasi" name="total_realisasi" min="0" step="1000" required
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div>
        <label for="editLpjFile" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Ganti Berkas LPJ (Opsional)</label>
        <input type="file" id="editLpjFile" name="file_lpj" accept=".pdf,.jpg,.jpeg,.png"
               class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-red-50 file:text-[#800000] hover:file:bg-red-100 border border-slate-200 rounded-xl p-1.5 bg-white">
      </div>

      <div class="pt-3 border-t border-slate-100 flex justify-end gap-2.5">
        <button type="button" id="cancelEditLpjModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
        <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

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
        tabPanels.forEach(function (p) {
          p.classList.toggle('hidden', p.id !== target);
        });
      });
    });

    const presSearch = document.getElementById('presSearchInput');
    if (presSearch) {
      presSearch.addEventListener('input', function () {
        const kw = presSearch.value.trim().toLowerCase();
        document.querySelectorAll('#presTable .pres-row').forEach(function (row) {
          row.style.display = (!kw || (row.textContent || '').toLowerCase().indexOf(kw) !== -1) ? '' : 'none';
        });
      });
    }

    const lpjSearch = document.getElementById('lpjSearchInput');
    if (lpjSearch) {
      lpjSearch.addEventListener('input', function () {
        const kw = lpjSearch.value.trim().toLowerCase();
        document.querySelectorAll('#lpjTable .lpj-row').forEach(function (row) {
          row.style.display = (!kw || (row.textContent || '').toLowerCase().indexOf(kw) !== -1) ? '' : 'none';
        });
      });
    }

    const addPresModal = document.getElementById('addPresModal');
    const openPresBtn = document.getElementById('openAddPresBtn');
    const closePresBtn = document.getElementById('closeAddPresModal');
    const cancelPresBtn = document.getElementById('cancelAddPresModal');
    if (openPresBtn) openPresBtn.addEventListener('click', function () { window.toggleAppModal(addPresModal, true); });
    if (closePresBtn) closePresBtn.addEventListener('click', function () { window.toggleAppModal(addPresModal, false); });
    if (cancelPresBtn) cancelPresBtn.addEventListener('click', function () { window.toggleAppModal(addPresModal, false); });

    const addLpjModal = document.getElementById('addLpjModal');
    const openLpjBtn = document.getElementById('openAddLpjBtn');
    const closeLpjBtn = document.getElementById('closeAddLpjModal');
    const cancelLpjBtn = document.getElementById('cancelAddLpjModal');
    if (openLpjBtn) openLpjBtn.addEventListener('click', function () { window.toggleAppModal(addLpjModal, true); });
    if (closeLpjBtn) closeLpjBtn.addEventListener('click', function () { window.toggleAppModal(addLpjModal, false); });
    if (cancelLpjBtn) cancelLpjBtn.addEventListener('click', function () { window.toggleAppModal(addLpjModal, false); });

    const presModal = document.getElementById('editPresModal');
    if (presModal) {
      const closeEditPresBtn = document.getElementById('closeEditPresModal');
      const cancelEditPresBtn = document.getElementById('cancelEditPresModal');
      if (closeEditPresBtn) closeEditPresBtn.addEventListener('click', function () { window.toggleAppModal(presModal, false); });
      if (cancelEditPresBtn) cancelEditPresBtn.addEventListener('click', function () { window.toggleAppModal(presModal, false); });
      document.querySelectorAll('.btn-edit-pres').forEach(function (btn) {
        btn.addEventListener('click', function () {
          document.getElementById('editPresId').value = btn.getAttribute('data-id') || '0';
          document.getElementById('editPresPeringkat').value = btn.getAttribute('data-peringkat') || '';
          document.getElementById('editPresNomor').value = btn.getAttribute('data-nomor') || '';
          document.getElementById('editPresFile').value = '';
          window.toggleAppModal(presModal, true);
        });
      });
    }

    const lpjModal = document.getElementById('editLpjModal');
    if (lpjModal) {
      const closeEditLpjBtn = document.getElementById('closeEditLpjModal');
      const cancelEditLpjBtn = document.getElementById('cancelEditLpjModal');
      if (closeEditLpjBtn) closeEditLpjBtn.addEventListener('click', function () { window.toggleAppModal(lpjModal, false); });
      if (cancelEditLpjBtn) cancelEditLpjBtn.addEventListener('click', function () { window.toggleAppModal(lpjModal, false); });
      document.querySelectorAll('.btn-edit-lpj').forEach(function (btn) {
        btn.addEventListener('click', function () {
          document.getElementById('editLpjId').value = btn.getAttribute('data-id') || '0';
          document.getElementById('editLpjTgl').value = btn.getAttribute('data-tgl') || '';
          document.getElementById('editLpjRealisasi').value = btn.getAttribute('data-realisasi') || '0';
          document.getElementById('editLpjFile').value = '';
          window.toggleAppModal(lpjModal, true);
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