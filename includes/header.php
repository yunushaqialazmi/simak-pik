<?php
/**
 * Komponen Header & Topbar Aplikasi SIMAK-PIK
 */

$pageTitleText = $page_title ?? 'Dashboard';
$pageSubtitleText = $page_subtitle ?? 'Sistem Informasi Monitoring P3K, Prestasi & SKPI';
$activeUsername = (string) ($activeUser['username'] ?? '');
$demoSwitchList = demo_switch_accounts();
$switchTargetUrl = app_base_url('index.php');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitleText) ?> — SIMAK-PIK UPI</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: {
            sans: ['"Plus Jakarta Sans"', 'ui-sans-serif', 'system-ui', 'sans-serif']
          }
        }
      }
    };
  </script>
</head>
<body class="bg-[#F8FAFC] text-slate-800 font-sans antialiased">
  <?php require __DIR__ . '/sidebar.php'; ?>

  <div class="lg:pl-64 min-h-screen flex flex-col">
    <!-- Topbar -->
    <header class="sticky top-0 z-20 h-16 bg-white border-b border-slate-200/90 border-t-[3px] border-t-red-700 px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-4">
      <div class="flex items-center gap-3 min-w-0">
        <button type="button" id="openSidebarBtn" class="lg:hidden p-2 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50" aria-label="Buka Navigasi">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
          </svg>
        </button>
        <div class="min-w-0">
          <h1 class="text-base sm:text-lg font-bold text-slate-900 truncate">
            <?= e($pageTitleText) ?>
          </h1>
          <p class="hidden md:block text-xs text-slate-500 truncate">
            <?= e($pageSubtitleText) ?>
          </p>
        </div>
      </div>

      <!-- Info Periode Akademik & Role Quick-Switcher -->
      <div class="flex items-center gap-2.5 shrink-0">
        <div class="hidden sm:flex items-center gap-2 px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 text-xs font-semibold">
          <span class="w-1.5 h-1.5 rounded-full bg-red-700"></span>
          <span>TA <?= e((string) ($activePeriod['tahun_ajaran'] ?? '-')) ?> &bull; <?= e((string) ($activePeriod['semester'] ?? '-')) ?></span>
        </div>

        <!-- Role Quick-Switcher Dropdown -->
        <div class="relative" id="roleSwitcherWrapper">
          <button type="button" id="roleSwitcherBtn" aria-expanded="false" aria-haspopup="true"
                  class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-white hover:bg-slate-50 text-slate-800 border border-slate-200 text-xs font-semibold shadow-2xs transition-colors">
            <span class="px-1.5 py-0.5 rounded bg-red-50 text-red-700 font-bold text-[11px]">
              <?= e(role_label((string) ($activeUser['role'] ?? ''))) ?>
            </span>
            <span class="hidden md:inline text-slate-700 font-medium truncate max-w-[150px]">
              <?= e((string) ($activeUser['nama_lengkap'] ?? $activeUsername)) ?>
            </span>
            <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
            </svg>
          </button>

          <div id="roleSwitcherMenu"
               class="hidden absolute right-0 mt-2 w-72 bg-white border border-slate-200 rounded-xl shadow-lg py-2 z-50">
            <div class="px-3.5 py-2 border-b border-slate-100 flex items-center justify-between">
              <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Ganti Peran Simulasi</span>
              <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold">Demo</span>
            </div>
            <div class="p-1.5 space-y-1">
              <?php foreach ($demoSwitchList as$acc): ?>
                <?php $isCurrent = ($activeUsername ===$acc['username']); ?>
                <form method="POST" action="<?= e($switchTargetUrl) ?>">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="quick_switch_role">
                  <input type="hidden" name="switch_username" value="<?= e($acc['username']) ?>">
                  <button type="submit"
                          class="w-full text-left px-3 py-2 rounded-lg flex items-center justify-between gap-2 transition-colors <?= $isCurrent ? 'bg-red-50 text-red-900 border border-red-200' : 'hover:bg-slate-50 text-slate-700' ?>">
                    <div class="min-w-0">
                      <p class="text-xs font-bold <?= $isCurrent ? 'text-red-800' : 'text-slate-800' ?>">
                        <?= e($acc['role_label']) ?>
                      </p>
                      <p class="text-[11px] text-slate-500 truncate">
                        <?= e($acc['subtitle']) ?> &bull; <code><?= e($acc['username']) ?></code>
                      </p>
                    </div>
                    <?php if ($isCurrent): ?>
                      <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-red-700 text-white shrink-0">Aktif</span>
                    <?php else: ?>
                      <span class="text-[11px] font-semibold text-red-700 shrink-0">Pilih &rarr;</span>
                    <?php endif; ?>
                  </button>
                </form>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>
    </header>

    <!-- Konten Utama -->
    <main class="flex-1 p-4 sm:p-6 lg:p-8 max-w-7xl w-full mx-auto">