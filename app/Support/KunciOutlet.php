<?php

namespace App\Support;

use App\Models\Outlet;
use App\Models\Pengguna;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Kunci outlet: verifikasi PIN dan sesi buka.
 *
 * Outlet tanpa PIN tidak bisa dibuka sama sekali — "tanpa PIN" yang membuka
 * pintu sama saja tidak mengunci apa pun.
 *
 * Sesi dibaca dari database, bukan session cookie: masa berlaku harus
 * ditegakkan server-side, dan mencabut PIN owner harus langsung menutup
 * semua kunci yang masih hidup.
 */
final class KunciOutlet
{
    /** Lama satu kunci bertahan sejak dibuka. */
    public const MASA_MENIT = 15;

    /**
     * Coba buka outlet dengan PIN.
     *
     * @return array{berhasil:bool,pesan:?string}
     */
    public static function buka(Pengguna $pengguna, int $outletId, string $pin): array
    {
        $outlet = Outlet::find($outletId);

        if (! $outlet || ! $outlet->aktif) {
            return ['berhasil' => false, 'pesan' => 'Outlet tidak ditemukan atau sudah dinonaktifkan.'];
        }

        if ($outlet->pin_outlet === null || $outlet->pin_outlet === '') {
            return [
                'berhasil' => false,
                'pesan' => "Outlet {$outlet->nama} belum punya PIN. Minta owner menetapkannya di Pengaturan dulu.",
            ];
        }

        if (! Hash::check($pin, $outlet->pin_outlet)) {
            return ['berhasil' => false, 'pesan' => 'PIN salah untuk outlet '.$outlet->nama.'.'];
        }

        // Outlet lain yang sedang terbuka ikut ditutup: satu orang hanya boleh
        // bekerja di satu outlet pada satu waktu.
        DB::table('kunci_outlet')->where('pengguna_id', $pengguna->id)->delete();

        DB::table('kunci_outlet')->insert([
            'pengguna_id' => $pengguna->id,
            'outlet_id' => $outletId,
            'dibuka_pada' => now(),
            'kedaluwarsa_pada' => now()->addMinutes(self::MASA_MENIT),
            'ip' => request()->ip(),
        ]);

        JejakAudit::catat(
            'outlet.kunci-dibuka',
            'outlet',
            $outletId,
            "Kunci outlet {$outlet->nama} dibuka, berlaku ".self::MASA_MENIT.' menit',
            [],
            ['kedaluwarsa_pada' => now()->addMinutes(self::MASA_MENIT)->toDateTimeString()]
        );

        return ['berhasil' => true, 'pesan' => "Kunci outlet {$outlet->nama} dibuka."];
    }

    /** Tutup semua kunci milik pengguna ini (tombol "Kunci" di sidebar). */
    public static function tutup(Pengguna $pengguna): int
    {
        $jumlah = DB::table('kunci_outlet')->where('pengguna_id', $pengguna->id)->delete();

        if ($jumlah > 0) {
            JejakAudit::catat('outlet.kunci-ditutup', null, null, 'Kunci outlet ditutup manual');
        }

        return $jumlah;
    }

    /**
     * Kunci yang masih hidup milik pengguna ini, atau null.
     *
     * Sesi kedaluwarsa dibersihkan saat dibaca, jadi tabel tidak menumpuk
     * baris yang sudah tidak berlaku.
     */
    public static function sesiAktif(Pengguna $pengguna): ?object
    {
        $sesi = DB::table('kunci_outlet')
            ->where('pengguna_id', $pengguna->id)
            ->where('kedaluwarsa_pada', '>', now())
            ->orderByDesc('id')
            ->first();

        if (! $sesi) {
            return null;
        }

        return $sesi;
    }

    /** Outlet yang sedang terkunci oleh pengguna ini, atau null. */
    public static function outletAktif(Pengguna $pengguna): ?Outlet
    {
        $sesi = self::sesiAktif($pengguna);

        return $sesi ? Outlet::find($sesi->outlet_id) : null;
    }

    /**
     * Sisa masa berlaku dalam menit, atau 0 kalau tidak ada kunci hidup.
     *
     * Dihitung di sini, bukan di view: `sesiAktif()` mengembalikan baris query
     * builder (stdClass), bukan model, jadi tidak punya accessor `sisaMenit`.
     */
    public static function sisaMenit(Pengguna $pengguna): int
    {
        $sesi = self::sesiAktif($pengguna);

        if (! $sesi) {
            return 0;
        }

        return max(0, (int) now()->diffInMinutes(
            Carbon::parse($sesi->kedaluwarsa_pada),
            false
        ));
    }

    /**
     * Apakah pengguna sedang memegang kunci outlet INI?
     *
     * Pencocokan dilakukan terhadap pengguna DAN outlet sekaligus. Kalau
     * hanya "ambil baris terbaru milik pengguna", sebuah kunci outlet A bisa
     * terbaca sebagai kunci outlet B hanya karena ada baris lain yang lebih
     * baru — dan itu akan menolak operasi yang sebenarnya sah, atau
     * loloskan yang seharusnya ditolak.
     */
    public static function aktifUntuk(Pengguna $pengguna, ?int $outletId): bool
    {
        if ($outletId === null) {
            return false;
        }

        return DB::table('kunci_outlet')
            ->where('pengguna_id', $pengguna->id)
            ->where('outlet_id', $outletId)
            ->where('kedaluwarsa_pada', '>', now())
            ->exists();
    }

    /**
     * Outlet yang sedang dikunci; dipakai untuk menentukan outlet mana yang
     * harus dibuka lagi.
     */
    public static function outletPerluDibuka(Pengguna $pengguna): ?int
    {
        return self::outletAktif($pengguna)?->id;
    }
}
