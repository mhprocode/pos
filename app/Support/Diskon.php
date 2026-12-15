<?php

namespace App\Support;

use App\Models\Pengaturan;
use App\Models\Pengguna;
use Illuminate\Validation\ValidationException;

/**
 * Aturan diskon manual, tiga lapis dari yang paling longgar:
 *
 *   1. Di bawah `diskon_wajib_alasan_persen` — bebas.
 *   2. Sampai `diskon_maks_persen` — wajib menulis alasan.
 *   3. Di atas plafon — hanya owner, dan tercatat sebagai disetujui atasan.
 *
 * Batas dan ambang diatur di Pengaturan, jadi tidak perlu menyentuh kode.
 */
final class Diskon
{
    private const MAKS_DEFAULT = 10.0;

    private const ALASAN_DEFAULT = 5.0;

    public static function maksPersen(): float
    {
        return self::angka('diskon_maks_persen', self::MAKS_DEFAULT);
    }

    public static function wajibAlasanPersen(): float
    {
        return self::angka('diskon_wajib_alasan_persen', self::ALASAN_DEFAULT);
    }

    private static function angka(string $kunci, float $bawaan): float
    {
        $nilai = Pengaturan::get($kunci);

        return $nilai === null ? $bawaan : (float) $nilai;
    }

    /**
     * Periksa diskon dan kembalikan data yang akan disimpan pada pesanan.
     *
     * @return array{diskon:float,diskon_persen:float,diskon_alasan:?string,diskon_oleh:?int,diskon_disetujui_oleh:?int}
     */
    public static function proses(
        mixed $nilai,
        float $subtotal,
        mixed $alasan,
        ?Pengguna $aktor,
    ): array {
        $diskon = max(0.0, (float) $nilai);

        // Diskon lebih besar dari belanjaan bukan diskon, itu memberi kembalian.
        if ($diskon > $subtotal && $subtotal > 0) {
            throw ValidationException::withMessages([
                'diskon' => 'Diskon tidak boleh lebih besar dari total belanja.',
            ]);
        }

        $persen = $subtotal > 0 ? round($diskon / $subtotal * 100, 2) : 0.0;
        $maks = self::maksPersen();
        $ambang = self::wajibAlasanPersen();
        $alasanTeks = is_string($alasan) ? trim($alasan) : '';

        $butuhPersetujuan = $persen > $maks;

        // Di luar plafon: hanya owner.
        if ($butuhPersetujuan && ($aktor === null || ! $aktor->isOwner())) {
            throw ValidationException::withMessages([
                'diskon' => "Diskon {$persen}% melewati batas {$maks}%. Persetujuan hanya untuk owner — minta persetujuan atasan lebih dulu.",
            ]);
        }

        if ($persen >= $ambang && $alasanTeks === '') {
            throw ValidationException::withMessages([
                'diskon_alasan' => "Diskon {$persen}% perlu alasan yang tertulis.",
            ]);
        }

        if ($diskon <= 0) {
            return [
                'diskon' => 0.0,
                'diskon_persen' => 0.0,
                'diskon_alasan' => null,
                'diskon_oleh' => null,
                'diskon_disetujui_oleh' => null,
            ];
        }

        return [
            'diskon' => round($diskon, 2),
            'diskon_persen' => $persen,
            'diskon_alasan' => $alasanTeks === '' ? null : $alasanTeks,
            'diskon_oleh' => $aktor?->id,
            // Diskon yang melewati plafon dicatat sebagai disetujui atasan.
            'diskon_disetujui_oleh' => $butuhPersetujuan ? $aktor?->id : null,
        ];
    }

    /**
     * Gabungkan hasil validasi diskon manual dengan nominal promo resmi.
     * Promo resmi ditetapkan oleh owner sehingga tidak dibatasi plafon kasir.
     *
     * @param  array{diskon:float,diskon_persen:float,diskon_alasan:?string,diskon_oleh:?int,diskon_disetujui_oleh:?int}  $manual
     * @return array{diskon:float,diskon_persen:float,diskon_alasan:?string,diskon_oleh:?int,diskon_disetujui_oleh:?int}
     */
    public static function gabungPromo(
        array $manual,
        float $promoNominal,
        ?string $promoKode,
        float $subtotal,
    ): array {
        $promo = max(0.0, $promoNominal);
        if ($promo <= 0) {
            return $manual;
        }

        $totalDiskon = $subtotal > 0
            ? min($subtotal, round($manual['diskon'] + $promo, 2))
            : 0.0;
        $persen = $subtotal > 0 ? round($totalDiskon / $subtotal * 100, 2) : 0.0;
        $tagPromo = $promoKode ? '[Promo '.$promoKode.']' : '[Promo]';
        $alasan = trim(($manual['diskon_alasan'] ?? '').' '.$tagPromo);

        return [
            'diskon' => $totalDiskon,
            'diskon_persen' => $persen,
            'diskon_alasan' => $alasan === '' ? null : $alasan,
            'diskon_oleh' => $manual['diskon_oleh'],
            'diskon_disetujui_oleh' => $manual['diskon_disetujui_oleh'],
        ];
    }

    /** Ringkasan untuk ditampilkan di layar kasir. */
    public static function ringkas(): array
    {
        return [
            'maks' => self::maksPersen(),
            'ambang' => self::wajibAlasanPersen(),
        ];
    }
}
