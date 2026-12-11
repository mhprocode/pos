<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            CREATE OR REPLACE VIEW v_kas_shift AS 
            SELECT 
                k.id AS id,
                k.outlet_id AS outlet_id,
                o.nama AS outlet,
                k.tanggal AS tanggal,
                k.shift_id AS shift_id,
                s.nama AS shift,
                k.kasir_id AS kasir_id,
                COALESCE(kw.nama, u.username, 'Kasir') AS kasir,
                k.modal_awal AS modal_awal,
                COALESCE(t.tunai, 0) AS penjualan_tunai,
                (k.modal_awal + COALESCE(t.tunai, 0)) AS kas_seharusnya,
                k.kas_fisik AS kas_fisik,
                IF(k.kas_fisik IS NULL, NULL, (k.kas_fisik - (k.modal_awal + COALESCE(t.tunai, 0)))) AS selisih,
                k.catatan AS catatan,
                k.dibuat_pada AS dibuat_pada
            FROM kas_shift k 
            JOIN outlet o ON o.id = k.outlet_id 
            JOIN shift s ON s.id = k.shift_id 
            LEFT JOIN pengguna u ON u.id = k.kasir_id 
            LEFT JOIN karyawan kw ON kw.id = u.karyawan_id
            LEFT JOIN (
                SELECT 
                    p.outlet_id AS outlet_id,
                    p.tanggal AS tanggal,
                    p.shift_id AS shift_id,
                    SUM(p.total) AS tunai 
                FROM pesanan p 
                JOIN metode_bayar m ON m.id = p.metode_bayar_id AND m.jenis = 'tunai' 
                WHERE p.status = 'dibayar' 
                GROUP BY p.outlet_id, p.tanggal, p.shift_id
            ) t ON t.outlet_id = k.outlet_id AND t.tanggal = k.tanggal AND t.shift_id = k.shift_id
        ");
    }

    public function down(): void
    {
    }
};
