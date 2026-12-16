# Aturan Sistem Proyek — SIMAK-PIK

Patuhi seluruh aturan pada @[PROJECT_RULES.md](PROJECT_RULES.md) secara ketat untuk setiap file yang dibuat atau dimodifikasi dalam proyek **SIMAK-PIK (Sistem Informasi Monitoring P3K, Prestasi, dan Aktivitas Kemahasiswaan Pendidikan Ilmu Komputer)**.

Ringkasan aturan wajib:
1. **Backend:** PHP Native minimal PHP 8.1 (prosedural/modular, tanpa framework) dengan ekstensi `mysqli`.
2. **Database & Keamanan Query:** MySQL (Laragon/phpMyAdmin). Semua query yang menerima input user WAJIB menggunakan Prepared Statements (`mysqli_prepare`, `mysqli_stmt_bind_param`, `mysqli_stmt_execute`).
3. **Keamanan Output:** Semua data teks dari database yang dicetak ke HTML wajib dibungkus `htmlspecialchars()`.
4. **Koneksi:** Satu file terpusat `config/koneksi.php` dengan blok `try-catch (mysqli_sql_exception $e)` dan user MySQL khusus (bukan `root`).
5. **Frontend:** HTML5, Tailwind CSS via CDN, dan Vanilla JavaScript (modal, filter tabel, konfirmasi hapus, toast).
6. **Identitas Visual:** Tema *Modern Academic Emerald & Slate* (`emerald-700`, `emerald-50`, `amber-500`, `slate-50`, `white`, `slate-800`, `slate-200`), sidebar kiri tetap (*collapsible* di mobile), topbar (role user aktif & periode akademik), card `rounded-xl` shadow halus, font `'Plus Jakarta Sans'` atau `'Inter'`.
7. **Struktur Folder:** `/config/koneksi.php`, `/database/simak_pik.sql`, `/includes/` (`header.php`, `sidebar.php`, `footer.php`, `auth_check.php`), `/modules/` (`p3k/`, `prestasi/`, `skpi/`, `master/`, `laporan/`), `/uploads/` (`perangkat_ajar/`, `logbook/`, `sertifikat/`, `lpj/`).
