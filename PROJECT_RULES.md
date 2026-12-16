# PROJECT RULES — SIMAK-PIK

**Nama Aplikasi:** SIMAK-PIK (Sistem Informasi Monitoring P3K, Prestasi, dan Aktivitas Kemahasiswaan Pendidikan Ilmu Komputer)

Dokumen ini adalah aturan wajib yang harus dipatuhi secara ketat pada seluruh file, modul, dan tahap pengembangan aplikasi SIMAK-PIK.

---

## 1. Tech Stack & Arsitektur

- **Backend:**
  - PHP Native minimal **PHP 8.1** dengan gaya penulisan **prosedural / modular** (tanpa framework).
  - Ekstensi database wajib menggunakan **`mysqli`**.
- **Database & Keamanan Query:**
  - DBMS: **MySQL** (Laragon / phpMyAdmin).
  - Semua query SQL yang menerima input dari user (GET, POST, SESSION, atau sumber eksternal lain) **WAJIB** menggunakan Prepared Statements (`mysqli_prepare`, `mysqli_stmt_bind_param`, `mysqli_stmt_execute`). Dilarang keras menyisipkan variabel input langsung ke dalam string query.
- **Keamanan Output (XSS Prevention):**
  - Semua data teks yang berasal dari database atau input user dan dicetak ke HTML **WAJIB** dibungkus menggunakan `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` (atau `htmlspecialchars()`).
- **Koneksi Database Terpusat:**
  - Seluruh koneksi database menggunakan satu file terpusat: `config/koneksi.php`.
  - Wajib mengaktifkan exception/error reporting `mysqli` yang aman dan membungkus koneksi dalam blok `try-catch (mysqli_sql_exception $e)`.
  - **WAJIB** menggunakan user MySQL khusus untuk aplikasi (bukan `root`), dengan hak akses sesuai kebutuhan database SIMAK-PIK.
- **Frontend:**
  - **HTML5** semantik.
  - **Tailwind CSS** via **CDN**.
  - **Vanilla JavaScript** untuk seluruh interaktivitas antarmuka: modal dialog, filter/pencarian tabel, konfirmasi hapus, toggle sidebar responsif, dan notifikasi toast (tanpa jQuery atau framework JS eksternal).

---

## 2. Identitas Visual & Desain (Anti-Template)

- **Tema Visual:** *"Modern Academic Emerald & Slate"* — tampilan elegan, bersih, akademik, profesional, dan berbeda dari biru standar kampus.
- **Palet Warna Tailwind CSS:**
  - **Primary (`Emerald`):**
    - `emerald-700` untuk tombol utama, indikator/header aktif, dan elemen aksi primer.
    - `emerald-50` untuk highlight lembut, background menu aktif, atau aksen kartu ringan.
  - **Accent (`Amber`):**
    - `amber-500` untuk badge prestasi, status pending/menunggu verifikasi, dan aksen penting.
  - **Neutral / Background (`Slate` & `White`):**
    - `slate-50` untuk latar belakang halaman.
    - `white` untuk card, panel, dan tabel.
    - `slate-800` untuk teks utama.
    - `slate-200` untuk garis tepi (border).
- **Layout Aplikasi:**
  - **Sidebar navigasi tetap di kiri** (dapat dilipat / *collapsible* pada tampilan mobile).
  - **Topbar** di bagian atas yang menampilkan informasi **role user aktif** dan **periode akademik** yang sedang berjalan.
  - **Konten utama** berbasis **Card** dengan sudut `rounded-xl` dan bayangan halus (`shadow-sm` / shadow halus).
- **Tipografi:**
  - Menggunakan font **'Plus Jakarta Sans'** atau **'Inter'** dari Google Fonts.

---

## 3. Standar Struktur Folder

Seluruh file proyek harus mengikuti struktur direktori berikut:

```text
/
├── PROJECT_RULES.md
├── config/
│   └── koneksi.php
├── database/
│   └── simak_pik.sql
├── includes/
│   ├── header.php
│   ├── sidebar.php
│   ├── footer.php
│   └── auth_check.php
├── modules/
│   ├── p3k/
│   ├── prestasi/
│   ├── skpi/
│   ├── master/
│   └── laporan/
└── uploads/
    ├── perangkat_ajar/
    ├── logbook/
    ├── sertifikat/
    └── lpj/
```

---

## 4. Checklist Kepatuhan Sebelum Kode Disimpan

1. Apakah query dengan input user sudah memakai `mysqli_prepare` + `mysqli_stmt_bind_param` + `mysqli_stmt_execute`?
2. Apakah semua output teks dari database ke HTML sudah memakai `htmlspecialchars()`?
3. Apakah koneksi memanggil `config/koneksi.php` dengan user non-`root` dan blok `try-catch (mysqli_sql_exception $e)`?
4. Apakah tampilan sudah konsisten menggunakan palet *Modern Academic Emerald & Slate*, font Google Fonts (`Plus Jakarta Sans` / `Inter`), Tailwind CDN, dan Vanilla JS?
5. Apakah file ditempatkan sesuai standar struktur folder di atas?
