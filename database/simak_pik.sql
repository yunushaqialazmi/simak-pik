-- ============================================================================
-- SIMAK-PIK: Sistem Informasi Monitoring P3K, Prestasi, dan Aktivitas
--            Kemahasiswaan Pendidikan Ilmu Komputer
-- File     : database/simak_pik.sql
-- Engine   : MySQL 8.0+ / MariaDB 10.4+ (InnoDB, utf8mb4)
-- Arsitektur: 34 Tabel Ternormalisasi (3NF), 3 Views, 3 Triggers, Dummy Data
-- ============================================================================

-- ============================================================================
-- PENGATURAN USER MYSQL KHUSUS (WAJIB NON-ROOT SESUAI PROJECT_RULES.md)
-- Jalankan perintah berikut satu kali sebagai user root / administrator MySQL:
-- ----------------------------------------------------------------------------
-- CREATE DATABASE IF NOT EXISTS `db_simak_pik`
--   CHARACTER SET utf8mb4
--   COLLATE utf8mb4_unicode_ci;
--
-- CREATE USER IF NOT EXISTS 'user_simakpik'@'localhost'
--   IDENTIFIED BY 'simakpik2026';
--
-- GRANT ALL PRIVILEGES ON `db_simak_pik`.* TO 'user_simakpik'@'localhost';
-- FLUSH PRIVILEGES;
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `db_simak_pik`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `db_simak_pik`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================================
-- BERSIHKAN OBJEK LAMA (JIKA RE-IMPORT)
-- ============================================================================
DROP VIEW IF EXISTS `v_rekap_delegasi_prestasi`;
DROP VIEW IF EXISTS `v_rekap_poin_skpi`;
DROP VIEW IF EXISTS `v_monitoring_p3k`;

DROP TRIGGER IF EXISTS `trg_rincian_after_insert`;
DROP TRIGGER IF EXISTS `trg_rincian_after_update`;
DROP TRIGGER IF EXISTS `trg_rincian_after_delete`;

DROP TABLE IF EXISTS `dokumen_skpi`;
DROP TABLE IF EXISTS `klaim_skpi`;
DROP TABLE IF EXISTS `kategori_skpi`;
DROP TABLE IF EXISTS `kepanitiaan_mahasiswa`;
DROP TABLE IF EXISTS `peran_panitia`;
DROP TABLE IF EXISTS `kegiatan_kemahasiswaan`;
DROP TABLE IF EXISTS `keanggotaan_organisasi`;
DROP TABLE IF EXISTS `organisasi`;
DROP TABLE IF EXISTS `jabatan_organisasi`;
DROP TABLE IF EXISTS `lpj_delegasi`;
DROP TABLE IF EXISTS `rincian_anggaran`;
DROP TABLE IF EXISTS `pengajuan_dana`;
DROP TABLE IF EXISTS `prestasi`;
DROP TABLE IF EXISTS `anggota_tim_lomba`;
DROP TABLE IF EXISTS `tim_lomba`;
DROP TABLE IF EXISTS `kategori_lomba`;
DROP TABLE IF EXISTS `bimbingan_kompetisi`;
DROP TABLE IF EXISTS `kompetisi`;
DROP TABLE IF EXISTS `penyelenggara_lomba`;
DROP TABLE IF EXISTS `nilai_p3k`;
DROP TABLE IF EXISTS `komponen_nilai_p3k`;
DROP TABLE IF EXISTS `logbook_p3k`;
DROP TABLE IF EXISTS `perangkat_ajar`;
DROP TABLE IF EXISTS `penempatan_p3k`;
DROP TABLE IF EXISTS `pendaftaran_p3k`;
DROP TABLE IF EXISTS `guru_pamong`;
DROP TABLE IF EXISTS `pembinaan_sekolah`;
DROP TABLE IF EXISTS `sekolah_mitra`;
DROP TABLE IF EXISTS `periode_p3k`;
DROP TABLE IF EXISTS `admin_prodi`;
DROP TABLE IF EXISTS `dosen`;
DROP TABLE IF EXISTS `mahasiswa`;
DROP TABLE IF EXISTS `tahun_akademik`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- 1. SUB-SISTEM MASTER & PENGGUNA (5 TABEL)
-- ============================================================================

CREATE TABLE `users` (
  `id_user` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('mahasiswa','dosen','guru_pamong','admin_prodi') NOT NULL,
  `ref_id` VARCHAR(30) NOT NULL,
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `uq_users_username` (`username`),
  KEY `idx_users_role_ref` (`role`, `ref_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tahun_akademik` (
  `id_tahun_akademik` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tahun_ajaran` VARCHAR(9) NOT NULL,
  `semester` ENUM('Ganjil','Genap') NOT NULL,
  `status_aktif` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id_tahun_akademik`),
  UNIQUE KEY `uq_tahun_semester` (`tahun_ajaran`, `semester`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `mahasiswa` (
  `nim` VARCHAR(20) NOT NULL,
  `nama_mahasiswa` VARCHAR(100) NOT NULL,
  `angkatan` YEAR NOT NULL,
  `email` VARCHAR(100) NOT NULL,
  `no_hp` VARCHAR(20) NOT NULL,
  PRIMARY KEY (`nim`),
  UNIQUE KEY `uq_mahasiswa_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `dosen` (
  `nip` VARCHAR(25) NOT NULL,
  `nama_dosen` VARCHAR(100) NOT NULL,
  `bidang_keahlian` VARCHAR(100) NOT NULL,
  `email_dosen` VARCHAR(100) NOT NULL,
  PRIMARY KEY (`nip`),
  UNIQUE KEY `uq_dosen_email` (`email_dosen`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `admin_prodi` (
  `id_admin` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_admin` VARCHAR(100) NOT NULL,
  `username` VARCHAR(50) NOT NULL,
  PRIMARY KEY (`id_admin`),
  UNIQUE KEY `uq_admin_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 2. SUB-SISTEM P3K / MAGANG KEPENDIDIKAN (10 TABEL)
-- ============================================================================

CREATE TABLE `periode_p3k` (
  `id_periode_p3k` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_tahun_akademik` INT UNSIGNED NOT NULL,
  `nama_periode` VARCHAR(100) NOT NULL,
  `tgl_mulai` DATE NOT NULL,
  `tgl_selesai` DATE NOT NULL,
  PRIMARY KEY (`id_periode_p3k`),
  UNIQUE KEY `uq_periode_nama` (`nama_periode`),
  KEY `idx_periode_ta` (`id_tahun_akademik`),
  CONSTRAINT `fk_periode_ta`
    FOREIGN KEY (`id_tahun_akademik`) REFERENCES `tahun_akademik` (`id_tahun_akademik`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sekolah_mitra` (
  `id_sekolah` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_sekolah` VARCHAR(120) NOT NULL,
  `alamat_sekolah` TEXT NOT NULL,
  `kuota` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (`id_sekolah`),
  UNIQUE KEY `uq_sekolah_nama` (`nama_sekolah`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `pembinaan_sekolah` (
  `id_pembinaan` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nip` VARCHAR(25) NOT NULL,
  `id_sekolah` INT UNSIGNED NOT NULL,
  `tahun_mulai` YEAR NOT NULL,
  PRIMARY KEY (`id_pembinaan`),
  UNIQUE KEY `uq_pembinaan_unik` (`nip`, `id_sekolah`, `tahun_mulai`),
  KEY `idx_pembinaan_sekolah` (`id_sekolah`),
  CONSTRAINT `fk_pembinaan_dosen`
    FOREIGN KEY (`nip`) REFERENCES `dosen` (`nip`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_pembinaan_sekolah`
    FOREIGN KEY (`id_sekolah`) REFERENCES `sekolah_mitra` (`id_sekolah`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `guru_pamong` (
  `id_guru_pamong` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_sekolah` INT UNSIGNED NOT NULL,
  `nama_guru` VARCHAR(100) NOT NULL,
  `mata_pelajaran` VARCHAR(80) NOT NULL,
  PRIMARY KEY (`id_guru_pamong`),
  KEY `idx_gp_sekolah` (`id_sekolah`),
  CONSTRAINT `fk_gp_sekolah`
    FOREIGN KEY (`id_sekolah`) REFERENCES `sekolah_mitra` (`id_sekolah`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `pendaftaran_p3k` (
  `id_pendaftaran` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nim` VARCHAR(20) NOT NULL,
  `id_periode_p3k` INT UNSIGNED NOT NULL,
  `tgl_daftar` DATE NOT NULL,
  `status_verifikasi` ENUM('Menunggu','Disetujui','Ditolak') NOT NULL DEFAULT 'Menunggu',
  PRIMARY KEY (`id_pendaftaran`),
  UNIQUE KEY `uq_daftar_mhs_periode` (`nim`, `id_periode_p3k`),
  KEY `idx_daftar_periode` (`id_periode_p3k`),
  CONSTRAINT `fk_daftar_mahasiswa`
    FOREIGN KEY (`nim`) REFERENCES `mahasiswa` (`nim`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_daftar_periode`
    FOREIGN KEY (`id_periode_p3k`) REFERENCES `periode_p3k` (`id_periode_p3k`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `penempatan_p3k` (
  `id_penempatan` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_pendaftaran` INT UNSIGNED NOT NULL,
  `id_sekolah` INT UNSIGNED NOT NULL,
  `nip` VARCHAR(25) NOT NULL,
  `id_guru_pamong` INT UNSIGNED NOT NULL,
  `tgl_penempatan` DATE NOT NULL,
  PRIMARY KEY (`id_penempatan`),
  UNIQUE KEY `uq_penempatan_pendaftaran` (`id_pendaftaran`),
  KEY `idx_penempatan_sekolah` (`id_sekolah`),
  KEY `idx_penempatan_dosen` (`nip`),
  KEY `idx_penempatan_gp` (`id_guru_pamong`),
  CONSTRAINT `fk_penempatan_pendaftaran`
    FOREIGN KEY (`id_pendaftaran`) REFERENCES `pendaftaran_p3k` (`id_pendaftaran`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_penempatan_sekolah`
    FOREIGN KEY (`id_sekolah`) REFERENCES `sekolah_mitra` (`id_sekolah`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_penempatan_dosen`
    FOREIGN KEY (`nip`) REFERENCES `dosen` (`nip`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_penempatan_gp`
    FOREIGN KEY (`id_guru_pamong`) REFERENCES `guru_pamong` (`id_guru_pamong`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `perangkat_ajar` (
  `id_perangkat` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_penempatan` INT UNSIGNED NOT NULL,
  `judul_perangkat` VARCHAR(150) NOT NULL,
  `jenis_dokumen` ENUM('Modul Ajar','RPP','Silabus','LKPD','Media Pembelajaran','Instrumen Evaluasi') NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  PRIMARY KEY (`id_perangkat`),
  KEY `idx_perangkat_penempatan` (`id_penempatan`),
  CONSTRAINT `fk_perangkat_penempatan`
    FOREIGN KEY (`id_penempatan`) REFERENCES `penempatan_p3k` (`id_penempatan`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `logbook_p3k` (
  `id_logbook` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_penempatan` INT UNSIGNED NOT NULL,
  `tanggal_kegiatan` DATE NOT NULL,
  `jam_mengajar` DECIMAL(4,1) NOT NULL,
  `uraian_aktivitas` TEXT NOT NULL,
  `bukti_foto` VARCHAR(255) DEFAULT NULL,
  `status_validasi` ENUM('Menunggu','Disetujui','Revisi') NOT NULL DEFAULT 'Menunggu',
  `catatan_evaluasi` TEXT DEFAULT NULL,
  PRIMARY KEY (`id_logbook`),
  KEY `idx_logbook_penempatan` (`id_penempatan`),
  CONSTRAINT `fk_logbook_penempatan`
    FOREIGN KEY (`id_penempatan`) REFERENCES `penempatan_p3k` (`id_penempatan`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `komponen_nilai_p3k` (
  `id_komponen` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_komponen` VARCHAR(100) NOT NULL,
  `bobot_persen` DECIMAL(5,2) NOT NULL,
  PRIMARY KEY (`id_komponen`),
  UNIQUE KEY `uq_komponen_nama` (`nama_komponen`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `nilai_p3k` (
  `id_nilai_p3k` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_penempatan` INT UNSIGNED NOT NULL,
  `id_komponen` INT UNSIGNED NOT NULL,
  `skor_nilai` DECIMAL(5,2) NOT NULL,
  PRIMARY KEY (`id_nilai_p3k`),
  UNIQUE KEY `uq_nilai_penempatan_komponen` (`id_penempatan`, `id_komponen`),
  KEY `idx_nilai_komponen` (`id_komponen`),
  CONSTRAINT `fk_nilai_penempatan`
    FOREIGN KEY (`id_penempatan`) REFERENCES `penempatan_p3k` (`id_penempatan`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_nilai_komponen`
    FOREIGN KEY (`id_komponen`) REFERENCES `komponen_nilai_p3k` (`id_komponen`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 3. SUB-SISTEM PRESTASI & DELEGASI LOMBA (10 TABEL)
-- ============================================================================

CREATE TABLE `penyelenggara_lomba` (
  `id_penyelenggara` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_penyelenggara` VARCHAR(120) NOT NULL,
  `tingkat_instansi` ENUM('Universitas','Regional','Nasional','Internasional') NOT NULL,
  PRIMARY KEY (`id_penyelenggara`),
  UNIQUE KEY `uq_penyelenggara_nama` (`nama_penyelenggara`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `kompetisi` (
  `id_kompetisi` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_penyelenggara` INT UNSIGNED NOT NULL,
  `nama_kompetisi` VARCHAR(150) NOT NULL,
  `tgl_pelaksanaan` DATE NOT NULL,
  PRIMARY KEY (`id_kompetisi`),
  KEY `idx_kompetisi_penyelenggara` (`id_penyelenggara`),
  CONSTRAINT `fk_kompetisi_penyelenggara`
    FOREIGN KEY (`id_penyelenggara`) REFERENCES `penyelenggara_lomba` (`id_penyelenggara`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `bimbingan_kompetisi` (
  `id_bimbingan` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nip` VARCHAR(25) NOT NULL,
  `id_kompetisi` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id_bimbingan`),
  UNIQUE KEY `uq_bimbingan_unik` (`nip`, `id_kompetisi`),
  KEY `idx_bimbingan_kompetisi` (`id_kompetisi`),
  CONSTRAINT `fk_bimbingan_dosen`
    FOREIGN KEY (`nip`) REFERENCES `dosen` (`nip`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_bimbingan_kompetisi`
    FOREIGN KEY (`id_kompetisi`) REFERENCES `kompetisi` (`id_kompetisi`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `kategori_lomba` (
  `id_kategori_lomba` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_kompetisi` INT UNSIGNED NOT NULL,
  `nama_kategori` VARCHAR(100) NOT NULL,
  `jenis_peserta` ENUM('Individu','Tim') NOT NULL,
  PRIMARY KEY (`id_kategori_lomba`),
  UNIQUE KEY `uq_kategori_kompetisi` (`id_kompetisi`, `nama_kategori`),
  CONSTRAINT `fk_kategori_kompetisi`
    FOREIGN KEY (`id_kompetisi`) REFERENCES `kompetisi` (`id_kompetisi`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tim_lomba` (
  `id_tim` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_kategori_lomba` INT UNSIGNED NOT NULL,
  `nip` VARCHAR(25) NOT NULL,
  `nama_tim` VARCHAR(100) NOT NULL,
  PRIMARY KEY (`id_tim`),
  KEY `idx_tim_kategori` (`id_kategori_lomba`),
  KEY `idx_tim_dosen` (`nip`),
  CONSTRAINT `fk_tim_kategori`
    FOREIGN KEY (`id_kategori_lomba`) REFERENCES `kategori_lomba` (`id_kategori_lomba`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_tim_dosen`
    FOREIGN KEY (`nip`) REFERENCES `dosen` (`nip`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `anggota_tim_lomba` (
  `id_anggota` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_tim` INT UNSIGNED NOT NULL,
  `nim` VARCHAR(20) NOT NULL,
  `peran_tim` ENUM('Ketua','Anggota') NOT NULL DEFAULT 'Anggota',
  PRIMARY KEY (`id_anggota`),
  UNIQUE KEY `uq_anggota_tim` (`id_tim`, `nim`),
  KEY `idx_anggota_mahasiswa` (`nim`),
  CONSTRAINT `fk_anggota_tim`
    FOREIGN KEY (`id_tim`) REFERENCES `tim_lomba` (`id_tim`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_anggota_mahasiswa`
    FOREIGN KEY (`nim`) REFERENCES `mahasiswa` (`nim`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `prestasi` (
  `id_prestasi` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_tim` INT UNSIGNED NOT NULL,
  `peringkat_juara` VARCHAR(60) NOT NULL,
  `nomor_sertifikat` VARCHAR(80) NOT NULL,
  `file_sertifikat` VARCHAR(255) NOT NULL,
  PRIMARY KEY (`id_prestasi`),
  UNIQUE KEY `uq_prestasi_sertifikat` (`nomor_sertifikat`),
  KEY `idx_prestasi_tim` (`id_tim`),
  CONSTRAINT `fk_prestasi_tim`
    FOREIGN KEY (`id_tim`) REFERENCES `tim_lomba` (`id_tim`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `pengajuan_dana` (
  `id_pengajuan_dana` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_tim` INT UNSIGNED NOT NULL,
  `id_admin` INT UNSIGNED DEFAULT NULL,
  `total_dana` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `dana_cair` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status_persetujuan` ENUM('Menunggu','Disetujui','Ditolak','Dicairkan') NOT NULL DEFAULT 'Menunggu',
  PRIMARY KEY (`id_pengajuan_dana`),
  KEY `idx_dana_tim` (`id_tim`),
  KEY `idx_dana_admin` (`id_admin`),
  CONSTRAINT `fk_dana_tim`
    FOREIGN KEY (`id_tim`) REFERENCES `tim_lomba` (`id_tim`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_dana_admin`
    FOREIGN KEY (`id_admin`) REFERENCES `admin_prodi` (`id_admin`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `rincian_anggaran` (
  `id_rincian` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_pengajuan_dana` INT UNSIGNED NOT NULL,
  `nama_item` VARCHAR(120) NOT NULL,
  `nominal_biaya` DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (`id_rincian`),
  KEY `idx_rincian_pengajuan` (`id_pengajuan_dana`),
  CONSTRAINT `fk_rincian_pengajuan`
    FOREIGN KEY (`id_pengajuan_dana`) REFERENCES `pengajuan_dana` (`id_pengajuan_dana`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `lpj_delegasi` (
  `id_lpj` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_pengajuan_dana` INT UNSIGNED NOT NULL,
  `tgl_serah_lpj` DATE NOT NULL,
  `total_realisasi` DECIMAL(12,2) NOT NULL,
  `file_lpj` VARCHAR(255) NOT NULL,
  PRIMARY KEY (`id_lpj`),
  UNIQUE KEY `uq_lpj_pengajuan` (`id_pengajuan_dana`),
  CONSTRAINT `fk_lpj_pengajuan`
    FOREIGN KEY (`id_pengajuan_dana`) REFERENCES `pengajuan_dana` (`id_pengajuan_dana`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 4. SUB-SISTEM ORGANISASI, KEPANITIAAN & SKPI (9 TABEL)
-- ============================================================================

CREATE TABLE `jabatan_organisasi` (
  `id_jabatan` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_jabatan` VARCHAR(80) NOT NULL,
  `bobot_poin_jabatan` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id_jabatan`),
  UNIQUE KEY `uq_jabatan_nama` (`nama_jabatan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `organisasi` (
  `id_organisasi` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_organisasi` VARCHAR(120) NOT NULL,
  `jenis_ormawa` ENUM('Himpunan','BEM','UKM','Komunitas Akademik') NOT NULL,
  PRIMARY KEY (`id_organisasi`),
  UNIQUE KEY `uq_organisasi_nama` (`nama_organisasi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `keanggotaan_organisasi` (
  `id_keanggotaan` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nim` VARCHAR(20) NOT NULL,
  `id_organisasi` INT UNSIGNED NOT NULL,
  `id_jabatan` INT UNSIGNED NOT NULL,
  `periode_aktif` VARCHAR(20) NOT NULL,
  PRIMARY KEY (`id_keanggotaan`),
  UNIQUE KEY `uq_keanggotaan_unik` (`nim`, `id_organisasi`, `periode_aktif`),
  KEY `idx_keanggotaan_org` (`id_organisasi`),
  KEY `idx_keanggotaan_jabatan` (`id_jabatan`),
  CONSTRAINT `fk_keanggotaan_mahasiswa`
    FOREIGN KEY (`nim`) REFERENCES `mahasiswa` (`nim`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_keanggotaan_organisasi`
    FOREIGN KEY (`id_organisasi`) REFERENCES `organisasi` (`id_organisasi`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_keanggotaan_jabatan`
    FOREIGN KEY (`id_jabatan`) REFERENCES `jabatan_organisasi` (`id_jabatan`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `kegiatan_kemahasiswaan` (
  `id_kegiatan` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_organisasi` INT UNSIGNED NOT NULL,
  `nama_kegiatan` VARCHAR(150) NOT NULL,
  `tgl_kegiatan` DATE NOT NULL,
  PRIMARY KEY (`id_kegiatan`),
  KEY `idx_kegiatan_org` (`id_organisasi`),
  CONSTRAINT `fk_kegiatan_organisasi`
    FOREIGN KEY (`id_organisasi`) REFERENCES `organisasi` (`id_organisasi`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `peran_panitia` (
  `id_peran` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_peran` VARCHAR(80) NOT NULL,
  `bobot_poin_peran` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id_peran`),
  UNIQUE KEY `uq_peran_nama` (`nama_peran`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `kepanitiaan_mahasiswa` (
  `id_kepanitiaan` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nim` VARCHAR(20) NOT NULL,
  `id_kegiatan` INT UNSIGNED NOT NULL,
  `id_peran` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id_kepanitiaan`),
  UNIQUE KEY `uq_kepanitiaan_unik` (`nim`, `id_kegiatan`),
  KEY `idx_kepanitiaan_kegiatan` (`id_kegiatan`),
  KEY `idx_kepanitiaan_peran` (`id_peran`),
  CONSTRAINT `fk_kepanitiaan_mahasiswa`
    FOREIGN KEY (`nim`) REFERENCES `mahasiswa` (`nim`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_kepanitiaan_kegiatan`
    FOREIGN KEY (`id_kegiatan`) REFERENCES `kegiatan_kemahasiswaan` (`id_kegiatan`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_kepanitiaan_peran`
    FOREIGN KEY (`id_peran`) REFERENCES `peran_panitia` (`id_peran`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `kategori_skpi` (
  `id_kategori_skpi` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_kategori_skpi` VARCHAR(100) NOT NULL,
  `minimal_poin` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id_kategori_skpi`),
  UNIQUE KEY `uq_kategori_skpi_nama` (`nama_kategori_skpi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `klaim_skpi` (
  `id_klaim` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nim` VARCHAR(20) NOT NULL,
  `id_kategori_skpi` INT UNSIGNED NOT NULL,
  `id_admin` INT UNSIGNED DEFAULT NULL,
  `nama_aktivitas` VARCHAR(150) NOT NULL,
  `poin_diklaim` INT UNSIGNED NOT NULL,
  `file_bukti` VARCHAR(255) NOT NULL,
  `status_validasi` ENUM('Menunggu','Disetujui','Ditolak') NOT NULL DEFAULT 'Menunggu',
  PRIMARY KEY (`id_klaim`),
  KEY `idx_klaim_mahasiswa` (`nim`),
  KEY `idx_klaim_kategori` (`id_kategori_skpi`),
  KEY `idx_klaim_admin` (`id_admin`),
  CONSTRAINT `fk_klaim_mahasiswa`
    FOREIGN KEY (`nim`) REFERENCES `mahasiswa` (`nim`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_klaim_kategori`
    FOREIGN KEY (`id_kategori_skpi`) REFERENCES `kategori_skpi` (`id_kategori_skpi`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_klaim_admin`
    FOREIGN KEY (`id_admin`) REFERENCES `admin_prodi` (`id_admin`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `dokumen_skpi` (
  `id_dokumen_skpi` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nim` VARCHAR(20) NOT NULL,
  `id_tahun_akademik` INT UNSIGNED NOT NULL,
  `nomor_skpi` VARCHAR(60) NOT NULL,
  `tgl_terbit` DATE NOT NULL,
  PRIMARY KEY (`id_dokumen_skpi`),
  UNIQUE KEY `uq_dokumen_nomor_skpi` (`nomor_skpi`),
  KEY `idx_dokumen_mahasiswa` (`nim`),
  KEY `idx_dokumen_ta` (`id_tahun_akademik`),
  CONSTRAINT `fk_dokumen_mahasiswa`
    FOREIGN KEY (`nim`) REFERENCES `mahasiswa` (`nim`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_dokumen_ta`
    FOREIGN KEY (`id_tahun_akademik`) REFERENCES `tahun_akademik` (`id_tahun_akademik`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 5. TRIGGERS: SINKRONISASI OTOMATIS total_dana PADA pengajuan_dana
-- ============================================================================

DELIMITER $$

CREATE TRIGGER `trg_rincian_after_insert`
AFTER INSERT ON `rincian_anggaran`
FOR EACH ROW
BEGIN
  UPDATE `pengajuan_dana`
  SET `total_dana` = (
    SELECT COALESCE(SUM(`nominal_biaya`), 0.00)
    FROM `rincian_anggaran`
    WHERE `id_pengajuan_dana` = NEW.`id_pengajuan_dana`
  )
  WHERE `id_pengajuan_dana` = NEW.`id_pengajuan_dana`;
END$$

CREATE TRIGGER `trg_rincian_after_update`
AFTER UPDATE ON `rincian_anggaran`
FOR EACH ROW
BEGIN
  IF OLD.`id_pengajuan_dana` <> NEW.`id_pengajuan_dana` THEN
    UPDATE `pengajuan_dana`
    SET `total_dana` = (
      SELECT COALESCE(SUM(`nominal_biaya`), 0.00)
      FROM `rincian_anggaran`
      WHERE `id_pengajuan_dana` = OLD.`id_pengajuan_dana`
    )
    WHERE `id_pengajuan_dana` = OLD.`id_pengajuan_dana`;
  END IF;

  UPDATE `pengajuan_dana`
  SET `total_dana` = (
    SELECT COALESCE(SUM(`nominal_biaya`), 0.00)
    FROM `rincian_anggaran`
    WHERE `id_pengajuan_dana` = NEW.`id_pengajuan_dana`
  )
  WHERE `id_pengajuan_dana` = NEW.`id_pengajuan_dana`;
END$$

CREATE TRIGGER `trg_rincian_after_delete`
AFTER DELETE ON `rincian_anggaran`
FOR EACH ROW
BEGIN
  UPDATE `pengajuan_dana`
  SET `total_dana` = (
    SELECT COALESCE(SUM(`nominal_biaya`), 0.00)
    FROM `rincian_anggaran`
    WHERE `id_pengajuan_dana` = OLD.`id_pengajuan_dana`
  )
  WHERE `id_pengajuan_dana` = OLD.`id_pengajuan_dana`;
END$$

DELIMITER ;

-- ============================================================================
-- 6. VIEWS: PELAPORAN & MONITORING TERINTEGRASI (3 VIEWS)
-- ============================================================================

CREATE VIEW `v_monitoring_p3k` AS
SELECT
  pn.`id_penempatan`,
  df.`id_pendaftaran`,
  m.`nim`,
  m.`nama_mahasiswa`,
  m.`angkatan`,
  ta.`tahun_ajaran`,
  ta.`semester`,
  pr.`nama_periode`,
  df.`status_verifikasi`,
  s.`nama_sekolah`,
  d.`nip` AS `nip_dpl`,
  d.`nama_dosen` AS `nama_dpl`,
  gp.`nama_guru` AS `nama_guru_pamong`,
  gp.`mata_pelajaran`,
  pn.`tgl_penempatan`,
  (
    SELECT COUNT(*)
    FROM `perangkat_ajar` pa
    WHERE pa.`id_penempatan` = pn.`id_penempatan`
  ) AS `jumlah_perangkat_ajar`,
  (
    SELECT COUNT(*)
    FROM `logbook_p3k` lb
    WHERE lb.`id_penempatan` = pn.`id_penempatan`
  ) AS `total_logbook`,
  (
    SELECT COUNT(*)
    FROM `logbook_p3k` lb
    WHERE lb.`id_penempatan` = pn.`id_penempatan`
      AND lb.`status_validasi` = 'Disetujui'
  ) AS `logbook_disetujui`,
  (
    SELECT COALESCE(SUM(lb.`jam_mengajar`), 0.0)
    FROM `logbook_p3k` lb
    WHERE lb.`id_penempatan` = pn.`id_penempatan`
      AND lb.`status_validasi` = 'Disetujui'
  ) AS `total_jam_mengajar_valid`,
  (
    SELECT ROUND(COALESCE(SUM(np.`skor_nilai` * kn.`bobot_persen` / 100), 0), 2)
    FROM `nilai_p3k` np
    INNER JOIN `komponen_nilai_p3k` kn ON np.`id_komponen` = kn.`id_komponen`
    WHERE np.`id_penempatan` = pn.`id_penempatan`
  ) AS `nilai_akhir_terbobot`
FROM `penempatan_p3k` pn
INNER JOIN `pendaftaran_p3k` df ON pn.`id_pendaftaran` = df.`id_pendaftaran`
INNER JOIN `mahasiswa` m ON df.`nim` = m.`nim`
INNER JOIN `periode_p3k` pr ON df.`id_periode_p3k` = pr.`id_periode_p3k`
INNER JOIN `tahun_akademik` ta ON pr.`id_tahun_akademik` = ta.`id_tahun_akademik`
INNER JOIN `sekolah_mitra` s ON pn.`id_sekolah` = s.`id_sekolah`
INNER JOIN `dosen` d ON pn.`nip` = d.`nip`
INNER JOIN `guru_pamong` gp ON pn.`id_guru_pamong` = gp.`id_guru_pamong`;

CREATE VIEW `v_rekap_poin_skpi` AS
SELECT
  m.`nim`,
  m.`nama_mahasiswa`,
  m.`angkatan`,
  (
    SELECT COALESCE(SUM(jo.`bobot_poin_jabatan`), 0)
    FROM `keanggotaan_organisasi` ko
    INNER JOIN `jabatan_organisasi` jo ON ko.`id_jabatan` = jo.`id_jabatan`
    WHERE ko.`nim` = m.`nim`
  ) AS `poin_organisasi`,
  (
    SELECT COALESCE(SUM(pp.`bobot_poin_peran`), 0)
    FROM `kepanitiaan_mahasiswa` km
    INNER JOIN `peran_panitia` pp ON km.`id_peran` = pp.`id_peran`
    WHERE km.`nim` = m.`nim`
  ) AS `poin_kepanitiaan`,
  (
    SELECT COALESCE(SUM(ks.`poin_diklaim`), 0)
    FROM `klaim_skpi` ks
    WHERE ks.`nim` = m.`nim`
      AND ks.`status_validasi` = 'Disetujui'
  ) AS `poin_klaim_disetujui`,
  (
    (
      SELECT COALESCE(SUM(jo.`bobot_poin_jabatan`), 0)
      FROM `keanggotaan_organisasi` ko
      INNER JOIN `jabatan_organisasi` jo ON ko.`id_jabatan` = jo.`id_jabatan`
      WHERE ko.`nim` = m.`nim`
    ) +
    (
      SELECT COALESCE(SUM(pp.`bobot_poin_peran`), 0)
      FROM `kepanitiaan_mahasiswa` km
      INNER JOIN `peran_panitia` pp ON km.`id_peran` = pp.`id_peran`
      WHERE km.`nim` = m.`nim`
    ) +
    (
      SELECT COALESCE(SUM(ks.`poin_diklaim`), 0)
      FROM `klaim_skpi` ks
      WHERE ks.`nim` = m.`nim`
        AND ks.`status_validasi` = 'Disetujui'
    )
  ) AS `total_poin_skpi`,
  (
    SELECT COUNT(*)
    FROM `dokumen_skpi` ds
    WHERE ds.`nim` = m.`nim`
  ) AS `jumlah_dokumen_skpi`
FROM `mahasiswa` m;

CREATE VIEW `v_rekap_delegasi_prestasi` AS
SELECT
  tl.`id_tim`,
  tl.`nama_tim`,
  kl.`nama_kategori`,
  kl.`jenis_peserta`,
  km.`nama_kompetisi`,
  km.`tgl_pelaksanaan`,
  pl.`nama_penyelenggara`,
  pl.`tingkat_instansi`,
  d.`nama_dosen` AS `dosen_pembimbing`,
  (
    SELECT COUNT(*)
    FROM `anggota_tim_lomba` atl
    WHERE atl.`id_tim` = tl.`id_tim`
  ) AS `jumlah_anggota`,
  (
    SELECT GROUP_CONCAT(p.`peringkat_juara` SEPARATOR ', ')
    FROM `prestasi` p
    WHERE p.`id_tim` = tl.`id_tim`
  ) AS `capaian_prestasi`,
  pd.`id_pengajuan_dana`,
  pd.`total_dana`,
  pd.`dana_cair`,
  pd.`status_persetujuan`,
  lpj.`tgl_serah_lpj`,
  lpj.`total_realisasi`
FROM `tim_lomba` tl
INNER JOIN `kategori_lomba` kl ON tl.`id_kategori_lomba` = kl.`id_kategori_lomba`
INNER JOIN `kompetisi` km ON kl.`id_kompetisi` = km.`id_kompetisi`
INNER JOIN `penyelenggara_lomba` pl ON km.`id_penyelenggara` = pl.`id_penyelenggara`
INNER JOIN `dosen` d ON tl.`nip` = d.`nip`
LEFT JOIN `pengajuan_dana` pd ON pd.`id_tim` = tl.`id_tim`
LEFT JOIN `lpj_delegasi` lpj ON lpj.`id_pengajuan_dana` = pd.`id_pengajuan_dana`;

-- ============================================================================
-- 7. DUMMY DATA - MASTER & PENGGUNA
-- Catatan password demo pada tabel users: 'password' (bcrypt hash standar PHP)
-- ============================================================================

INSERT INTO `tahun_akademik` (`id_tahun_akademik`, `tahun_ajaran`, `semester`, `status_aktif`) VALUES
(1, '2024/2025', 'Ganjil', 0),
(2, '2024/2025', 'Genap',  0),
(3, '2025/2026', 'Ganjil', 0),
(4, '2025/2026', 'Genap',  0),
(5, '2026/2027', 'Ganjil', 1);

INSERT INTO `admin_prodi` (`id_admin`, `nama_admin`, `username`) VALUES
(1, 'Rina Kartikasari, S.Kom.', 'admin_rina'),
(2, 'Bagus Setiawan, M.Pd.', 'admin_bagus'),
(3, 'Dewi Anggraini, S.Pd.', 'admin_dewi'),
(4, 'Hendra Wijaya, S.T.', 'admin_hendra'),
(5, 'Siti Nurhaliza, M.Kom.', 'admin_siti');

INSERT INTO `dosen` (`nip`, `nama_dosen`, `bidang_keahlian`, `email_dosen`) VALUES
('197904122005011001', 'Dr. Ahmad Fauzi, M.Kom.', 'Rekayasa Perangkat Lunak & Media Ajar', 'ahmad.fauzi@pik.ac.id'),
('198207192008122002', 'Dr. Ratna Puspita, M.Pd.', 'Kurikulum & Pedagogi Informatika', 'ratna.puspita@pik.ac.id'),
('198511032010121003', 'Budi Santoso, M.T.', 'Jaringan Komputer & Keamanan Siber', 'budi.santoso@pik.ac.id'),
('198802252014042004', 'Nadia Kusuma, M.Kom.', 'Kecerdasan Buatan & Data Mining', 'nadia.kusuma@pik.ac.id'),
('199006142018031005', 'Reza Mahendra, M.Cs.', 'Pengembangan Web & Mobile Edukasi', 'reza.mahendra@pik.ac.id'),
('199209082019032006', 'Fitriani Rahmawati, M.Pd.', 'Evaluasi Pembelajaran Berbasis TIK', 'fitriani.rahma@pik.ac.id');

INSERT INTO `mahasiswa` (`nim`, `nama_mahasiswa`, `angkatan`, `email`, `no_hp`) VALUES
('2205101', 'Aldi Pratama', 2022, 'aldi.pratama@mhs.pik.ac.id', '081234560101'),
('2205102', 'Bintang Cahyani', 2022, 'bintang.cahyani@mhs.pik.ac.id', '081234560102'),
('2205103', 'Candra Wijaya', 2022, 'candra.wijaya@mhs.pik.ac.id', '081234560103'),
('2205104', 'Dina Maharani', 2022, 'dina.maharani@mhs.pik.ac.id', '081234560104'),
('2305101', 'Eko Saputra', 2023, 'eko.saputra@mhs.pik.ac.id', '081234560201'),
('2305102', 'Farah Nabila', 2023, 'farah.nabila@mhs.pik.ac.id', '081234560202'),
('2305103', 'Gilang Ramadhan', 2023, 'gilang.ramadhan@mhs.pik.ac.id', '081234560203'),
('2305104', 'Hana Pertiwi', 2023, 'hana.pertiwi@mhs.pik.ac.id', '081234560204'),
('2405101', 'Irfan Hakim', 2024, 'irfan.hakim@mhs.pik.ac.id', '081234560301'),
('2405102', 'Jihan Aulia', 2024, 'jihan.aulia@mhs.pik.ac.id', '081234560302'),
('2405103', 'Kevin Oktavian', 2024, 'kevin.oktavian@mhs.pik.ac.id', '081234560303'),
('2405104', 'Larasati Putri', 2024, 'larasati.putri@mhs.pik.ac.id', '081234560304'),
('2507885', 'Yunus', 2025, 'yunus@mhs.pik.ac.id', '081234562507');

INSERT INTO `sekolah_mitra` (`id_sekolah`, `nama_sekolah`, `alamat_sekolah`, `kuota`) VALUES
(1, 'SMA Negeri 1 Bandung', 'Jl. Ir. H. Juanda No. 93, Bandung', 6),
(2, 'SMA Negeri 3 Bandung', 'Jl. Belitung No. 8, Bandung', 5),
(3, 'SMK Negeri 2 Bandung', 'Jl. Ciliwung No. 4, Bandung', 8),
(4, 'SMK Negeri 4 Bandung', 'Jl. Kliningan No. 6, Bandung', 8),
(5, 'SMA Negeri 5 Cimahi', 'Jl. Gatot Subroto No. 39, Cimahi', 5),
(6, 'SMK Telkom Bandung', 'Jl. Radio Palasari Dayeuhkolot, Bandung', 6);

INSERT INTO `guru_pamong` (`id_guru_pamong`, `id_sekolah`, `nama_guru`, `mata_pelajaran`) VALUES
(1, 1, 'Dra. Endang Sulastri', 'Informatika'),
(2, 2, 'Taufik Hidayat, S.Kom.', 'Informatika & Literasi Digital'),
(3, 3, 'Yusuf Firmansyah, S.Pd.', 'Pemrograman Dasar & Basis Data'),
(4, 4, 'Sri Wahyuni, S.T., M.Pd.', 'Rekayasa Perangkat Lunak'),
(5, 5, 'Agus Kurniawan, S.Kom.', 'Informatika'),
(6, 6, 'Maya Lestari, S.Pd.', 'Pengembangan Gim & Web');

INSERT INTO `users` (`id_user`, `username`, `password`, `role`, `ref_id`) VALUES
-- Admin Prodi (5)
(1,  'admin_rina',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin_prodi', '1'),
(2,  'admin_bagus',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin_prodi', '2'),
(3,  'admin_dewi',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin_prodi', '3'),
(4,  'admin_hendra', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin_prodi', '4'),
(5,  'admin_siti',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin_prodi', '5'),
-- Dosen (6)
(6,  'dosen_ahmad',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'dosen', '197904122005011001'),
(7,  'dosen_ratna',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'dosen', '198207192008122002'),
(8,  'dosen_budi',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'dosen', '198511032010121003'),
(9,  'dosen_nadia',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'dosen', '198802252014042004'),
(10, 'dosen_reza',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'dosen', '199006142018031005'),
(11, 'dosen_fitri',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'dosen', '199209082019032006'),
-- Guru Pamong (6)
(12, 'gp_endang',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'guru_pamong', '1'),
(13, 'gp_taufik',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'guru_pamong', '2'),
(14, 'gp_yusuf',     '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'guru_pamong', '3'),
(15, 'gp_sri',       '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'guru_pamong', '4'),
(16, 'gp_agus',      '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'guru_pamong', '5'),
(17, 'gp_maya',      '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'guru_pamong', '6'),
-- Mahasiswa (12)
(18, 'mhs_2205101',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa', '2205101'),
(19, 'mhs_2205102',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa', '2205102'),
(20, 'mhs_2205103',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa', '2205103'),
(21, 'mhs_2205104',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa', '2205104'),
(22, 'mhs_2305101',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa', '2305101'),
(23, 'mhs_2305102',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa', '2305102'),
(24, 'mhs_2305103',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa', '2305103'),
(25, 'mhs_2305104',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa', '2305104'),
(26, 'mhs_2405101',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa', '2405101'),
(27, 'mhs_2405102',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa', '2405102'),
(28, 'mhs_2405103',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa', '2405103'),
(29, 'mhs_2405104',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa', '2405104'),
(30, 'mhs_2507885',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa', '2507885');

-- ============================================================================
-- 8. DUMMY DATA - SUB-SISTEM P3K
-- ============================================================================

INSERT INTO `periode_p3k` (`id_periode_p3k`, `id_tahun_akademik`, `nama_periode`, `tgl_mulai`, `tgl_selesai`) VALUES
(1, 1, 'P3K Gelombang 1 - 2024/2025 Ganjil', '2024-09-02', '2024-12-20'),
(2, 2, 'P3K Gelombang 2 - 2024/2025 Genap',  '2025-02-10', '2025-05-30'),
(3, 3, 'P3K Gelombang 1 - 2025/2026 Ganjil', '2025-09-01', '2025-12-19'),
(4, 4, 'P3K Gelombang 2 - 2025/2026 Genap',  '2026-02-09', '2026-05-29'),
(5, 5, 'P3K Gelombang 1 - 2026/2027 Ganjil', '2026-09-07', '2026-12-18');

INSERT INTO `pembinaan_sekolah` (`id_pembinaan`, `nip`, `id_sekolah`, `tahun_mulai`) VALUES
(1, '197904122005011001', 1, 2023),
(2, '198207192008122002', 2, 2023),
(3, '198511032010121003', 3, 2024),
(4, '198802252014042004', 4, 2024),
(5, '199006142018031005', 5, 2025),
(6, '199209082019032006', 6, 2025),
(7, '197904122005011001', 3, 2025),
(8, '198207192008122002', 4, 2025);

INSERT INTO `komponen_nilai_p3k` (`id_komponen`, `nama_komponen`, `bobot_persen`) VALUES
(1, 'Perencanaan Perangkat Pembelajaran', 25.00),
(2, 'Pelaksanaan Praktik Mengajar', 30.00),
(3, 'Penguasaan Materi Informatika', 20.00),
(4, 'Etika, Sikap & Kedisiplinan', 15.00),
(5, 'Laporan Akhir & Refleksi P3K', 10.00);

-- 24 Pendaftaran P3K (20 Disetujui -> punya penempatan, 2 Menunggu, 2 Ditolak)
INSERT INTO `pendaftaran_p3k` (`id_pendaftaran`, `nim`, `id_periode_p3k`, `tgl_daftar`, `status_verifikasi`) VALUES
(1,  '2205101', 1, '2024-08-12', 'Disetujui'),
(2,  '2205102', 1, '2024-08-12', 'Disetujui'),
(3,  '2205103', 1, '2024-08-13', 'Disetujui'),
(4,  '2205104', 1, '2024-08-14', 'Disetujui'),
(5,  '2205101', 2, '2025-01-20', 'Disetujui'),
(6,  '2205102', 2, '2025-01-20', 'Disetujui'),
(7,  '2205103', 2, '2025-01-21', 'Disetujui'),
(8,  '2205104', 2, '2025-01-22', 'Disetujui'),
(9,  '2305101', 3, '2025-08-11', 'Disetujui'),
(10, '2305102', 3, '2025-08-11', 'Disetujui'),
(11, '2305103', 3, '2025-08-12', 'Disetujui'),
(12, '2305104', 3, '2025-08-12', 'Disetujui'),
(13, '2305101', 4, '2026-01-19', 'Disetujui'),
(14, '2305102', 4, '2026-01-19', 'Disetujui'),
(15, '2305103', 4, '2026-01-20', 'Disetujui'),
(16, '2305104', 4, '2026-01-21', 'Disetujui'),
(17, '2405101', 5, '2026-08-17', 'Disetujui'),
(18, '2405102', 5, '2026-08-18', 'Disetujui'),
(19, '2405103', 5, '2026-08-18', 'Disetujui'),
(20, '2405104', 5, '2026-08-19', 'Disetujui'),
(21, '2305101', 5, '2026-08-20', 'Menunggu'),
(22, '2305102', 5, '2026-08-21', 'Menunggu'),
(23, '2405101', 4, '2026-01-22', 'Ditolak'),
(24, '2405102', 4, '2026-01-22', 'Ditolak'),
(25, '2507885', 5, '2026-08-19', 'Disetujui');

-- 20 Penempatan P3K
INSERT INTO `penempatan_p3k` (`id_penempatan`, `id_pendaftaran`, `id_sekolah`, `nip`, `id_guru_pamong`, `tgl_penempatan`) VALUES
(1,  1,  1, '197904122005011001', 1, '2024-08-26'),
(2,  2,  2, '198207192008122002', 2, '2024-08-26'),
(3,  3,  3, '198511032010121003', 3, '2024-08-26'),
(4,  4,  4, '198802252014042004', 4, '2024-08-26'),
(5,  5,  5, '199006142018031005', 5, '2025-02-03'),
(6,  6,  6, '199209082019032006', 6, '2025-02-03'),
(7,  7,  1, '197904122005011001', 1, '2025-02-03'),
(8,  8,  2, '198207192008122002', 2, '2025-02-03'),
(9,  9,  3, '198511032010121003', 3, '2025-08-25'),
(10, 10, 4, '198802252014042004', 4, '2025-08-25'),
(11, 11, 5, '199006142018031005', 5, '2025-08-25'),
(12, 12, 6, '199209082019032006', 6, '2025-08-25'),
(13, 13, 1, '197904122005011001', 1, '2026-02-02'),
(14, 14, 2, '198207192008122002', 2, '2026-02-02'),
(15, 15, 3, '198511032010121003', 3, '2026-02-02'),
(16, 16, 4, '198802252014042004', 4, '2026-02-02'),
(17, 17, 5, '199006142018031005', 5, '2026-08-31'),
(18, 18, 6, '199209082019032006', 6, '2026-08-31'),
(19, 19, 3, '197904122005011001', 3, '2026-08-31'),
(20, 20, 4, '198207192008122002', 4, '2026-08-31'),
(21, 25, 1, '197904122005011001', 1, '2026-08-31');

-- 20 Perangkat Ajar
INSERT INTO `perangkat_ajar` (`id_perangkat`, `id_penempatan`, `judul_perangkat`, `jenis_dokumen`, `file_path`) VALUES
(1,  1,  'Modul Ajar Algoritma & Pemrograman Fase E', 'Modul Ajar', 'uploads/perangkat_ajar/pa_01_algoritma.pdf'),
(2,  2,  'RPP Berpikir Komputasional Kelas X', 'RPP', 'uploads/perangkat_ajar/pa_02_berpikir_komp.pdf'),
(3,  3,  'Modul Ajar Basis Data Relasional MySQL', 'Modul Ajar', 'uploads/perangkat_ajar/pa_03_basis_data.pdf'),
(4,  4,  'LKPD Pemodelan UML & ERD', 'LKPD', 'uploads/perangkat_ajar/pa_04_lkpd_erd.pdf'),
(5,  5,  'Silabus Jaringan Komputer Dasar', 'Silabus', 'uploads/perangkat_ajar/pa_05_silabus_jarkom.pdf'),
(6,  6,  'Media Interaktif HTML5 & CSS3', 'Media Pembelajaran', 'uploads/perangkat_ajar/pa_06_media_web.pdf'),
(7,  7,  'Modul Ajar Struktur Data Array & Stack', 'Modul Ajar', 'uploads/perangkat_ajar/pa_07_struktur_data.pdf'),
(8,  8,  'Instrumen Asesmen Literasi Digital', 'Instrumen Evaluasi', 'uploads/perangkat_ajar/pa_08_asesmen.pdf'),
(9,  9,  'RPP Pemrograman PHP Native & Keamanan Web', 'RPP', 'uploads/perangkat_ajar/pa_09_php_native.pdf'),
(10, 10, 'Modul Ajar Analisis Kebutuhan Perangkat Lunak', 'Modul Ajar', 'uploads/perangkat_ajar/pa_10_akpl.pdf'),
(11, 11, 'LKPD Praktik Flowchart & Pseudocode', 'LKPD', 'uploads/perangkat_ajar/pa_11_flowchart.pdf'),
(12, 12, 'Media Pembelajaran Gim Edukasi Construct', 'Media Pembelajaran', 'uploads/perangkat_ajar/pa_12_gim_edukasi.pdf'),
(13, 13, 'Modul Ajar Sistem Komputer & Gerbang Logika', 'Modul Ajar', 'uploads/perangkat_ajar/pa_13_gerbang_logika.pdf'),
(14, 14, 'Instrumen Evaluasi Praktikum Python', 'Instrumen Evaluasi', 'uploads/perangkat_ajar/pa_14_eval_python.pdf'),
(15, 15, 'Silabus Administrasi Basis Data', 'Silabus', 'uploads/perangkat_ajar/pa_15_silabus_abd.pdf'),
(16, 16, 'RPP Pengujian Aplikasi Blackbox', 'RPP', 'uploads/perangkat_ajar/pa_16_blackbox.pdf'),
(17, 17, 'Modul Ajar Analisis Data & Visualisasi', 'Modul Ajar', 'uploads/perangkat_ajar/pa_17_analisis_data.pdf'),
(18, 18, 'LKPD Desain UI/UX Aplikasi Sekolah', 'LKPD', 'uploads/perangkat_ajar/pa_18_uiux.pdf'),
(19, 19, 'Media Pembelajaran Normalisasi Database 3NF', 'Media Pembelajaran', 'uploads/perangkat_ajar/pa_19_normalisasi.pdf'),
(20, 20, 'Instrumen Rubrik Proyek Akhir RPL', 'Instrumen Evaluasi', 'uploads/perangkat_ajar/pa_20_rubrik_rpl.pdf');

-- 24 Logbook P3K
INSERT INTO `logbook_p3k` (`id_logbook`, `id_penempatan`, `tanggal_kegiatan`, `jam_mengajar`, `uraian_aktivitas`, `bukti_foto`, `status_validasi`, `catatan_evaluasi`) VALUES
(1,  1,  '2024-09-09', 4.0, 'Observasi kelas X-A dan penyusunan perangkat ajar Algoritma.', 'uploads/logbook/lb_01.jpg', 'Disetujui', 'Sangat baik dalam pemetaan kebutuhan siswa.'),
(2,  1,  '2024-09-16', 6.0, 'Praktik mengajar materi flowchart percabangan di lab komputer.', 'uploads/logbook/lb_02.jpg', 'Disetujui', 'Pengelolaan kelas tertib dan komunikatif.'),
(3,  2,  '2024-09-10', 4.0, 'Pendampingan praktikum berpikir komputasional kelas X-B.', 'uploads/logbook/lb_03.jpg', 'Disetujui', 'Media presentasi jelas dan menarik.'),
(4,  3,  '2024-09-11', 6.0, 'Mengajar instalasi MySQL dan pembuatan tabel dasar di XI RPL 1.', 'uploads/logbook/lb_04.jpg', 'Disetujui', 'Lanjutkan pendampingan siswa yang kesulitan sintaks.'),
(5,  4,  '2024-09-12', 4.0, 'Asistensi penyusunan ERD studi kasus perpustakaan sekolah.', 'uploads/logbook/lb_05.jpg', 'Disetujui', 'Contoh kasus relevan dengan kurikulum.'),
(6,  5,  '2025-02-17', 4.0, 'Praktik pengenalan topologi jaringan dan crimping kabel UTP.', 'uploads/logbook/lb_06.jpg', 'Disetujui', 'Instruksi keselamatan kerja sudah diterapkan.'),
(7,  6,  '2025-02-18', 6.0, 'Membimbing siswa membuat halaman profil sekolah dengan HTML5.', 'uploads/logbook/lb_07.jpg', 'Disetujui', 'Hasil karya siswa terdokumentasi rapi.'),
(8,  7,  '2025-02-19', 4.0, 'Mengajar implementasi array satu dimensi menggunakan Python.', 'uploads/logbook/lb_08.jpg', 'Disetujui', 'Baik dalam memberikan umpan balik.'),
(9,  8,  '2025-02-20', 4.0, 'Pelaksanaan kuis formatif literasi digital berbasis web.', 'uploads/logbook/lb_09.jpg', 'Disetujui', 'Analisis butir soal sudah dilampirkan.'),
(10, 9,  '2025-09-08', 6.0, 'Praktik koneksi PHP mysqli dan prepared statements kelas XI RPL.', 'uploads/logbook/lb_10.jpg', 'Disetujui', 'Penekanan aspek keamanan SQL sangat bagus.'),
(11, 10, '2025-09-09', 4.0, 'Simulasi wawancara elisitasi kebutuhan perangkat lunak.', 'uploads/logbook/lb_11.jpg', 'Disetujui', 'Siswa aktif bertanya selama simulasi.'),
(12, 11, '2025-09-10', 4.0, 'Pembahasan latihan soal pseudocode perulangan bersarang.', 'uploads/logbook/lb_12.jpg', 'Disetujui', 'Alokasi waktu sesuai RPP.'),
(13, 12, '2025-09-11', 6.0, 'Workshop mini pembuatan aset sprite untuk gim edukasi.', 'uploads/logbook/lb_13.jpg', 'Disetujui', 'Kreativitas siswa meningkat signifikan.'),
(14, 13, '2026-02-16', 4.0, 'Praktik simulasi gerbang logika AND, OR, XOR secara daring.', 'uploads/logbook/lb_14.jpg', 'Disetujui', 'Simulasi interaktif berjalan lancar.'),
(15, 14, '2026-02-17', 6.0, 'Evaluasi tengah semester praktikum pemrograman Python.', 'uploads/logbook/lb_15.jpg', 'Disetujui', 'Rubrik penilaian objektif.'),
(16, 15, '2026-02-18', 4.0, 'Praktik backup dan restore database menggunakan phpMyAdmin.', 'uploads/logbook/lb_16.jpg', 'Disetujui', 'Langkah praktikum runtut.'),
(17, 16, '2026-02-19', 4.0, 'Pengujian skenario blackbox testing pada proyek aplikasi siswa.', 'uploads/logbook/lb_17.jpg', 'Disetujui', 'Dokumen test case lengkap.'),
(18, 17, '2026-09-14', 4.0, 'Pengenalan pengolahan data CSV dan grafik di kelas XI.', 'uploads/logbook/lb_18.jpg', 'Disetujui', 'Materi mudah dipahami siswa.'),
(19, 17, '2026-09-21', 4.0, 'Pendampingan proyek mini visualisasi data kependudukan.', 'uploads/logbook/lb_19.jpg', 'Menunggu', NULL),
(20, 18, '2026-09-15', 6.0, 'Praktik pembuatan wireframe aplikasi perpustakaan dengan Figma.', 'uploads/logbook/lb_20.jpg', 'Disetujui', 'Layout wireframe siswa sudah konsisten.'),
(21, 18, '2026-09-22', 4.0, 'Review prototipe antar muka dan uji kebergunaan dasar.', 'uploads/logbook/lb_21.jpg', 'Revisi', 'Lampirkan daftar hadir siswa pada foto bukti.'),
(22, 19, '2026-09-16', 6.0, 'Pembahasan normalisasi tabel dari 1NF hingga 3NF.', 'uploads/logbook/lb_22.jpg', 'Disetujui', 'Studi kasus sesuai kebutuhan UKK.'),
(23, 20, '2026-09-17', 4.0, 'Bimbingan penyusunan proposal proyek akhir RPL kelas XII.', 'uploads/logbook/lb_23.jpg', 'Menunggu', NULL),
(24, 20, '2026-09-24', 4.0, 'Asistensi revisi diagram kelas dan rancangan tabel.', 'uploads/logbook/lb_24.jpg', 'Menunggu', NULL),
(25, 21, '2026-09-25', 4.0, 'Implementasi praktik pemrograman web dasar kelas X Informatika.', 'uploads/logbook/lb_25.jpg', 'Menunggu', NULL);

-- 25 Nilai P3K (Penempatan 1..5 masing-masing 5 komponen)
INSERT INTO `nilai_p3k` (`id_nilai_p3k`, `id_penempatan`, `id_komponen`, `skor_nilai`) VALUES
(1,  1, 1, 90.00), (2,  1, 2, 88.50), (3,  1, 3, 92.00), (4,  1, 4, 95.00), (5,  1, 5, 89.00),
(6,  2, 1, 86.00), (7,  2, 2, 89.00), (8,  2, 3, 87.50), (9,  2, 4, 92.00), (10, 2, 5, 88.00),
(11, 3, 1, 91.00), (12, 3, 2, 93.00), (13, 3, 3, 94.00), (14, 3, 4, 90.00), (15, 3, 5, 92.00),
(16, 4, 1, 85.00), (17, 4, 2, 87.00), (18, 4, 3, 88.00), (19, 4, 4, 91.00), (20, 4, 5, 86.50),
(21, 5, 1, 88.00), (22, 5, 2, 90.00), (23, 5, 3, 89.00), (24, 5, 4, 93.00), (25, 5, 5, 90.00);

-- ============================================================================
-- 9. DUMMY DATA - SUB-SISTEM PRESTASI & DELEGASI LOMBA
-- ============================================================================

INSERT INTO `penyelenggara_lomba` (`id_penyelenggara`, `nama_penyelenggara`, `tingkat_instansi`) VALUES
(1, 'Pusat Prestasi Nasional (Puspresnas) Kemendikbudristek', 'Nasional'),
(2, 'Direktorat Pembelajaran dan Kemahasiswaan (Belmawa)', 'Nasional'),
(3, 'Institut Teknologi Bandung (ITB)', 'Nasional'),
(4, 'Dinas Pendidikan Provinsi Jawa Barat', 'Regional'),
(5, 'ASEAN University Network - IT Consortium', 'Internasional'),
(6, 'Universitas Pendidikan Indonesia', 'Universitas');

INSERT INTO `kompetisi` (`id_kompetisi`, `id_penyelenggara`, `nama_kompetisi`, `tgl_pelaksanaan`) VALUES
(1, 1, 'GEMASTIK XVII Tahun 2024', '2024-09-22'),
(2, 2, 'LIDM (Lomba Inovasi Digital Mahasiswa) 2025', '2025-06-15'),
(3, 3, 'Arkavidia 9.0 Competition', '2025-03-08'),
(4, 4, 'Jabar Future Leaders Tech Hackathon 2025', '2025-10-18'),
(5, 5, 'ASEAN EdTech Innovation Challenge 2026', '2026-04-12'),
(6, 6, 'PIK Informatics Festival (PIK-Fest) 2026', '2026-08-29');

INSERT INTO `bimbingan_kompetisi` (`id_bimbingan`, `nip`, `id_kompetisi`) VALUES
(1, '197904122005011001', 1),
(2, '198802252014042004', 1),
(3, '198207192008122002', 2),
(4, '199006142018031005', 2),
(5, '198511032010121003', 3),
(6, '199006142018031005', 4),
(7, '198802252014042004', 5),
(8, '199209082019032006', 6);

INSERT INTO `kategori_lomba` (`id_kategori_lomba`, `id_kompetisi`, `nama_kategori`, `jenis_peserta`) VALUES
(1, 1, 'Pengembangan Perangkat Lunak', 'Tim'),
(2, 1, 'Keamanan Siber (Cyber Security)', 'Tim'),
(3, 2, 'Inovasi Teknologi Digital Pendidikan', 'Tim'),
(4, 2, 'Microteaching Digital', 'Individu'),
(5, 3, 'Competitive Programming', 'Tim'),
(6, 4, 'Smart Education Hackathon', 'Tim'),
(7, 5, 'AI for Inclusive Classroom', 'Tim'),
(8, 6, 'UI/UX Desain Media Pembelajaran', 'Tim');

-- 20 Tim Lomba
INSERT INTO `tim_lomba` (`id_tim`, `id_kategori_lomba`, `nip`, `nama_tim`) VALUES
(1,  1, '197904122005011001', 'PIK DevCore'),
(2,  1, '199006142018031005', 'Emerald Code'),
(3,  2, '198511032010121003', 'CyberGuard PIK'),
(4,  2, '198511032010121003', 'ZeroDay Edu'),
(5,  3, '198207192008122002', 'EduSpark'),
(6,  3, '199006142018031005', 'Cendekia Tech'),
(7,  4, '199209082019032006', 'Solois Pedagogi A'),
(8,  4, '198207192008122002', 'Solois Pedagogi B'),
(9,  5, '198802252014042004', 'AlgoRhythm'),
(10, 5, '198802252014042004', 'Binary Squad'),
(11, 6, '199006142018031005', 'Jabar EduHackers'),
(12, 6, '197904122005011001', 'Siliwangi Byte'),
(13, 7, '198802252014042004', 'InklusiAI'),
(14, 7, '198207192008122002', 'Nusantara EdTech'),
(15, 8, '199209082019032006', 'Pixel Pedagogue'),
(16, 8, '199006142018031005', 'Canvas Akademik'),
(17, 1, '197904122005011001', 'SimakBuilder'),
(18, 3, '198207192008122002', 'Lentera Digital'),
(19, 6, '199006142018031005', 'Priangan Coders'),
(20, 7, '198802252014042004', 'Garuda SmartEdu');

-- 24 Anggota Tim Lomba
INSERT INTO `anggota_tim_lomba` (`id_anggota`, `id_tim`, `nim`, `peran_tim`) VALUES
(1,  1,  '2205101', 'Ketua'),
(2,  1,  '2205102', 'Anggota'),
(3,  2,  '2205103', 'Ketua'),
(4,  2,  '2205104', 'Anggota'),
(5,  3,  '2305101', 'Ketua'),
(6,  3,  '2305103', 'Anggota'),
(7,  4,  '2305102', 'Ketua'),
(8,  5,  '2205104', 'Ketua'),
(9,  5,  '2305104', 'Anggota'),
(10, 6,  '2305102', 'Ketua'),
(11, 7,  '2205102', 'Ketua'),
(12, 8,  '2305104', 'Ketua'),
(13, 9,  '2305101', 'Ketua'),
(14, 10, '2405101', 'Ketua'),
(15, 11, '2305103', 'Ketua'),
(16, 12, '2405102', 'Ketua'),
(17, 13, '2205101', 'Ketua'),
(18, 14, '2405103', 'Ketua'),
(19, 15, '2405104', 'Ketua'),
(20, 16, '2305102', 'Ketua'),
(21, 17, '2405101', 'Ketua'),
(22, 18, '2405102', 'Ketua'),
(23, 19, '2405103', 'Ketua'),
(24, 20, '2405104', 'Ketua');

-- 20 Prestasi
INSERT INTO `prestasi` (`id_prestasi`, `id_tim`, `peringkat_juara`, `nomor_sertifikat`, `file_sertifikat`) VALUES
(1,  1,  'Juara 2 Nasional', 'CERT-GEMASTIK-2024-001', 'uploads/sertifikat/cert_01.pdf'),
(2,  2,  'Finalis Nasional', 'CERT-GEMASTIK-2024-002', 'uploads/sertifikat/cert_02.pdf'),
(3,  3,  'Juara 3 Nasional', 'CERT-GEMASTIK-2024-003', 'uploads/sertifikat/cert_03.pdf'),
(4,  4,  'Finalis Nasional', 'CERT-GEMASTIK-2024-004', 'uploads/sertifikat/cert_04.pdf'),
(5,  5,  'Juara 1 Nasional', 'CERT-LIDM-2025-001', 'uploads/sertifikat/cert_05.pdf'),
(6,  6,  'Juara Harapan 1 Nasional', 'CERT-LIDM-2025-002', 'uploads/sertifikat/cert_06.pdf'),
(7,  7,  'Medali Perak Nasional', 'CERT-LIDM-2025-003', 'uploads/sertifikat/cert_07.pdf'),
(8,  8,  'Finalis Nasional', 'CERT-LIDM-2025-004', 'uploads/sertifikat/cert_08.pdf'),
(9,  9,  'Juara 2 Nasional', 'CERT-ARKAV-2025-001', 'uploads/sertifikat/cert_09.pdf'),
(10, 10, 'Finalis Nasional', 'CERT-ARKAV-2025-002', 'uploads/sertifikat/cert_10.pdf'),
(11, 11, 'Juara 1 Regional', 'CERT-JFL-2025-001', 'uploads/sertifikat/cert_11.pdf'),
(12, 12, 'Juara 3 Regional', 'CERT-JFL-2025-002', 'uploads/sertifikat/cert_12.pdf'),
(13, 13, 'Best Innovation Award', 'CERT-ASEAN-2026-001', 'uploads/sertifikat/cert_13.pdf'),
(14, 14, 'Silver Medal International', 'CERT-ASEAN-2026-002', 'uploads/sertifikat/cert_14.pdf'),
(15, 15, 'Juara 1 Universitas', 'CERT-PIKFEST-2026-001', 'uploads/sertifikat/cert_15.pdf'),
(16, 16, 'Juara 2 Universitas', 'CERT-PIKFEST-2026-002', 'uploads/sertifikat/cert_16.pdf'),
(17, 17, 'Best UI/UX Design', 'CERT-GEMASTIK-2024-005', 'uploads/sertifikat/cert_17.pdf'),
(18, 18, 'Juara 3 Nasional', 'CERT-LIDM-2025-005', 'uploads/sertifikat/cert_18.pdf'),
(19, 19, 'Juara 2 Regional', 'CERT-JFL-2025-003', 'uploads/sertifikat/cert_19.pdf'),
(20, 20, 'Bronze Medal International', 'CERT-ASEAN-2026-003', 'uploads/sertifikat/cert_20.pdf');

-- 22 Pengajuan Dana (total_dana dihitung otomatis oleh Trigger dari rincian_anggaran)
INSERT INTO `pengajuan_dana` (`id_pengajuan_dana`, `id_tim`, `id_admin`, `total_dana`, `dana_cair`, `status_persetujuan`) VALUES
(1,  1,  1, 0.00, 3500000.00, 'Dicairkan'),
(2,  2,  1, 0.00, 2500000.00, 'Dicairkan'),
(3,  3,  2, 0.00, 3000000.00, 'Dicairkan'),
(4,  4,  2, 0.00, 2200000.00, 'Dicairkan'),
(5,  5,  1, 0.00, 4000000.00, 'Dicairkan'),
(6,  6,  3, 0.00, 2800000.00, 'Dicairkan'),
(7,  7,  3, 0.00, 1800000.00, 'Dicairkan'),
(8,  8,  4, 0.00, 1500000.00, 'Dicairkan'),
(9,  9,  4, 0.00, 2400000.00, 'Dicairkan'),
(10, 10, 5, 0.00, 2000000.00, 'Dicairkan'),
(11, 11, 1, 0.00, 1750000.00, 'Dicairkan'),
(12, 12, 2, 0.00, 1600000.00, 'Dicairkan'),
(13, 13, 1, 0.00, 6500000.00, 'Dicairkan'),
(14, 14, 5, 0.00, 5800000.00, 'Dicairkan'),
(15, 15, 3, 0.00, 900000.00,  'Dicairkan'),
(16, 16, 3, 0.00, 850000.00,  'Dicairkan'),
(17, 17, 4, 0.00, 2700000.00, 'Dicairkan'),
(18, 18, 5, 0.00, 3200000.00, 'Dicairkan'),
(19, 19, 2, 0.00, 1400000.00, 'Dicairkan'),
(20, 20, 1, 0.00, 5200000.00, 'Dicairkan'),
(21, 1,  NULL, 0.00, 0.00,    'Menunggu'),
(22, 2,  4, 0.00, 0.00,       'Ditolak');

-- 24 Rincian Anggaran (trigger akan otomatis memperbarui pengajuan_dana.total_dana)
INSERT INTO `rincian_anggaran` (`id_rincian`, `id_pengajuan_dana`, `nama_item`, `nominal_biaya`) VALUES
(1,  1,  'Transportasi PP Bandung - Jakarta', 1500000.00),
(2,  1,  'Akomodasi Hotel Tim 2 Malam', 2000000.00),
(3,  2,  'Registrasi & Prototyping Cloud Server', 2500000.00),
(4,  3,  'Transportasi & Akomodasi Finalis', 3000000.00),
(5,  4,  'Biaya Pendaftaran & Sewa Lab Cloud', 2200000.00),
(6,  5,  'Tiket Kereta & Penginapan Tim LIDM', 4000000.00),
(7,  6,  'Biaya Produksi Video & Prototipe', 2800000.00),
(8,  7,  'Transportasi & Konsumsi Finalis Individu', 1800000.00),
(9,  8,  'Peralatan Rekam Microteaching', 1500000.00),
(10, 9,  'Registrasi & Konsumsi Tim Arkavidia', 2400000.00),
(11, 10, 'Biaya Registrasi & Modul Latihan', 2000000.00),
(12, 11, 'Akomodasi Hackathon Bandung', 1750000.00),
(13, 12, 'Sewa GPU Cloud & Konsumsi Tim', 1600000.00),
(14, 13, 'Tiket Pesawat Delegasi ASEAN', 4500000.00),
(15, 13, 'Akomodasi & Registrasi Internasional', 2000000.00),
(16, 14, 'Tiket & Visa Delegasi ASEAN', 5800000.00),
(17, 15, 'Cetak Poster & Prototipe UI/UX', 900000.00),
(18, 16, 'Cetak X-Banner & Demo Kit', 850000.00),
(19, 17, 'Transportasi & Akomodasi Final', 2700000.00),
(20, 18, 'Transportasi & Konsumsi Delegasi', 3200000.00),
(21, 19, 'Konsumsi & Logistik Tim Regional', 1400000.00),
(22, 20, 'Tiket Delegasi & Akomodasi ASEAN', 5200000.00),
(23, 21, 'Pengajuan Dana Pelatihan Intensif Lanjutan', 1250000.00),
(24, 22, 'Pengadaan Lisensi Software Tambahan', 950000.00);

-- 20 LPJ Delegasi
INSERT INTO `lpj_delegasi` (`id_lpj`, `id_pengajuan_dana`, `tgl_serah_lpj`, `total_realisasi`, `file_lpj`) VALUES
(1,  1,  '2024-10-02', 3450000.00, 'uploads/lpj/lpj_01.pdf'),
(2,  2,  '2024-10-03', 2480000.00, 'uploads/lpj/lpj_02.pdf'),
(3,  3,  '2024-10-04', 2950000.00, 'uploads/lpj/lpj_03.pdf'),
(4,  4,  '2024-10-05', 2190000.00, 'uploads/lpj/lpj_04.pdf'),
(5,  5,  '2025-06-25', 3920000.00, 'uploads/lpj/lpj_05.pdf'),
(6,  6,  '2025-06-26', 2780000.00, 'uploads/lpj/lpj_06.pdf'),
(7,  7,  '2025-06-27', 1760000.00, 'uploads/lpj/lpj_07.pdf'),
(8,  8,  '2025-06-28', 1490000.00, 'uploads/lpj/lpj_08.pdf'),
(9,  9,  '2025-03-18', 2380000.00, 'uploads/lpj/lpj_09.pdf'),
(10, 10, '2025-03-19', 1975000.00, 'uploads/lpj/lpj_10.pdf'),
(11, 11, '2025-10-28', 1720000.00, 'uploads/lpj/lpj_11.pdf'),
(12, 12, '2025-10-29', 1580000.00, 'uploads/lpj/lpj_12.pdf'),
(13, 13, '2026-04-24', 6420000.00, 'uploads/lpj/lpj_13.pdf'),
(14, 14, '2026-04-25', 5750000.00, 'uploads/lpj/lpj_14.pdf'),
(15, 15, '2026-09-07', 890000.00,  'uploads/lpj/lpj_15.pdf'),
(16, 16, '2026-09-08', 840000.00,  'uploads/lpj/lpj_16.pdf'),
(17, 17, '2024-10-06', 2680000.00, 'uploads/lpj/lpj_17.pdf'),
(18, 18, '2025-06-30', 3150000.00, 'uploads/lpj/lpj_18.pdf'),
(19, 19, '2025-10-30', 1390000.00, 'uploads/lpj/lpj_19.pdf'),
(20, 20, '2026-04-27', 5150000.00, 'uploads/lpj/lpj_20.pdf');

-- ============================================================================
-- 10. DUMMY DATA - SUB-SISTEM ORGANISASI, KEPANITIAAN & SKPI
-- ============================================================================

INSERT INTO `jabatan_organisasi` (`id_jabatan`, `nama_jabatan`, `bobot_poin_jabatan`) VALUES
(1, 'Ketua Umum / Presiden', 40),
(2, 'Wakil Ketua', 35),
(3, 'Sekretaris Umum', 30),
(4, 'Bendahara Umum', 30),
(5, 'Kepala Departemen / Divisi', 25),
(6, 'Staf Ahli / Anggota Pengurus', 15);

INSERT INTO `organisasi` (`id_organisasi`, `nama_organisasi`, `jenis_ormawa`) VALUES
(1, 'Himpunan Mahasiswa Pendidikan Ilmu Komputer (HIMAPIK)', 'Himpunan'),
(2, 'Badan Eksekutif Mahasiswa Fakultas (BEM FPMIPA)', 'BEM'),
(3, 'UKM Computer Education & Research Club (CERC)', 'UKM'),
(4, 'Komunitas Cyber Security PIK', 'Komunitas Akademik'),
(5, 'Komunitas Media Pembelajaran Digital (MPD)', 'Komunitas Akademik'),
(6, 'UKM Robotika & IoT Kampus', 'UKM');

-- 20 Keanggotaan Organisasi
INSERT INTO `keanggotaan_organisasi` (`id_keanggotaan`, `nim`, `id_organisasi`, `id_jabatan`, `periode_aktif`) VALUES
(1,  '2205101', 1, 1, '2024/2025'),
(2,  '2205102', 1, 3, '2024/2025'),
(3,  '2205103', 1, 5, '2024/2025'),
(4,  '2205104', 2, 4, '2024/2025'),
(5,  '2305101', 1, 2, '2025/2026'),
(6,  '2305102', 1, 3, '2025/2026'),
(7,  '2305103', 3, 1, '2025/2026'),
(8,  '2305104', 5, 5, '2025/2026'),
(9,  '2405101', 1, 6, '2025/2026'),
(10, '2405102', 1, 6, '2025/2026'),
(11, '2405103', 4, 5, '2025/2026'),
(12, '2405104', 5, 6, '2025/2026'),
(13, '2205101', 3, 5, '2023/2024'),
(14, '2205102', 5, 1, '2023/2024'),
(15, '2205103', 6, 2, '2024/2025'),
(16, '2205104', 1, 4, '2023/2024'),
(17, '2305101', 4, 1, '2026/2027'),
(18, '2305102', 2, 5, '2026/2027'),
(19, '2405101', 3, 5, '2026/2027'),
(20, '2405104', 1, 3, '2026/2027'),
(21, '2507885', 1, 5, '2026/2027');

INSERT INTO `kegiatan_kemahasiswaan` (`id_kegiatan`, `id_organisasi`, `nama_kegiatan`, `tgl_kegiatan`) VALUES
(1, 1, 'PIK Informatics Festival (PIK-Fest) 2024', '2024-10-12'),
(2, 1, 'Masa Bimbingan Mahasiswa Baru PIK 2024', '2024-09-14'),
(3, 2, 'Seminar Nasional Pendidikan Sains & Teknologi', '2025-04-19'),
(4, 3, 'Bootcamp Web & Database Modern 2025', '2025-05-10'),
(5, 4, 'Workshop Ethical Hacking & CTF Campus', '2025-11-08'),
(6, 5, 'Pelatihan Pembuatan Media Ajar Interaktif', '2026-03-14'),
(7, 1, 'PIK Informatics Festival (PIK-Fest) 2026', '2026-08-29'),
(8, 6, 'Pameran Inovasi IoT untuk Sekolah Mitra', '2026-10-10');

INSERT INTO `peran_panitia` (`id_peran`, `nama_peran`, `bobot_poin_peran`) VALUES
(1, 'Ketua Pelaksana', 25),
(2, 'Sekretaris / Bendahara Panitia', 20),
(3, 'Koordinator Divisi / Sie', 15),
(4, 'Anggota Divisi Acara / Teknis', 10),
(5, 'Moderator / Pemateri Pendamping', 15),
(6, 'Relawan Dokumentasi & Publikasi', 10);

-- 20 Kepanitiaan Mahasiswa
INSERT INTO `kepanitiaan_mahasiswa` (`id_kepanitiaan`, `nim`, `id_kegiatan`, `id_peran`) VALUES
(1,  '2205101', 1, 1),
(2,  '2205102', 1, 2),
(3,  '2205103', 1, 3),
(4,  '2205104', 2, 1),
(5,  '2305101', 2, 3),
(6,  '2305102', 3, 2),
(7,  '2305103', 4, 1),
(8,  '2305104', 4, 3),
(9,  '2405101', 4, 4),
(10, '2405102', 5, 4),
(11, '2305101', 5, 1),
(12, '2405103', 5, 3),
(13, '2205102', 6, 5),
(14, '2305104', 6, 1),
(15, '2405104', 6, 2),
(16, '2305102', 7, 1),
(17, '2405101', 7, 3),
(18, '2405102', 7, 2),
(19, '2405103', 8, 3),
(20, '2405104', 8, 6);

INSERT INTO `kategori_skpi` (`id_kategori_skpi`, `nama_kategori_skpi`, `minimal_poin`) VALUES
(1, 'Prestasi & Kompetisi Akademik/Non-Akademik', 30),
(2, 'Organisasi & Kepemimpinan Kemahasiswaan', 25),
(3, 'Pelatihan, Seminar & Sertifikasi Keahlian', 20),
(4, 'Pengabdian Masyarakat & Kepanitiaan', 20),
(5, 'Karya Ilmiah, HKI & Inovasi Pembelajaran', 25);

-- 20 Klaim SKPI
INSERT INTO `klaim_skpi` (`id_klaim`, `nim`, `id_kategori_skpi`, `id_admin`, `nama_aktivitas`, `poin_diklaim`, `file_bukti`, `status_validasi`) VALUES
(1,  '2205101', 1, 1, 'Juara 2 GEMASTIK XVII Pengembangan Perangkat Lunak', 40, 'uploads/sertifikat/skpi_01.pdf', 'Disetujui'),
(2,  '2205101', 3, 1, 'Sertifikasi BNSP Junior Web Developer', 25, 'uploads/sertifikat/skpi_02.pdf', 'Disetujui'),
(3,  '2205102', 1, 2, 'Medali Perak Microteaching Digital LIDM 2025', 35, 'uploads/sertifikat/skpi_03.pdf', 'Disetujui'),
(4,  '2205102', 3, 2, 'Pelatihan Google Certified Educator Level 1', 20, 'uploads/sertifikat/skpi_04.pdf', 'Disetujui'),
(5,  '2205103', 3, 3, 'Sertifikat Oracle Academy Database Programming', 25, 'uploads/sertifikat/skpi_05.pdf', 'Disetujui'),
(6,  '2205103', 5, 3, 'Hak Cipta Modul Ajar Digital Interaktif', 30, 'uploads/sertifikat/skpi_06.pdf', 'Disetujui'),
(7,  '2205104', 1, 1, 'Juara 1 Inovasi Teknologi Digital Pendidikan LIDM', 45, 'uploads/sertifikat/skpi_07.pdf', 'Disetujui'),
(8,  '2205104', 4, 2, 'Relawan Literasi Digital Desa Binaan Lembang', 20, 'uploads/sertifikat/skpi_08.pdf', 'Disetujui'),
(9,  '2305101', 1, 4, 'Juara 3 Cyber Security GEMASTIK XVII', 35, 'uploads/sertifikat/skpi_09.pdf', 'Disetujui'),
(10, '2305101', 3, 4, 'Sertifikasi Cisco CCNA Introduction to Networks', 25, 'uploads/sertifikat/skpi_10.pdf', 'Disetujui'),
(11, '2305102', 1, 5, 'Juara Harapan 1 LIDM 2025', 30, 'uploads/sertifikat/skpi_11.pdf', 'Disetujui'),
(12, '2305102', 5, 5, 'Publikasi Prosiding Seminar Nasional Informatika', 25, 'uploads/sertifikat/skpi_12.pdf', 'Disetujui'),
(13, '2305103', 1, 1, 'Juara 1 Smart Education Hackathon Jawa Barat', 35, 'uploads/sertifikat/skpi_13.pdf', 'Disetujui'),
(14, '2305104', 3, 2, 'Sertifikasi Microsoft Certified Educator', 25, 'uploads/sertifikat/skpi_14.pdf', 'Disetujui'),
(15, '2405101', 3, 3, 'Bootcamp Fullstack PHP & MySQL Tingkat Lanjut', 20, 'uploads/sertifikat/skpi_15.pdf', 'Disetujui'),
(16, '2405102', 4, 4, 'Panitia Pengabdian Pelatihan TIK Guru SD', 20, 'uploads/sertifikat/skpi_16.pdf', 'Disetujui'),
(17, '2405103', 1, 5, 'Silver Medal ASEAN EdTech Innovation Challenge', 40, 'uploads/sertifikat/skpi_17.pdf', 'Disetujui'),
(18, '2405104', 1, 1, 'Juara 1 UI/UX Desain Media Pembelajaran PIK-Fest', 25, 'uploads/sertifikat/skpi_18.pdf', 'Disetujui'),
(19, '2305103', 3, NULL, 'Webinar Keamanan Data Sekolah Era AI', 10, 'uploads/sertifikat/skpi_19.pdf', 'Menunggu'),
(20, '2405101', 5, 2, 'Klaim Artikel Blog Tidak Terindeks', 15, 'uploads/sertifikat/skpi_20.pdf', 'Ditolak'),
(21, '2507885', 1, 1, 'Juara 1 Kompetisi Inovasi Media Ajar Digital', 45, 'uploads/sertifikat/skpi_21.pdf', 'Disetujui');

-- 20 Dokumen SKPI
INSERT INTO `dokumen_skpi` (`id_dokumen_skpi`, `nim`, `id_tahun_akademik`, `nomor_skpi`, `tgl_terbit`) VALUES
(1,  '2205101', 2, 'SKPI/PIK/2025/0001', '2025-06-20'),
(2,  '2205102', 2, 'SKPI/PIK/2025/0002', '2025-06-20'),
(3,  '2205103', 2, 'SKPI/PIK/2025/0003', '2025-06-21'),
(4,  '2205104', 2, 'SKPI/PIK/2025/0004', '2025-06-21'),
(5,  '2205101', 4, 'SKPI/PIK/2026/0005', '2026-06-18'),
(6,  '2205102', 4, 'SKPI/PIK/2026/0006', '2026-06-18'),
(7,  '2205103', 4, 'SKPI/PIK/2026/0007', '2026-06-19'),
(8,  '2205104', 4, 'SKPI/PIK/2026/0008', '2026-06-19'),
(9,  '2305101', 4, 'SKPI/PIK/2026/0009', '2026-06-20'),
(10, '2305102', 4, 'SKPI/PIK/2026/0010', '2026-06-20'),
(11, '2305103', 4, 'SKPI/PIK/2026/0011', '2026-06-21'),
(12, '2305104', 4, 'SKPI/PIK/2026/0012', '2026-06-21'),
(13, '2305101', 5, 'SKPI/PIK/2026/0013', '2026-11-10'),
(14, '2305102', 5, 'SKPI/PIK/2026/0014', '2026-11-10'),
(15, '2305103', 5, 'SKPI/PIK/2026/0015', '2026-11-11'),
(16, '2305104', 5, 'SKPI/PIK/2026/0016', '2026-11-11'),
(17, '2405101', 5, 'SKPI/PIK/2026/0017', '2026-11-12'),
(18, '2405102', 5, 'SKPI/PIK/2026/0018', '2026-11-12'),
(19, '2405103', 5, 'SKPI/PIK/2026/0019', '2026-11-13'),
(20, '2405104', 5, 'SKPI/PIK/2026/0020', '2026-11-13');
