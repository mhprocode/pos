<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Transfer bahan antar outlet.
 *
 * Sebelum ini, memindahkan bahan dari outlet A ke outlet B harus dicatat
 * sebagai pembelian di A dan pembelian di B — dua transaksi palsu yang
 * membuat HPP per outlet dan laba/rugi outlet menyesatkan, dan tidak ada jejak
 * bahwa barangnya sebenarnya milik toko yang sama.
 *
 * Transfer memakai primitif yang sudah ada, `sp_catat_mutasi_stok`, dua kali
 * per item: sekali keluar dari outlet asal, sekali masuk ke outlet tujuan.
 * Karena itu saldo, `mutasi_stok`, dan `saldo_setelah` tetap konsisten dengan
 * pembelian, penjualan, dan koreksi — tidak ada jalur mutasi kedua.
 */
return new class extends Migration
{
    public function up(): void
    {
        // --- 1. Jenis mutasi baru -------------------------------------------
        // MySQL ENUM harus ditulis ulang utuh untuk menambah nilai.
        DB::statement("
            ALTER TABLE mutasi_stok
            MODIFY jenis ENUM(
                'awal','pembelian','penjualan','batal_jual','rusak','selisih','koreksi',
                'transfer_keluar','transfer_masuk'
            ) NOT NULL
        ");

        // --- 2. Tabel transfer ----------------------------------------------
        if (! Schema::hasTable('transfer_stok')) {
            DB::statement('
                CREATE TABLE transfer_stok (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    kode VARCHAR(30) NOT NULL,
                    outlet_asal_id INT UNSIGNED NOT NULL,
                    outlet_tujuan_id INT UNSIGNED NOT NULL,
                    tanggal DATE NOT NULL,
                    status ENUM(\'draft\',\'diproses\',\'dibatalkan\') NOT NULL DEFAULT \'draft\',
                    catatan VARCHAR(255) NULL,
                    diminta_oleh INT UNSIGNED NULL,
                    diproses_oleh INT UNSIGNED NULL,
                    diproses_pada DATETIME NULL,
                    dibatalkan_oleh INT UNSIGNED NULL,
                    dibatalkan_pada DATETIME NULL,
                    alasan_batal VARCHAR(255) NULL,
                    dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    diubah_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    UNIQUE KEY uq_transfer_stok_kode (kode),
                    KEY idx_transfer_asal (outlet_asal_id, status),
                    KEY idx_transfer_tujuan (outlet_tujuan_id, status),
                    KEY idx_transfer_tanggal (tanggal),
                    CONSTRAINT fk_transfer_asal FOREIGN KEY (outlet_asal_id) REFERENCES outlet(id),
                    CONSTRAINT fk_transfer_tujuan FOREIGN KEY (outlet_tujuan_id) REFERENCES outlet(id),
                    CONSTRAINT fk_transfer_diminta FOREIGN KEY (diminta_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
                    CONSTRAINT fk_transfer_diproses FOREIGN KEY (diproses_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
                    CONSTRAINT fk_transfer_dibatalkan FOREIGN KEY (dibatalkan_oleh) REFERENCES pengguna(id) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ');
        }

        if (! Schema::hasTable('transfer_stok_item')) {
            DB::statement('
                CREATE TABLE transfer_stok_item (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    transfer_id BIGINT UNSIGNED NOT NULL,
                    bahan_id INT UNSIGNED NOT NULL,
                    jumlah DECIMAL(14,3) NOT NULL,
                    catatan VARCHAR(255) NULL,
                    PRIMARY KEY (id),
                    KEY idx_transfer_item_transfer (transfer_id),
                    KEY idx_transfer_item_bahan (bahan_id),
                    CONSTRAINT fk_transfer_item_transfer FOREIGN KEY (transfer_id) REFERENCES transfer_stok(id) ON DELETE CASCADE,
                    CONSTRAINT fk_transfer_item_bahan FOREIGN KEY (bahan_id) REFERENCES bahan(id_bahan)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ');
        }

        // --- 3. Prosedur proses transfer ------------------------------------
        DB::statement('DROP PROCEDURE IF EXISTS sp_proses_transfer');

        DB::statement(<<<'SQL'
CREATE PROCEDURE sp_proses_transfer(IN p_transfer_id BIGINT UNSIGNED, IN p_pengguna_id INT UNSIGNED)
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
END
SQL);
    }

    public function down(): void
    {
        DB::statement('DROP PROCEDURE IF EXISTS sp_proses_transfer');

        Schema::dropIfExists('transfer_stok_item');
        Schema::dropIfExists('transfer_stok');

        DB::statement("
            ALTER TABLE mutasi_stok
            MODIFY jenis ENUM(
                'awal','pembelian','penjualan','batal_jual','rusak','selisih','koreksi'
            ) NOT NULL
        ");
    }
};
