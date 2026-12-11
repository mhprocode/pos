<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak lokasi absensi: koordinat + jarak saat clock-in dan clock-out.
 *
 * Sebelum kolom ini ada, pemeriksaan radius hanya terjadi di udara:
 * request dilempar, jarak dihitung, lalu angka itu dibuang. Kalau nanti
 *owner mempertanyakan "kenapa Andi bisa absen padahal warung tutup?",
 * tidak ada satu pun bukti berapa jauh kasir dari outlet saat menekan
 * tombol. Kolom ini menyimpan jawaban itu permanen.
 *
 * Dipisah masuk/keluar karena kasir bisa absen di dalam radius lalu
 * jalan keluar sebelum pulang — dua peristiwa, dua lokasi berbeda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('absensi', function ($t) {
            if (! Schema::hasColumn('absensi', 'latitude_masuk')) {
                $t->decimal('latitude_masuk', 10, 7)->nullable()->after('clock_out');
            }
            if (! Schema::hasColumn('absensi', 'longitude_masuk')) {
                $t->decimal('longitude_masuk', 10, 7)->nullable()->after('latitude_masuk');
            }
            if (! Schema::hasColumn('absensi', 'jarak_masuk_m')) {
                $t->decimal('jarak_masuk_m', 8, 1)->nullable()->after('longitude_masuk');
            }
            if (! Schema::hasColumn('absensi', 'latitude_keluar')) {
                $t->decimal('latitude_keluar', 10, 7)->nullable()->after('jarak_masuk_m');
            }
            if (! Schema::hasColumn('absensi', 'longitude_keluar')) {
                $t->decimal('longitude_keluar', 10, 7)->nullable()->after('latitude_keluar');
            }
            if (! Schema::hasColumn('absensi', 'jarak_keluar_m')) {
                $t->decimal('jarak_keluar_m', 8, 1)->nullable()->after('longitude_keluar');
            }
        });
    }

    public function down(): void
    {
        Schema::table('absensi', function ($t) {
            $t->dropColumn([
                'latitude_masuk', 'longitude_masuk', 'jarak_masuk_m',
                'latitude_keluar', 'longitude_keluar', 'jarak_keluar_m',
            ]);
        });
    }
};
