<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Kebersihan database di antara tes.
 *
 * Tes-tes ini tidak menguji fitur apa pun — tujuannya menjaga `TestCase`
 * sendiri. Yang diuji di sini adalah hal yang paling mahal kalau sampai rusak:
 * satu tes yang meninggalkan PIN terpasang membuat seluruh tes berikutnya kena
 * gerbang 423 dan suite gagal beruntun dengan gejala yang terlihat seperti bug
 * aplikasi, bukan seperti test pollution.
 */
class IsolasiTesTest extends TestCase
{
    public function test_pin_yang_dipasang_tes_ini_dikembalikan_setelah_tes(): void
    {
        $outlet = DB::table('outlet')->orderBy('id')->first();

        $this->assertNull(
            $outlet->pin_outlet,
            'Syarat: tes ini hanya bermakna kalau outlet memang belum ber-PIN.'
        );

        DB::table('outlet')->where('id', $outlet->id)->update([
            'pin_outlet' => 'pin-palsu-untuk-tes',
            'pin_ditetapkan_pada' => now(),
        ]);

        $this->assertNotNull(DB::table('outlet')->where('id', $outlet->id)->value('pin_outlet'));
    }

    public function test_tes_berikutnya_melihat_outlet_tanpa_pin(): void
    {
        // Berdiri tegak di atas tes sebelumnya: kalau `kembalikanNilaiMaster()`
        // tidak bekerja, tes ini yang akan menanggung akibatnya (dan suite
        // akan gagal di 423, bukan di assertion yang benar).
        $outlet = DB::table('outlet')->orderBy('id')->first();

        $this->assertNull(
            $outlet->pin_outlet,
            'PIN dari tes sebelumnya tidak dikembalikan oleh TestCase::tearDown.'
        );
    }

    public function test_baris_yang_dibuat_tes_ini_dibuang(): void
    {
        $id = DB::table('kategori_produk')->insertGetId([
            'nama' => 'Kategori Uji Isolasi',
            'aktif' => true,
        ]);

        $this->assertNotNull(DB::table('kategori_produk')->where('id', $id)->first());
    }

    public function test_tes_berikutnya_tidak_melihat_kategori_uji(): void
    {
        $this->assertSame(
            0,
            DB::table('kategori_produk')->where('nama', 'Kategori Uji Isolasi')->count(),
            'Baris dari tes sebelumnya tidak dibuang oleh TestCase::tearDown.'
        );
    }

    public function test_alamat_outlet_yang_tes_ubah_dikembalikan_setelah_tes(): void
    {
        // Regresi: `WebAdminTest` menulis "Alamat Update Testing" ke outlet dan
        // kolom itu tidak pernah dikembalikan, sehingga alamat testing ikut
        // tayang di halaman depan publik.
        $outlet = DB::table('outlet')->orderBy('id')->first();

        DB::table('outlet')->where('id', $outlet->id)->update([
            'alamat' => 'Alamat Uji Isolasi',
            'no_telepon' => '089988776655',
        ]);

        $this->assertSame('Alamat Uji Isolasi', DB::table('outlet')->where('id', $outlet->id)->value('alamat'));
    }

    public function test_tes_berikutnya_melihat_alamat_outlet_yang_asli(): void
    {
        $outlet = DB::table('outlet')->orderBy('id')->first();

        $this->assertNotSame(
            'Alamat Uji Isolasi',
            $outlet->alamat,
            'Alamat yang ditulis tes sebelumnya tidak dikembalikan oleh TestCase.'
        );
    }

    public function test_stok_yang_tes_ubah_dikembalikan_setelah_tes(): void
    {
        // Regresi: stok bahan pernah sampai -3450 karena tes yang gagal sebelum
        // snapshot-nya diambil. TestCase sekarang memulihkan angkanya.
        $stok = DB::table('stok_bahan')->orderBy('outlet_id')->orderBy('bahan_id')->first();

        DB::table('stok_bahan')
            ->where('outlet_id', $stok->outlet_id)
            ->where('bahan_id', $stok->bahan_id)
            ->update(['jumlah' => -3450]);

        $this->assertEqualsWithDelta(-3450.0, (float) DB::table('stok_bahan')
            ->where('outlet_id', $stok->outlet_id)
            ->where('bahan_id', $stok->bahan_id)
            ->value('jumlah'), 0.001);
    }

    public function test_tes_berikutnya_melihat_stok_yang_asli(): void
    {
        $stok = DB::table('stok_bahan')->orderBy('outlet_id')->orderBy('bahan_id')->first();

        $mutasi = DB::table('mutasi_stok')
            ->where('outlet_id', $stok->outlet_id)
            ->where('bahan_id', $stok->bahan_id)
            ->orderByDesc('id')
            ->value('saldo_setelah');
        $mutasi = $mutasi === null ? 0.0 : (float) $mutasi;

        $this->assertGreaterThanOrEqual(0, (float) $stok->jumlah, 'Stok bahan negatif tertinggal setelah tes.');
        $this->assertEqualsWithDelta(
            $mutasi,
            (float) $stok->jumlah,
            0.001,
            'Stok bahan tidak kembali sama dengan buku mutasi.'
        );
    }

    public function test_baris_master_yang_dihapus_tes_dikembalikan(): void
    {
        // `pengaturan` dipakai, bukan `shift`: shift masih dirujuk absensi
        // sehingga tidak bisa dihapus sama sekali.
        $baris = DB::table('pengaturan')->orderBy('kunci')->first();

        DB::table('pengaturan')->where('kunci', $baris->kunci)->delete();

        $this->assertSame(0, DB::table('pengaturan')->where('kunci', $baris->kunci)->count());
    }

    public function test_tes_berikutnya_melihat_pengaturan_yang_telah_dihapus(): void
    {
        $jumlah = DB::table('pengaturan')->count();

        $this->assertGreaterThan(
            0,
            $jumlah,
            'Pengaturan yang dihapus tes tidak dikembalikan oleh TestCase.'
        );
    }
}
