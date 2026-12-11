<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stok minimum PER OUTLET + nilai persediaan akhir.
 *
 * Dua hal yang diperbaiki di sini:
 *
 * 1. `stok_bahan.stok_minimum` sudah ada di skema dan sudah dibaca
 *    v_stok_bahan (`COALESCE(s.stok_minimum, b.stok_minimum_bawaan)`), tapi
 *    TIDAK ADA satu pun kode aplikasi yang menulisnya — jadi angka yang
 *    dipakai peringatan stok selalu bawaan global, dan outlet yang ramai
 *    tidak bisa punya batas aman sendiri.
 *
 * 2. Laporan laba/rugi memperlakukan pembelian bahan sebagai BIAYA LANGSUNG.
 *    Padahal pembelian menambah stok (aset), bukan menggerus laba: yang
 *    menjadi beban adalah bahan yang benar-benar terpakai (sudah dihitung
 *    sebagai HPP per pesanan). Supaya tidak dobel, perlu nilai persediaan
 *    akhir sebagai penyeimbang.
 *
 * Nilai persediaan memakai harga beli terakhir bahan (sama seperti HPP & nilai
 * selisih stok shift), dalam satuan stok.
 */
return new class extends Migration
{
    public function up(): void
    {
        // --- 1. Stok minimum per outlet -------------------------------------
        if (Schema::hasTable('stok_bahan') && Schema::hasColumn('stok_bahan', 'stok_minimum')) {
            // Baris yang belum punya angka sendiri mewarisi bawaan bahan, supaya
            // halaman Bahan & Stok langsung menampilkan angka yang selama ini
            // dipakai peringatan (bukan 0 yang mengejutkan).
            DB::statement('
                UPDATE stok_bahan s
                JOIN bahan b ON b.id_bahan = s.bahan_id
                SET s.stok_minimum = b.stok_minimum_bawaan
                WHERE s.stok_minimum IS NULL
            ');

            // Pengaman: view memakai COALESCE, tapi kalau ada kode lain yang
            // membaca kolomnya langsung, nilai NULL akan terbaca sebagai 0.
            DB::statement('ALTER TABLE stok_bahan MODIFY stok_minimum DECIMAL(14,3) NULL DEFAULT NULL');
        }

        // --- 2. View nilai persediaan per outlet & per bulan ----------------
        DB::statement('DROP VIEW IF EXISTS v_nilai_persediaan_bulanan');
        DB::statement('DROP VIEW IF EXISTS v_nilai_persediaan');

        // Nilai persediaan hari ini per outlet (satuan stok x harga beli terakhir).
        DB::statement(<<<'SQL'
CREATE VIEW v_nilai_persediaan AS
SELECT sb.outlet_id,
       o.nama AS outlet,
       COUNT(*) AS jumlah_item,
       ROUND(SUM((sb.jumlah / b.konversi) * b.harga_beli_terakhir), 2) AS nilai
FROM stok_bahan sb
JOIN bahan b ON b.id_bahan = sb.bahan_id
JOIN outlet o ON o.id = sb.outlet_id
WHERE b.aktif = 1 AND b.konversi > 0
GROUP BY sb.outlet_id, o.nama
SQL);

        /*
         * Nilai persediaan AKHIR setiap bulan per outlet.
         *
         * Dihitung dari mutasi_stok, bukan dari saldo stok_bahan (yang hanya
         * menyimpan kondisi sekarang): saldo akhir bulan = saldo terkini
         * dikurangi seluruh mutasi sesudah akhir bulan itu. Dengan begitu
         * angka masa lalu tidak berubah ketika stok hari ini bergerak.
         */
        DB::statement(<<<'SQL'
CREATE VIEW v_nilai_persediaan_bulanan AS
SELECT x.outlet_id,
       x.bulan,
       ROUND(SUM(GREATEST(x.saldo_akhir, 0) / NULLIF(b.konversi, 0) * b.harga_beli_terakhir), 2) AS nilai_persediaan
FROM (
    SELECT mb.outlet_id,
           DATE_FORMAT(mb.bulan, '%Y-%m') AS bulan,
           mb.bahan_id,
           mb.saldo_akhir
    FROM (
        SELECT m.outlet_id,
               LAST_DAY(m.waktu) AS bulan,
               m.bahan_id,
               m.saldo_setelah - COALESCE((
                   SELECT SUM(m2.jumlah)
                   FROM mutasi_stok m2
                   WHERE m2.outlet_id = m.outlet_id
                     AND m2.bahan_id = m.bahan_id
                     AND m2.waktu > LAST_DAY(m.waktu)
               ), 0) AS saldo_akhir,
               ROW_NUMBER() OVER (
                   PARTITION BY m.outlet_id, m.bahan_id, LAST_DAY(m.waktu)
                   ORDER BY m.waktu DESC, m.id DESC
               ) AS urutan
        FROM mutasi_stok m
    ) mb
    WHERE mb.urutan = 1
) x
JOIN bahan b ON b.id_bahan = x.bahan_id
GROUP BY x.outlet_id, x.bulan
SQL);

        /*
         * View laba/rugi yang MEMPERLAKUKAN PEMBELIAN SEBAGAI PERSEDIAAN.
         *
         * Perbedaan dengan v_laba_rugi_bulanan:
         *   pembelian_barang   = nilai pembelian diterima pada bulan itu (informasi)
         *   persediaan_akhir   = nilai stok yang masih ada di akhir bulan
         *   laba_kotor         = pendapatan - potongan - HPP
         *   laba_bersih        = laba_kotor - biaya - gaji
         *
         * HPP sudah mewakili bahan yang benar-benar terpakai, jadi pembelian
         * TIDAK dikurangkan lagi. persediaan_akhir ditampilkan sebagai
         * penyeimbang supaya bisa diperiksa: kalau persediaan akhir naik
         * sebesar pembelian (dikurangi pemakaian), berarti tidak ada biaya
         * yang hilang di tengah jalan.
         */
        DB::statement(<<<'SQL'
CREATE VIEW v_laba_rugi_persediaan AS
SELECT lr.outlet_id,
       lr.bulan,
       lr.pendapatan,
       lr.potongan_platform,
       lr.hpp,
       lr.pendapatan - lr.potongan_platform - lr.hpp AS laba_kotor,
       lr.biaya_operasional,
       lr.gaji,
       lr.laba_bersih,
       COALESCE(bl.pembelian, 0) AS pembelian_barang,
       COALESCE(np.nilai_persediaan, 0) AS persediaan_akhir
FROM v_laba_rugi_bulanan lr
LEFT JOIN (
    SELECT p.outlet_id, DATE_FORMAT(p.tanggal, '%Y-%m') AS bulan, SUM(p.total) AS pembelian
    FROM pembelian p
    WHERE p.status = 'diterima'
    GROUP BY p.outlet_id, DATE_FORMAT(p.tanggal, '%Y-%m')
) bl ON bl.outlet_id = lr.outlet_id AND bl.bulan = lr.bulan
LEFT JOIN v_nilai_persediaan_bulanan np ON np.outlet_id = lr.outlet_id AND np.bulan = lr.bulan
SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS v_laba_rugi_persediaan');
        DB::statement('DROP VIEW IF EXISTS v_nilai_persediaan_bulanan');
        DB::statement('DROP VIEW IF EXISTS v_nilai_persediaan');
    }
};
