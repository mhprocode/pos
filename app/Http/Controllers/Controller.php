<?php

namespace App\Http\Controllers;

abstract class Controller
{
    /**
     * Bersihkan nilai numerik / mata uang yang diketik manusia
     * ("Rp 150.000", "150.000", "-Rp 5.000", "1.234.567,89") menjadi float.
     *
     * Aturan: separator TERAKHIR yang diikuti 1-2 digit adalah desimal; sisanya
     * pemisah ribuan dan dibuang. "150.000" (ribuan) dan "150,50" (desimal)
     * sama-sama memakai satu separator, jadi hanya aturan ini yang berlaku
     * untuk keduanya.
     *
     * Dua jebakan yang sebelumnya tersimpan diam-diam:
     *
     *  1. Tanda minus ikut menggagalkan pencocokan ribuan, sehingga "-Rp 5.000"
     *     melewati validasi dan TERSIMPAN SEBAGAI -5, bukan -5000.
     *  2. "Rp 1.500.000,50" tidak cocok dengan pola ribuan manapun, kembali
     *     sebagai string, lalu ditolak dengan pesan "harus berupa angka".
     */
    protected function cleanNumber(mixed $val): mixed
    {
        if ($val === null || is_int($val) || is_float($val)) {
            return $val;
        }

        // "Rp" dihapus kecuali ia bagian dari kata lain. Tanpa penjaga ini,
        // "Rp1500000" (tanpa spasi) tetap ada karena \b setelah "rp" tidak
        // berlaku di depan angka.
        $teks = preg_replace('/(?<![a-z])(?:rp|idr)(?![a-z])/i', '', trim((string) $val));
        $teks = trim(str_replace([' ', "\t", "\n", "\r", "'"], '', $teks));

        if ($teks === '') {
            return null;
        }

        // Tanda dipisah lebih dulu supaya tidak ikut menggagalkan pencocokan.
        $tanda = '';
        if (preg_match('/^([+-])(.*)$/s', $teks, $m)) {
            $tanda = $m[1] === '-' ? '-' : '';
            $teks = $m[2];
        }

        if (preg_match('/^(.*)[.,](\d{1,2})$/', $teks, $m)) {
            $teks = str_replace(['.', ','], '', $m[1]).'.'.$m[2];
        } else {
            $teks = str_replace(['.', ','], '', $teks);
        }

        if (! is_numeric($teks)) {
            return $val; // biarkan validasi yang menolak, dengan nilai aslinya
        }

        return (float) ($tanda.$teks);
    }

    /**
     * Bersihkan nilai desimal untuk takaran/konversi/stok fisik (misal: "2,5" -> 2.5)
     */
    protected function cleanDecimal(mixed $val): mixed
    {
        if ($val === null || $val === '') {
            return null;
        }

        $val = trim(str_ireplace(['rp', 'idr', ' '], '', (string)$val));
        $val = str_replace(',', '.', $val);

        return is_numeric($val) ? (float)$val : $val;
    }
}