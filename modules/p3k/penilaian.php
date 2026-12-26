<?php
/**
 * Modul P3K: Penilaian Akhir P3K Berbasis Komponen & Bobot
 * - Guru Pamong / Dosen / Admin Prodi: Input/ubah/reset skor per komponen_nilai_p3k
 * - Otomatis menghitung Nilai Akhir Berbobot = SUM(skor_nilai * bobot_persen / 100)
 * - Mahasiswa: Melihat rincian skor & nilai akhir P3K miliknya
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_check.php';
require_role(['mahasiswa', 'dosen', 'guru_pamong', 'admin_prodi']);

$page_title = 'Penilaian P3K';
$page_subtitle = 'Input skor per komponen nilai dan kalkulasi otomatis nilai akhir berbobot';
$active_menu = 'p3k_nilai';

$userRole = (string) ($activeUser['role'] ?? 'mahasiswa');
$userRefId = (string) ($activeUser['ref_id'] ?? '');
$canGrade = in_array($userRole, ['dosen', 'guru_pamong', 'admin_prodi'], true);
$selfUrl = app_base_url('modules/p3k/penilaian.php');

function predikat_nilai(float $nilai): array
{
    if ($nilai <= 0) {
        return ['huruf' => '-', 'class' => 'bg-slate-100 text-slate-600 border-slate-200'];
    }
    if ($nilai >= 85) {
        return ['huruf' => 'A', 'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200'];
    }
    if ($nilai >= 80) {
        return ['huruf' => 'A-', 'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200'];
    }
    if ($nilai >= 75) {
        return ['huruf' => 'B+', 'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200'];
    }
    if ($nilai >= 70) {
        return ['huruf' => 'B', 'class' => 'bg-amber-50 text-amber-700 border-amber-200'];
    }
    if ($nilai >= 60) {
        return ['huruf' => 'C', 'class' => 'bg-amber-50 text-amber-700 border-amber-200'];
    }
    return ['huruf' => 'D', 'class' => 'bg-red-50 text-red-700 border-red-200'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        header('Location: ' . $selfUrl);
        exit;
    }

    if (!$canGrade) {
        set_flash('error', 'Anda tidak memiliki otorisasi untuk mengubah nilai P3K.');
        header('Location: ' . $selfUrl);
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        $idPenempatan = (int) ($_POST['id_penempatan'] ?? 0);
        if ($idPenempatan <= 0) {
            set_flash('error', 'Penempatan P3K tidak valid.');
            header('Location: ' . $selfUrl);
            exit;
        }

        // Pastikan penilai berwenang terhadap penempatan ini
        $sqlAuth = 'SELECT id_penempatan FROM penempatan_p3k WHERE id_penempatan = ?';
        if ($userRole === 'dosen') {
            $sqlAuth .= ' AND nip = ? LIMIT 1';
            $stmt = mysqli_prepare($conn, $sqlAuth);
            mysqli_stmt_bind_param($stmt, 'is', $idPenempatan, $userRefId);
        } elseif ($userRole === 'guru_pamong') {
            $gpId = (int) $userRefId;
            $sqlAuth .= ' AND id_guru_pamong = ? LIMIT 1';
            $stmt = mysqli_prepare($conn, $sqlAuth);
            mysqli_stmt_bind_param($stmt, 'ii', $idPenempatan, $gpId);
        } else {
            $sqlAuth .= ' LIMIT 1';
            $stmt = mysqli_prepare($conn, $sqlAuth);
            mysqli_stmt_bind_param($stmt, 'i', $idPenempatan);
        }
        mysqli_stmt_execute($stmt);
        $validAuth = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$validAuth) {
            set_flash('error', 'Anda tidak berwenang menilai penempatan mahasiswa tersebut.');
            header('Location: ' . $selfUrl);
            exit;
        }

        if ($action === 'simpan_nilai') {
            $skorInput = $_POST['skor'] ?? [];
            if (!is_array($skorInput) || empty($skorInput)) {
                set_flash('error', 'Tidak ada data skor komponen yang dikirimkan.');
                header('Location: ' . $selfUrl);
                exit;
            }

            // Ambil daftar komponen valid
            $validKomponen = [];
            $stmt = mysqli_prepare($conn, 'SELECT id_komponen, bobot_persen FROM komponen_nilai_p3k');
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            while ($r = mysqli_fetch_assoc($res)) {
                $validKomponen[(int) $r['id_komponen']] = (float) $r['bobot_persen'];
            }
            mysqli_stmt_close($stmt);

            mysqli_begin_transaction($conn);
            $stmtUpsert = mysqli_prepare(
                $conn,
                'INSERT INTO nilai_p3k (id_penempatan, id_komponen, skor_nilai)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE skor_nilai = VALUES(skor_nilai)'
            );

            $totalBerbobot = 0.0;
            foreach ($skorInput as $idKompRaw => $valRaw) {
                $idKomp = (int) $idKompRaw;
                if (!isset($validKomponen[$idKomp]) || !is_scalar($valRaw)) {
                    continue;
                }
                $skor = round((float) $valRaw, 2);
                if ($skor < 0 || $skor > 100) {
                    mysqli_rollback($conn);
                    set_flash('error', 'Skor nilai setiap komponen harus berada pada rentang 0 hingga 100.');
                    header('Location: ' . $selfUrl);
                    exit;
                }
                mysqli_stmt_bind_param($stmtUpsert, 'iid', $idPenempatan, $idKomp, $skor);
                mysqli_stmt_execute($stmtUpsert);
                $totalBerbobot += ($skor * $validKomponen[$idKomp] / 100.0);
            }
            mysqli_stmt_close($stmtUpsert);
            mysqli_commit($conn);

            set_flash('success', 'Nilai P3K berhasil disimpan. Nilai akhir berbobot: ' . number_format($totalBerbobot, 2));
        } elseif ($action === 'hapus_nilai') {
            $stmt = mysqli_prepare($conn, 'DELETE FROM nilai_p3k WHERE id_penempatan = ?');
            mysqli_stmt_bind_param($stmt, 'i', $idPenempatan);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            set_flash('success', 'Data nilai P3K untuk penempatan tersebut berhasil direset.');
        }
    } catch (mysqli_sql_exception $e) {
        if ($conn instanceof mysqli) {
            @mysqli_rollback($conn);
        }
        error_log('Error modul penilaian P3K: ' . $e->getMessage());
        set_flash('error', 'Terjadi kesalahan basis data saat menyimpan nilai P3K.');
    }

    header('Location: ' . $selfUrl);
    exit;
}

$komponenList = [];
$penempatanRows = [];
$nilaiMap = [];

try {
    $stmt = mysqli_prepare($conn, 'SELECT id_komponen, nama_komponen, bobot_persen FROM komponen_nilai_p3k ORDER BY id_komponen ASC');
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $komponenList[] = $row;
    }
    mysqli_stmt_close($stmt);

    $sqlPen = 'SELECT pn.id_penempatan, m.nim, m.nama_mahasiswa, m.angkatan,
                      s.nama_sekolah, d.nama_dosen, gp.nama_guru, pr.nama_periode,
                      ROUND(COALESCE(SUM(np.skor_nilai * kn.bobot_persen / 100), 0), 2) AS nilai_akhir,
                      COUNT(np.id_nilai_p3k) AS komponen_terisi
               FROM penempatan_p3k pn
               INNER JOIN pendaftaran_p3k df ON pn.id_pendaftaran = df.id_pendaftaran
               INNER JOIN mahasiswa m ON df.nim = m.nim
               INNER JOIN sekolah_mitra s ON pn.id_sekolah = s.id_sekolah
               INNER JOIN dosen d ON pn.nip = d.nip
               INNER JOIN guru_pamong gp ON pn.id_guru_pamong = gp.id_guru_pamong
               INNER JOIN periode_p3k pr ON df.id_periode_p3k = pr.id_periode_p3k
               LEFT JOIN nilai_p3k np ON np.id_penempatan = pn.id_penempatan
               LEFT JOIN komponen_nilai_p3k kn ON np.id_komponen = kn.id_komponen';

    if ($userRole === 'mahasiswa') {
        $sqlPen .= ' WHERE df.nim = ?';
    } elseif ($userRole === 'dosen') {
        $sqlPen .= ' WHERE pn.nip = ?';
    } elseif ($userRole === 'guru_pamong') {
        $sqlPen .= ' WHERE pn.id_guru_pamong = ?';
    }

    $sqlPen .= ' GROUP BY pn.id_penempatan, m.nim, m.nama_mahasiswa, m.angkatan, s.nama_sekolah, d.nama_dosen, gp.nama_guru, pr.nama_periode
                 ORDER BY pn.id_penempatan DESC';

    $stmt = mysqli_prepare($conn, $sqlPen);
    if ($userRole === 'mahasiswa' || $userRole === 'dosen') {
        mysqli_stmt_bind_param($stmt, 's', $userRefId);
    } elseif ($userRole === 'guru_pamong') {
        $gpId = (int) $userRefId;
        mysqli_stmt_bind_param($stmt, 'i', $gpId);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $penempatanRows[] = $row;
    }
    mysqli_stmt_close($stmt);

    // Ambil seluruh rincian skor per komponen untuk mapping ke modal/tabel
    $stmt = mysqli_prepare($conn, 'SELECT id_penempatan, id_komponen, skor_nilai FROM nilai_p3k');
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $nilaiMap[(int) $r['id_penempatan']][(int) $r['id_komponen']] = (float) $r['skor_nilai'];
    }
    mysqli_stmt_close($stmt);
} catch (mysqli_sql_exception $e) {
    error_log('Gagal memuat data penilaian P3K: ' . $e->getMessage());
    set_flash('error', 'Gagal memuat data penilaian P3K.');
}

$totalBobot = array_reduce($komponenList, static fn(float $c, array $k): float => $c + (float) $k['bobot_persen'], 0.0);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="space-y-6 pb-6">
  <!-- Komposisi Bobot Penilaian P3K -->
  <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] p-5 sm:p-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 pb-4 mb-4 border-b border-slate-100">
      <div>
        <h2 class="text-sm font-extrabold text-slate-900">Komposisi Bobot Penilaian P3K</h2>
        <p class="text-xs text-slate-500 mt-0.5">Acuan persentase kalkulasi nilai akhir berbobot mahasiswa</p>
      </div>
      <span class="inline-flex items-center self-start sm:self-auto gap-1.5 rounded-full px-3 py-1 text-xs font-extrabold border <?= abs($totalBobot - 100.0) < 0.01 ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200' ?>">
        <span class="w-1.5 h-1.5 rounded-full <?= abs($totalBobot - 100.0) < 0.01 ? 'bg-emerald-500' : 'bg-amber-500' ?>"></span>
        Total Bobot: <?= e(number_format($totalBobot, 0)) ?>%
      </span>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
      <?php foreach ($komponenList as $komp): ?>
        <div class="flex flex-col justify-between p-3.5 rounded-xl bg-slate-50/80 border border-slate-200/80 hover:border-[#800000]/30 hover:bg-red-50/20 transition-colors">
          <p class="text-xs font-semibold text-slate-700 leading-snug">
            <?= e($komp['nama_komponen']) ?>
          </p>
          <div class="mt-3 pt-2 border-t border-slate-200/60 flex items-baseline justify-between">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Bobot</span>
            <span class="text-lg font-extrabold text-[#800000]">
              <?= e(number_format((float) $komp['bobot_persen'], 0)) ?>%
            </span>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- Tabel Daftar Penilaian Mahasiswa P3K -->
  <section class="bg-white border border-slate-200/80 rounded-2xl shadow-[0_6px_24px_-4px_rgba(15,23,42,0.06)] overflow-hidden">
    <div class="p-5 sm:p-6 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3.5">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Rekap Nilai Akhir Mahasiswa P3K</h3>
        <p class="text-xs text-slate-500 mt-0.5">Menampilkan rincian skor per komponen dan nilai akhir berbobot.</p>
      </div>

      <div class="relative sm:w-72">
        <input type="text" id="nilaiSearchInput" placeholder="Cari NIM, nama, sekolah mitra..."
               class="w-full pl-9 pr-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
        <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse" id="nilaiTable">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="py-3.5 px-5 min-w-[210px]">Mahasiswa &amp; Sekolah</th>
            <?php foreach ($komponenList as $komp): ?>
              <th class="py-3.5 px-3 text-center min-w-[125px] leading-tight">
                <span class="block text-slate-600">
                  <?= e($komp['nama_komponen']) ?>
                </span>
                <span class="inline-block mt-1 px-1.5 py-0.5 rounded bg-red-50 text-[10px] font-extrabold text-[#800000]">
                  <?= e(number_format((float) $komp['bobot_persen'], 0)) ?>%
                </span>
              </th>
            <?php endforeach; ?>
            <th class="py-3.5 px-4 text-center">Nilai Akhir</th>
            <th class="py-3.5 px-4 text-center">Huruf</th>
            <?php if ($canGrade): ?>
              <th class="py-3.5 px-5 text-right">Aksi</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 text-sm">
          <?php if (empty($penempatanRows)): ?>
            <tr>
              <td colspan="<?= count($komponenList) + ($canGrade ? 4 : 3) ?>" class="py-10 px-4 text-center text-slate-500">
                Belum ada data penempatan P3K untuk dinilai.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($penempatanRows as $row): ?>
              <?php
              $idPen = (int) $row['id_penempatan'];
              $nilaiAkhir = (float) $row['nilai_akhir'];
              $pred = predikat_nilai($nilaiAkhir);
              $scoresForRow = $nilaiMap[$idPen] ?? [];
              $sudahDinilai = ((int) $row['komponen_terisi'] > 0);
              ?>
              <tr class="hover:bg-slate-50/80 transition-colors nilai-row">
                <td class="py-4 px-5 align-top">
                  <p class="font-bold text-slate-900">
                    <?= e($row['nama_mahasiswa']) ?>
                    <span class="text-xs font-normal text-slate-500">(<?= e($row['nim']) ?>)</span>
                  </p>
                  <p class="text-xs text-slate-500 mt-0.5"><?= e($row['nama_sekolah']) ?> &bull; <?= e($row['nama_periode']) ?></p>
                </td>
                <?php foreach ($komponenList as $komp): ?>
                  <?php $kId = (int) $komp['id_komponen']; ?>
                  <td class="py-4 px-3 text-center font-semibold text-slate-700 align-middle">
                    <?= isset($scoresForRow[$kId]) ? e(number_format($scoresForRow[$kId], 1)) : '<span class="text-slate-300">-</span>' ?>
                  </td>
                <?php endforeach; ?>
                <td class="py-4 px-4 text-center align-middle">
                  <span class="text-base font-extrabold <?= $nilaiAkhir > 0 ? 'text-emerald-700' : 'text-slate-400' ?>">
                    <?= $nilaiAkhir > 0 ? e(number_format($nilaiAkhir, 2)) : '-' ?>
                  </span>
                </td>
                <td class="py-4 px-4 text-center align-middle">
                  <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold border <?= e($pred['class']) ?>">
                    <?= e($pred['huruf']) ?>
                  </span>
                </td>
                <?php if ($canGrade): ?>
                  <td class="py-4 px-5 text-right whitespace-nowrap align-middle">
                    <div class="inline-flex items-center gap-1.5">
                      <button type="button"
                              class="btn-grade-p3k px-3 py-1.5 rounded-lg text-xs font-bold transition-colors <?= $sudahDinilai ? 'bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 font-semibold' : 'bg-emerald-700 hover:bg-emerald-800 text-white shadow-sm' ?>"
                              data-id="<?= e((string) $idPen) ?>"
                              data-mhs="<?= e($row['nim'] . ' - ' . $row['nama_mahasiswa'] . ' (' . $row['nama_sekolah'] . ')') ?>"
                              data-scores="<?= e(json_encode($scoresForRow, JSON_FORCE_OBJECT)) ?>">
                        <?= $sudahDinilai ? 'Edit Nilai' : 'Input Nilai' ?>
                      </button>
                      <?php if ($sudahDinilai): ?>
                        <form method="POST" action="<?= e($selfUrl) ?>" class="inline form-delete-confirm"
                              data-confirm-message="Reset seluruh nilai P3K untuk <?= e($row['nama_mahasiswa']) ?>?">
                          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                          <input type="hidden" name="action" value="hapus_nilai">
                          <input type="hidden" name="id_penempatan" value="<?= e((string) $idPen) ?>">
                          <button type="submit" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-red-50 text-red-700 hover:bg-red-100 border border-red-200 transition-colors">
                            Reset
                          </button>
                        </form>
                      <?php endif; ?>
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

<?php if ($canGrade): ?>
<!-- Modal Input / Edit Nilai P3K dengan Live Kalkulasi Berbobot -->
<div id="gradeModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl max-w-lg w-full p-6">
    <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
      <div>
        <h3 class="text-base font-extrabold text-slate-900">Input Penilaian P3K</h3>
        <p id="gradeStudentLabel" class="text-xs font-medium text-[#800000] mt-0.5">-</p>
      </div>
      <button type="button" id="closeGradeModal" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
    </div>

    <form method="POST" action="<?= e($selfUrl) ?>" class="space-y-3">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="simpan_nilai">
      <input type="hidden" name="id_penempatan" id="gradeIdPenempatan" value="0">

      <?php foreach ($komponenList as $komp): ?>
        <?php $kId = (int) $komp['id_komponen']; ?>
        <div class="flex items-center justify-between gap-4 p-3 rounded-xl bg-slate-50/90 border border-slate-200/80">
          <div class="min-w-0">
            <label for="skor_<?= e((string) $kId) ?>" class="block text-sm font-bold text-slate-800">
              <?= e($komp['nama_komponen']) ?>
            </label>
            <span class="text-xs font-semibold text-[#800000]">Bobot: <?= e(number_format((float) $komp['bobot_persen'], 0)) ?>%</span>
          </div>
          <input type="number"
                 id="skor_<?= e((string) $kId) ?>"
                 name="skor[<?= e((string) $kId) ?>]"
                 data-komponen-id="<?= e((string) $kId) ?>"
                 data-bobot="<?= e((string) $komp['bobot_persen']) ?>"
                 min="0" max="100" step="0.5" value="0" required
                 class="skor-input w-28 px-3 py-2 rounded-xl border border-slate-200 text-sm font-extrabold text-right text-slate-900 bg-white focus:outline-none focus:ring-2 focus:ring-[#800000]/20 focus:border-[#800000]">
        </div>
      <?php endforeach; ?>

      <div class="p-4 rounded-xl bg-emerald-50/90 border border-emerald-200 flex items-center justify-between">
        <div>
          <p class="text-xs font-extrabold uppercase tracking-wider text-emerald-800">Estimasi Nilai Akhir Berbobot</p>
          <p class="text-[11px] text-emerald-700">Dihitung otomatis sesuai bobot komponen</p>
        </div>
        <div class="text-right">
          <span id="liveNilaiAkhir" class="text-2xl font-extrabold text-emerald-700">0.00</span>
        </div>
      </div>

      <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
        <button type="button" id="cancelGradeModal" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">Batal</button>
        <button type="submit" class="px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-emerald-700 hover:bg-emerald-800 shadow-sm transition-colors">Simpan Nilai</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
  (function () {
    const searchInput = document.getElementById('nilaiSearchInput');
    const rows = document.querySelectorAll('#nilaiTable .nilai-row');

    if (searchInput) {
      searchInput.addEventListener('input', function () {
        const kw = searchInput.value.trim().toLowerCase();
        rows.forEach(function (row) {
          const text = (row.textContent || '').toLowerCase();
          row.style.display = (!kw || text.indexOf(kw) !== -1) ? '' : 'none';
        });
      });
    }

    const gradeModal = document.getElementById('gradeModal');
    const closeGradeBtn = document.getElementById('closeGradeModal');
    const cancelGradeBtn = document.getElementById('cancelGradeModal');
    const skorInputs = document.querySelectorAll('.skor-input');
    const liveNilaiEl = document.getElementById('liveNilaiAkhir');

    function recalcLiveScore() {
      let total = 0;
      skorInputs.forEach(function (inp) {
        const val = parseFloat(inp.value) || 0;
        const bobot = parseFloat(inp.getAttribute('data-bobot')) || 0;
        total += (val * bobot / 100);
      });
      if (liveNilaiEl) {
        liveNilaiEl.textContent = total.toFixed(2);
      }
    }

    skorInputs.forEach(function (inp) {
      inp.addEventListener('input', recalcLiveScore);
    });

    if (closeGradeBtn) closeGradeBtn.addEventListener('click', function () { window.toggleAppModal(gradeModal, false); });
    if (cancelGradeBtn) cancelGradeBtn.addEventListener('click', function () { window.toggleAppModal(gradeModal, false); });

    document.querySelectorAll('.btn-grade-p3k').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (!gradeModal) return;
        document.getElementById('gradeIdPenempatan').value = btn.getAttribute('data-id') || '0';
        document.getElementById('gradeStudentLabel').textContent = btn.getAttribute('data-mhs') || '-';
        let scores = {};
        try {
          scores = JSON.parse(btn.getAttribute('data-scores') || '{}');
        } catch (err) {
          scores = {};
        }
        skorInputs.forEach(function (inp) {
          const kId = inp.getAttribute('data-komponen-id');
          inp.value = (scores[kId] !== undefined) ? scores[kId] : '0';
        });
        recalcLiveScore();
        window.toggleAppModal(gradeModal, true);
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