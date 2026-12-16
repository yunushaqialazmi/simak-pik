<?php
/**
 * Komponen Sidebar Navigasi Tetap ala SPOT / SAUPI UPI
 */

$userRole = (string) ($activeUser['role'] ?? 'mahasiswa');
$currentNav = $active_menu ?? 'dashboard';
$displayNama = (string) ($activeUser['nama_lengkap'] ?? $activeUser['nama'] ?? $activeUser['username'] ?? 'Pengguna');

$menuSections = [
    [
        'title' => 'Utama',
        'items' => [
            [
                'key'   => 'dashboard',
                'label' => 'Dashboard',
                'href'  => app_base_url('index.php'),
                'roles' => ['mahasiswa', 'dosen', 'guru_pamong', 'admin_prodi'],
                'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />',
            ],
        ],
    ],
    [
        'title' => 'Program P3K',
        'items' => [
            [
                'key'   => 'p3k_pendaftaran',
                'label' => ($userRole === 'admin_prodi') ? 'Penempatan P3K' : 'Pendaftaran P3K',
                'href'  => app_base_url('modules/p3k/pendaftaran.php'),
                'roles' => ['mahasiswa', 'admin_prodi'],
                'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />',
            ],
            [
                'key'   => 'p3k_perangkat',
                'label' => 'Perangkat Ajar',
                'href'  => app_base_url('modules/p3k/perangkat_ajar.php'),
                'roles' => ['mahasiswa', 'dosen', 'guru_pamong', 'admin_prodi'],
                'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />',
            ],
            [
                'key'   => 'p3k_logbook',
                'label' => ($userRole === 'mahasiswa') ? 'Logbook Kegiatan' : 'Validasi Logbook',
                'href'  => app_base_url('modules/p3k/logbook.php'),
                'roles' => ['mahasiswa', 'dosen', 'guru_pamong', 'admin_prodi'],
                'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />',
            ],
            [
                'key'   => 'p3k_nilai',
                'label' => 'Penilaian P3K',
                'href'  => app_base_url('modules/p3k/penilaian.php'),
                'roles' => ['mahasiswa', 'dosen', 'guru_pamong', 'admin_prodi'],
                'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z" />',
            ],
        ],
    ],
    [
        'title' => 'Prestasi & Lomba',
        'items' => [
            [
                'key'   => 'prestasi_tim',
                'label' => 'Tim & Kompetisi',
                'href'  => app_base_url('modules/prestasi/tim_lomba.php'),
                'roles' => ['mahasiswa', 'dosen', 'admin_prodi'],
                'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />',
            ],
            [
                'key'   => 'prestasi_dana',
                'label' => ($userRole === 'admin_prodi') ? 'Persetujuan Dana' : 'Pengajuan Dana',
                'href'  => app_base_url('modules/prestasi/pengajuan_dana.php'),
                'roles' => ['mahasiswa', 'admin_prodi'],
                'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />',
            ],
            [
                'key'   => 'prestasi_capaian',
                'label' => 'Prestasi & LPJ',
                'href'  => app_base_url('modules/prestasi/prestasi_lpj.php'),
                'roles' => ['mahasiswa', 'dosen', 'admin_prodi'],
                'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z" />',
            ],
        ],
    ],
    [
        'title' => 'Kemahasiswaan & SKPI',
        'items' => [
            [
                'key'   => 'skpi_organisasi',
                'label' => 'Organisasi & Panitia',
                'href'  => app_base_url('modules/skpi/aktivitas.php'),
                'roles' => ['mahasiswa', 'admin_prodi'],
                'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />',
            ],
            [
                'key'   => 'skpi_klaim',
                'label' => ($userRole === 'admin_prodi') ? 'Validasi Klaim SKPI' : 'Klaim Poin SKPI',
                'href'  => app_base_url('modules/skpi/klaim_skpi.php'),
                'roles' => ['mahasiswa', 'admin_prodi'],
                'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z" />',
            ],
            [
                'key'   => 'skpi_dokumen',
                'label' => 'Dokumen & Transkrip',
                'href'  => app_base_url('modules/skpi/dokumen_skpi.php'),
                'roles' => ['mahasiswa', 'admin_prodi'],
                'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />',
            ],
        ],
    ],
    [
        'title' => 'Pelaporan',
        'items' => [
            [
                'key'   => 'laporan_terpadu',
                'label' => 'Laporan Rekapitulasi',
                'href'  => app_base_url('modules/laporan/rekapitulasi.php'),
                'roles' => ['dosen', 'admin_prodi'],
                'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />',
            ],
        ],
    ],
];
?>
<style>
  .upi-sidebar-scroll::-webkit-scrollbar { width: 4px; }
  .upi-sidebar-scroll::-webkit-scrollbar-track { background: transparent; }
  .upi-sidebar-scroll::-webkit-scrollbar-thumb { background: rgba(255, 255, 255, 0.16); border-radius: 9999px; }
  .upi-sidebar-scroll:hover::-webkit-scrollbar-thumb { background: rgba(251, 191, 36, 0.45); }
</style>

<!-- Backdrop Sidebar Mobile -->
<div id="sidebarBackdrop" class="fixed inset-0 z-30 bg-red-950/60 backdrop-blur-[1px] hidden lg:hidden" aria-hidden="true"></div>

<!-- Sidebar Navigasi Tetap khas UPI (Merah Marun & Emas) -->
<aside id="appSidebar" class="fixed inset-y-0 left-0 z-40 w-64 bg-gradient-to-b from-red-900 via-[#881313] to-red-950 text-red-100 border-r border-red-800/70 flex flex-col transform -translate-x-full lg:translate-x-0 transition-transform duration-200 ease-in-out shadow-xl">
  <!-- Brand Header dengan Logo SIMAK-PIK Transparan -->
  <div class="h-20 px-4 border-b border-white/10 flex items-center justify-between shrink-0 bg-black/15">
    <a href="<?= e(app_base_url('index.php')) ?>" class="flex items-center gap-3 group min-w-0">
      <img src="<?= e(app_base_url('image/logo.png')) ?>"
           alt="Logo SIMAK-PIK UPI"
           class="w-12 h-12 object-contain shrink-0 drop-shadow-sm group-hover:scale-105 transition-transform">
      <div class="min-w-0">
        <div class="text-base font-extrabold tracking-tight text-white leading-tight">
          SIMAK-<span class="text-amber-300">PIK</span>
        </div>
        <div class="text-[11px] font-medium text-red-200/80 truncate leading-tight">FPMIPA &bull; UPI</div>
      </div>
    </a>
    <button type="button" id="closeSidebarBtn" class="lg:hidden p-1.5 rounded-lg text-red-200 hover:bg-white/10 hover:text-white" aria-label="Tutup Menu">
      <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
      </svg>
    </button>
  </div>

  <!-- Daftar Menu Sesuai Role -->
  <nav class="upi-sidebar-scroll flex-1 overflow-y-auto px-3 py-3.5 space-y-4">
    <?php foreach ($menuSections as $section): ?>
      <?php
      $visibleItems = array_filter($section['items'], static function (array $item) use ($userRole): bool {
          return in_array($userRole, $item['roles'], true);
      });
      if (empty($visibleItems)) {
          continue;
      }
      ?>
      <div>
        <p class="px-3 mb-1 text-[10px] font-bold uppercase tracking-wider text-amber-300/75">
          <?= e($section['title']) ?>
        </p>
        <ul class="space-y-0.5">
          <?php foreach ($visibleItems as $item): ?>
            <?php $isActive = ($currentNav === $item['key']); ?>
            <li>
              <a href="<?= e($item['href']) ?>"
                 class="group flex items-center gap-2.5 px-3 py-2 rounded-xl text-[13px] transition-all duration-150 <?= $isActive ? 'bg-amber-400 text-red-950 font-extrabold shadow-sm' : 'text-red-100/90 font-medium hover:bg-white/10 hover:text-white hover:translate-x-0.5' ?>">
                <svg class="w-4 h-4 shrink-0 transition-transform duration-150 <?= $isActive ? 'text-red-950' : 'text-red-300 group-hover:text-amber-300' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <?= $item['icon'] ?>
                </svg>
                <span class="truncate"><?= e($item['label']) ?></span>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endforeach; ?>
  </nav>

  <!-- Profil & Tombol Keluar -->
  <div class="p-3 border-t border-white/10 bg-black/20 space-y-2 shrink-0">
    <div class="flex items-center gap-2.5 px-1">
      <div class="w-8 h-8 rounded-full bg-amber-400 text-red-950 text-xs font-extrabold flex items-center justify-center shrink-0 shadow-sm">
        <?= e(strtoupper(substr($displayNama, 0, 1))) ?>
      </div>
      <div class="min-w-0">
        <p class="text-xs font-bold text-white truncate">
          <?= e($displayNama) ?>
        </p>
        <p class="text-[11px] text-amber-300/90 font-medium truncate">
          <?= e(role_label($userRole)) ?>
        </p>
      </div>
    </div>

    <a href="<?= e(app_base_url('logout.php')) ?>"
       class="flex items-center justify-center gap-2 w-full px-3 py-1.5 rounded-xl text-xs font-bold text-white bg-white/10 hover:bg-red-700 border border-white/15 transition-colors">
      <svg class="w-3.5 h-3.5 text-amber-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
      </svg>
      <span>Keluar Sesi</span>
    </a>
  </div>
</aside>