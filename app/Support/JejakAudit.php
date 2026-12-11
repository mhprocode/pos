<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Penulis jejak audit (`log_aktivitas`).
 *
 * Penulisan sengaja TIDAK dibungkus try-catch yang menelan galat: jejak
 * audit satu koneksi dengan operasinya, jadi di dalam transaksi keduanya
 * rollback bersama — lebih baik transaksi gagal daripada tercatat setengah
 * tanpa jejak.
 */
final class JejakAudit
{
    /**
     * @param  array<int,string>|null  $hanya  Kalau diisi, hanya kolom ini yang disimpan ke JSON.
     */
    public static function catat(
        string $aksi,
        ?string $tabel = null,
        int|string|null $referensiId = null,
        ?string $keterangan = null,
        array $sebelum = [],
        array $sesudah = [],
        ?array $hanya = null,
    ): void {
        DB::table('log_aktivitas')->insert([
            'pengguna_id' => Auth::id(),
            'aksi' => self::potong($aksi, 60),
            'tabel' => $tabel === null ? null : self::potong($tabel, 60),
            'referensi_id' => $referensiId === null ? null : self::potong((string) $referensiId, 40),
            'keterangan' => $keterangan === null ? null : self::potong($keterangan, 255),
            'sebelum' => self::json($sebelum, $hanya),
            'sesudah' => self::json($sesudah, $hanya),
            'ip' => request()->ip(),
        ]);
    }

    /**
     * Catat perubahan satu kolom bernilai uang — bentuk yang paling sering
     * ditanyakan: "berapa yang berubah, dari berapa ke berapa".
     */
    public static function catatUbah(
        string $aksi,
        string $tabel,
        int|string $referensiId,
        string $kolom,
        mixed $lama,
        mixed $baru,
        ?string $keterangan = null,
    ): void {
        // Nilai yang sama persis bukan perubahan; mencatatnya hanya menambah
        // noise dan membuat log sulit dibaca.
        if ((string) $lama === (string) $baru) {
            return;
        }

        self::catat($aksi, $tabel, $referensiId, $keterangan ?? "{$kolom}: {$lama} -> {$baru}", [], [
            $kolom => $baru,
        ], [$kolom]);
    }

    /**
     * Encode nilai lama/baru jadi JSON untuk kolom JSON.
     *
     * Query builder TIDAK menerapkan cast model, jadi larik harus di-encode di
     * sini. Melewatkannya mentah membuat PDO menerima array dan gagal dengan
     * "Array to string conversion" — bukan error yang menyasar jejaknya.
     */
    private static function json(array $data, ?array $hanya): ?string
    {
        if ($data === []) {
            return null;
        }

        if ($hanya !== null) {
            $data = array_intersect_key($data, array_flip($hanya));
        }

        if ($data === []) {
            return null;
        }

        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function potong(string $nilai, int $panjang): string
    {
        return mb_substr($nilai, 0, $panjang);
    }
}
