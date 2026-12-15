<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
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
  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;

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

    -- Pakai agregat MAX() agar tidak memicu handler NOT FOUND milik cur_item saat baris stok_bahan belum ada.
    SELECT COALESCE(MAX(jumlah), 0) INTO v_sisa
      FROM stok_bahan
     WHERE outlet_id = v_asal AND bahan_id = v_bahan
       FOR UPDATE;

    IF v_sisa < v_jumlah THEN
      SELECT COALESCE(MAX(nama_bahan), 'bahan') INTO v_nama FROM bahan WHERE id_bahan = v_bahan;
      SET v_catatan = CONCAT('Stok outlet asal tidak cukup untuk ', v_nama, ': tersedia ', v_sisa, ', diminta ', v_jumlah);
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

  COMMIT;
END
SQL);
    }

    public function down(): void
    {
        // Forward-only SP fix; tidak mengembalikan versi tanpa transaksi.
    }
};
