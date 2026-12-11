<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP PROCEDURE IF EXISTS sp_hitung_stok_shift');

        DB::statement(<<<'SQL'
CREATE PROCEDURE sp_hitung_stok_shift(IN p_stok_shift_id BIGINT UNSIGNED)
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
END
SQL);
    }

    public function down(): void
    {
    }
};
