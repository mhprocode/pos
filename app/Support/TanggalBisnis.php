<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Tanggal bisnis F&B dengan offset -4 jam (BR-01).
 *
 * Operasional berjalan hingga lewat tengah malam, sehingga transaksi pukul
 * 00:00-03:59 WIB dihitung sebagai tanggal bisnis hari sebelumnya.
 */
final class TanggalBisnis
{
    public const ZONA = 'Asia/Jakarta';

    public static function sekarang(): Carbon
    {
        return Carbon::now(self::ZONA);
    }

    public static function tanggal(): string
    {
        return self::sekarang()->subHours(4)->toDateString();
    }

    public static function bulan(): string
    {
        return self::sekarang()->subHours(4)->format('Y-m');
    }
}
