<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('outlet') && ! Schema::hasColumn('outlet', 'pajak_persen')) {
            Schema::table('outlet', function (Blueprint $table) {
                $table->decimal('pajak_persen', 5, 2)->nullable()->after('radius_meter');
            });
        }

        // SP hitung total: pajak per-outlet bila diisi, fallback ke pengaturan global.
        DB::unprepared(<<<'SQL'
            DROP PROCEDURE IF EXISTS sp_hitung_total_pesanan;
            CREATE PROCEDURE sp_hitung_total_pesanan(IN p_pesanan_id BIGINT UNSIGNED)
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
            END
            SQL);
    }

    public function down(): void
    {
        if (Schema::hasTable('outlet') && Schema::hasColumn('outlet', 'pajak_persen')) {
            Schema::table('outlet', function (Blueprint $table) {
                $table->dropColumn('pajak_persen');
            });
        }
    }
};
