<?php
/**
 * Modul Prestasi & Delegasi Lomba: Manajemen Tim Lomba & Anggota (Many-to-Many)
 * - CRUD Tim Lomba (Kompetisi, Kategori Lomba, Dosen Pembimbing, Nama Tim)
 * - CRUD Anggota Tim Lomba (anggota_tim_lomba: Ketua / Anggota)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_check.php';
require_role(['mahasiswa', 'dosen', 'admin_prodi']);

$page_title = 'Kompetisi & Tim Lomba';
$page_subtitle = 'Pembentukan tim delegasi lomba, pemilihan dosen pembimbing, dan pengelolaan anggota tim';
$active_menu = 'prestasi_tim';

$userRole = (string) ($activeUser['role'] ?? 'mahasiswa');
$userRefId = (string) ($activeUser['ref_id'] ?? '');
$isAdmin = ($userRole === 'admin_prodi');
$isMahasiswa = ($userRole === 'mahasiswa');
$selfUrl = app_base_url('modules/prestasi/tim_lomba.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        header('Location: ' . $selfUrl);
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'tambah_tim') {
            $idKategori = (int) ($_POST['id_kategori_lomba'] ?? 0);
            $nip = trim((string) ($_POST['nip'] ?? ''));
            $namaTim = trim((string) ($_POST['nama_tim'] ?? ''));
            $ketuaNim = $isMahasiswa ? $userRefId : trim((string) ($_POST['ketua_nim'] ?? ''));

            if ($idKategori <= 0 || $nip === '' || $namaTim === '') {
                set_flash('error', 'Kompetisi/kategori, dosen pembimbing, dan nama tim wajib diisi.');
                header('Location: ' . $selfUrl);
                exit;
            }

            mysqli_begin_transaction($conn);
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO tim_lomba (id_kategori_lomba, nip, nama_tim) VALUES (?, ?, ?)'
            );
            mysqli_stmt_bind_param($stmt, 'iss', $idKategori, $nip, $namaTim);
            mysqli_stmt_execute($stmt);
            $newTeamId = (int) mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);

            if ($ketuaNim !== '' && $newTeamId > 0) {
                $peranKetua = 'Ketua';
                $stmt = mysqli_prepare(
                    $conn,
                    'INSERT INTO anggota_tim_lomba (id_tim, nim, peran_tim) VALUES (?, ?, ?)'
                );
                mysqli_stmt_bind_param($stmt, 'iss', $newTeamId, $ketuaNim, $peranKetua);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            mysqli_commit($conn);

            set_flash('success', 'Tim lomba "' . $namaTim . '" berhasil dibuat.');
        } elseif ($action === 'edit_tim') {
            $idTim = (int) ($_POST['id_tim'] ?? 0);
            $idKategori = (int) ($_POST['id_kategori_lomba'] ?? 0);
            $nip = trim((string) ($_POST['nip'] ?? ''));
            $namaTim = trim((string) ($_POST['nama_tim'] ?? ''));

            if ($idTim <= 0 || $idKategori <= 0 || $nip === '' || $namaTim === '') {
                set_flash('error', 'Data pembaruan tim lomba tidak lengkap.');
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
                    set_flash('error', 'Anda hanya dapat mengubah tim tempat Anda bergabung.');
                    header('Location: ' . $selfUrl);
                    exit;
                }
            }

            $stmt = mysqli_prepare(
                $conn,
                'UPDATE tim_lomba SET id_kategori_lomba = ?, nip = ?, nama_tim = ? WHERE id_tim = ?'
            );
            mysqli_stmt_bind_param($stmt, 'issi', $idKategori, $nip, $namaTim, $idTim);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Data tim lomba berhasil diperbarui.');
        } elseif ($action === 'hapus_tim') {
            $idTim = (int) ($_POST['id_tim'] ?? 0);
            if ($idTim <= 0) {
                set_flash('error', 'ID tim tidak valid.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ($isMahasiswa) {
                $stmt = mysqli_prepare($conn, 'SELECT id_anggota FROM anggota_tim_lomba WHERE id_tim = ? AND nim = ? AND peran_tim = ? LIMIT 1');
                $ketua = 'Ketua';
                mysqli_stmt_bind_param($stmt, 'iss', $idTim, $userRefId, $ketua);
                mysqli_stmt_execute($stmt);
                $isLeader = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);
                if (!$isLeader) {
                    set_flash('error', 'Hanya Ketua Tim atau Admin Prodi yang dapat menghapus tim.');
                    header('Location: ' . $selfUrl);
                    exit;
                }
            }

            // Cek relasi prestasi dan pengajuan dana
            $stmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS cnt FROM pengajuan_dana WHERE id_tim = ?');
            mysqli_stmt_bind_param($stmt, 'i', $idTim);
            mysqli_stmt_execute($stmt);
            $cntDana = (int) ((mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)))['cnt'] ?? 0);
            mysqli_stmt_close($stmt);

            $stmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS cnt FROM prestasi WHERE id_tim = ?');
            mysqli_stmt_bind_param($stmt, 'i', $idTim);
            mysqli_stmt_execute($stmt);
            $cntPres = (int) ((mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)))['cnt'] ?? 0);
            mysqli_stmt_close($stmt);

            if ($cntDana > 0 || $cntPres > 0) {
                set_flash('error', 'Tim tidak dapat dihapus karena sudah memiliki data pengajuan dana atau prestasi terkait.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'DELETE FROM tim_lomba WHERE id_tim = ?');
            mysqli_stmt_bind_param($stmt, 'i', $idTim);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Tim lomba berhasil dihapus.');
        } elseif ($action === 'tambah_anggota') {
            $idTim = (int) ($_POST['id_tim'] ?? 0);
            $nim = trim((string) ($_POST['nim'] ?? ''));
            $peran = (string) ($_POST['peran_tim'] ?? 'Anggota');
            if ($idTim <= 0 || $nim === '' || !in_array($peran, ['Ketua', 'Anggota'], true)) {
                set_flash('error', 'Data anggota tim tidak valid.');
                header('Location: ' . $selfUrl);
                exit;
            }

            // Cek jenis_peserta (Individu max 1 anggota)
            $stmt = mysqli_prepare(
                $conn,
                'SELECT kl.jenis_peserta,
                        (SELECT COUNT(*) FROM anggota_tim_lomba atl WHERE atl.id_tim = tl.id_tim) AS jml_anggota
                 FROM tim_lomba tl
                 INNER JOIN kategori_lomba kl ON tl.id_kategori_lomba = kl.id_kategori_lomba
                 WHERE tl.id_tim = ? LIMIT 1'
            );
            mysqli_stmt_bind_param($stmt, 'i', $idTim);
            mysqli_stmt_execute($stmt);
            $teamInfo = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$teamInfo) {
                set_flash('error', 'Tim lomba tidak ditemukan.');
                header('Location: ' . $selfUrl);
                exit;
            }

            if ($teamInfo['jenis_peserta'] === 'Individu' && (int) $teamInfo['jml_anggota'] >= 1) {
                set_flash('warning', 'Kategori lomba bertipe Individu hanya boleh memiliki 1 peserta.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'SELECT id_anggota FROM anggota_tim_lomba WHERE id_tim = ? AND nim = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'is', $idTim, $nim);
            mysqli_stmt_execute($stmt);
            $dup = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if ($dup) {
                set_flash('warning', 'Mahasiswa tersebut sudah tergabung di dalam tim ini.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'INSERT INTO anggota_tim_lomba (id_tim, nim, peran_tim) VALUES (?, ?, ?)');
            mysqli_stmt_bind_param($stmt, 'iss', $idTim, $nim, $peran);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Anggota tim berhasil ditambahkan.');
        } elseif ($action === 'ubah_peran_anggota') {
            $idAnggota = (int) ($_POST['id_anggota'] ?? 0);
            $peran = (string) ($_POST['peran_tim'] ?? '');
            if ($idAnggota <= 0 || !in_array($peran, ['Ketua', 'Anggota'], true)) {
                set_flash('error', 'Parameter peran anggota tidak valid.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'UPDATE anggota_tim_lomba SET peran_tim = ? WHERE id_anggota = ?');
            mysqli_stmt_bind_param($stmt, 'si', $peran, $idAnggota);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Peran anggota tim berhasil diperbarui.');
        } elseif ($action === 'hapus_anggota') {
            $idAnggota = (int) ($_POST['id_anggota'] ?? 0);
            if ($idAnggota <= 0) {
                set_flash('error', 'ID anggota tidak valid.');
                header('Location: ' . $selfUrl);
                exit;
            }

            $stmt = mysqli_prepare($conn, 'DELETE FROM anggota_tim_lomba WHERE id_anggota = ?');
            mysqli_stmt_bind_param($stmt, 'i', $idAnggota);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Anggota berhasil dikeluarkan dari tim.');
        }
    } catch (mysqli_sql_exception $e) {
        if ($conn instanceof mysqli) {
            @mysqli_rollback($conn);
        }
        error_log('Error modul tim lomba: ' . $e->getMessage());
        set_flash('error', 'Terjadi kesalahan basis data saat memproses tim lomba.');
    }

    header('Location: ' . $selfUrl);
    exit;
}

$kompetisiList = [];
$kategoriList = [];
$dosenList = [];
$mahasiswaList = [];
$timList = [];
$anggotaByTim = [];

try {
    $stmt = mysqli_prepare(
        $conn,
        'SELECT km.id_kompetisi, km.nama_kompetisi, km.tgl_pelaksanaan, pl.nama_penyelenggara, pl.tingkat_instansi
         FROM kompetisi km
         INNER JOIN penyelenggara_lomba pl ON km.id_penyelenggara = pl.id_penyelenggara
         ORDER BY km.tgl_pelaksanaan DESC'
    );
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $kompetisiList[] = $row;
    }
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare(
        $conn,
        'SELECT kl.id_kategori_lomba, kl.id_kompetisi, kl.nama_kategori, kl.jenis_peserta, km.nama_kompetisi, pl.tingkat_instansi
         FROM kategori_lomba kl
         INNER JOIN kompetisi km ON kl.id_kompetisi = km.id_kompetisi
         INNER JOIN penyelenggara_lomba pl ON km.id_penyelenggara = pl.id_penyelenggara
         ORDER BY km.tgl_pelaksanaan DESC, kl.nama_kategori ASC'
    );
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $kategoriList[] = $row;
    }
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, 'SELECT nip, nama_dosen, bidang_keahlian FROM dosen ORDER BY nama_dosen ASC');
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $dosenList[] = $row;
    }
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, 'SELECT nim, nama_mahasiswa, angkatan FROM mahasiswa ORDER BY angkatan DESC, nama_mahasiswa ASC');
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $mahasiswaList[] = $row;
    }
    mysqli_stmt_close($stmt);

    $sqlTim = 'SELECT tl.id_tim, tl.id_kategori_lomba, tl.nip, tl.nama_tim,
                      kl.id_kompetisi, kl.nama_kategori, kl.jenis_peserta,
                      km.nama_kompetisi, km.tgl_pelaksanaan,
                      pl.nama_penyelenggara, pl.tingkat_instansi,
                      d.nama_dosen
               FROM tim_lomba tl
               INNER JOIN kategori_lomba kl ON tl.id_kategori_lomba = kl.id_kategori_lomba
               INNER JOIN kompetisi km ON kl.id_kompetisi = km.id_kompetisi
               INNER JOIN penyelenggara_lomba pl ON km.id_penyelenggara = pl.id_penyelenggara
               INNER JOIN dosen d ON tl.nip = d.nip';

    if ($userRole === 'dosen') {
        $sqlTim .= ' WHERE tl.nip = ?';
    } elseif ($isMahasiswa) {
        $sqlTim .= ' WHERE EXISTS (SELECT 1 FROM anggota_tim_lomba atl WHERE atl.id_tim = tl.id_tim AND atl.nim = ?)';
    }
    $sqlTim .= ' ORDER BY tl.id_tim DESC';

    $stmt = mysqli_prepare($conn, $sqlTim);
    if ($userRole === 'dosen' || $isMahasiswa) {
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $timList[] = $row;
    }
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare(
        $conn,
        'SELECT atl.id_anggota, atl.id_tim, atl.nim, atl.peran_tim, m.nama_mahasiswa, m.angkatan
         FROM anggota_tim_lomba atl
         INNER JOIN mahasiswa m ON atl.nim = m.nim
         ORDER BY FIELD(atl.peran_tim, \'Ketua\', \'Anggota\'), m.nama_mahasiswa ASC'
    );
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $anggotaByTim[(int) $row['id_tim']][] = $row;
    }
    mysqli_stmt_close($stmt);
} catch (mysqli_sql_exception $e) {
    error_log('Gagal memuat data tim lomba: ' . $e->getMessage());
    set_flash('error', 'Gagal memuat daftar tim lomba.');
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="space-y-6 pb-6">
  <!-- Daftar Tim Lomba & Anggota -->
  <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] overflow-hidden">
    <div class="p-5 sm:p-6 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3.5">
      <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
        <div class="relative sm:w-72">
          <input type="text" id="timSearchInput" placeholder="Cari tim, kompetisi, dosen, anggota..."
                 class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
        </div>

        <select id="timTingkatFilter"
                class="px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="">Semua Tingkat</option>
          <option value="Universitas">Universitas</option>
          <option value="Regional">Regional</option>
          <option value="Nasional">Nasional</option>
          <option value="Internasional">Internasional</option>
        </select>
      </div>

      <button type="button" id="openAddTimBtn"
              class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-bold bg-[#800000] hover:bg-[#660000] text-white shadow-sm transition-colors">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
        </svg>
        <span>Buat Tim</span>
      </button>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse" id="timTable">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="py-3.5 px-5">Nama Tim &amp; Pembimbing</th>
            <th class="py-3.5 px-4">Kompetisi &amp; Kategori</th>
            <th class="py-3.5 px-4">Anggota Tim</th>
            <th class="py-3.5 px-5 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 text-sm">
          <?php if (empty($timList)): ?>
            <tr>
              <td colspan="4" class="py-10 px-4 text-center text-slate-500">Belum ada tim lomba yang tercatat.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($timList as $tim): ?>
              <?php
              $tId = (int) $tim['id_tim'];
              $members = $anggotaByTim[$tId] ?? [];
              ?>
              <tr class="hover:bg-slate-50/80 transition-colors tim-row" data-tingkat="<?= e($tim['tingkat_instansi']) ?>">
                <td class="py-4 px-5 align-top">
                  <p class="font-bold text-slate-900"><?= e($tim['nama_tim']) ?></p>
                  <p class="text-xs text-slate-500 mt-0.5">Pembimbing: <span class="font-medium text-slate-700"><?= e($tim['nama_dosen']) ?></span></p>
                </td>
                <td class="py-4 px-4 align-top">
                  <div class="flex flex-wrap items-center gap-1.5 mb-1.5">
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                      <?= e($tim['tingkat_instansi']) ?>
                    </span>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                      <?= e($tim['jenis_peserta']) ?>
                    </span>
                  </div>
                  <p class="font-semibold text-slate-800 text-xs sm:text-sm"><?= e($tim['nama_kompetisi']) ?></p>
                  <p class="text-xs text-[#800000] font-semibold mt-0.5"><?= e($tim['nama_kategori']) ?></p>
                </td>
                <td class="py-4 px-4 align-top">
                  <?php if (empty($members)): ?>
                    <span class="text-xs italic text-slate-400">Belum ada anggota</span>
                  <?php else: ?>
                    <ul class="space-y-1.5">
                      <?php foreach ($members as $mem): ?>
                        <li class="flex items-center justify-between gap-2 text-xs bg-slate-50 border border-slate-200/90 rounded-xl px-3 py-1.5">
                          <div>
                            <span class="font-bold text-slate-800"><?= e($mem['nama_mahasiswa']) ?></span>
                            <span class="text-slate-500">(<?= e($mem['nim']) ?>)</span>
                          </div>
                          <div class="flex items-center gap-2 shrink-0">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= $mem['peran_tim'] === 'Ketua' ? 'bg-[#800000] text-white' : 'bg-white text-slate-600 border border-slate-200' ?>">
                              <?= e($mem['peran_tim']) ?>
                            </span>
                            <form method="POST" action="<?= e($selfUrl) ?>" class="inline">
                              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                              <input type="hidden" name="action" value="ubah_peran_anggota">
                              <input type="hidden" name="id_anggota" value="<?= e((string) $mem['id_anggota']) ?>">
                              <input type="hidden" name="peran_tim" value="<?= $mem['peran_tim'] === 'Ketua' ? 'Anggota' : 'Ketua' ?>">
                              <button type="submit" title="Tukar Peran" class="text-[11px] font-semibold text-[#800000] hover:underline">
                                <?= $mem['peran_tim'] === 'Ketua' ? 'Jadi Anggota' : 'Jadi Ketua' ?>
                              </button>
                            </form>
                            <form method="POST" action="<?= e($selfUrl) ?>" class="inline form-delete-confirm"
                                  data-confirm-message="Keluarkan <?= e($mem['nama_mahasiswa']) ?> dari tim <?= e($tim['nama_tim']) ?>?">
                              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                              <input type="hidden" name="action" value="hapus_anggota">
                              <input type="hidden" name="id_anggota" value="<?= e((string) $mem['id_anggota']) ?>">
                              <button type="submit" title="Keluarkan dari tim" class="text-sm font-bold text-red-600 hover:text-red-800 leading-none">&times;</button>
                            </form>
                          </div>
                        </li>
                      <?php endforeach; ?>
                    </ul>
                  <?php endif; ?>
                </td>
                <td class="py-4 px-5 text-right align-top whitespace-nowrap">
                  <div class="inline-flex flex-col sm:flex-row items-end gap-1.5">
                    <button type="button"
                            class="btn-add-member px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 transition-colors"
                            data-id-tim="<?= e((string) $tId) ?>"
                            data-nama-tim="<?= e($tim['nama_tim']) ?>">
                      + Anggota
                    </button>
                    <button type="button"
                            class="btn-edit-tim px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 transition-colors"
                            data-id-tim="<?= e((string) $tId) ?>"
                            data-nama-tim="<?= e($tim['nama_tim']) ?>"
                            data-id-kompetisi="<?= e((string) $tim['id_kompetisi']) ?>"
                            data-id-kategori="<?= e((string) $tim['id_kategori_lomba']) ?>"
                            data-nip="<?= e($tim['nip']) ?>">
                      Edit
                    </button>
                    <form method="POST" action="<?= e($selfUrl) ?>" class="inline form-delete-confirm"
                          data-confirm-message="Hapus tim lomba '<?= e($tim['nama_tim']) ?>'?">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="action" value="hapus_tim">
                      <input type="hidden" name="id_tim" value="<?= e((string) $tId) ?>">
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

<!-- Modal Tambah Tim Lomba -->
<div id="addTimModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-lg w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Buat Tim Delegasi Lomba</h3>
        <p class="text-xs text-slate-500 mt-0.5">Daftarkan tim baru beserta kategori dan dosen pembimbing</p>
      </div>
      <button type="button" id="closeAddTimModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <form method="POST" action="<?= e($selfUrl) ?>" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="tambah_tim">

      <div>
        <label for="timKompetisi" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Filter Kompetisi</label>
        <select id="timKompetisi" data-kat-target="timKategori"
                class="kompetisi-select w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="">-- Semua Kompetisi --</option>
          <?php foreach ($kompetisiList as $km): ?>
            <option value="<?= e((string) $km['id_kompetisi']) ?>">
              <?= e($km['nama_kompetisi'] . ' (' . $km['tingkat_instansi'] . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="timKategori" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Kategori Lomba</label>
        <select id="timKategori" name="id_kategori_lomba" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="">-- Pilih Kategori --</option>
          <?php foreach ($kategoriList as $kl): ?>
            <option value="<?= e((string) $kl['id_kategori_lomba']) ?>" data-kompetisi="<?= e((string) $kl['id_kompetisi']) ?>">
              <?= e($kl['nama_kategori'] . ' [' . $kl['jenis_peserta'] . '] — ' . $kl['nama_kompetisi']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="timDosen" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Dosen Pembimbing</label>
        <select id="timDosen" name="nip" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="">-- Pilih Dosen Pembimbing --</option>
          <?php foreach ($dosenList as $ds): ?>
            <option value="<?= e($ds['nip']) ?>"><?= e($ds['nama_dosen']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="namaTim" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Nama Tim</label>
        <input type="text" id="namaTim" name="nama_tim" required maxlength="100"
               placeholder="Contoh: PIK Innovators"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <?php if (!$isMahasiswa): ?>
        <div>
          <label for="ketuaNim" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Ketua Tim Awal (Opsional)</label>
          <select id="ketuaNim" name="ketua_nim"
                  class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
            <option value="">-- Tambah Nanti --</option>
            <?php foreach ($mahasiswaList as $mhs): ?>
              <option value="<?= e($mhs['nim']) ?>"><?= e($mhs['nim'] . ' - ' . $mhs['nama_mahasiswa']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
        <button type="button" id="cancelAddTimModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
        <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Buat Tim</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Tambah Anggota Tim -->
<div id="addMemberModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-md w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Tambah Anggota Tim</h3>
        <p id="memberTimLabel" class="text-xs font-medium text-[#800000] mt-0.5">-</p>
      </div>
      <button type="button" id="closeMemberModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <form method="POST" action="<?= e($selfUrl) ?>" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="tambah_anggota">
      <input type="hidden" name="id_tim" id="memberIdTim" value="0">

      <div>
        <label for="memberNim" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Mahasiswa</label>
        <select id="memberNim" name="nim" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="">-- Pilih Mahasiswa --</option>
          <?php foreach ($mahasiswaList as $mhs): ?>
            <option value="<?= e($mhs['nim']) ?>">
              <?= e($mhs['nim'] . ' - ' . $mhs['nama_mahasiswa'] . ' (Angk. ' . $mhs['angkatan'] . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="memberPeran" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Peran dalam Tim</label>
        <select id="memberPeran" name="peran_tim" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="Anggota">Anggota</option>
          <option value="Ketua">Ketua</option>
        </select>
      </div>

      <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
        <button type="button" id="cancelMemberModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
        <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Tambahkan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Edit Tim Lomba -->
<div id="editTimModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-md w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Edit Tim Lomba</h3>
        <p class="text-xs text-slate-500 mt-0.5">Perbarui kategori, dosen pembimbing, atau nama tim</p>
      </div>
      <button type="button" id="closeEditTimModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <form method="POST" action="<?= e($selfUrl) ?>" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="edit_tim">
      <input type="hidden" name="id_tim" id="editTimId" value="0">

      <div>
        <label for="editTimKompetisi" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Kompetisi</label>
        <select id="editTimKompetisi" data-kat-target="editTimKategori"
                class="kompetisi-select w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <option value="">-- Semua Kompetisi --</option>
          <?php foreach ($kompetisiList as $km): ?>
            <option value="<?= e((string) $km['id_kompetisi']) ?>"><?= e($km['nama_kompetisi']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="editTimKategori" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Kategori Lomba</label>
        <select id="editTimKategori" name="id_kategori_lomba" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <?php foreach ($kategoriList as $kl): ?>
            <option value="<?= e((string) $kl['id_kategori_lomba']) ?>" data-kompetisi="<?= e((string) $kl['id_kompetisi']) ?>">
              <?= e($kl['nama_kategori'] . ' [' . $kl['jenis_peserta'] . '] — ' . $kl['nama_kompetisi']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="editTimDosen" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Dosen Pembimbing</label>
        <select id="editTimDosen" name="nip" required
                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
          <?php foreach ($dosenList as $ds): ?>
            <option value="<?= e($ds['nip']) ?>"><?= e($ds['nama_dosen']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="editTimNama" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Nama Tim</label>
        <input type="text" id="editTimNama" name="nama_tim" required maxlength="100"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
      </div>

      <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
        <button type="button" id="cancelEditTimModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
        <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-[#800000] hover:bg-[#660000] shadow-sm transition-colors">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<script>
  (function () {
    const searchInput = document.getElementById('timSearchInput');
    const tingkatFilter = document.getElementById('timTingkatFilter');
    const rows = document.querySelectorAll('#timTable .tim-row');

    function filterTable() {
      const kw = (searchInput ? searchInput.value : '').trim().toLowerCase();
      const tk = tingkatFilter ? tingkatFilter.value : '';
      rows.forEach(function (row) {
        const rowTk = row.getAttribute('data-tingkat') || '';
        const text = (row.textContent || '').toLowerCase();
        row.style.display = ((!tk || rowTk === tk) && (!kw || text.indexOf(kw) !== -1)) ? '' : 'none';
      });
    }

    if (searchInput) searchInput.addEventListener('input', filterTable);
    if (tingkatFilter) tingkatFilter.addEventListener('change', filterTable);

    // Cascade kompetisi -> kategori_lomba
    function syncKategori(kompSelect) {
      const targetId = kompSelect.getAttribute('data-kat-target');
      const katSelect = targetId ? document.getElementById(targetId) : null;
      if (!katSelect) return;
      const selectedKomp = kompSelect.value;
      Array.from(katSelect.options).forEach(function (opt) {
        if (!opt.value) return;
        const optKomp = opt.getAttribute('data-kompetisi') || '';
        const show = !selectedKomp || optKomp === selectedKomp;
        opt.hidden = !show;
        opt.disabled = !show;
      });
      if (katSelect.selectedOptions[0] && katSelect.selectedOptions[0].disabled) {
        katSelect.value = '';
      }
    }

    document.querySelectorAll('.kompetisi-select').forEach(function (sel) {
      sel.addEventListener('change', function () {
        syncKategori(sel);
      });
    });

    const addTimModal = document.getElementById('addTimModal');
    const openAddTimBtn = document.getElementById('openAddTimBtn');
    const closeAddTimBtn = document.getElementById('closeAddTimModal');
    const cancelAddTimBtn = document.getElementById('cancelAddTimModal');
    if (openAddTimBtn) openAddTimBtn.addEventListener('click', function () { window.toggleAppModal(addTimModal, true); });
    if (closeAddTimBtn) closeAddTimBtn.addEventListener('click', function () { window.toggleAppModal(addTimModal, false); });
    if (cancelAddTimBtn) cancelAddTimBtn.addEventListener('click', function () { window.toggleAppModal(addTimModal, false); });

    const memberModal = document.getElementById('addMemberModal');
    const closeMemberBtn = document.getElementById('closeMemberModal');
    const cancelMemberBtn = document.getElementById('cancelMemberModal');
    if (closeMemberBtn) closeMemberBtn.addEventListener('click', function () { window.toggleAppModal(memberModal, false); });
    if (cancelMemberBtn) cancelMemberBtn.addEventListener('click', function () { window.toggleAppModal(memberModal, false); });

    document.querySelectorAll('.btn-add-member').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('memberIdTim').value = btn.getAttribute('data-id-tim') || '0';
        document.getElementById('memberTimLabel').textContent = 'Tim: ' + (btn.getAttribute('data-nama-tim') || '-');
        window.toggleAppModal(memberModal, true);
      });
    });

    const editTimModal = document.getElementById('editTimModal');
    const closeEditTimBtn = document.getElementById('closeEditTimModal');
    const cancelEditTimBtn = document.getElementById('cancelEditTimModal');
    if (closeEditTimBtn) closeEditTimBtn.addEventListener('click', function () { window.toggleAppModal(editTimModal, false); });
    if (cancelEditTimBtn) cancelEditTimBtn.addEventListener('click', function () { window.toggleAppModal(editTimModal, false); });

    document.querySelectorAll('.btn-edit-tim').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const kompSel = document.getElementById('editTimKompetisi');
        document.getElementById('editTimId').value = btn.getAttribute('data-id-tim') || '0';
        kompSel.value = btn.getAttribute('data-id-kompetisi') || '';
        syncKategori(kompSel);
        document.getElementById('editTimKategori').value = btn.getAttribute('data-id-kategori') || '';
        document.getElementById('editTimDosen').value = btn.getAttribute('data-nip') || '';
        document.getElementById('editTimNama').value = btn.getAttribute('data-nama-tim') || '';
        window.toggleAppModal(editTimModal, true);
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