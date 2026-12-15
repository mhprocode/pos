<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Penyimpanan foto produk (satu foto utama per menu).
 *
 * Foto dari HP kasir/owner bisa 4-8 MB; kalau disimpan mentah, halaman
 * landing publik dan grid kasir ikut berat di jaringan warung. Semua berkas
 * karena itu diskalakan (terpanjang 800 px, rasio dipertahankan) lalu
 * di_encode ulang ke WebP (fallback JPEG bila GD tua) lewat GD bawaan PHP —
 * tanpa dependency image library tambahan.
 *
 * Berkas lama SELALU ikut dihapus saat diganti/dibuang: kolom `foto` hanya
 * menyimpan satu path, jadi file yatim di disk tidak akan pernah terhapus
 * lagi kalau dibiarkan.
 */
final class FotoProduk
{
    private const SISI_MAKS = 800;

    private const DIR = 'produk';

    /**
     * Simpan foto baru untuk produk. Kembalikan path relatif terhadap disk
     * public (mis. "produk/12-1735...webp") atau null bila gagal memproses.
     */
    public static function simpan(UploadedFile $file, int $idProduk, string $dir = self::DIR): ?string
    {
        $isi = @file_get_contents($file->getRealPath());
        if ($isi === false || $isi === '') {
            return null;
        }

        $src = @imagecreatefromstring($isi);
        if ($src === false) {
            return null;
        }

        try {
            $lebar = imagesx($src);
            $tinggi = imagesy($src);
            if ($lebar < 1 || $tinggi < 1) {
                return null;
            }

            $skala = min(1, self::SISI_MAKS / max($lebar, $tinggi));
            $tujuLebar = max(1, (int) round($lebar * $skala));
            $tujuTinggi = max(1, (int) round($tinggi * $skala));

            $dst = imagecreatetruecolor($tujuLebar, $tujuTinggi);
            // Latar putih untuk sumber ber-alpha (PNG) supaya WebP/JPEG tidak
            // menghasilkan kotak hitam di area transparan.
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $tujuLebar, $tujuTinggi, $lebar, $tinggi);

            $nama = $dir.'/'.$idProduk.'-'.time().'-'.random_int(1000, 9999);

            // GD menulis lewat path filesystem langsung — pastikan
            // foldernya sudah ada sebelum encode.
            Storage::disk('public')->makeDirectory($dir);

            if (function_exists('imagewebp')) {
                $path = $nama.'.webp';
                $ok = imagewebp($dst, Storage::disk('public')->path($path), 82);
            } else {
                $path = $nama.'.jpg';
                $ok = imagejpeg($dst, Storage::disk('public')->path($path), 85);
            }

            if (! $ok) {
                return null;
            }

            return $path;
        } finally {
            imagedestroy($src);
            if (isset($dst)) {
                imagedestroy($dst);
            }
        }
    }

    /** Buang berkas foto (dipakai saat ganti dan hapus). Aman dipanggil null. */
    public static function hapus(?string $path): void
    {
        if ($path !== null && $path !== '' && ! str_starts_with($path, 'brand/')) {
            Storage::disk('public')->delete($path);
        }
    }
}
