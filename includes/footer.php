<?php
/**
 * Komponen Footer, Modal Konfirmasi Global, Toast Notification & Vanilla JS Interaktif
 */

$flashData = get_flash();
?>
    </main>

    <footer class="border-t border-slate-200 bg-white px-4 sm:px-6 py-3.5 text-xs text-slate-500 flex flex-col sm:flex-row items-center justify-between gap-2">
      <span>&copy; <?= date('Y') ?> <strong class="text-slate-700">SIMAK-PIK</strong> — Pendidikan Ilmu Komputer</span>
      <span class="text-slate-400">Academic Monitoring Suite</span>
    </footer>
  </div>

  <!-- Container Toast Notification -->
  <div id="toastContainer" class="fixed bottom-5 right-5 z-50 flex flex-col gap-2 max-w-sm w-full pointer-events-none px-4 sm:px-0"></div>

  <!-- Modal Konfirmasi Hapus / Aksi (Reusable Vanilla JS) -->
  <div id="confirmModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4" role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle">
    <div class="bg-white border border-slate-200 rounded-xl shadow-lg max-w-md w-full p-6">
      <div class="flex items-start gap-3">
        <div class="w-10 h-10 rounded-full bg-amber-50 text-amber-500 flex items-center justify-center shrink-0">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z" />
          </svg>
        </div>
        <div class="flex-1">
          <h3 id="confirmModalTitle" class="text-base font-bold text-slate-900">Konfirmasi Aksi</h3>
          <p id="confirmModalMessage" class="mt-1 text-sm text-slate-600">Apakah Anda yakin ingin melanjutkan tindakan ini?</p>
        </div>
      </div>
      <div class="mt-6 flex items-center justify-end gap-2.5">
        <button type="button" id="confirmCancelBtn" class="px-4 py-2 rounded-lg text-sm font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors">
          Batal
        </button>
        <button type="button" id="confirmProceedBtn" class="px-4 py-2 rounded-lg text-sm font-semibold text-white bg-emerald-700 hover:bg-emerald-800 transition-colors">
          Ya, Lanjutkan
        </button>
      </div>
    </div>
  </div>

  <script>
    (function () {
      // 1. Toggle Sidebar Mobile
      const sidebar = document.getElementById('appSidebar');
      const backdrop = document.getElementById('sidebarBackdrop');
      const openBtn = document.getElementById('openSidebarBtn');
      const closeBtn = document.getElementById('closeSidebarBtn');

      function openSidebar() {
        if (!sidebar || !backdrop) return;
        sidebar.classList.remove('-translate-x-full');
        backdrop.classList.remove('hidden');
      }

      function closeSidebar() {
        if (!sidebar || !backdrop) return;
        sidebar.classList.add('-translate-x-full');
        backdrop.classList.add('hidden');
      }

      if (openBtn) openBtn.addEventListener('click', openSidebar);
      if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
      if (backdrop) backdrop.addEventListener('click', closeSidebar);

      // 2. Role Quick-Switcher Dropdown di Topbar
      const switcherWrapper = document.getElementById('roleSwitcherWrapper');
      const switcherBtn = document.getElementById('roleSwitcherBtn');
      const switcherMenu = document.getElementById('roleSwitcherMenu');

      if (switcherBtn && switcherMenu && switcherWrapper) {
        switcherBtn.addEventListener('click', function (e) {
          e.stopPropagation();
          const isOpen = !switcherMenu.classList.contains('hidden');
          switcherMenu.classList.toggle('hidden', isOpen);
          switcherBtn.setAttribute('aria-expanded', String(!isOpen));
        });

        document.addEventListener('click', function (e) {
          if (!switcherWrapper.contains(e.target)) {
            switcherMenu.classList.add('hidden');
            switcherBtn.setAttribute('aria-expanded', 'false');
          }
        });
      }

      // 3. Helper Modal Global + Tutup saat klik backdrop / Escape
      window.toggleAppModal = function (modal, show) {
        if (!modal) return;
        modal.classList.toggle('hidden', !show);
        modal.classList.toggle('flex', show);
      };

      document.querySelectorAll('[role="dialog"]').forEach(function (dlg) {
        dlg.addEventListener('click', function (e) {
          if (e.target === dlg) {
            dlg.classList.add('hidden');
            dlg.classList.remove('flex');
          }
        });
      });

      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
          if (switcherMenu) switcherMenu.classList.add('hidden');
          document.querySelectorAll('[role="dialog"].flex').forEach(function (dlg) {
            dlg.classList.add('hidden');
            dlg.classList.remove('flex');
          });
        }
      });

      // 4. Toast Notification (Global)
      window.showToast = function (message, type) {
        const container = document.getElementById('toastContainer');
        if (!container) return;

        const isError = type === 'error';
        const isWarn = type === 'warning';
        const badgeClass = isError
          ? 'bg-red-600 text-white'
          : (isWarn ? 'bg-amber-500 text-white' : 'bg-emerald-700 text-white');
        const borderClass = isError
          ? 'border-red-200'
          : (isWarn ? 'border-amber-200' : 'border-emerald-200');

        const toast = document.createElement('div');
        toast.className = 'pointer-events-auto flex items-center gap-3 bg-white border ' + borderClass + ' rounded-xl shadow-md px-4 py-3 text-sm text-slate-800 transition-all duration-300';

        const dot = document.createElement('span');
        dot.className = 'w-6 h-6 rounded-lg flex items-center justify-center text-xs font-bold shrink-0 ' + badgeClass;
        dot.textContent = isError ? '!' : (isWarn ? '!' : '✓');

        const text = document.createElement('span');
        text.className = 'flex-1 font-medium';
        text.textContent = message;

        toast.appendChild(dot);
        toast.appendChild(text);
        container.appendChild(toast);

        setTimeout(function () {
          toast.classList.add('opacity-0', 'translate-y-2');
          setTimeout(function () {
            toast.remove();
          }, 300);
        }, 3800);
      };

      // 5. Reusable Confirm Modal
      let pendingConfirmCallback = null;
      const confirmModal = document.getElementById('confirmModal');
      const confirmMsg = document.getElementById('confirmModalMessage');
      const confirmCancelBtn = document.getElementById('confirmCancelBtn');
      const confirmProceedBtn = document.getElementById('confirmProceedBtn');

      window.openConfirmModal = function (message, onConfirm) {
        if (!confirmModal || !confirmMsg) return;
        confirmMsg.textContent = message || 'Apakah Anda yakin ingin melanjutkan tindakan ini?';
        pendingConfirmCallback = typeof onConfirm === 'function' ? onConfirm : null;
        confirmModal.classList.remove('hidden');
        confirmModal.classList.add('flex');
      };

      function closeConfirmModal() {
        if (!confirmModal) return;
        confirmModal.classList.add('hidden');
        confirmModal.classList.remove('flex');
        pendingConfirmCallback = null;
      }

      if (confirmCancelBtn) confirmCancelBtn.addEventListener('click', closeConfirmModal);
      if (confirmProceedBtn) {
        confirmProceedBtn.addEventListener('click', function () {
          const cb = pendingConfirmCallback;
          closeConfirmModal();
          if (cb) cb();
        });
      }

      <?php if ($flashData !== null): ?>
      window.showToast(
        <?= json_encode((string) ($flashData['message'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
        <?= json_encode((string) ($flashData['type'] ?? 'success'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>
      );
      <?php endif; ?>
    })();
  </script>
</body>
</html>
