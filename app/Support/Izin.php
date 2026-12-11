<?php

namespace App\Support;

/**
 * Matriks hak akses per peran, versi kode dari PRD 9.1.
 *
 * Kunci memakai NAMA RUTE, bukan URL, agar memindahkan controller tidak
 * diam-diam mengubah siapa yang boleh masuk.
 */
final class Izin
{
    /** Peran yang boleh menulis (POST/PUT/PATCH/DELETE). */
    private const TULIS = [
        // PRD 9.1: Pengaturan owner-only; Penggajian admin boleh lihat saja;
        // jejak audit memuat siapa mengubah apa.
        'web.pengaturan' => ['owner'],
        'web.karyawan.penggajian' => ['owner'],
        'web.log' => ['owner'],

        // Modul manajerial yang hanya boleh ditulis oleh owner dan admin (bukan kasir)
        'web.produk' => ['owner', 'admin'],
        'web.kategori' => ['owner', 'admin'],
        'web.bahan' => ['owner', 'admin'],
        'web.pembelian' => ['owner', 'admin'],
        'web.supplier' => ['owner', 'admin'],
        'web.transfer' => ['owner', 'admin'],
        'web.promo' => ['owner', 'admin'],
        'web.member' => ['owner', 'admin'],
        'web.karyawan.absensi.manual' => ['owner', 'admin'],
        'web.karyawan.absensi.alpha' => ['owner', 'admin'],
        'web.karyawan.absensi.jadwal' => ['owner', 'admin'],
        'web.karyawan.absensi' => ['owner', 'admin', 'kasir'],
        'web.karyawan' => ['owner', 'admin'],
        'web.kasbon' => ['owner', 'admin'],
        'web.biaya' => ['owner', 'admin'],
        'web.penjualan.batalkan' => ['owner', 'admin'],
        'web.penjualan.update' => ['owner', 'admin'],
        'web.stok-shift.update' => ['owner', 'admin'],
        'web.stok-shift.destroy' => ['owner', 'admin'],
        'web.kas-shift.update' => ['owner', 'admin'],
        'web.kas-shift.destroy' => ['owner', 'admin'],
    ];

    /** Peran yang boleh membaca (GET). */
    private const BACA = [
        'web.pengaturan' => ['owner'],
        'web.log' => ['owner'],

        // Modul manajerial & eksekutif yang hanya boleh dibaca owner dan admin
        'web.dashboard' => ['owner', 'admin'],
        'web.produk' => ['owner', 'admin'],
        'web.kategori' => ['owner', 'admin'],
        'web.bahan' => ['owner', 'admin'],
        'web.pembelian' => ['owner', 'admin'],
        'web.supplier' => ['owner', 'admin'],
        'web.transfer' => ['owner', 'admin'],
        'web.promo' => ['owner', 'admin'],
        'web.member' => ['owner', 'admin'],
        'web.penjualan.edit' => ['owner', 'admin'],
        'web.karyawan.absensi' => ['owner', 'admin', 'kasir'],
        'web.karyawan' => ['owner', 'admin'],
        'web.kasbon' => ['owner', 'admin'],
        'web.biaya' => ['owner', 'admin'],
        'web.laporan' => ['owner', 'admin'],
        'web.stok-shift.selisih' => ['owner', 'admin'],
    ];

    private const PERAN_WEB = ['owner', 'admin', 'kasir'];

    private const METODE_TULIS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /**
     * Modul yang tidak disebut di peta di atas boleh diakses semua peran web,
     * supaya modul baru tidak ikut terkunci hanya karena lupa didaftarkan.
     * Mengunci akses harus disengaja.
     */
    public static function boleh(?string $namaRoute, string $method, ?string $peran): bool
    {
        // Rute tanpa nama (closure, berkas yang di-mount langsung) dilewati:
        // mengunci semuanya hanya menghasilkan 403 yang tidak relevan.
        if ($namaRoute === null || $namaRoute === '') {
            return true;
        }

        if ($peran === null || ! in_array($peran, self::PERAN_WEB, true)) {
            return false;
        }

        $daftar = in_array(strtoupper($method), self::METODE_TULIS, true) ? self::TULIS : self::BACA;

        return in_array($peran, self::cari($namaRoute, $daftar) ?? self::PERAN_WEB, true);
    }

    /** Sama dengan boleh(), dipisah supaya pemanggil di view terbaca jelas. */
    public static function bolehLihat(string $namaRoute, ?string $peran): bool
    {
        return self::boleh($namaRoute, 'GET', $peran);
    }

    /**
     * Kunci modul paling panjang yang cocok dengan $namaRoute, atau null.
     *
     * Pencocokan berhenti di batas titik: `web.karyawan.penggajian.slip` ikut
     * aturan `web.karyawan.penggajian`, tapi `web.karyawan.absensi` tidak —
     * meski sama-sama diawali `web.karyawan.`.
     *
     * @param  array<string,array<int,string>>  $daftar
     * @return array<int,string>|null
     */
    private static function cari(string $namaRoute, array $daftar): ?array
    {
        $kunci = null;

        foreach (array_keys($daftar) as $kandidat) {
            if ($namaRoute !== $kandidat && ! str_starts_with($namaRoute, $kandidat.'.')) {
                continue;
            }

            // Terpanjang menang supaya aturan spesifik mendahului yang umum.
            if ($kunci === null || strlen($kandidat) > strlen($kunci)) {
                $kunci = $kandidat;
            }
        }

        return $kunci === null ? null : $daftar[$kunci];
    }

    /**
     * Matriks yang ditampilkan di halaman Pengaturan, supaya pemilik toko bisa
     * membaca aturan yang berlaku tanpa membuka kode.
     *
     * @return array<int,array{modul:string,baca:array<int,string>,tulis:array<int,string>}>
     */
    public static function matriks(): array
    {
        $modul = [
            'web.dashboard', 'web.penjualan', 'web.produk', 'web.bahan', 'web.pembelian',
            'web.transfer', 'web.stok-shift', 'web.kas-shift', 'web.karyawan.absensi',
            'web.karyawan.index', 'web.biaya', 'web.laporan',
            'web.karyawan.penggajian', 'web.pengaturan', 'web.log',
        ];

        return array_map(fn ($m) => [
            'modul' => $m,
            'baca' => self::cari($m, self::BACA) ?? self::PERAN_WEB,
            'tulis' => self::cari($m, self::TULIS) ?? self::PERAN_WEB,
        ], $modul);
    }
}