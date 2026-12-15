<?php

namespace App\Support;

use App\Models\Absensi;
use App\Models\KasShift;
use App\Models\Pengguna;

/**
 * Gerbang pra-POS untuk peran kasir:
 * 1. Kasir harus sudah absen masuk (status hadir/telat dan belum clock-out)
 *    pada tanggal bisnis hari ini.
 * 2. Outlet harus memiliki sesi kas shift yang sedang terbuka (kas_fisik IS NULL).
 *
 * Owner dan admin otomatis lolos agar tetap bisa membantu operasional kapan saja.
 */
final class GerbangPos
{
    /**
     * @return array{
     *     lolos: bool,
     *     wajib_cek: bool,
     *     sudah_absen: bool,
     *     sudah_buka_kas: bool,
     *     pesan: ?string
     * }
     */
    public static function periksa(Pengguna $user, int $outletId): array
    {
        if (! $user->isKasir()) {
            return [
                'lolos' => true,
                'wajib_cek' => false,
                'sudah_absen' => true,
                'sudah_buka_kas' => true,
                'pesan' => null,
            ];
        }

        $tanggalBisnis = TanggalBisnis::tanggal();
        $tanggalKalender = TanggalBisnis::sekarang()->toDateString();
        $daftarTanggal = array_values(array_unique([$tanggalBisnis, $tanggalKalender]));

        $sudahAbsen = true;
        if ($user->karyawan_id) {
            $sudahAbsen = Absensi::where('karyawan_id', $user->karyawan_id)
                ->whereIn('tanggal', $daftarTanggal)
                ->whereIn('status', ['hadir', 'telat'])
                ->whereNull('clock_out')
                ->exists();
        }

        $sudahBukaKas = KasShift::where('outlet_id', $outletId)
            ->whereNull('kas_fisik')
            ->whereIn('tanggal', $daftarTanggal)
            ->exists();

        $lolos = $sudahAbsen && $sudahBukaKas;

        $pesan = match (true) {
            $lolos => null,
            ! $sudahAbsen && ! $sudahBukaKas => 'Absen masuk dan buka kas shift terlebih dahulu sebelum melayani pesanan.',
            ! $sudahAbsen => 'Anda belum absen masuk hari ini. Lakukan absen masuk terlebih dahulu sebelum melayani pesanan.',
            default => 'Kas shift outlet belum dibuka. Buka kas shift terlebih dahulu sebelum melayani pesanan.',
        };

        return [
            'lolos' => $lolos,
            'wajib_cek' => true,
            'sudah_absen' => $sudahAbsen,
            'sudah_buka_kas' => $sudahBukaKas,
            'pesan' => $pesan,
        ];
    }
}
