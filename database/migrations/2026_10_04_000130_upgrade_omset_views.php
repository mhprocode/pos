<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            CREATE OR REPLACE VIEW v_omset_harian AS
            SELECT p.outlet_id, p.tanggal,
                   COUNT(*) AS jumlah_transaksi,
                   SUM(p.subtotal) AS subtotal,
                   SUM(p.diskon) AS diskon,
                   SUM(p.pajak) AS pajak,
                   SUM(p.total) AS omset,
                   ROUND(AVG(p.total), 2) AS rata_rata_transaksi,
                   SUM(p.potongan_platform) AS potongan_platform,
                   SUM(CASE WHEN m.jenis = 'tunai' THEN p.total ELSE 0 END) AS tunai,
                   SUM(CASE WHEN m.jenis <> 'tunai' OR m.id IS NULL THEN p.total ELSE 0 END) AS non_tunai
            FROM pesanan p
            LEFT JOIN metode_bayar m ON m.id = p.metode_bayar_id
            WHERE p.status = 'dibayar'
            GROUP BY p.outlet_id, p.tanggal
        ");

        DB::statement("
            CREATE OR REPLACE VIEW v_omset_per_shift AS
            SELECT p.outlet_id, p.tanggal, p.shift_id,
                   COALESCE(s.nama, 'Tanpa Shift') AS shift,
                   COUNT(*) AS jumlah_transaksi,
                   SUM(p.total) AS omset,
                   SUM(CASE WHEN m.jenis = 'tunai' THEN p.total ELSE 0 END) AS tunai,
                   SUM(CASE WHEN m.jenis <> 'tunai' OR m.id IS NULL THEN p.total ELSE 0 END) AS non_tunai
            FROM pesanan p
            LEFT JOIN shift s ON s.id = p.shift_id
            LEFT JOIN metode_bayar m ON m.id = p.metode_bayar_id
            WHERE p.status = 'dibayar'
            GROUP BY p.outlet_id, p.tanggal, p.shift_id, s.nama
        ");

        DB::statement("
            CREATE OR REPLACE VIEW v_omset_per_metode_harian AS
            SELECT p.outlet_id, p.tanggal,
                   COALESCE(m.nama, 'Lainnya') AS metode_bayar,
                   COALESCE(m.jenis, 'non_tunai') AS jenis,
                   COUNT(*) AS jumlah_transaksi,
                   SUM(p.total) AS total
            FROM pesanan p
            LEFT JOIN metode_bayar m ON m.id = p.metode_bayar_id
            WHERE p.status = 'dibayar'
            GROUP BY p.outlet_id, p.tanggal, m.id, m.nama, m.jenis
        ");
    }

    public function down(): void
    {
    }
};
