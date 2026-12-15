/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `absensi`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `absensi` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `karyawan_id` int unsigned NOT NULL,
  `outlet_id` int unsigned NOT NULL,
  `tanggal` date NOT NULL COMMENT 'Tanggal bisnis (tanggal mulai shift)',
  `shift_id` int unsigned NOT NULL,
  `clock_in` datetime DEFAULT NULL,
  `clock_out` datetime DEFAULT NULL,
  `latitude_masuk` decimal(10,7) DEFAULT NULL,
  `longitude_masuk` decimal(10,7) DEFAULT NULL,
  `jarak_masuk_m` decimal(8,1) DEFAULT NULL,
  `latitude_keluar` decimal(10,7) DEFAULT NULL,
  `longitude_keluar` decimal(10,7) DEFAULT NULL,
  `jarak_keluar_m` decimal(8,1) DEFAULT NULL,
  `menit_telat` int unsigned NOT NULL DEFAULT '0',
  `menit_pulang_cepat` int unsigned NOT NULL DEFAULT '0',
  `menit_lembur` int unsigned NOT NULL DEFAULT '0',
  `durasi_menit` int GENERATED ALWAYS AS (if(((`clock_in` is not null) and (`clock_out` is not null)),timestampdiff(MINUTE,`clock_in`,`clock_out`),NULL)) STORED,
  `status` enum('hadir','telat','izin','sakit','cuti','alpha','libur') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'hadir',
  `catatan` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `diinput_oleh` int unsigned DEFAULT NULL,
  `dibuat_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `diubah_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_absensi` (`karyawan_id`,`tanggal`,`shift_id`),
  KEY `idx_absensi_outlet_tgl` (`outlet_id`,`tanggal`),
  KEY `fk_absensi_shift` (`shift_id`),
  KEY `fk_absensi_input` (`diinput_oleh`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `aturan_bonus`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `aturan_bonus` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `outlet_id` int unsigned DEFAULT NULL COMMENT 'NULL = semua outlet',
  `tipe` enum('persen_omset','target_omset') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `omset_min` decimal(16,2) NOT NULL DEFAULT '0.00',
  `omset_maks` decimal(16,2) DEFAULT NULL,
  `persen` decimal(6,3) NOT NULL DEFAULT '0.000',
  `nominal` decimal(14,2) NOT NULL DEFAULT '0.00',
  `pembagian` enum('rata','sesuai_hari_hadir','per_orang') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'rata',
  `min_hari_hadir` int unsigned NOT NULL DEFAULT '0',
  `maks_menit_telat` int unsigned DEFAULT NULL COMMENT 'NULL = tanpa batas',
  `berlaku_mulai` date NOT NULL,
  `berlaku_sampai` date DEFAULT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  KEY `fk_ab_outlet` (`outlet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `bahan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `bahan` (
  `id_bahan` int unsigned NOT NULL AUTO_INCREMENT,
  `kode` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nama_bahan` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `jenis` enum('bahan','kemasan') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'bahan',
  `tingkat` enum('mentah','siap_pakai') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'mentah' COMMENT 'Label saja: mentah = dibeli mentah, siap_pakai = bahan olahan. Stok keduanya dicatat langsung',
  `satuan_stok` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pcs' COMMENT 'Satuan hitung di form stok / pembelian (kg, botol, dus)',
  `satuan_resep` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pcs' COMMENT 'Satuan dasar resep & penyimpanan stok (gram, ml, pcs)',
  `konversi` decimal(14,3) NOT NULL DEFAULT '1.000' COMMENT '1 satuan_stok = berapa satuan_resep',
  `stok_minimum_bawaan` decimal(14,3) NOT NULL DEFAULT '0.000' COMMENT 'Dalam satuan_resep',
  `harga_beli_terakhir` decimal(14,2) NOT NULL DEFAULT '0.00' COMMENT 'Per satuan_stok, diperbarui saat pembelian diterima',
  `urutan` smallint unsigned NOT NULL DEFAULT '0',
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id_bahan`),
  UNIQUE KEY `uq_bahan_nama` (`nama_bahan`),
  UNIQUE KEY `uq_bahan_kode` (`kode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `biaya_operasional`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `biaya_operasional` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `outlet_id` int unsigned NOT NULL,
  `tanggal` date NOT NULL,
  `kategori` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Bebas: Sewa, Listrik, Gas, Air, Internet, Perawatan, ...',
  `jumlah` decimal(14,2) NOT NULL,
  `keterangan` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dibuat_oleh` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_biaya_outlet` (`outlet_id`,`tanggal`),
  KEY `fk_biaya_user` (`dibuat_oleh`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `bonus`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `bonus` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `karyawan_id` int unsigned NOT NULL,
  `tanggal` date NOT NULL,
  `jumlah` decimal(14,2) NOT NULL,
  `alasan` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `penggajian_id` int unsigned DEFAULT NULL COMMENT 'Terisi saat penggajian difinalkan',
  `dibuat_oleh` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bonus_karyawan` (`karyawan_id`,`tanggal`),
  KEY `fk_bonus_user` (`dibuat_oleh`),
  KEY `idx_bonus_penggajian` (`penggajian_id`),
  CONSTRAINT `fk_bonus_penggajian` FOREIGN KEY (`penggajian_id`) REFERENCES `penggajian` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache` (
  `key` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache_locks` (
  `key` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `owner` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `failed_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `connection` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `queue` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `exception` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`),
  KEY `failed_jobs_connection_queue_failed_at_index` (`connection`,`queue`,`failed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grup_opsi`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `grup_opsi` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `produk_id` int unsigned NOT NULL,
  `nama` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `tipe` enum('pilih_satu','tambahan') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pilih_satu',
  `wajib_pilih` tinyint(1) NOT NULL DEFAULT '0',
  `urutan` smallint unsigned NOT NULL DEFAULT '0',
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  KEY `idx_grup_produk` (`produk_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `jadwal_karyawan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `jadwal_karyawan` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `karyawan_id` int unsigned NOT NULL,
  `outlet_id` int unsigned NOT NULL,
  `tanggal` date NOT NULL,
  `shift_id` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_jadwal` (`karyawan_id`,`tanggal`,`shift_id`),
  KEY `idx_jadwal_outlet_tgl` (`outlet_id`,`tanggal`),
  KEY `fk_jadwal_shift` (`shift_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `job_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `job_batches` (
  `id` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `total_jobs` int NOT NULL,
  `pending_jobs` int NOT NULL,
  `failed_jobs` int NOT NULL,
  `failed_job_ids` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `options` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `cancelled_at` int DEFAULT NULL,
  `created_at` int NOT NULL,
  `finished_at` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `attempts` smallint unsigned NOT NULL,
  `reserved_at` int unsigned DEFAULT NULL,
  `available_at` int unsigned NOT NULL,
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `karyawan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `karyawan` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `outlet_id` int unsigned NOT NULL,
  `nip` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nama` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `jabatan` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Crew' COMMENT 'Bebas: Kasir, Crew, Supervisor, ...',
  `no_telepon` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tanggal_masuk` date NOT NULL,
  `tanggal_keluar` date DEFAULT NULL,
  `status` enum('aktif','nonaktif') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'aktif',
  `tipe_gaji` enum('bulanan','harian','per_jam') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'bulanan',
  `gaji_pokok` decimal(14,2) NOT NULL DEFAULT '0.00' COMMENT 'Per bulan / per hari / per jam sesuai tipe_gaji',
  `tarif_lembur_per_jam` decimal(14,2) NOT NULL DEFAULT '0.00',
  `bank` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `no_rekening` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dibuat_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `diubah_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_karyawan_nip` (`nip`),
  KEY `idx_karyawan_outlet` (`outlet_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `kas_shift`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `kas_shift` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `outlet_id` int unsigned NOT NULL,
  `tanggal` date NOT NULL,
  `shift_id` int unsigned NOT NULL,
  `kasir_id` int unsigned NOT NULL,
  `modal_awal` decimal(14,2) NOT NULL DEFAULT '0.00',
  `kas_fisik` decimal(14,2) DEFAULT NULL COMMENT 'Uang tunai di laci saat tutup shift',
  `catatan` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dibuat_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_kas_shift` (`outlet_id`,`tanggal`,`shift_id`),
  KEY `fk_kas_shift` (`shift_id`),
  KEY `fk_kas_kasir` (`kasir_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `kasbon`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `kasbon` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `karyawan_id` int unsigned NOT NULL,
  `tanggal` date NOT NULL,
  `jumlah` decimal(14,2) NOT NULL,
  `keterangan` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('belum_lunas','lunas') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'belum_lunas',
  `penggajian_id` int unsigned DEFAULT NULL,
  `dibuat_oleh` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `kasbon_karyawan_id_foreign` (`karyawan_id`),
  KEY `kasbon_dibuat_oleh_foreign` (`dibuat_oleh`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `kategori_produk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `kategori_produk` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `nama` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `urutan` smallint unsigned NOT NULL DEFAULT '0',
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_kategori_nama` (`nama`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `komponen_paket`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `komponen_paket` (
  `paket_id` int unsigned NOT NULL,
  `produk_id` int unsigned NOT NULL,
  `jumlah` decimal(10,3) NOT NULL DEFAULT '1.000',
  PRIMARY KEY (`paket_id`,`produk_id`),
  KEY `fk_kp_produk` (`produk_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `kunci_outlet`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `kunci_outlet` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `pengguna_id` int unsigned NOT NULL,
  `outlet_id` int unsigned NOT NULL,
  `dibuka_pada` datetime NOT NULL,
  `kedaluwarsa_pada` datetime NOT NULL,
  `ip` varchar(45) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_kunci_pengguna` (`pengguna_id`,`kedaluwarsa_pada`),
  KEY `idx_kunci_outlet` (`outlet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `log_aktivitas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `log_aktivitas` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `pengguna_id` int unsigned DEFAULT NULL,
  `aksi` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `tabel` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referensi_id` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `keterangan` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sebelum` json DEFAULT NULL,
  `sesudah` json DEFAULT NULL,
  `ip` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dibuat_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `log_aktivitas_tabel_referensi_id_index` (`tabel`,`referensi_id`),
  KEY `idx_log_aktivitas_waktu` (`dibuat_pada`),
  KEY `idx_log_aktivitas_pengguna` (`pengguna_id`),
  KEY `idx_log_aktivitas_aksi` (`aksi`),
  KEY `idx_log_aktivitas_tabel` (`tabel`,`referensi_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `member`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `member` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `no_telepon` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `alamat` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `poin` int NOT NULL DEFAULT '0',
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `member_no_telepon_unique` (`no_telepon`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `metode_bayar`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `metode_bayar` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `nama` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `jenis` enum('tunai','non_tunai') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'non_tunai',
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_metode_nama` (`nama`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mutasi_stok`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `mutasi_stok` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `outlet_id` int unsigned NOT NULL,
  `bahan_id` int unsigned NOT NULL,
  `waktu` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `jenis` enum('awal','pembelian','penjualan','batal_jual','rusak','selisih','koreksi','transfer_keluar','transfer_masuk') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `jumlah` decimal(14,3) NOT NULL COMMENT 'Bertanda: + masuk, - keluar (satuan resep)',
  `saldo_setelah` decimal(14,3) NOT NULL,
  `referensi_tipe` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referensi_id` bigint unsigned DEFAULT NULL,
  `pengguna_id` int unsigned DEFAULT NULL,
  `catatan` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_mutasi_bahan_waktu` (`outlet_id`,`bahan_id`,`waktu`),
  KEY `idx_mutasi_ref` (`referensi_tipe`,`referensi_id`),
  KEY `fk_mutasi_bahan` (`bahan_id`),
  KEY `fk_mutasi_pengguna` (`pengguna_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `opsi_bahan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `opsi_bahan` (
  `opsi_id` int unsigned NOT NULL,
  `bahan_id` int unsigned NOT NULL,
  `jumlah` decimal(14,3) NOT NULL,
  PRIMARY KEY (`opsi_id`,`bahan_id`),
  KEY `fk_ob_bahan` (`bahan_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `opsi_produk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `opsi_produk` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `grup_id` int unsigned NOT NULL,
  `nama` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `harga_tambah` decimal(14,2) NOT NULL DEFAULT '0.00',
  `urutan` smallint unsigned NOT NULL DEFAULT '0',
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  KEY `idx_opsi_grup` (`grup_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `outlet`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `outlet` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `kode` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Dipakai sebagai awalan nomor struk',
  `nama` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `alamat` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `no_telepon` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `footer_struk` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Teks bawah struk, mis. Terima kasih',
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  `dibuat_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `diubah_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `radius_meter` int unsigned DEFAULT NULL,
  `pajak_persen` decimal(5,2) DEFAULT NULL,
  `pin_outlet` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pin_ditetapkan_pada` datetime DEFAULT NULL,
  `pin_diubah_oleh` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_outlet_kode` (`kode`),
  KEY `fk_outlet_pin_diubah_oleh` (`pin_diubah_oleh`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `outlet_time`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `outlet_time` (
  `id_outlet_time` int unsigned NOT NULL AUTO_INCREMENT,
  `id_outlet` int unsigned NOT NULL,
  `hari` enum('Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `waktu_buka` time NOT NULL,
  `waktu_tutup` time NOT NULL COMMENT 'Lebih kecil dari waktu_buka berarti tutup lewat tengah malam',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1 = buka, 0 = libur',
  PRIMARY KEY (`id_outlet_time`),
  UNIQUE KEY `uq_outlet_hari` (`id_outlet`,`hari`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pembelian`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pembelian` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `outlet_id` int unsigned NOT NULL,
  `supplier_id` int unsigned DEFAULT NULL,
  `tanggal` date NOT NULL,
  `nama_supplier` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `no_faktur` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('draft','diterima') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `total` decimal(14,2) NOT NULL DEFAULT '0.00',
  `catatan` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dibuat_oleh` int unsigned DEFAULT NULL,
  `diterima_pada` datetime DEFAULT NULL,
  `diterima_oleh` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_pembelian_outlet` (`outlet_id`,`tanggal`),
  KEY `fk_pembelian_user` (`dibuat_oleh`),
  KEY `fk_pembelian_penerima` (`diterima_oleh`),
  KEY `pembelian_supplier_id_foreign` (`supplier_id`),
  CONSTRAINT `fk_pembelian_penerima_fk` FOREIGN KEY (`diterima_oleh`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pembelian_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pembelian_item` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `pembelian_id` bigint unsigned NOT NULL,
  `bahan_id` int unsigned NOT NULL,
  `jumlah` decimal(14,3) NOT NULL COMMENT 'Dalam satuan_stok',
  `harga_satuan` decimal(14,2) NOT NULL COMMENT 'Per satuan_stok',
  `subtotal` decimal(14,2) GENERATED ALWAYS AS (round((`jumlah` * `harga_satuan`),2)) STORED,
  PRIMARY KEY (`id`),
  KEY `idx_pi_pembelian` (`pembelian_id`),
  KEY `fk_pi_bahan` (`bahan_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pengaturan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pengaturan` (
  `kunci` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `nilai` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `keterangan` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`kunci`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `penggajian`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `penggajian` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `periode_mulai` date NOT NULL,
  `periode_selesai` date NOT NULL,
  `keterangan` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('draft','final','dibayar') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `dibuat_oleh` int unsigned DEFAULT NULL,
  `difinalkan_pada` datetime DEFAULT NULL,
  `dibayar_pada` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_periode` (`periode_mulai`,`periode_selesai`),
  KEY `fk_gaji_user` (`dibuat_oleh`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `penggajian_detail`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `penggajian_detail` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `penggajian_id` int unsigned NOT NULL,
  `karyawan_id` int unsigned NOT NULL,
  `outlet_id` int unsigned NOT NULL,
  `hari_hadir` int unsigned NOT NULL DEFAULT '0',
  `hari_alpha` int unsigned NOT NULL DEFAULT '0',
  `menit_telat` int unsigned NOT NULL DEFAULT '0',
  `menit_lembur` int unsigned NOT NULL DEFAULT '0',
  `total_menit_kerja` int unsigned NOT NULL DEFAULT '0',
  `gaji_pokok` decimal(14,2) NOT NULL DEFAULT '0.00',
  `lembur` decimal(14,2) NOT NULL DEFAULT '0.00',
  `bonus_omset` decimal(14,2) NOT NULL DEFAULT '0.00',
  `bonus_manual` decimal(14,2) NOT NULL DEFAULT '0.00',
  `tunjangan` decimal(14,2) NOT NULL DEFAULT '0.00' COMMENT 'Manual',
  `potongan_telat` decimal(14,2) NOT NULL DEFAULT '0.00',
  `potongan_alpha` decimal(14,2) NOT NULL DEFAULT '0.00',
  `potongan_lain` decimal(14,2) NOT NULL DEFAULT '0.00' COMMENT 'Manual (kasbon, dll.)',
  `gaji_bersih` decimal(14,2) GENERATED ALWAYS AS ((((((((`gaji_pokok` + `lembur`) + `bonus_omset`) + `bonus_manual`) + `tunjangan`) - `potongan_telat`) - `potongan_alpha`) - `potongan_lain`)) STORED,
  `catatan` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_gaji_karyawan` (`penggajian_id`,`karyawan_id`),
  KEY `idx_gaji_outlet` (`outlet_id`),
  KEY `fk_gd_karyawan` (`karyawan_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pengguna`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pengguna` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `karyawan_id` int unsigned DEFAULT NULL COMMENT 'NULL untuk owner/admin yang bukan karyawan outlet',
  `username` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `remember_token` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `peran` enum('owner','admin','kasir') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'kasir' COMMENT 'owner/admin: semua menu. kasir: hanya POS & absensi (dibatasi di aplikasi)',
  `outlet_id` int unsigned DEFAULT NULL COMMENT 'Wajib untuk kasir',
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  `wajib_ganti_password` tinyint(1) NOT NULL DEFAULT '0',
  `login_terakhir` datetime DEFAULT NULL,
  `dibuat_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pengguna_username` (`username`),
  UNIQUE KEY `uq_pengguna_karyawan` (`karyawan_id`),
  KEY `fk_pengguna_outlet` (`outlet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `penomoran_struk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `penomoran_struk` (
  `outlet_id` int unsigned NOT NULL,
  `tanggal` date NOT NULL,
  `terakhir` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`outlet_id`,`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personal_access_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personal_access_tokens` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `tokenable_id` bigint unsigned NOT NULL,
  `name` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `abilities` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`),
  KEY `personal_access_tokens_expires_at_index` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pesanan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pesanan` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `outlet_id` int unsigned NOT NULL,
  `no_struk` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Buat dengan sp_nomor_struk',
  `kunci_unik` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `shift_id` int unsigned DEFAULT NULL COMMENT 'Shift yang sedang berjalan saat transaksi',
  `kasir_id` int unsigned NOT NULL,
  `waktu` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tanggal` date GENERATED ALWAYS AS (cast((`waktu` - interval 4 hour) as date)) STORED COMMENT 'Tanggal bisnis: waktu dikurangi 4 jam',
  `jenis_pesanan` enum('makan_di_tempat','bungkus','online') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'makan_di_tempat',
  `platform_online` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'GoFood, GrabFood, ShopeeFood, dst.',
  `nama_pelanggan` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `no_telepon_pelanggan` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Untuk kirim struk via WhatsApp',
  `member_id` int unsigned DEFAULT NULL,
  `promo_kode` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `catatan` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `subtotal` decimal(14,2) NOT NULL DEFAULT '0.00',
  `diskon` decimal(14,2) NOT NULL DEFAULT '0.00',
  `diskon_persen` decimal(5,2) DEFAULT NULL,
  `diskon_alasan` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `diskon_oleh` int unsigned DEFAULT NULL,
  `diskon_disetujui_oleh` int unsigned DEFAULT NULL,
  `diskon_disetujui_pada` datetime DEFAULT NULL,
  `pajak_persen` decimal(5,2) NOT NULL DEFAULT '0.00',
  `pajak` decimal(14,2) NOT NULL DEFAULT '0.00',
  `total` decimal(14,2) NOT NULL DEFAULT '0.00',
  `potongan_platform` decimal(14,2) NOT NULL DEFAULT '0.00' COMMENT 'Komisi platform online (diisi manual), mengurangi laba',
  `metode_bayar_id` int unsigned DEFAULT NULL,
  `uang_diterima` decimal(14,2) DEFAULT NULL,
  `kembalian` decimal(14,2) GENERATED ALWAYS AS (if((`uang_diterima` is null),NULL,greatest((`uang_diterima` - `total`),0))) STORED,
  `status` enum('draft','dibayar','batal') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `dibayar_pada` datetime DEFAULT NULL,
  `dibatalkan_pada` datetime DEFAULT NULL,
  `alasan_batal` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dibatalkan_oleh` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pesanan_struk` (`outlet_id`,`no_struk`),
  UNIQUE KEY `pesanan_kunci_unik_unique` (`kunci_unik`),
  KEY `idx_pesanan_laporan` (`outlet_id`,`tanggal`,`status`),
  KEY `idx_pesanan_shift` (`outlet_id`,`tanggal`,`shift_id`),
  KEY `fk_pesanan_shift` (`shift_id`),
  KEY `fk_pesanan_kasir` (`kasir_id`),
  KEY `fk_pesanan_metode` (`metode_bayar_id`),
  KEY `fk_pesanan_batal` (`dibatalkan_oleh`),
  KEY `fk_pesanan_diskon_oleh` (`diskon_oleh`),
  KEY `fk_pesanan_diskon_disetujui` (`diskon_disetujui_oleh`),
  KEY `pesanan_member_id_foreign` (`member_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pesanan_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pesanan_item` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `pesanan_id` bigint unsigned NOT NULL,
  `produk_id` int unsigned NOT NULL,
  `nama_produk` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Salinan nama saat transaksi',
  `harga_satuan` decimal(14,2) NOT NULL COMMENT 'Salinan harga saat transaksi (harga online bila pesanan online)',
  `harga_opsi` decimal(14,2) NOT NULL DEFAULT '0.00' COMMENT 'Total tambahan varian per porsi',
  `jumlah` decimal(10,3) NOT NULL DEFAULT '1.000',
  `subtotal` decimal(14,2) NOT NULL DEFAULT '0.00',
  `hpp` decimal(14,2) NOT NULL DEFAULT '0.00' COMMENT 'HPP total baris ini; diisi saat dibayar (resep + varian - "tanpa")',
  `catatan` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_item_pesanan` (`pesanan_id`),
  KEY `idx_item_produk` (`produk_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pesanan_item_opsi`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pesanan_item_opsi` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `pesanan_item_id` bigint unsigned NOT NULL,
  `opsi_id` int unsigned NOT NULL,
  `nama_opsi` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `harga_tambah` decimal(14,2) NOT NULL DEFAULT '0.00',
  PRIMARY KEY (`id`),
  KEY `idx_pio_item` (`pesanan_item_id`),
  KEY `fk_pio_opsi` (`opsi_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pesanan_item_tanpa`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pesanan_item_tanpa` (
  `pesanan_item_id` bigint unsigned NOT NULL,
  `bahan_id` int unsigned NOT NULL,
  PRIMARY KEY (`pesanan_item_id`,`bahan_id`),
  KEY `fk_pit_bahan` (`bahan_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `produk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `produk` (
  `id_produk` int unsigned NOT NULL AUTO_INCREMENT,
  `kode` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nama` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `kategori_id` int unsigned NOT NULL,
  `jenis` enum('racikan','beli_jadi','paket') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'racikan' COMMENT 'racikan: dibuat dari resep; beli_jadi: resep 1 bahan x 1; paket: lihat komponen_paket',
  `harga_jual` decimal(14,2) NOT NULL,
  `harga_online` decimal(14,2) DEFAULT NULL COMMENT 'Harga di GoFood/GrabFood/dll. NULL = sama dengan harga_jual',
  `foto` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `urutan` smallint unsigned NOT NULL DEFAULT '0',
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  `dibuat_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `diubah_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_produk`),
  UNIQUE KEY `uq_produk_kode` (`kode`),
  KEY `idx_produk_kategori` (`kategori_id`,`aktif`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `produk_outlet`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `produk_outlet` (
  `produk_id` int unsigned NOT NULL,
  `outlet_id` int unsigned NOT NULL,
  `harga_jual` decimal(14,2) DEFAULT NULL COMMENT 'NULL = pakai harga produk',
  `harga_online` decimal(14,2) DEFAULT NULL COMMENT 'NULL = pakai harga online produk',
  `tersedia` tinyint(1) NOT NULL DEFAULT '1',
  `habis_manual` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'Kasir menandai habis walau stok bahan masih ada',
  PRIMARY KEY (`produk_id`,`outlet_id`),
  KEY `idx_produk_outlet_outlet` (`outlet_id`,`tersedia`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Menu dan harga per outlet. Baris ada = produk dijual di outlet tersebut.';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `promo`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `promo` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `kode` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `tipe` enum('persen','nominal') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'persen',
  `nilai` decimal(14,2) NOT NULL DEFAULT '0.00',
  `min_belanja` decimal(14,2) NOT NULL DEFAULT '0.00',
  `maks_diskon` decimal(14,2) DEFAULT NULL,
  `berlaku_mulai` date DEFAULT NULL,
  `berlaku_sampai` date DEFAULT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `promo_kode_unique` (`kode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `resep_produk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `resep_produk` (
  `produk_id` int unsigned NOT NULL,
  `bahan_id` int unsigned NOT NULL,
  `jumlah` decimal(14,3) NOT NULL COMMENT 'Per 1 porsi, dalam satuan_resep',
  `wajib` tinyint(1) NOT NULL DEFAULT '1',
  `berlaku_untuk` enum('semua','makan_di_tempat','bungkus') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'semua',
  `catatan` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`produk_id`,`bahan_id`),
  KEY `idx_resep_bahan` (`bahan_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sessions` (
  `id` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_activity` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `shift`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `shift` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `outlet_id` int unsigned NOT NULL,
  `nama` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'mis. Pagi, Malam',
  `jam_mulai` time NOT NULL,
  `jam_selesai` time NOT NULL COMMENT 'Lebih kecil dari jam_mulai berarti lewat tengah malam',
  `toleransi_telat_menit` smallint unsigned NOT NULL DEFAULT '10',
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_shift` (`outlet_id`,`nama`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stok_bahan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stok_bahan` (
  `outlet_id` int unsigned NOT NULL,
  `bahan_id` int unsigned NOT NULL,
  `jumlah` decimal(14,3) NOT NULL DEFAULT '0.000' COMMENT 'Satuan resep; boleh minus bila penjualan melebihi catatan stok',
  `stok_minimum` decimal(14,3) DEFAULT NULL,
  `diubah_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`outlet_id`,`bahan_id`),
  KEY `idx_stok_bahan` (`bahan_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Stok saat ini per outlet. Ubah hanya lewat sp_catat_mutasi_stok.';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stok_shift`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stok_shift` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `outlet_id` int unsigned NOT NULL,
  `tanggal` date NOT NULL,
  `shift_id` int unsigned NOT NULL,
  `pic_karyawan_id` int unsigned DEFAULT NULL,
  `mutasi_id_awal` bigint unsigned NOT NULL DEFAULT '0' COMMENT 'mutasi_stok.id terakhir saat form dibuka',
  `dibuka_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ditutup_pada` datetime DEFAULT NULL,
  `status` enum('berjalan','selesai') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'berjalan',
  `catatan` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_stok_shift` (`outlet_id`,`tanggal`,`shift_id`),
  KEY `fk_ss_shift` (`shift_id`),
  KEY `fk_ss_pic` (`pic_karyawan_id`),
  KEY `idx_stok_shift_mutasi_awal` (`mutasi_id_awal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stok_shift_detail`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stok_shift_detail` (
  `stok_shift_id` bigint unsigned NOT NULL,
  `bahan_id` int unsigned NOT NULL,
  `awal` decimal(14,3) NOT NULL DEFAULT '0.000',
  `masuk` decimal(14,3) NOT NULL DEFAULT '0.000' COMMENT 'Pembelian dan pembatalan penjualan',
  `keluar_terjual` decimal(14,3) NOT NULL DEFAULT '0.000' COMMENT 'Otomatis dari kasir',
  `keluar_lain` decimal(14,3) NOT NULL DEFAULT '0.000' COMMENT 'Bahan rusak / dibuang',
  `penyesuaian` decimal(14,3) NOT NULL DEFAULT '0.000' COMMENT 'Koreksi manual bertanda selama shift',
  `sisa_seharusnya` decimal(14,3) GENERATED ALWAYS AS (((((`awal` + `masuk`) + `penyesuaian`) - `keluar_terjual`) - `keluar_lain`)) STORED,
  `sisa_fisik` decimal(14,3) DEFAULT NULL COMMENT 'Hasil hitung karyawan di akhir shift',
  `selisih` decimal(14,3) GENERATED ALWAYS AS (if((`sisa_fisik` is null),NULL,(`sisa_fisik` - `sisa_seharusnya`))) STORED,
  `keterangan` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`stok_shift_id`,`bahan_id`),
  KEY `fk_ssd_bahan` (`bahan_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `supplier`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `supplier` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `kontak` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `alamat` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `supplier_nama_unique` (`nama`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transfer_stok`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfer_stok` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `kode` varchar(30) NOT NULL,
  `outlet_asal_id` int unsigned NOT NULL,
  `outlet_tujuan_id` int unsigned NOT NULL,
  `tanggal` date NOT NULL,
  `status` enum('draft','diproses','dibatalkan') NOT NULL DEFAULT 'draft',
  `catatan` varchar(255) DEFAULT NULL,
  `diminta_oleh` int unsigned DEFAULT NULL,
  `diproses_oleh` int unsigned DEFAULT NULL,
  `diproses_pada` datetime DEFAULT NULL,
  `dibatalkan_oleh` int unsigned DEFAULT NULL,
  `dibatalkan_pada` datetime DEFAULT NULL,
  `alasan_batal` varchar(255) DEFAULT NULL,
  `dibuat_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `diubah_pada` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_transfer_stok_kode` (`kode`),
  KEY `idx_transfer_asal` (`outlet_asal_id`,`status`),
  KEY `idx_transfer_tujuan` (`outlet_tujuan_id`,`status`),
  KEY `idx_transfer_tanggal` (`tanggal`),
  KEY `fk_transfer_diminta` (`diminta_oleh`),
  KEY `fk_transfer_diproses` (`diproses_oleh`),
  KEY `fk_transfer_dibatalkan` (`dibatalkan_oleh`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transfer_stok_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfer_stok_item` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `transfer_id` bigint unsigned NOT NULL,
  `bahan_id` int unsigned NOT NULL,
  `jumlah` decimal(14,3) NOT NULL,
  `catatan` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_transfer_item_transfer` (`transfer_id`),
  KEY `idx_transfer_item_bahan` (`bahan_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `remember_token` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `v_bahan_penghambat`;
/*!50001 DROP VIEW IF EXISTS `v_bahan_penghambat`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_bahan_penghambat` AS SELECT 
 1 AS `outlet_id`,
 1 AS `produk_id`,
 1 AS `nama_produk`,
 1 AS `bahan_id`,
 1 AS `nama_bahan`,
 1 AS `sisa_porsi`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_form_stok_shift`;
/*!50001 DROP VIEW IF EXISTS `v_form_stok_shift`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_form_stok_shift` AS SELECT 
 1 AS `stok_shift_id`,
 1 AS `outlet_id`,
 1 AS `tanggal`,
 1 AS `shift`,
 1 AS `pic`,
 1 AS `urutan`,
 1 AS `item`,
 1 AS `satuan_stok`,
 1 AS `awal`,
 1 AS `masuk`,
 1 AS `keluar`,
 1 AS `sisa_sistem`,
 1 AS `sisa_fisik`,
 1 AS `selisih`,
 1 AS `status`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_hpp_produk`;
/*!50001 DROP VIEW IF EXISTS `v_hpp_produk`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_hpp_produk` AS SELECT 
 1 AS `produk_id`,
 1 AS `nama`,
 1 AS `harga_jual`,
 1 AS `hpp`,
 1 AS `margin`,
 1 AS `margin_persen`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_hpp_produk_dasar`;
/*!50001 DROP VIEW IF EXISTS `v_hpp_produk_dasar`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_hpp_produk_dasar` AS SELECT 
 1 AS `produk_id`,
 1 AS `hpp`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_kas_shift`;
/*!50001 DROP VIEW IF EXISTS `v_kas_shift`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_kas_shift` AS SELECT 
 1 AS `id`,
 1 AS `outlet_id`,
 1 AS `outlet`,
 1 AS `tanggal`,
 1 AS `shift_id`,
 1 AS `shift`,
 1 AS `kasir_id`,
 1 AS `kasir`,
 1 AS `modal_awal`,
 1 AS `penjualan_tunai`,
 1 AS `penjualan_non_tunai`,
 1 AS `total_penjualan`,
 1 AS `jumlah_transaksi`,
 1 AS `kas_seharusnya`,
 1 AS `kas_fisik`,
 1 AS `selisih`,
 1 AS `catatan`,
 1 AS `dibuat_pada`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_laba_rugi_bulanan`;
/*!50001 DROP VIEW IF EXISTS `v_laba_rugi_bulanan`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_laba_rugi_bulanan` AS SELECT 
 1 AS `outlet_id`,
 1 AS `bulan`,
 1 AS `pendapatan`,
 1 AS `potongan_platform`,
 1 AS `hpp`,
 1 AS `biaya_operasional`,
 1 AS `gaji`,
 1 AS `laba_bersih`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_laba_rugi_persediaan`;
/*!50001 DROP VIEW IF EXISTS `v_laba_rugi_persediaan`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_laba_rugi_persediaan` AS SELECT 
 1 AS `outlet_id`,
 1 AS `bulan`,
 1 AS `pendapatan`,
 1 AS `potongan_platform`,
 1 AS `hpp`,
 1 AS `laba_kotor`,
 1 AS `biaya_operasional`,
 1 AS `gaji`,
 1 AS `laba_bersih`,
 1 AS `pembelian_barang`,
 1 AS `persediaan_akhir`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_nilai_persediaan`;
/*!50001 DROP VIEW IF EXISTS `v_nilai_persediaan`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_nilai_persediaan` AS SELECT 
 1 AS `outlet_id`,
 1 AS `outlet`,
 1 AS `jumlah_item`,
 1 AS `nilai`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_nilai_persediaan_bulanan`;
/*!50001 DROP VIEW IF EXISTS `v_nilai_persediaan_bulanan`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_nilai_persediaan_bulanan` AS SELECT 
 1 AS `outlet_id`,
 1 AS `bulan`,
 1 AS `nilai_persediaan`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_omset_bulanan`;
/*!50001 DROP VIEW IF EXISTS `v_omset_bulanan`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_omset_bulanan` AS SELECT 
 1 AS `outlet_id`,
 1 AS `bulan`,
 1 AS `jumlah_transaksi`,
 1 AS `diskon`,
 1 AS `omset`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_omset_harian`;
/*!50001 DROP VIEW IF EXISTS `v_omset_harian`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_omset_harian` AS SELECT 
 1 AS `outlet_id`,
 1 AS `tanggal`,
 1 AS `jumlah_transaksi`,
 1 AS `subtotal`,
 1 AS `diskon`,
 1 AS `pajak`,
 1 AS `omset`,
 1 AS `rata_rata_transaksi`,
 1 AS `potongan_platform`,
 1 AS `tunai`,
 1 AS `non_tunai`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_omset_mingguan`;
/*!50001 DROP VIEW IF EXISTS `v_omset_mingguan`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_omset_mingguan` AS SELECT 
 1 AS `outlet_id`,
 1 AS `awal_minggu`,
 1 AS `jumlah_transaksi`,
 1 AS `diskon`,
 1 AS `omset`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_omset_per_metode_harian`;
/*!50001 DROP VIEW IF EXISTS `v_omset_per_metode_harian`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_omset_per_metode_harian` AS SELECT 
 1 AS `outlet_id`,
 1 AS `tanggal`,
 1 AS `metode_bayar`,
 1 AS `jenis`,
 1 AS `jumlah_transaksi`,
 1 AS `total`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_omset_per_shift`;
/*!50001 DROP VIEW IF EXISTS `v_omset_per_shift`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_omset_per_shift` AS SELECT 
 1 AS `outlet_id`,
 1 AS `tanggal`,
 1 AS `shift_id`,
 1 AS `shift`,
 1 AS `jumlah_transaksi`,
 1 AS `omset`,
 1 AS `tunai`,
 1 AS `non_tunai`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_pemakaian_item`;
/*!50001 DROP VIEW IF EXISTS `v_pemakaian_item`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_pemakaian_item` AS SELECT 
 1 AS `pesanan_id`,
 1 AS `pesanan_item_id`,
 1 AS `bahan_id`,
 1 AS `jumlah`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_produk_terlaris`;
/*!50001 DROP VIEW IF EXISTS `v_produk_terlaris`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_produk_terlaris` AS SELECT 
 1 AS `outlet_id`,
 1 AS `bulan`,
 1 AS `produk_id`,
 1 AS `nama_produk`,
 1 AS `jumlah_terjual`,
 1 AS `omset`,
 1 AS `hpp`,
 1 AS `laba_kotor`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_rekap_absensi_bulanan`;
/*!50001 DROP VIEW IF EXISTS `v_rekap_absensi_bulanan`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_rekap_absensi_bulanan` AS SELECT 
 1 AS `karyawan_id`,
 1 AS `karyawan`,
 1 AS `outlet_id`,
 1 AS `bulan`,
 1 AS `hari_hadir`,
 1 AS `kali_telat`,
 1 AS `alpha`,
 1 AS `izin`,
 1 AS `sakit`,
 1 AS `cuti`,
 1 AS `total_menit_telat`,
 1 AS `total_menit_lembur`,
 1 AS `total_jam_kerja`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_rekap_gaji_outlet`;
/*!50001 DROP VIEW IF EXISTS `v_rekap_gaji_outlet`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_rekap_gaji_outlet` AS SELECT 
 1 AS `penggajian_id`,
 1 AS `outlet_id`,
 1 AS `outlet`,
 1 AS `jumlah_karyawan`,
 1 AS `gaji_pokok`,
 1 AS `lembur`,
 1 AS `bonus`,
 1 AS `tunjangan`,
 1 AS `total_potongan`,
 1 AS `total_gaji_bersih`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_selisih_stok`;
/*!50001 DROP VIEW IF EXISTS `v_selisih_stok`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_selisih_stok` AS SELECT 
 1 AS `outlet_id`,
 1 AS `tanggal`,
 1 AS `shift`,
 1 AS `pic`,
 1 AS `nama_bahan`,
 1 AS `sisa_sistem`,
 1 AS `sisa_fisik`,
 1 AS `selisih`,
 1 AS `satuan_stok`,
 1 AS `nilai_selisih`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_slip_gaji`;
/*!50001 DROP VIEW IF EXISTS `v_slip_gaji`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_slip_gaji` AS SELECT 
 1 AS `penggajian_id`,
 1 AS `periode_mulai`,
 1 AS `periode_selesai`,
 1 AS `status_penggajian`,
 1 AS `karyawan_id`,
 1 AS `karyawan`,
 1 AS `jabatan`,
 1 AS `outlet_id`,
 1 AS `outlet`,
 1 AS `hari_hadir`,
 1 AS `hari_alpha`,
 1 AS `menit_telat`,
 1 AS `menit_lembur`,
 1 AS `gaji_pokok`,
 1 AS `lembur`,
 1 AS `bonus_omset`,
 1 AS `bonus_manual`,
 1 AS `tunjangan`,
 1 AS `potongan_telat`,
 1 AS `potongan_alpha`,
 1 AS `potongan_lain`,
 1 AS `gaji_bersih`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_stok_bahan`;
/*!50001 DROP VIEW IF EXISTS `v_stok_bahan`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_stok_bahan` AS SELECT 
 1 AS `outlet_id`,
 1 AS `outlet`,
 1 AS `bahan_id`,
 1 AS `nama_bahan`,
 1 AS `jenis`,
 1 AS `tingkat`,
 1 AS `jumlah_satuan_resep`,
 1 AS `satuan_resep`,
 1 AS `jumlah_satuan_stok`,
 1 AS `satuan_stok`,
 1 AS `stok_minimum`,
 1 AS `status_stok`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_stok_produk`;
/*!50001 DROP VIEW IF EXISTS `v_stok_produk`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_stok_produk` AS SELECT 
 1 AS `outlet_id`,
 1 AS `produk_id`,
 1 AS `kode`,
 1 AS `nama`,
 1 AS `kategori`,
 1 AS `jenis`,
 1 AS `harga_jual`,
 1 AS `harga_online`,
 1 AS `tersedia`,
 1 AS `habis_manual`,
 1 AS `sisa_makan_di_tempat`,
 1 AS `sisa_bungkus`,
 1 AS `sisa_porsi`,
 1 AS `bisa_dijual`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_stok_produk_dasar`;
/*!50001 DROP VIEW IF EXISTS `v_stok_produk_dasar`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_stok_produk_dasar` AS SELECT 
 1 AS `outlet_id`,
 1 AS `produk_id`,
 1 AS `sisa_makan_di_tempat`,
 1 AS `sisa_bungkus`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_struk`;
/*!50001 DROP VIEW IF EXISTS `v_struk`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_struk` AS SELECT 
 1 AS `pesanan_id`,
 1 AS `no_struk`,
 1 AS `waktu`,
 1 AS `status`,
 1 AS `outlet`,
 1 AS `outlet_alamat`,
 1 AS `outlet_telepon`,
 1 AS `footer_struk`,
 1 AS `kasir`,
 1 AS `jenis_pesanan`,
 1 AS `platform_online`,
 1 AS `nama_pelanggan`,
 1 AS `no_telepon_pelanggan`,
 1 AS `catatan`,
 1 AS `subtotal`,
 1 AS `diskon`,
 1 AS `pajak`,
 1 AS `total`,
 1 AS `metode_bayar`,
 1 AS `uang_diterima`,
 1 AS `kembalian`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_struk_item`;
/*!50001 DROP VIEW IF EXISTS `v_struk_item`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_struk_item` AS SELECT 
 1 AS `pesanan_id`,
 1 AS `pesanan_item_id`,
 1 AS `produk_id`,
 1 AS `nama_produk`,
 1 AS `jumlah`,
 1 AS `harga`,
 1 AS `subtotal`,
 1 AS `catatan`,
 1 AS `varian`,
 1 AS `tanpa`,
 1 AS `opsi_ids`,
 1 AS `tanpa_ids`*/;
SET character_set_client = @saved_cs_client;
/*!50003 DROP PROCEDURE IF EXISTS `sp_batalkan_pesanan` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_batalkan_pesanan`(IN `p_pesanan_id` BIGINT UNSIGNED, IN `p_alasan` VARCHAR(255), IN `p_pengguna_id` INT UNSIGNED, IN `p_kembalikan_stok` TINYINT)
BEGIN
  DECLARE v_outlet INT UNSIGNED;
  DECLARE v_status VARCHAR(20);
  DECLARE v_done INT DEFAULT 0;
  DECLARE v_bahan INT UNSIGNED;
  DECLARE v_jumlah DECIMAL(14,3);

  DECLARE cur CURSOR FOR
    SELECT bahan_id, -SUM(jumlah) FROM mutasi_stok
    WHERE referensi_tipe = 'pesanan' AND referensi_id = p_pesanan_id AND jenis = 'penjualan'
    GROUP BY bahan_id ORDER BY bahan_id;
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;
  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;

  SELECT outlet_id, status INTO v_outlet, v_status FROM pesanan WHERE id = p_pesanan_id FOR UPDATE;
  IF v_status IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pesanan tidak ditemukan';
  END IF;
  IF v_status = 'batal' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pesanan sudah dibatalkan';
  END IF;

  IF v_status = 'dibayar' AND p_kembalikan_stok = 1 THEN
    SET v_done = 0;
    OPEN cur;
    baca: LOOP
      FETCH cur INTO v_bahan, v_jumlah;
      IF v_done = 1 THEN
        LEAVE baca;
      END IF;
      CALL sp_catat_mutasi_stok(v_outlet, v_bahan, 'batal_jual', v_jumlah, 'pesanan', p_pesanan_id, p_pengguna_id, p_alasan);
    END LOOP;
    CLOSE cur;
  END IF;

  UPDATE pesanan
  SET status = 'batal', dibatalkan_pada = NOW(), alasan_batal = p_alasan, dibatalkan_oleh = p_pengguna_id
  WHERE id = p_pesanan_id;

  COMMIT;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_bayar_pesanan` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_bayar_pesanan`(IN `p_pesanan_id` BIGINT UNSIGNED, IN `p_metode_id` INT UNSIGNED, IN `p_uang_diterima` DECIMAL(14,2), IN `p_pengguna_id` INT UNSIGNED)
BEGIN
  DECLARE v_outlet INT UNSIGNED;
  DECLARE v_status VARCHAR(20);
  DECLARE v_jenis VARCHAR(20);
  DECLARE v_total DECIMAL(14,2);
  DECLARE v_terima DECIMAL(14,2);
  DECLARE v_done INT DEFAULT 0;
  DECLARE v_bahan INT UNSIGNED;
  DECLARE v_jumlah DECIMAL(14,3);

  DECLARE cur CURSOR FOR
    SELECT bahan_id, SUM(jumlah) FROM v_pemakaian_item WHERE pesanan_id = p_pesanan_id
    GROUP BY bahan_id ORDER BY bahan_id;
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;
  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;

  SELECT outlet_id, status INTO v_outlet, v_status FROM pesanan WHERE id = p_pesanan_id FOR UPDATE;
  IF v_status IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pesanan tidak ditemukan';
  END IF;
  IF v_status <> 'draft' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pesanan bukan berstatus draft';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM pesanan_item WHERE pesanan_id = p_pesanan_id) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pesanan belum punya item';
  END IF;

  SELECT jenis INTO v_jenis FROM metode_bayar WHERE id = p_metode_id AND aktif = 1;
  IF v_jenis IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Metode bayar tidak valid';
  END IF;

  CALL sp_hitung_total_pesanan(p_pesanan_id);
  SELECT total INTO v_total FROM pesanan WHERE id = p_pesanan_id;

  SET v_terima = IF(v_jenis = 'tunai', COALESCE(p_uang_diterima, 0), v_total);
  IF v_terima < v_total THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Uang diterima kurang dari total pesanan';
  END IF;

  SET v_done = 0;
  OPEN cur;
  baca: LOOP
    FETCH cur INTO v_bahan, v_jumlah;
    IF v_done = 1 THEN
      LEAVE baca;
    END IF;
    CALL sp_catat_mutasi_stok(v_outlet, v_bahan, 'penjualan', -v_jumlah, 'pesanan', p_pesanan_id, p_pengguna_id, NULL);
  END LOOP;
  CLOSE cur;

  
  UPDATE pesanan_item i
  JOIN (
    SELECT u.pesanan_item_id, SUM(u.jumlah * b.harga_beli_terakhir / b.konversi) AS hpp
    FROM v_pemakaian_item u
    JOIN bahan b ON b.id_bahan = u.bahan_id
    WHERE u.pesanan_id = p_pesanan_id
    GROUP BY u.pesanan_item_id
  ) h ON h.pesanan_item_id = i.id
  SET i.hpp = ROUND(h.hpp, 2)
  WHERE i.pesanan_id = p_pesanan_id;

  UPDATE pesanan
  SET status = 'dibayar', metode_bayar_id = p_metode_id, uang_diterima = v_terima, dibayar_pada = NOW()
  WHERE id = p_pesanan_id;

  COMMIT;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_buka_stok_shift` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_buka_stok_shift`(IN `p_outlet_id` INT UNSIGNED, IN `p_tanggal` DATE, IN `p_shift_id` INT UNSIGNED, IN `p_pic_karyawan_id` INT UNSIGNED, OUT `p_stok_shift_id` BIGINT UNSIGNED)
BEGIN
  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  IF EXISTS (SELECT 1 FROM stok_shift WHERE outlet_id = p_outlet_id AND tanggal = p_tanggal AND shift_id = p_shift_id) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Form stok untuk outlet, tanggal, dan shift ini sudah dibuka';
  END IF;

  START TRANSACTION;

  INSERT INTO stok_shift (outlet_id, tanggal, shift_id, pic_karyawan_id, mutasi_id_awal)
  VALUES (p_outlet_id, p_tanggal, p_shift_id, p_pic_karyawan_id,
          (SELECT COALESCE(MAX(id), 0) FROM mutasi_stok));
  SET p_stok_shift_id = LAST_INSERT_ID();

  INSERT INTO stok_shift_detail (stok_shift_id, bahan_id, awal)
  SELECT p_stok_shift_id, b.id_bahan, COALESCE(s.jumlah, 0)
  FROM bahan b
  LEFT JOIN stok_bahan s ON s.outlet_id = p_outlet_id AND s.bahan_id = b.id_bahan
  WHERE b.aktif = 1;

  COMMIT;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_catat_mutasi_stok` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_catat_mutasi_stok`(IN `p_outlet_id` INT UNSIGNED, IN `p_bahan_id` INT UNSIGNED, IN `p_jenis` VARCHAR(30), IN `p_jumlah` DECIMAL(14,3), IN `p_ref_tipe` VARCHAR(30), IN `p_ref_id` BIGINT UNSIGNED, IN `p_pengguna_id` INT UNSIGNED, IN `p_catatan` VARCHAR(255))
BEGIN
  DECLARE v_saldo DECIMAL(14,3);

  INSERT INTO stok_bahan (outlet_id, bahan_id, jumlah)
  VALUES (p_outlet_id, p_bahan_id, p_jumlah)
  ON DUPLICATE KEY UPDATE jumlah = jumlah + p_jumlah;

  SELECT jumlah INTO v_saldo FROM stok_bahan WHERE outlet_id = p_outlet_id AND bahan_id = p_bahan_id;

  INSERT INTO mutasi_stok (outlet_id, bahan_id, jenis, jumlah, saldo_setelah, referensi_tipe, referensi_id, pengguna_id, catatan)
  VALUES (p_outlet_id, p_bahan_id, p_jenis, p_jumlah, v_saldo, p_ref_tipe, p_ref_id, p_pengguna_id, p_catatan);
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_clock_in` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_clock_in`(IN `p_karyawan_id` INT UNSIGNED, IN `p_outlet_id` INT UNSIGNED, IN `p_shift_id` INT UNSIGNED, IN `p_pengguna_id` INT UNSIGNED)
BEGIN
  DECLARE v_mulai TIME;
  DECLARE v_toleransi INT;
  DECLARE v_tgl DATE;
  DECLARE v_telat INT;

  SET v_tgl = DATE(DATE_SUB(NOW(), INTERVAL 4 HOUR));

  SELECT jam_mulai, toleransi_telat_menit INTO v_mulai, v_toleransi
  FROM shift WHERE id = p_shift_id AND outlet_id = p_outlet_id AND aktif = 1;

  IF v_mulai IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Shift tidak ditemukan untuk outlet ini';
  END IF;
  IF EXISTS (SELECT 1 FROM absensi WHERE karyawan_id = p_karyawan_id AND tanggal = v_tgl AND shift_id = p_shift_id) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Sudah ada absensi untuk shift ini hari ini';
  END IF;

  SET v_telat = GREATEST(0, TIMESTAMPDIFF(MINUTE, TIMESTAMP(v_tgl, v_mulai), NOW()) - v_toleransi);

  INSERT INTO absensi (karyawan_id, outlet_id, tanggal, shift_id, clock_in, menit_telat, status, diinput_oleh)
  VALUES (p_karyawan_id, p_outlet_id, v_tgl, p_shift_id, NOW(), v_telat, IF(v_telat > 0, 'telat', 'hadir'), p_pengguna_id);
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_clock_out` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_clock_out`(IN `p_karyawan_id` INT UNSIGNED, IN `p_shift_id` INT UNSIGNED)
BEGIN
  DECLARE v_id BIGINT UNSIGNED;
  DECLARE v_tgl DATE;
  DECLARE v_mulai TIME;
  DECLARE v_selesai TIME;
  DECLARE v_akhir DATETIME;

  SELECT id, tanggal INTO v_id, v_tgl FROM absensi
  WHERE karyawan_id = p_karyawan_id AND shift_id = p_shift_id AND clock_in IS NOT NULL AND clock_out IS NULL
  ORDER BY tanggal DESC LIMIT 1;

  IF v_id IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tidak ada absensi masuk yang belum clock-out';
  END IF;

  SELECT jam_mulai, jam_selesai INTO v_mulai, v_selesai FROM shift WHERE id = p_shift_id;
  SET v_akhir = TIMESTAMP(v_tgl, v_selesai);
  IF v_selesai <= v_mulai THEN
    SET v_akhir = v_akhir + INTERVAL 1 DAY;
  END IF;

  UPDATE absensi
  SET clock_out = NOW(),
      menit_pulang_cepat = GREATEST(0, TIMESTAMPDIFF(MINUTE, NOW(), v_akhir)),
      menit_lembur       = GREATEST(0, TIMESTAMPDIFF(MINUTE, v_akhir, NOW()))
  WHERE id = v_id;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_finalkan_penggajian` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_finalkan_penggajian`(IN `p_id` INT UNSIGNED)
BEGIN
  DECLARE v_mulai DATE;
  DECLARE v_selesai DATE;
  DECLARE v_status VARCHAR(20);

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  SELECT periode_mulai, periode_selesai, status INTO v_mulai, v_selesai, v_status
  FROM penggajian WHERE id = p_id;

  IF v_status IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Penggajian tidak ditemukan';
  END IF;
  IF v_status <> 'draft' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Penggajian sudah final';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM penggajian_detail WHERE penggajian_id = p_id) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Jalankan sp_hitung_penggajian terlebih dahulu';
  END IF;

  START TRANSACTION;

  UPDATE bonus b
  JOIN penggajian_detail d ON d.karyawan_id = b.karyawan_id AND d.penggajian_id = p_id
  SET b.penggajian_id = p_id
  WHERE b.tanggal BETWEEN v_mulai AND v_selesai AND b.penggajian_id IS NULL;

  UPDATE penggajian SET status = 'final', difinalkan_pada = NOW() WHERE id = p_id;

  COMMIT;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_hitung_penggajian` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_hitung_penggajian`(IN `p_id` INT UNSIGNED)
BEGIN
  DECLARE v_mulai DATE;
  DECLARE v_selesai DATE;
  DECLARE v_status VARCHAR(20);
  DECLARE v_telat_per_menit DECIMAL(14,2);
  DECLARE v_hari_kerja INT;

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  SELECT periode_mulai, periode_selesai, status INTO v_mulai, v_selesai, v_status
  FROM penggajian WHERE id = p_id;

  IF v_status IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Penggajian tidak ditemukan';
  END IF;
  IF v_status <> 'draft' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Penggajian sudah final, tidak bisa dihitung ulang';
  END IF;

  SET v_telat_per_menit = COALESCE((SELECT CAST(nilai AS DECIMAL(14,2)) FROM pengaturan WHERE kunci = 'potongan_telat_per_menit'), 0);
  SET v_hari_kerja      = GREATEST(COALESCE((SELECT CAST(nilai AS SIGNED) FROM pengaturan WHERE kunci = 'hari_kerja_per_bulan'), 26), 1);

  START TRANSACTION;

  
  DELETE FROM penggajian_detail
  WHERE penggajian_id = p_id
    AND karyawan_id NOT IN (
      SELECT k.id FROM karyawan k
      WHERE k.tanggal_masuk <= v_selesai
        AND (k.tanggal_keluar >= v_mulai OR (k.tanggal_keluar IS NULL AND k.status = 'aktif')));

  INSERT INTO penggajian_detail
    (penggajian_id, karyawan_id, outlet_id, hari_hadir, hari_alpha, menit_telat, menit_lembur, total_menit_kerja,
     gaji_pokok, lembur, potongan_telat, potongan_alpha)
  SELECT p_id, k.id, k.outlet_id,
         COALESCE(a.hadir, 0), COALESCE(a.alpha, 0), COALESCE(a.telat, 0), COALESCE(a.lembur, 0), COALESCE(a.menit, 0),
         CASE k.tipe_gaji
           WHEN 'bulanan' THEN k.gaji_pokok
           WHEN 'harian'  THEN k.gaji_pokok * COALESCE(a.hadir, 0)
           ELSE ROUND(k.gaji_pokok * COALESCE(a.menit, 0) / 60, 0)
         END,
         ROUND(COALESCE(a.lembur, 0) / 60 * k.tarif_lembur_per_jam, 0),
         COALESCE(a.telat, 0) * v_telat_per_menit,
         IF(k.tipe_gaji = 'bulanan', ROUND(k.gaji_pokok / v_hari_kerja * COALESCE(a.alpha, 0), 0), 0)
  FROM karyawan k
  LEFT JOIN (
    SELECT karyawan_id,
           COUNT(DISTINCT CASE WHEN status IN ('hadir','telat') THEN tanggal END) AS hadir,
           COUNT(DISTINCT CASE WHEN status = 'alpha' THEN tanggal END) AS alpha,
           SUM(menit_telat) AS telat, SUM(menit_lembur) AS lembur, COALESCE(SUM(durasi_menit), 0) AS menit
    FROM absensi WHERE tanggal BETWEEN v_mulai AND v_selesai
    GROUP BY karyawan_id
  ) a ON a.karyawan_id = k.id
  WHERE k.tanggal_masuk <= v_selesai
    AND (k.tanggal_keluar >= v_mulai OR (k.tanggal_keluar IS NULL AND k.status = 'aktif'))
  ON DUPLICATE KEY UPDATE
    outlet_id = VALUES(outlet_id), hari_hadir = VALUES(hari_hadir), hari_alpha = VALUES(hari_alpha),
    menit_telat = VALUES(menit_telat), menit_lembur = VALUES(menit_lembur),
    total_menit_kerja = VALUES(total_menit_kerja), gaji_pokok = VALUES(gaji_pokok), lembur = VALUES(lembur),
    potongan_telat = VALUES(potongan_telat), potongan_alpha = VALUES(potongan_alpha);

  
  UPDATE penggajian_detail SET bonus_omset = 0 WHERE penggajian_id = p_id;

  DROP TEMPORARY TABLE IF EXISTS tmp_bonus_omset;
  CREATE TEMPORARY TABLE tmp_bonus_omset (
    detail_id BIGINT UNSIGNED NOT NULL,
    jumlah    DECIMAL(14,2) NOT NULL
  );

  INSERT INTO tmp_bonus_omset (detail_id, jumlah)
  WITH omset AS (
    SELECT outlet_id, SUM(total) AS omset
    FROM pesanan WHERE status = 'dibayar' AND tanggal BETWEEN v_mulai AND v_selesai
    GROUP BY outlet_id
  ),
  pool AS (
    SELECT a.id AS aturan_id, a.pembagian, a.min_hari_hadir, a.maks_menit_telat, o.outlet_id,
           CASE a.tipe
             WHEN 'persen_omset' THEN IF(o.omset >= a.omset_min, ROUND(o.omset * a.persen / 100, 0), 0)
             ELSE IF(o.omset >= a.omset_min AND (a.omset_maks IS NULL OR o.omset < a.omset_maks), a.nominal, 0)
           END AS nilai
    FROM aturan_bonus a
    JOIN omset o ON (a.outlet_id IS NULL OR a.outlet_id = o.outlet_id)
    WHERE a.aktif = 1 AND a.berlaku_mulai <= v_selesai AND (a.berlaku_sampai IS NULL OR a.berlaku_sampai >= v_mulai)
  ),
  penerima AS (
    SELECT pl.aturan_id, pl.pembagian, pl.outlet_id, pl.nilai, d.id AS detail_id, d.hari_hadir
    FROM pool pl
    JOIN penggajian_detail d ON d.penggajian_id = p_id AND d.outlet_id = pl.outlet_id
    WHERE pl.nilai > 0 AND d.hari_hadir >= pl.min_hari_hadir
      AND (pl.maks_menit_telat IS NULL OR d.menit_telat <= pl.maks_menit_telat)
  ),
  total AS (
    SELECT aturan_id, outlet_id, COUNT(*) AS n, SUM(hari_hadir) AS hari
    FROM penerima GROUP BY aturan_id, outlet_id
  )
  SELECT pe.detail_id,
         ROUND(CASE pe.pembagian
                 WHEN 'rata' THEN pe.nilai / t.n
                 WHEN 'sesuai_hari_hadir' THEN pe.nilai * pe.hari_hadir / NULLIF(t.hari, 0)
                 ELSE pe.nilai
               END, 0)
  FROM penerima pe
  JOIN total t ON t.aturan_id = pe.aturan_id AND t.outlet_id = pe.outlet_id;

  UPDATE penggajian_detail d
  JOIN (SELECT detail_id, SUM(jumlah) AS jumlah FROM tmp_bonus_omset GROUP BY detail_id) x ON x.detail_id = d.id
  SET d.bonus_omset = x.jumlah;

  DROP TEMPORARY TABLE tmp_bonus_omset;

  
  UPDATE penggajian_detail d
  SET d.bonus_manual = COALESCE((SELECT SUM(b.jumlah) FROM bonus b
                                 WHERE b.karyawan_id = d.karyawan_id
                                   AND b.tanggal BETWEEN v_mulai AND v_selesai
                                   AND (b.penggajian_id IS NULL OR b.penggajian_id = p_id)), 0)
  WHERE d.penggajian_id = p_id;

  COMMIT;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_hitung_stok_shift` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_hitung_stok_shift`(IN `p_stok_shift_id` BIGINT UNSIGNED)
BEGIN
  DECLARE v_outlet INT UNSIGNED;
  DECLARE v_awal BIGINT UNSIGNED;
  DECLARE v_akhir BIGINT UNSIGNED;
  DECLARE v_status VARCHAR(20);

  SELECT outlet_id, mutasi_id_awal, status INTO v_outlet, v_awal, v_status
  FROM stok_shift WHERE id = p_stok_shift_id;

  IF v_status IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stok shift tidak ditemukan';
  END IF;
  IF v_status <> 'berjalan' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stok shift sudah selesai';
  END IF;

  SET v_akhir = (SELECT COALESCE(MAX(id), 0) FROM mutasi_stok);

  UPDATE stok_shift_detail d
  LEFT JOIN (
    SELECT bahan_id,
      SUM(CASE WHEN jenis IN ('pembelian','batal_jual','transfer_masuk') THEN jumlah ELSE 0 END)                  AS masuk,
      SUM(CASE WHEN jenis = 'penjualan' THEN -jumlah ELSE 0 END)                                                   AS terjual,
      SUM(CASE WHEN jenis IN ('rusak','transfer_keluar') THEN -jumlah ELSE 0 END)                                  AS lain,
      SUM(CASE WHEN jenis IN ('awal','koreksi','selisih') THEN jumlah ELSE 0 END)                                  AS penyesuaian
    FROM mutasi_stok
    WHERE outlet_id = v_outlet AND id > v_awal AND id <= v_akhir
    GROUP BY bahan_id
  ) x ON x.bahan_id = d.bahan_id
  SET d.masuk = COALESCE(x.masuk, 0),
      d.keluar_terjual = COALESCE(x.terjual, 0),
      d.keluar_lain = COALESCE(x.lain, 0),
      d.penyesuaian = COALESCE(x.penyesuaian, 0)
  WHERE d.stok_shift_id = p_stok_shift_id;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_hitung_total_pesanan` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_hitung_total_pesanan`(IN `p_pesanan_id` BIGINT UNSIGNED)
BEGIN
  DECLARE v_pajak_persen DECIMAL(5,2);
  DECLARE v_outlet INT UNSIGNED;
  DECLARE v_sub DECIMAL(14,2);
  DECLARE v_diskon DECIMAL(14,2);
  DECLARE v_dpp DECIMAL(14,2);
  DECLARE v_pajak DECIMAL(14,2);

  SELECT outlet_id, diskon INTO v_outlet, v_diskon FROM pesanan WHERE id = p_pesanan_id AND status = 'draft';
  IF v_diskon IS NULL AND v_outlet IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pesanan tidak ditemukan atau bukan draft';
  END IF;

  SET v_pajak_persen = (SELECT pajak_persen FROM outlet WHERE id = v_outlet);
  IF v_pajak_persen IS NULL THEN
    SET v_pajak_persen = COALESCE((SELECT CAST(nilai AS DECIMAL(5,2)) FROM pengaturan WHERE kunci = 'pajak_persen'), 0);
  END IF;

  UPDATE pesanan_item i
  SET i.harga_opsi = COALESCE((SELECT SUM(o.harga_tambah) FROM pesanan_item_opsi o WHERE o.pesanan_item_id = i.id), 0)
  WHERE i.pesanan_id = p_pesanan_id;

  UPDATE pesanan_item i
  SET i.subtotal = ROUND(i.jumlah * (i.harga_satuan + i.harga_opsi), 2)
  WHERE i.pesanan_id = p_pesanan_id;

  SELECT COALESCE(SUM(subtotal), 0) INTO v_sub FROM pesanan_item WHERE pesanan_id = p_pesanan_id;
  SET v_dpp   = GREATEST(v_sub - v_diskon, 0);
  SET v_pajak = ROUND(v_dpp * v_pajak_persen / 100, 0);

  UPDATE pesanan
  SET subtotal = v_sub, pajak_persen = v_pajak_persen, pajak = v_pajak, total = v_dpp + v_pajak
  WHERE id = p_pesanan_id;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_nomor_struk` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_nomor_struk`(IN `p_outlet_id` INT UNSIGNED, OUT `p_no_struk` VARCHAR(40))
BEGIN
  DECLARE v_kode VARCHAR(20);
  DECLARE v_tgl DATE;
  DECLARE v_urut INT UNSIGNED;

  SET v_tgl = DATE(DATE_SUB(NOW(), INTERVAL 4 HOUR));
  SELECT kode INTO v_kode FROM outlet WHERE id = p_outlet_id;
  IF v_kode IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Outlet tidak ditemukan';
  END IF;

  INSERT INTO penomoran_struk (outlet_id, tanggal, terakhir)
  VALUES (p_outlet_id, v_tgl, LAST_INSERT_ID(1))
  ON DUPLICATE KEY UPDATE terakhir = LAST_INSERT_ID(terakhir + 1);

  SET v_urut = LAST_INSERT_ID();
  SET p_no_struk = CONCAT(v_kode, '-', DATE_FORMAT(v_tgl, '%y%m%d'), '-', LPAD(v_urut, 4, '0'));
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_proses_transfer` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_proses_transfer`(IN `p_transfer_id` BIGINT UNSIGNED, IN `p_pengguna_id` INT UNSIGNED)
BEGIN
  DECLARE v_status VARCHAR(20);
  DECLARE v_asal INT UNSIGNED;
  DECLARE v_tujuan INT UNSIGNED;
  DECLARE v_kode VARCHAR(30);
  DECLARE v_catatan VARCHAR(255);
  DECLARE v_sisa DECIMAL(14,3);

  DECLARE v_item_id BIGINT UNSIGNED;
  DECLARE v_bahan INT UNSIGNED;
  DECLARE v_jumlah DECIMAL(14,3);
  DECLARE v_item_catatan VARCHAR(255);
  DECLARE v_nama VARCHAR(100);

  DECLARE done INT DEFAULT 0;
  DECLARE cur_item CURSOR FOR
    SELECT id, bahan_id, jumlah, COALESCE(catatan, '') FROM transfer_stok_item WHERE transfer_id = p_transfer_id;
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = 1;

  SELECT status, outlet_asal_id, outlet_tujuan_id, kode INTO v_status, v_asal, v_tujuan, v_kode
    FROM transfer_stok WHERE id = p_transfer_id FOR UPDATE;

  IF v_status IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Transfer tidak ditemukan.';
  END IF;

  IF v_status <> 'draft' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Transfer ini sudah pernah diproses atau dibatalkan.';
  END IF;

  IF v_asal = v_tujuan THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Outlet asal dan tujuan tidak boleh sama.';
  END IF;

  IF NOT EXISTS (SELECT 1 FROM transfer_stok_item WHERE transfer_id = p_transfer_id) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Transfer tidak punya item bahan.';
  END IF;

  OPEN cur_item;
 _loop: LOOP
    FETCH cur_item INTO v_item_id, v_bahan, v_jumlah, v_item_catatan;

    IF done = 1 THEN
      LEAVE _loop;
    END IF;

    IF v_jumlah <= 0 THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Jumlah transfer harus lebih dari nol.';
    END IF;

    SELECT jumlah INTO v_sisa FROM stok_bahan WHERE outlet_id = v_asal AND bahan_id = v_bahan;
    SET v_sisa = COALESCE(v_sisa, 0);

    IF v_sisa < v_jumlah THEN
      SELECT nama_bahan INTO v_nama FROM bahan WHERE id_bahan = v_bahan;
      SET v_catatan = CONCAT('Stok outlet asal tidak cukup untuk ', COALESCE(v_nama, 'bahan'), ': tersedia ', v_sisa, ', diminta ', v_jumlah);
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_catatan;
    END IF;

    SET v_catatan = CONCAT('Transfer ', v_kode, ' ke outlet ', v_tujuan, CASE WHEN v_item_catatan <> '' THEN CONCAT(' - ', v_item_catatan) ELSE '' END);

    CALL sp_catat_mutasi_stok(v_asal, v_bahan, 'transfer_keluar', -v_jumlah, 'transfer_stok', p_transfer_id, p_pengguna_id, v_catatan);
    CALL sp_catat_mutasi_stok(v_tujuan, v_bahan, 'transfer_masuk', v_jumlah, 'transfer_stok', p_transfer_id, p_pengguna_id, v_catatan);
  END LOOP;
  CLOSE cur_item;

  UPDATE transfer_stok
     SET status = 'diproses', diproses_oleh = p_pengguna_id, diproses_pada = NOW()
   WHERE id = p_transfer_id;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_tandai_alpha` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_tandai_alpha`(IN `p_tanggal` DATE)
BEGIN
  INSERT INTO absensi (karyawan_id, outlet_id, tanggal, shift_id, status, catatan)
  SELECT j.karyawan_id, j.outlet_id, j.tanggal, j.shift_id, 'alpha', 'Otomatis: tidak ada absensi'
  FROM jadwal_karyawan j
  LEFT JOIN absensi a ON a.karyawan_id = j.karyawan_id AND a.tanggal = j.tanggal AND a.shift_id = j.shift_id
  WHERE j.tanggal = p_tanggal AND a.id IS NULL;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_terima_pembelian` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_terima_pembelian`(IN `p_pembelian_id` BIGINT UNSIGNED, IN `p_pengguna_id` INT UNSIGNED)
BEGIN
  DECLARE v_outlet INT UNSIGNED;
  DECLARE v_status VARCHAR(20);
  DECLARE v_done INT DEFAULT 0;
  DECLARE v_bahan INT UNSIGNED;
  DECLARE v_dasar DECIMAL(14,3);
  DECLARE v_harga DECIMAL(14,2);

  DECLARE cur CURSOR FOR
    SELECT pi.bahan_id, pi.jumlah * b.konversi, pi.harga_satuan
    FROM pembelian_item pi JOIN bahan b ON b.id_bahan = pi.bahan_id
    WHERE pi.pembelian_id = p_pembelian_id
    ORDER BY pi.bahan_id;
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;
  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;

  SELECT outlet_id, status INTO v_outlet, v_status FROM pembelian WHERE id = p_pembelian_id FOR UPDATE;
  IF v_status IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pembelian tidak ditemukan';
  END IF;
  IF v_status <> 'draft' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pembelian sudah diterima';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM pembelian_item WHERE pembelian_id = p_pembelian_id) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pembelian belum punya item';
  END IF;

  SET v_done = 0;
  OPEN cur;
  baca: LOOP
    FETCH cur INTO v_bahan, v_dasar, v_harga;
    IF v_done = 1 THEN
      LEAVE baca;
    END IF;
    CALL sp_catat_mutasi_stok(v_outlet, v_bahan, 'pembelian', v_dasar, 'pembelian', p_pembelian_id, p_pengguna_id, NULL);
    UPDATE bahan SET harga_beli_terakhir = v_harga WHERE id_bahan = v_bahan;
  END LOOP;
  CLOSE cur;

  UPDATE pembelian
  SET status = 'diterima', diterima_pada = NOW(), diterima_oleh = p_pengguna_id,
      total = COALESCE((SELECT SUM(subtotal) FROM pembelian_item WHERE pembelian_id = p_pembelian_id), 0)
  WHERE id = p_pembelian_id;

  COMMIT;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_tutup_stok_shift` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_tutup_stok_shift`(IN `p_stok_shift_id` BIGINT UNSIGNED, IN `p_pengguna_id` INT UNSIGNED)
BEGIN
  DECLARE v_outlet INT UNSIGNED;
  DECLARE v_status VARCHAR(20);
  DECLARE v_done INT DEFAULT 0;
  DECLARE v_bahan INT UNSIGNED;
  DECLARE v_selisih DECIMAL(14,3);

  DECLARE cur CURSOR FOR
    SELECT bahan_id, selisih FROM stok_shift_detail
    WHERE stok_shift_id = p_stok_shift_id AND selisih IS NOT NULL AND selisih <> 0
    ORDER BY bahan_id;
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;
  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;

  SELECT outlet_id, status INTO v_outlet, v_status FROM stok_shift WHERE id = p_stok_shift_id FOR UPDATE;
  IF v_status IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stok shift tidak ditemukan';
  END IF;
  IF v_status <> 'berjalan' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stok shift sudah selesai';
  END IF;

  CALL sp_hitung_stok_shift(p_stok_shift_id);

  SET v_done = 0;
  OPEN cur;
  baca: LOOP
    FETCH cur INTO v_bahan, v_selisih;
    IF v_done = 1 THEN
      LEAVE baca;
    END IF;
    CALL sp_catat_mutasi_stok(v_outlet, v_bahan, 'selisih', v_selisih, 'stok_shift', p_stok_shift_id, p_pengguna_id,
                              'Penyesuaian dari hitung fisik akhir shift');
  END LOOP;
  CLOSE cur;

  UPDATE stok_shift SET status = 'selesai', ditutup_pada = NOW() WHERE id = p_stok_shift_id;
  COMMIT;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50001 DROP VIEW IF EXISTS `v_bahan_penghambat`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_bahan_penghambat` AS select `t`.`outlet_id` AS `outlet_id`,`t`.`produk_id` AS `produk_id`,`t`.`nama_produk` AS `nama_produk`,`t`.`bahan_id` AS `bahan_id`,`t`.`nama_bahan` AS `nama_bahan`,`t`.`sisa_porsi` AS `sisa_porsi` from (select `po`.`outlet_id` AS `outlet_id`,`p`.`id_produk` AS `produk_id`,`p`.`nama` AS `nama_produk`,`b`.`id_bahan` AS `bahan_id`,`b`.`nama_bahan` AS `nama_bahan`,floor((greatest(coalesce(`s`.`jumlah`,0),0) / `r`.`jumlah`)) AS `sisa_porsi`,row_number() OVER (PARTITION BY `po`.`outlet_id`,`p`.`id_produk` ORDER BY floor((greatest(coalesce(`s`.`jumlah`,0),0) / `r`.`jumlah`)),`b`.`id_bahan` )  AS `urut` from ((((`produk` `p` join `produk_outlet` `po` on((`po`.`produk_id` = `p`.`id_produk`))) join `resep_produk` `r` on(((`r`.`produk_id` = `p`.`id_produk`) and (`r`.`wajib` = 1)))) join `bahan` `b` on((`b`.`id_bahan` = `r`.`bahan_id`))) left join `stok_bahan` `s` on(((`s`.`outlet_id` = `po`.`outlet_id`) and (`s`.`bahan_id` = `r`.`bahan_id`)))) where (`p`.`jenis` in ('racikan','beli_jadi'))) `t` where (`t`.`urut` = 1) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_form_stok_shift`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_form_stok_shift` AS select `ss`.`id` AS `stok_shift_id`,`ss`.`outlet_id` AS `outlet_id`,`ss`.`tanggal` AS `tanggal`,`sh`.`nama` AS `shift`,`k`.`nama` AS `pic`,`b`.`urutan` AS `urutan`,`b`.`nama_bahan` AS `item`,`b`.`satuan_stok` AS `satuan_stok`,round((`d`.`awal` / `b`.`konversi`),3) AS `awal`,round((`d`.`masuk` / `b`.`konversi`),3) AS `masuk`,round(((`d`.`keluar_terjual` + `d`.`keluar_lain`) / `b`.`konversi`),3) AS `keluar`,round((`d`.`sisa_seharusnya` / `b`.`konversi`),3) AS `sisa_sistem`,round((`d`.`sisa_fisik` / `b`.`konversi`),3) AS `sisa_fisik`,round((`d`.`selisih` / `b`.`konversi`),3) AS `selisih`,`ss`.`status` AS `status` from ((((`stok_shift` `ss` join `shift` `sh` on((`sh`.`id` = `ss`.`shift_id`))) left join `karyawan` `k` on((`k`.`id` = `ss`.`pic_karyawan_id`))) join `stok_shift_detail` `d` on((`d`.`stok_shift_id` = `ss`.`id`))) join `bahan` `b` on((`b`.`id_bahan` = `d`.`bahan_id`))) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_hpp_produk`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_hpp_produk` AS select `z`.`produk_id` AS `produk_id`,`p`.`nama` AS `nama`,`p`.`harga_jual` AS `harga_jual`,`z`.`hpp` AS `hpp`,(`p`.`harga_jual` - `z`.`hpp`) AS `margin`,round((((`p`.`harga_jual` - `z`.`hpp`) / nullif(`p`.`harga_jual`,0)) * 100),1) AS `margin_persen` from ((select `v_hpp_produk_dasar`.`produk_id` AS `produk_id`,`v_hpp_produk_dasar`.`hpp` AS `hpp` from `v_hpp_produk_dasar` union all select `kp`.`paket_id` AS `paket_id`,round(sum((`kp`.`jumlah` * `h`.`hpp`)),2) AS `hpp` from (`komponen_paket` `kp` join `v_hpp_produk_dasar` `h` on((`h`.`produk_id` = `kp`.`produk_id`))) group by `kp`.`paket_id`) `z` join `produk` `p` on((`p`.`id_produk` = `z`.`produk_id`))) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_hpp_produk_dasar`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_hpp_produk_dasar` AS select `p`.`id_produk` AS `produk_id`,round(sum(((`r`.`jumlah` * `b`.`harga_beli_terakhir`) / `b`.`konversi`)),2) AS `hpp` from ((`produk` `p` join `resep_produk` `r` on((`r`.`produk_id` = `p`.`id_produk`))) join `bahan` `b` on((`b`.`id_bahan` = `r`.`bahan_id`))) where (`p`.`jenis` in ('racikan','beli_jadi')) group by `p`.`id_produk` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_kas_shift`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_kas_shift` AS select `k`.`id` AS `id`,`k`.`outlet_id` AS `outlet_id`,`o`.`nama` AS `outlet`,`k`.`tanggal` AS `tanggal`,`k`.`shift_id` AS `shift_id`,`s`.`nama` AS `shift`,`k`.`kasir_id` AS `kasir_id`,coalesce(`kw`.`nama`,`u`.`username`,'Kasir') AS `kasir`,`k`.`modal_awal` AS `modal_awal`,coalesce(`t`.`tunai`,0) AS `penjualan_tunai`,coalesce(`t`.`non_tunai`,0) AS `penjualan_non_tunai`,coalesce(`t`.`total_penjualan`,0) AS `total_penjualan`,coalesce(`t`.`jumlah_transaksi`,0) AS `jumlah_transaksi`,(`k`.`modal_awal` + coalesce(`t`.`tunai`,0)) AS `kas_seharusnya`,`k`.`kas_fisik` AS `kas_fisik`,(case when (`k`.`kas_fisik` is null) then NULL else (`k`.`kas_fisik` - (`k`.`modal_awal` + coalesce(`t`.`tunai`,0))) end) AS `selisih`,`k`.`catatan` AS `catatan`,`k`.`dibuat_pada` AS `dibuat_pada` from (((((`kas_shift` `k` join `outlet` `o` on((`o`.`id` = `k`.`outlet_id`))) join `shift` `s` on((`s`.`id` = `k`.`shift_id`))) left join `pengguna` `u` on((`u`.`id` = `k`.`kasir_id`))) left join `karyawan` `kw` on((`kw`.`id` = `u`.`karyawan_id`))) left join (select `p`.`outlet_id` AS `outlet_id`,`p`.`tanggal` AS `tanggal`,`p`.`shift_id` AS `shift_id`,sum((case when (`m`.`jenis` = 'tunai') then `p`.`total` else 0 end)) AS `tunai`,sum((case when (`m`.`jenis` <> 'tunai') then `p`.`total` else 0 end)) AS `non_tunai`,sum(`p`.`total`) AS `total_penjualan`,count(0) AS `jumlah_transaksi` from (`pesanan` `p` left join `metode_bayar` `m` on((`m`.`id` = `p`.`metode_bayar_id`))) where (`p`.`status` = 'dibayar') group by `p`.`outlet_id`,`p`.`tanggal`,`p`.`shift_id`) `t` on(((`t`.`outlet_id` = `k`.`outlet_id`) and (`t`.`tanggal` = `k`.`tanggal`) and (`t`.`shift_id` = `k`.`shift_id`)))) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_laba_rugi_bulanan`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_laba_rugi_bulanan` AS select `x`.`outlet_id` AS `outlet_id`,`x`.`bulan` AS `bulan`,coalesce(`pd`.`pendapatan`,0) AS `pendapatan`,coalesce(`pd`.`potongan_platform`,0) AS `potongan_platform`,coalesce(`hp`.`hpp`,0) AS `hpp`,coalesce(`bo`.`biaya`,0) AS `biaya_operasional`,coalesce(`gj`.`gaji`,0) AS `gaji`,((((coalesce(`pd`.`pendapatan`,0) - coalesce(`pd`.`potongan_platform`,0)) - coalesce(`hp`.`hpp`,0)) - coalesce(`bo`.`biaya`,0)) - coalesce(`gj`.`gaji`,0)) AS `laba_bersih` from (((((select `pesanan`.`outlet_id` AS `outlet_id`,date_format(`pesanan`.`tanggal`,'%Y-%m') AS `bulan` from `pesanan` where (`pesanan`.`status` = 'dibayar') union select `biaya_operasional`.`outlet_id` AS `outlet_id`,date_format(`biaya_operasional`.`tanggal`,'%Y-%m') AS `DATE_FORMAT(tanggal, '%Y-%m')` from `biaya_operasional` union select `d`.`outlet_id` AS `outlet_id`,date_format(`g`.`periode_selesai`,'%Y-%m') AS `DATE_FORMAT(g.periode_selesai, '%Y-%m')` from (`penggajian_detail` `d` join `penggajian` `g` on((`g`.`id` = `d`.`penggajian_id`))) where (`g`.`status` in ('final','dibayar'))) `x` left join (select `pesanan`.`outlet_id` AS `outlet_id`,date_format(`pesanan`.`tanggal`,'%Y-%m') AS `bulan`,sum((`pesanan`.`total` - `pesanan`.`pajak`)) AS `pendapatan`,sum(`pesanan`.`potongan_platform`) AS `potongan_platform` from `pesanan` where (`pesanan`.`status` = 'dibayar') group by `pesanan`.`outlet_id`,date_format(`pesanan`.`tanggal`,'%Y-%m')) `pd` on(((`pd`.`outlet_id` = `x`.`outlet_id`) and (`pd`.`bulan` = `x`.`bulan`)))) left join (select `p`.`outlet_id` AS `outlet_id`,date_format(`p`.`tanggal`,'%Y-%m') AS `bulan`,sum(`i`.`hpp`) AS `hpp` from (`pesanan_item` `i` join `pesanan` `p` on(((`p`.`id` = `i`.`pesanan_id`) and (`p`.`status` = 'dibayar')))) group by `p`.`outlet_id`,date_format(`p`.`tanggal`,'%Y-%m')) `hp` on(((`hp`.`outlet_id` = `x`.`outlet_id`) and (`hp`.`bulan` = `x`.`bulan`)))) left join (select `biaya_operasional`.`outlet_id` AS `outlet_id`,date_format(`biaya_operasional`.`tanggal`,'%Y-%m') AS `bulan`,sum(`biaya_operasional`.`jumlah`) AS `biaya` from `biaya_operasional` group by `biaya_operasional`.`outlet_id`,date_format(`biaya_operasional`.`tanggal`,'%Y-%m')) `bo` on(((`bo`.`outlet_id` = `x`.`outlet_id`) and (`bo`.`bulan` = `x`.`bulan`)))) left join (select `d`.`outlet_id` AS `outlet_id`,date_format(`g`.`periode_selesai`,'%Y-%m') AS `bulan`,sum(`d`.`gaji_bersih`) AS `gaji` from (`penggajian_detail` `d` join `penggajian` `g` on((`g`.`id` = `d`.`penggajian_id`))) where (`g`.`status` in ('final','dibayar')) group by `d`.`outlet_id`,date_format(`g`.`periode_selesai`,'%Y-%m')) `gj` on(((`gj`.`outlet_id` = `x`.`outlet_id`) and (`gj`.`bulan` = `x`.`bulan`)))) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_laba_rugi_persediaan`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_laba_rugi_persediaan` AS select `lr`.`outlet_id` AS `outlet_id`,`lr`.`bulan` AS `bulan`,`lr`.`pendapatan` AS `pendapatan`,`lr`.`potongan_platform` AS `potongan_platform`,`lr`.`hpp` AS `hpp`,((`lr`.`pendapatan` - `lr`.`potongan_platform`) - `lr`.`hpp`) AS `laba_kotor`,`lr`.`biaya_operasional` AS `biaya_operasional`,`lr`.`gaji` AS `gaji`,`lr`.`laba_bersih` AS `laba_bersih`,coalesce(`bl`.`pembelian`,0) AS `pembelian_barang`,coalesce(`np`.`nilai_persediaan`,0) AS `persediaan_akhir` from ((`v_laba_rugi_bulanan` `lr` left join (select `p`.`outlet_id` AS `outlet_id`,date_format(`p`.`tanggal`,'%Y-%m') AS `bulan`,sum(`p`.`total`) AS `pembelian` from `pembelian` `p` where (`p`.`status` = 'diterima') group by `p`.`outlet_id`,date_format(`p`.`tanggal`,'%Y-%m')) `bl` on(((`bl`.`outlet_id` = `lr`.`outlet_id`) and (`bl`.`bulan` = `lr`.`bulan`)))) left join `v_nilai_persediaan_bulanan` `np` on(((`np`.`outlet_id` = `lr`.`outlet_id`) and (`np`.`bulan` = `lr`.`bulan`)))) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_nilai_persediaan`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_nilai_persediaan` AS select `sb`.`outlet_id` AS `outlet_id`,`o`.`nama` AS `outlet`,count(0) AS `jumlah_item`,round(sum(((`sb`.`jumlah` / `b`.`konversi`) * `b`.`harga_beli_terakhir`)),2) AS `nilai` from ((`stok_bahan` `sb` join `bahan` `b` on((`b`.`id_bahan` = `sb`.`bahan_id`))) join `outlet` `o` on((`o`.`id` = `sb`.`outlet_id`))) where ((`b`.`aktif` = 1) and (`b`.`konversi` > 0)) group by `sb`.`outlet_id`,`o`.`nama` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_nilai_persediaan_bulanan`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_nilai_persediaan_bulanan` AS select `x`.`outlet_id` AS `outlet_id`,`x`.`bulan` AS `bulan`,round(sum(((greatest(`x`.`saldo_akhir`,0) / nullif(`b`.`konversi`,0)) * `b`.`harga_beli_terakhir`)),2) AS `nilai_persediaan` from ((select `mb`.`outlet_id` AS `outlet_id`,date_format(`mb`.`bulan`,'%Y-%m') AS `bulan`,`mb`.`bahan_id` AS `bahan_id`,`mb`.`saldo_akhir` AS `saldo_akhir` from (select `m`.`outlet_id` AS `outlet_id`,last_day(`m`.`waktu`) AS `bulan`,`m`.`bahan_id` AS `bahan_id`,(`m`.`saldo_setelah` - coalesce((select sum(`m2`.`jumlah`) from `mutasi_stok` `m2` where ((`m2`.`outlet_id` = `m`.`outlet_id`) and (`m2`.`bahan_id` = `m`.`bahan_id`) and (`m2`.`waktu` > last_day(`m`.`waktu`)))),0)) AS `saldo_akhir`,row_number() OVER (PARTITION BY `m`.`outlet_id`,`m`.`bahan_id`,last_day(`m`.`waktu`) ORDER BY `m`.`waktu` desc,`m`.`id` desc )  AS `urutan` from `mutasi_stok` `m`) `mb` where (`mb`.`urutan` = 1)) `x` join `bahan` `b` on((`b`.`id_bahan` = `x`.`bahan_id`))) group by `x`.`outlet_id`,`x`.`bulan` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_omset_bulanan`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_omset_bulanan` AS select `pesanan`.`outlet_id` AS `outlet_id`,date_format(`pesanan`.`tanggal`,'%Y-%m') AS `bulan`,count(0) AS `jumlah_transaksi`,sum(`pesanan`.`diskon`) AS `diskon`,sum(`pesanan`.`total`) AS `omset` from `pesanan` where (`pesanan`.`status` = 'dibayar') group by `pesanan`.`outlet_id`,date_format(`pesanan`.`tanggal`,'%Y-%m') */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_omset_harian`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_omset_harian` AS select `p`.`outlet_id` AS `outlet_id`,`p`.`tanggal` AS `tanggal`,count(0) AS `jumlah_transaksi`,sum(`p`.`subtotal`) AS `subtotal`,sum(`p`.`diskon`) AS `diskon`,sum(`p`.`pajak`) AS `pajak`,sum(`p`.`total`) AS `omset`,round(avg(`p`.`total`),2) AS `rata_rata_transaksi`,sum(`p`.`potongan_platform`) AS `potongan_platform`,sum((case when (`m`.`jenis` = 'tunai') then `p`.`total` else 0 end)) AS `tunai`,sum((case when ((`m`.`jenis` <> 'tunai') or (`m`.`id` is null)) then `p`.`total` else 0 end)) AS `non_tunai` from (`pesanan` `p` left join `metode_bayar` `m` on((`m`.`id` = `p`.`metode_bayar_id`))) where (`p`.`status` = 'dibayar') group by `p`.`outlet_id`,`p`.`tanggal` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_omset_mingguan`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_omset_mingguan` AS select `pesanan`.`outlet_id` AS `outlet_id`,(`pesanan`.`tanggal` - interval weekday(`pesanan`.`tanggal`) day) AS `awal_minggu`,count(0) AS `jumlah_transaksi`,sum(`pesanan`.`diskon`) AS `diskon`,sum(`pesanan`.`total`) AS `omset` from `pesanan` where (`pesanan`.`status` = 'dibayar') group by `pesanan`.`outlet_id`,(`pesanan`.`tanggal` - interval weekday(`pesanan`.`tanggal`) day) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_omset_per_metode_harian`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_omset_per_metode_harian` AS select `p`.`outlet_id` AS `outlet_id`,`p`.`tanggal` AS `tanggal`,coalesce(`m`.`nama`,'Lainnya') AS `metode_bayar`,coalesce(`m`.`jenis`,'non_tunai') AS `jenis`,count(0) AS `jumlah_transaksi`,sum(`p`.`total`) AS `total` from (`pesanan` `p` left join `metode_bayar` `m` on((`m`.`id` = `p`.`metode_bayar_id`))) where (`p`.`status` = 'dibayar') group by `p`.`outlet_id`,`p`.`tanggal`,`m`.`nama`,`m`.`jenis` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_omset_per_shift`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_omset_per_shift` AS select `p`.`outlet_id` AS `outlet_id`,`p`.`tanggal` AS `tanggal`,`p`.`shift_id` AS `shift_id`,coalesce(`s`.`nama`,'Tanpa Shift') AS `shift`,count(0) AS `jumlah_transaksi`,sum(`p`.`total`) AS `omset`,sum((case when (`m`.`jenis` = 'tunai') then `p`.`total` else 0 end)) AS `tunai`,sum((case when ((`m`.`jenis` <> 'tunai') or (`m`.`id` is null)) then `p`.`total` else 0 end)) AS `non_tunai` from ((`pesanan` `p` left join `shift` `s` on((`s`.`id` = `p`.`shift_id`))) left join `metode_bayar` `m` on((`m`.`id` = `p`.`metode_bayar_id`))) where (`p`.`status` = 'dibayar') group by `p`.`outlet_id`,`p`.`tanggal`,`p`.`shift_id`,`s`.`nama` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_pemakaian_item`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_pemakaian_item` AS select `x`.`pesanan_id` AS `pesanan_id`,`x`.`pesanan_item_id` AS `pesanan_item_id`,`x`.`bahan_id` AS `bahan_id`,sum(`x`.`jumlah`) AS `jumlah` from (select `i`.`pesanan_id` AS `pesanan_id`,`i`.`id` AS `pesanan_item_id`,`r`.`bahan_id` AS `bahan_id`,(`i`.`jumlah` * `r`.`jumlah`) AS `jumlah` from (((`pesanan_item` `i` join `pesanan` `p` on((`p`.`id` = `i`.`pesanan_id`))) join `produk` `pr` on(((`pr`.`id_produk` = `i`.`produk_id`) and (`pr`.`jenis` in ('racikan','beli_jadi'))))) join `resep_produk` `r` on((`r`.`produk_id` = `i`.`produk_id`))) where (((`r`.`berlaku_untuk` = 'semua') or ((`r`.`berlaku_untuk` = 'makan_di_tempat') and (`p`.`jenis_pesanan` = 'makan_di_tempat')) or ((`r`.`berlaku_untuk` = 'bungkus') and (`p`.`jenis_pesanan` in ('bungkus','online')))) and ((`r`.`wajib` = 1) or exists(select 1 from `pesanan_item_tanpa` `t` where ((`t`.`pesanan_item_id` = `i`.`id`) and (`t`.`bahan_id` = `r`.`bahan_id`))) is false)) union all select `i`.`pesanan_id` AS `pesanan_id`,`i`.`id` AS `id`,`ob`.`bahan_id` AS `bahan_id`,(`i`.`jumlah` * `ob`.`jumlah`) AS `i.jumlah * ob.jumlah` from ((`pesanan_item` `i` join `pesanan_item_opsi` `io` on((`io`.`pesanan_item_id` = `i`.`id`))) join `opsi_bahan` `ob` on((`ob`.`opsi_id` = `io`.`opsi_id`))) union all select `i`.`pesanan_id` AS `pesanan_id`,`i`.`id` AS `id`,`r`.`bahan_id` AS `bahan_id`,((`i`.`jumlah` * `kp`.`jumlah`) * `r`.`jumlah`) AS `i.jumlah * kp.jumlah * r.jumlah` from ((((`pesanan_item` `i` join `pesanan` `p` on((`p`.`id` = `i`.`pesanan_id`))) join `produk` `pr` on(((`pr`.`id_produk` = `i`.`produk_id`) and (`pr`.`jenis` = 'paket')))) join `komponen_paket` `kp` on((`kp`.`paket_id` = `i`.`produk_id`))) join `resep_produk` `r` on((`r`.`produk_id` = `kp`.`produk_id`))) where (((`r`.`berlaku_untuk` = 'semua') or ((`r`.`berlaku_untuk` = 'makan_di_tempat') and (`p`.`jenis_pesanan` = 'makan_di_tempat')) or ((`r`.`berlaku_untuk` = 'bungkus') and (`p`.`jenis_pesanan` in ('bungkus','online')))) and ((`r`.`wajib` = 1) or exists(select 1 from `pesanan_item_tanpa` `t` where ((`t`.`pesanan_item_id` = `i`.`id`) and (`t`.`bahan_id` = `r`.`bahan_id`))) is false))) `x` group by `x`.`pesanan_id`,`x`.`pesanan_item_id`,`x`.`bahan_id` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_produk_terlaris`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_produk_terlaris` AS select `p`.`outlet_id` AS `outlet_id`,date_format(`p`.`tanggal`,'%Y-%m') AS `bulan`,`i`.`produk_id` AS `produk_id`,`i`.`nama_produk` AS `nama_produk`,sum(`i`.`jumlah`) AS `jumlah_terjual`,sum(`i`.`subtotal`) AS `omset`,sum(`i`.`hpp`) AS `hpp`,(sum(`i`.`subtotal`) - sum(`i`.`hpp`)) AS `laba_kotor` from (`pesanan_item` `i` join `pesanan` `p` on(((`p`.`id` = `i`.`pesanan_id`) and (`p`.`status` = 'dibayar')))) group by `p`.`outlet_id`,date_format(`p`.`tanggal`,'%Y-%m'),`i`.`produk_id`,`i`.`nama_produk` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_rekap_absensi_bulanan`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_rekap_absensi_bulanan` AS select `a`.`karyawan_id` AS `karyawan_id`,`k`.`nama` AS `karyawan`,`a`.`outlet_id` AS `outlet_id`,date_format(`a`.`tanggal`,'%Y-%m') AS `bulan`,sum((`a`.`status` in ('hadir','telat'))) AS `hari_hadir`,sum((`a`.`status` = 'telat')) AS `kali_telat`,sum((`a`.`status` = 'alpha')) AS `alpha`,sum((`a`.`status` = 'izin')) AS `izin`,sum((`a`.`status` = 'sakit')) AS `sakit`,sum((`a`.`status` = 'cuti')) AS `cuti`,sum(`a`.`menit_telat`) AS `total_menit_telat`,sum(`a`.`menit_lembur`) AS `total_menit_lembur`,round((coalesce(sum(`a`.`durasi_menit`),0) / 60),1) AS `total_jam_kerja` from (`absensi` `a` join `karyawan` `k` on((`k`.`id` = `a`.`karyawan_id`))) group by `a`.`karyawan_id`,`k`.`nama`,`a`.`outlet_id`,date_format(`a`.`tanggal`,'%Y-%m') */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_rekap_gaji_outlet`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_rekap_gaji_outlet` AS select `d`.`penggajian_id` AS `penggajian_id`,`d`.`outlet_id` AS `outlet_id`,`o`.`nama` AS `outlet`,count(0) AS `jumlah_karyawan`,sum(`d`.`gaji_pokok`) AS `gaji_pokok`,sum(`d`.`lembur`) AS `lembur`,sum((`d`.`bonus_omset` + `d`.`bonus_manual`)) AS `bonus`,sum(`d`.`tunjangan`) AS `tunjangan`,sum(((`d`.`potongan_telat` + `d`.`potongan_alpha`) + `d`.`potongan_lain`)) AS `total_potongan`,sum(`d`.`gaji_bersih`) AS `total_gaji_bersih` from (`penggajian_detail` `d` join `outlet` `o` on((`o`.`id` = `d`.`outlet_id`))) group by `d`.`penggajian_id`,`d`.`outlet_id`,`o`.`nama` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_selisih_stok`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_selisih_stok` AS select `ss`.`outlet_id` AS `outlet_id`,`ss`.`tanggal` AS `tanggal`,`sh`.`nama` AS `shift`,`k`.`nama` AS `pic`,`b`.`nama_bahan` AS `nama_bahan`,round((`d`.`sisa_seharusnya` / `b`.`konversi`),3) AS `sisa_sistem`,round((`d`.`sisa_fisik` / `b`.`konversi`),3) AS `sisa_fisik`,round((`d`.`selisih` / `b`.`konversi`),3) AS `selisih`,`b`.`satuan_stok` AS `satuan_stok`,round(((`d`.`selisih` * `b`.`harga_beli_terakhir`) / `b`.`konversi`),0) AS `nilai_selisih` from ((((`stok_shift_detail` `d` join `stok_shift` `ss` on((`ss`.`id` = `d`.`stok_shift_id`))) join `shift` `sh` on((`sh`.`id` = `ss`.`shift_id`))) join `bahan` `b` on((`b`.`id_bahan` = `d`.`bahan_id`))) left join `karyawan` `k` on((`k`.`id` = `ss`.`pic_karyawan_id`))) where ((`d`.`selisih` is not null) and (`d`.`selisih` <> 0)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_slip_gaji`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_slip_gaji` AS select `d`.`penggajian_id` AS `penggajian_id`,`g`.`periode_mulai` AS `periode_mulai`,`g`.`periode_selesai` AS `periode_selesai`,`g`.`status` AS `status_penggajian`,`d`.`karyawan_id` AS `karyawan_id`,`k`.`nama` AS `karyawan`,`k`.`jabatan` AS `jabatan`,`d`.`outlet_id` AS `outlet_id`,`o`.`nama` AS `outlet`,`d`.`hari_hadir` AS `hari_hadir`,`d`.`hari_alpha` AS `hari_alpha`,`d`.`menit_telat` AS `menit_telat`,`d`.`menit_lembur` AS `menit_lembur`,`d`.`gaji_pokok` AS `gaji_pokok`,`d`.`lembur` AS `lembur`,`d`.`bonus_omset` AS `bonus_omset`,`d`.`bonus_manual` AS `bonus_manual`,`d`.`tunjangan` AS `tunjangan`,`d`.`potongan_telat` AS `potongan_telat`,`d`.`potongan_alpha` AS `potongan_alpha`,`d`.`potongan_lain` AS `potongan_lain`,`d`.`gaji_bersih` AS `gaji_bersih` from (((`penggajian_detail` `d` join `penggajian` `g` on((`g`.`id` = `d`.`penggajian_id`))) join `karyawan` `k` on((`k`.`id` = `d`.`karyawan_id`))) join `outlet` `o` on((`o`.`id` = `d`.`outlet_id`))) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_stok_bahan`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_stok_bahan` AS select `o`.`id` AS `outlet_id`,`o`.`nama` AS `outlet`,`b`.`id_bahan` AS `bahan_id`,`b`.`nama_bahan` AS `nama_bahan`,`b`.`jenis` AS `jenis`,`b`.`tingkat` AS `tingkat`,coalesce(`s`.`jumlah`,0) AS `jumlah_satuan_resep`,`b`.`satuan_resep` AS `satuan_resep`,round((coalesce(`s`.`jumlah`,0) / `b`.`konversi`),3) AS `jumlah_satuan_stok`,`b`.`satuan_stok` AS `satuan_stok`,coalesce(`s`.`stok_minimum`,`b`.`stok_minimum_bawaan`) AS `stok_minimum`,(case when (coalesce(`s`.`jumlah`,0) <= 0) then 'habis' when (coalesce(`s`.`jumlah`,0) <= coalesce(`s`.`stok_minimum`,`b`.`stok_minimum_bawaan`)) then 'kurang' else 'aman' end) AS `status_stok` from ((`outlet` `o` join `bahan` `b`) left join `stok_bahan` `s` on(((`s`.`outlet_id` = `o`.`id`) and (`s`.`bahan_id` = `b`.`id_bahan`)))) where ((`b`.`aktif` = 1) and (`o`.`aktif` = 1)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_stok_produk`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_stok_produk` AS select `po`.`outlet_id` AS `outlet_id`,`p`.`id_produk` AS `produk_id`,`p`.`kode` AS `kode`,`p`.`nama` AS `nama`,`k`.`nama` AS `kategori`,`p`.`jenis` AS `jenis`,coalesce(`po`.`harga_jual`,`p`.`harga_jual`) AS `harga_jual`,coalesce(`po`.`harga_online`,`p`.`harga_online`,`po`.`harga_jual`,`p`.`harga_jual`) AS `harga_online`,`po`.`tersedia` AS `tersedia`,`po`.`habis_manual` AS `habis_manual`,if((`st`.`sisa_dine` >= 999999),NULL,`st`.`sisa_dine`) AS `sisa_makan_di_tempat`,if((`st`.`sisa_bungkus` >= 999999),NULL,`st`.`sisa_bungkus`) AS `sisa_bungkus`,if((greatest(`st`.`sisa_dine`,`st`.`sisa_bungkus`) >= 999999),NULL,greatest(`st`.`sisa_dine`,`st`.`sisa_bungkus`)) AS `sisa_porsi`,((`p`.`aktif` = 1) and (`po`.`tersedia` = 1) and (`po`.`habis_manual` = 0) and (greatest(`st`.`sisa_dine`,`st`.`sisa_bungkus`) > 0)) AS `bisa_dijual` from (((`produk` `p` join `produk_outlet` `po` on((`po`.`produk_id` = `p`.`id_produk`))) join `kategori_produk` `k` on((`k`.`id` = `p`.`kategori_id`))) join (select `v_stok_produk_dasar`.`outlet_id` AS `outlet_id`,`v_stok_produk_dasar`.`produk_id` AS `produk_id`,`v_stok_produk_dasar`.`sisa_makan_di_tempat` AS `sisa_dine`,`v_stok_produk_dasar`.`sisa_bungkus` AS `sisa_bungkus` from `v_stok_produk_dasar` union all select `po2`.`outlet_id` AS `outlet_id`,`p2`.`id_produk` AS `id_produk`,coalesce(min(floor((coalesce(`d`.`sisa_makan_di_tempat`,0) / `kp`.`jumlah`))),0) AS `sisa_dine`,coalesce(min(floor((coalesce(`d`.`sisa_bungkus`,0) / `kp`.`jumlah`))),0) AS `sisa_bungkus` from (((`produk` `p2` join `produk_outlet` `po2` on((`po2`.`produk_id` = `p2`.`id_produk`))) join `komponen_paket` `kp` on((`kp`.`paket_id` = `p2`.`id_produk`))) left join `v_stok_produk_dasar` `d` on(((`d`.`outlet_id` = `po2`.`outlet_id`) and (`d`.`produk_id` = `kp`.`produk_id`)))) where (`p2`.`jenis` = 'paket') group by `po2`.`outlet_id`,`p2`.`id_produk`) `st` on(((`st`.`outlet_id` = `po`.`outlet_id`) and (`st`.`produk_id` = `p`.`id_produk`)))) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_stok_produk_dasar`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_stok_produk_dasar` AS select `po`.`outlet_id` AS `outlet_id`,`p`.`id_produk` AS `produk_id`,coalesce(min((case when ((`r`.`wajib` = 1) and (`r`.`berlaku_untuk` in ('semua','makan_di_tempat'))) then floor((greatest(coalesce(`s`.`jumlah`,0),0) / `r`.`jumlah`)) end)),999999) AS `sisa_makan_di_tempat`,coalesce(min((case when ((`r`.`wajib` = 1) and (`r`.`berlaku_untuk` in ('semua','bungkus'))) then floor((greatest(coalesce(`s`.`jumlah`,0),0) / `r`.`jumlah`)) end)),999999) AS `sisa_bungkus` from (((`produk` `p` join `produk_outlet` `po` on((`po`.`produk_id` = `p`.`id_produk`))) left join `resep_produk` `r` on((`r`.`produk_id` = `p`.`id_produk`))) left join `stok_bahan` `s` on(((`s`.`outlet_id` = `po`.`outlet_id`) and (`s`.`bahan_id` = `r`.`bahan_id`)))) where (`p`.`jenis` in ('racikan','beli_jadi')) group by `po`.`outlet_id`,`p`.`id_produk` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_struk`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_struk` AS select `p`.`id` AS `pesanan_id`,`p`.`no_struk` AS `no_struk`,`p`.`waktu` AS `waktu`,`p`.`status` AS `status`,`o`.`nama` AS `outlet`,`o`.`alamat` AS `outlet_alamat`,`o`.`no_telepon` AS `outlet_telepon`,`o`.`footer_struk` AS `footer_struk`,`u`.`username` AS `kasir`,`p`.`jenis_pesanan` AS `jenis_pesanan`,`p`.`platform_online` AS `platform_online`,`p`.`nama_pelanggan` AS `nama_pelanggan`,`p`.`no_telepon_pelanggan` AS `no_telepon_pelanggan`,`p`.`catatan` AS `catatan`,`p`.`subtotal` AS `subtotal`,`p`.`diskon` AS `diskon`,`p`.`pajak` AS `pajak`,`p`.`total` AS `total`,`m`.`nama` AS `metode_bayar`,`p`.`uang_diterima` AS `uang_diterima`,`p`.`kembalian` AS `kembalian` from (((`pesanan` `p` join `outlet` `o` on((`o`.`id` = `p`.`outlet_id`))) join `pengguna` `u` on((`u`.`id` = `p`.`kasir_id`))) left join `metode_bayar` `m` on((`m`.`id` = `p`.`metode_bayar_id`))) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_struk_item`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_struk_item` AS select `i`.`pesanan_id` AS `pesanan_id`,`i`.`id` AS `pesanan_item_id`,`i`.`produk_id` AS `produk_id`,`i`.`nama_produk` AS `nama_produk`,`i`.`jumlah` AS `jumlah`,(`i`.`harga_satuan` + `i`.`harga_opsi`) AS `harga`,`i`.`subtotal` AS `subtotal`,`i`.`catatan` AS `catatan`,(select group_concat(`o`.`nama_opsi` order by `o`.`id` ASC separator ', ') from `pesanan_item_opsi` `o` where (`o`.`pesanan_item_id` = `i`.`id`)) AS `varian`,(select group_concat(`b`.`nama_bahan` order by `b`.`nama_bahan` ASC separator ', ') from (`pesanan_item_tanpa` `t` join `bahan` `b` on((`b`.`id_bahan` = `t`.`bahan_id`))) where (`t`.`pesanan_item_id` = `i`.`id`)) AS `tanpa`,(select group_concat(`o`.`opsi_id` order by `o`.`id` ASC separator ',') from `pesanan_item_opsi` `o` where (`o`.`pesanan_item_id` = `i`.`id`)) AS `opsi_ids`,(select group_concat(`t`.`bahan_id` order by `t`.`bahan_id` ASC separator ',') from `pesanan_item_tanpa` `t` where (`t`.`pesanan_item_id` = `i`.`id`)) AS `tanpa_ids` from `pesanan_item` `i` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (22,'0001_01_01_000000_create_users_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (23,'0001_01_01_000001_create_cache_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (24,'0001_01_01_000002_create_jobs_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (25,'2026_10_03_042736_create_personal_access_tokens_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (26,'2026_10_03_090000_update_v_kas_shift_view',2);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (27,'2026_10_04_000005_tambah_remember_token_pengguna',2);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (28,'2026_10_04_000010_perkuat_relasi_keuangan_stok',2);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (29,'2026_10_04_000020_stok_minimum_outlet_dan_nilai_persediaan',3);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (30,'2026_10_04_000030_jejak_audit_dan_kontrol_diskon',3);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (31,'2026_10_04_000040_transfer_stok_antar_outlet',3);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (32,'2026_10_04_000050_kunci_outlet_dan_pin_per_outlet',3);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (33,'2026_10_04_000060_master_supplier',3);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (34,'2026_10_04_000070_pajak_per_outlet',3);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (35,'2026_10_04_000080_ledger_kasbon',3);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (36,'2026_10_04_000090_promo_member',3);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (37,'2026_10_04_000100_struk_item_id_asal',3);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (38,'2026_10_04_000110_update_sp_hitung_stok_shift',4);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (39,'2026_10_04_000120_upgrade_v_kas_shift_metrics',5);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (40,'2026_10_04_000130_upgrade_omset_views',6);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (41,'2026_10_05_000001_perbaiki_view_kas_shift',7);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (42,'2026_12_07_100000_jejak_lokasi_absensi',8);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (43,'2026_12_15_000001_fix_v_kas_shift_kas_fisik_nol',9);
