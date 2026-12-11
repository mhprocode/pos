<?php

namespace App\Support;

/**
 * Format angka & tanggal untuk seluruh tampilan.
 *
 * Setiap rupiah harus lewat sini, dan aturan WAJIB sama dengan
 * FormatUtils.kt dan resources/js/modules/format.js.
 */
final class Angka
{
    /** Rp 1.515.000 */
    public static function rupiah(float|int|string|null $n, bool $withPrefix = true): string
    {
        return self::uang($n, $withPrefix);
    }

    /** -Rp 1.515.000 / Rp 1.515.000 (angka negatif ditegakkan tandanya) */
    public static function rupiahTanda(float|int|string|null $n, bool $withPrefix = true): string
    {
        return self::uang($n, $withPrefix);
    }

    /**
     * Satu-satunya tempat angka rupiah dibulatkan & ditulis.
     *
     * Bulatkan dulu ke 2 desimal, baru tampilkan desimal hanya kalau masih
     * ada pecahan. Versi lama memakai `$n == (int) $n` sehingga 12.500,004
     * dirender "Rp 12.500,00" di PHP tapi "Rp 12.500" di JavaScript.
     */
    private static function uang(float|int|string|null $n, bool $withPrefix): string
    {
        $n = (float) ($n ?? 0);
        $tanda = $n < 0 ? '-' : '';
        $bulat = round(abs($n), 2);
        $s = ($bulat == floor($bulat))
            ? number_format($bulat, 0, ',', '.')
            : number_format($bulat, 2, ',', '.');

        return $tanda . ($withPrefix ? 'Rp ' . $s : $s);
    }

    /**
     * Format qty pesanan di struk/tiket. Kolom `pesanan_item.jumlah` bertipe
     * DECIMAL(10,3); mencetaknya mentah menampilkan "1.000" untuk SATU porsi
     * — terbaca seribu. Angka bulat tampil tanpa desimal, porsi pecahan
     * (1,5) mempertahankan desimal pentingnya. Beda dengan jumlah() yang
     * membawa satuan bahan ("1.234,5 kg").
     */
    public static function qty(float|int|string|null $n): string
    {
        $v = (float) ($n ?? 0);

        if (abs($v - round($v)) < 0.0005) {
            return number_format(round($v), 0, ',', '.');
        }

        return rtrim(rtrim(number_format($v, 3, ',', '.'), '0'), ',');
    }

    /** 1.515.000 tanpa prefiks — untuk kolom tabel yang sudah punya header "Rp" */
    public static function angka(float|int|string|null $n, int $desimal = 0): string
    {
        return number_format((float) ($n ?? 0), $desimal, ',', '.');
    }

    /** 1.515.000 (angka negatif ditegakkan tandanya) */
    public static function angkaTanda(float|int|string|null $n, int $desimal = 0): string
    {
        $n = (float) ($n ?? 0);

        return ($n < 0 ? '-' : '') . self::angka(abs($n), $desimal);
    }

    /** 1,2 jt / 850 rb — untuk KPI sempit yang tidak muat "Rp 1.515.000" */
    public static function rupiahRingkas(float|int|string|null $n): string
    {
        $n = (float) ($n ?? 0);
        $tanda = $n < 0 ? '-' : '';
        $n = abs($n);

        if ($n >= 1_000_000_000) {
            return $tanda . 'Rp ' . number_format($n / 1_000_000_000, 1, ',', '.') . ' M';
        }
        if ($n >= 1_000_000) {
            return $tanda . 'Rp ' . number_format($n / 1_000_000, 1, ',', '.') . ' jt';
        }
        if ($n >= 1_000) {
            return $tanda . 'Rp ' . number_format($n / 1_000, 0, ',', '.') . ' rb';
        }

        return $tanda . 'Rp ' . number_format($n, 0, ',', '.');
    }

    /** 03 Okt 2026, 14:32 */
    public static function tanggalWaktu(mixed $waktu): string
    {
        if (empty($waktu)) {
            return '-';
        }

        return \Illuminate\Support\Carbon::parse($waktu)->locale('id')->format('d M Y, H:i');
    }

    /** 03 Okt 2026 */
    public static function tanggal(mixed $waktu): string
    {
        if (empty($waktu)) {
            return '-';
        }

        return \Illuminate\Support\Carbon::parse($waktu)->locale('id')->format('d M Y');
    }

    /** Senin, 03 Oktober 2026 */
    public static function tanggalPanjang(mixed $waktu): string
    {
        if (empty($waktu)) {
            return '-';
        }

        return \Illuminate\Support\Carbon::parse($waktu)->locale('id')->translatedFormat('l, d F Y');
    }

    /** 14:32 */
    public static function jam(mixed $waktu): string
    {
        if (empty($waktu)) {
            return '-';
        }

        return \Illuminate\Support\Carbon::parse($waktu)->format('H:i');
    }

    /** "3 menit lalu" — untuk jejak audit yang dibaca sekilas */
    public static function sejak(mixed $waktu): string
    {
        if (empty($waktu)) {
            return '-';
        }

        return \Illuminate\Support\Carbon::parse($waktu)->locale('id')->diffForHumans();
    }

    /** 1.234,5 kg */
    public static function jumlah(float|int|string|null $n, ?string $satuan = null, int $desimal = 2): string
    {
        $s = number_format((float) ($n ?? 0), $desimal, ',', '.');

        return $satuan ? $s . ' ' . $satuan : $s;
    }

    /** Label status pesanan. Enum di database: draft | dibayar | batal. */
    public static function statusPesanan(?string $status): string
    {
        return match ($status) {
            'dibayar' => 'Lunas',
            'batal' => 'Dibatalkan',
            'draft' => 'Draf',
            default => ucfirst(str_replace('_', ' ', (string) $status)),
        };
    }

    /** Nada badge untuk status pesanan */
    public static function nadaPesanan(?string $status): string
    {
        return match ($status) {
            'dibayar' => 'positive',
            'batal' => 'negative',
            default => 'caution',
        };
    }

    /** Label jenis pesanan */
    public static function jenisPesanan(?string $jenis): string
    {
        return match ($jenis) {
            'makan_di_tempat' => 'Makan di Tempat',
            'bungkus' => 'Bungkus',
            'online' => 'Online',
            default => ucfirst(str_replace('_', ' ', (string) $jenis)),
        };
    }
}