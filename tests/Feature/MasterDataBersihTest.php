<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Data master yang tayang ke publik harus benar-benar milik pemilik.
 *
 * Halaman depan `/` dibaca pelanggan, jadi satu baris yang tertinggal dari tes
 * langsung terlihat orang. Yang paling berbahaya adalah alamat dan telepon
 * outlet: `WebAdminTest` pernah menulis "Alamat Update Testing" ke outlet, dan
 * karena hanya kolom PIN yang dipulihkan, alamat itu bertahan di database —
 * beserta tampil di halaman depan.
 *
 * Tes di sini membandingkan isi master saat ini dengan yang ditulis di seeder.
 * Kalau keduanya berbeda, berarti ada yang menulisi data master dan tidak
 * membersihkannya.
 */
class MasterDataBersihTest extends TestCase
{
    /** Nilai yang harus ada di database, disalin dari DatabaseSeeder. */
    private const HARUS = [
        'outlet' => [
            'KB1' => ['nama' => 'Kebab Bang Amir - Rungkut', 'no_telepon' => '081234567890'],
            'KB2' => ['nama' => 'Kebab Bang Amir - Merr', 'no_telepon' => '081234567891'],
        ],
        'shift' => ['Malam', 'Pagi'],
        'kategori_produk' => ['Kebab', 'Burger', 'Roti Maryam', 'Camilan', 'Minuman', 'Paket'],
        'pengguna' => ['owner', 'admin', 'kasir1', 'kasir2'],
        'karyawan' => ['Budi Santoso', 'Ani Wijaya', 'Citra Lestari'],
    ];

    public function test_nama_dan_telepon_outlet_tidak_berubah(): void
    {
        foreach (self::HARUS['outlet'] as $kode => $harapan) {
            $outlet = DB::table('outlet')->where('kode', $kode)->first();

            $this->assertNotNull($outlet, "Outlet {$kode} tidak ada.");
            $this->assertSame($harapan['nama'], $outlet->nama, "Nama outlet {$kode} berubah.");
            $this->assertSame(
                $harapan['no_telepon'],
                $outlet->no_telepon,
                "Telepon outlet {$kode} berubah — ini yang tayang di halaman depan."
            );
        }
    }

    public function test_alamat_outlet_bukan_kata_pengujian(): void
    {
        // Alamat tidak dicocokkan persis dengan seeder karena pemilik boleh
        // mengubahnya lewat Pengaturan. Yang dijaga: tidak ada sisa dari tes.
        $jejakUji = DB::table('outlet')
            ->where(function ($q) {
                $q->where('alamat', 'like', '%testing%')
                    ->orWhere('alamat', 'like', '%uji%')
                    ->orWhere('nama', 'like', '%uji%');
            })
            ->count();

        $this->assertSame(0, $jejakUji, 'Ada outlet dengan alamat atau nama pengujian yang tertinggal.');
    }

    public function test_kategori_produk_tidak_ada_yang_ditambahkan_tes(): void
    {
        $daftar = DB::table('kategori_produk')->orderBy('nama')->pluck('nama')->all();

        sort($daftar);
        $harapan = self::HARUS['kategori_produk'];
        sort($harapan);

        $this->assertSame($harapan, $daftar, 'Kategori produk berbeda dari seeder — ada baris yang bocor.');
    }

    public function test_akun_dan_karyawan_tidak_ada_yang_ditambahkan_tes(): void
    {
        $pengguna = DB::table('pengguna')->orderBy('username')->pluck('username')->all();
        sort($pengguna);
        $harapan = self::HARUS['pengguna'];
        sort($harapan);

        $this->assertSame($harapan, $pengguna, 'Akun berbeda dari seeder — ada baris yang bocor.');

        $karyawan = DB::table('karyawan')->orderBy('nama')->pluck('nama')->all();
        sort($karyawan);
        $harapanKaryawan = self::HARUS['karyawan'];
        sort($harapanKaryawan);

        $this->assertSame($harapanKaryawan, $karyawan, 'Karyawan berbeda dari seeder — ada baris yang bocor.');
    }

    public function test_shift_hanya_ada_pagi_dan_malam(): void
    {
        $daftar = DB::table('shift')->orderBy('nama')->distinct()->pluck('nama')->all();
        sort($daftar);

        $this->assertSame(self::HARUS['shift'], $daftar, 'Shift berbeda dari seeder.');
    }

    public function test_produk_dan_bahan_tidak_menempol_angka_ngawur(): void
    {
        // Produk dan bahan boleh bertambah kalau memang diuji, tapi tidak boleh
        // menyisakan harga jual atau HPP negatif — itu langsung merusak laporan.
        $hargaNegatif = DB::table('produk')->where('harga_jual', '<', 0)->count();
        $this->assertSame(0, $hargaNegatif, 'Ada produk dengan harga jual negatif.');

        $hppNegatif = DB::table('bahan')->where('harga_beli_terakhir', '<', 0)->count();
        $this->assertSame(0, $hppNegatif, 'Ada bahan dengan HPP negatif.');
    }

    public function test_stok_bahan_selalu_cocok_dengan_buku_mutasi(): void
    {
        // Ini yang paling penting untuk integritas laporan. HPP dihitung dari
        // mutasi, jadi kalau stok_bahan dan mutasi berbeda, laba ikut bohong.
        foreach (DB::table('stok_bahan')->get() as $baris) {
            $mutasi = DB::table('mutasi_stok')
                ->where('outlet_id', $baris->outlet_id)
                ->where('bahan_id', $baris->bahan_id)
                ->orderByDesc('id')
                ->value('saldo_setelah');

            $harus = $mutasi === null ? 0.0 : (float) $mutasi;

            $this->assertEqualsWithDelta(
                $harus,
                (float) $baris->jumlah,
                0.001,
                "Stok bahan {$baris->bahan_id} di outlet {$baris->outlet_id} tidak cocok dengan buku mutasi."
            );
        }
    }

    public function test_tidak_ada_stok_bahan_negatif(): void
    {
        $negatif = DB::table('stok_bahan')->where('jumlah', '<', 0)->get();

        $this->assertCount(
            0,
            $negatif,
            'Stok bahan negatif: ' . $negatif->map(fn ($b) => "outlet {$b->outlet_id} bahan {$b->bahan_id} = {$b->jumlah}")->implode(', ')
        );
    }
}
