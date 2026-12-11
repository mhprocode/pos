<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * v_struk_item ditambahkan produk_id, opsi_ids, dan tanpa_ids.
 *
 * Aplikasi Android memakai struk untuk membuka kembali draf yang belum dibayar
 * ("Lanjutkan pembayaran" di Riwayat). Tanpa id asal, isi draf tidak bisa
 * dimuat ulang ke keranjang karena yang tersedia hanya nama produk dan teks
 * gabungan varian/tanpa.
 *
 * Hanya menambah kolom di akhir, jadi `SELECT *` di web tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE VIEW v_struk_item AS
            SELECT i.pesanan_id, i.id AS pesanan_item_id, i.produk_id, i.nama_produk, i.jumlah,
                   i.harga_satuan + i.harga_opsi AS harga, i.subtotal, i.catatan,
                   (SELECT GROUP_CONCAT(o.nama_opsi ORDER BY o.id SEPARATOR ', ')
                    FROM pesanan_item_opsi o WHERE o.pesanan_item_id = i.id) AS varian,
                   (SELECT GROUP_CONCAT(b.nama_bahan ORDER BY b.nama_bahan SEPARATOR ', ')
                    FROM pesanan_item_tanpa t JOIN bahan b ON b.id_bahan = t.bahan_id
                    WHERE t.pesanan_item_id = i.id) AS tanpa,
                   (SELECT GROUP_CONCAT(o.opsi_id ORDER BY o.id SEPARATOR ',')
                    FROM pesanan_item_opsi o WHERE o.pesanan_item_id = i.id) AS opsi_ids,
                   (SELECT GROUP_CONCAT(t.bahan_id ORDER BY t.bahan_id SEPARATOR ',')
                    FROM pesanan_item_tanpa t WHERE t.pesanan_item_id = i.id) AS tanpa_ids
            FROM pesanan_item i;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE VIEW v_struk_item AS
            SELECT i.pesanan_id, i.id AS pesanan_item_id, i.nama_produk, i.jumlah,
                   i.harga_satuan + i.harga_opsi AS harga, i.subtotal, i.catatan,
                   (SELECT GROUP_CONCAT(o.nama_opsi ORDER BY o.id SEPARATOR ', ')
                    FROM pesanan_item_opsi o WHERE o.pesanan_item_id = i.id) AS varian,
                   (SELECT GROUP_CONCAT(b.nama_bahan ORDER BY b.nama_bahan SEPARATOR ', ')
                    FROM pesanan_item_tanpa t JOIN bahan b ON b.id_bahan = t.bahan_id
                    WHERE t.pesanan_item_id = i.id) AS tanpa
            FROM pesanan_item i;
        SQL);
    }
};