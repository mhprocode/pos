<?php

namespace Tests\Feature;

use App\Models\Outlet;
use App\Models\Pengguna;
use App\Models\Produk;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Halaman depan publik di "/".
 *
 * Halaman ini dibaca pelanggan, bukan staf, jadi empat hal dijaga:
 * 1. Harus benar-benar terbuka (200) tanpa login.
 * 2. Isinya hanya master — tidak boleh membocorkan data transaksi.
 * 3. Tidak boleh menampilkan data karangan (placeholder, contoh, testimoni
 *    palsu), karena halaman depan adalah hal pertama yang dilihat pemilik.
 * 4. Janji halaman depan harus ditepati: kalau halaman menulis "jam buka",
 *    jam bukanya harus benar-benar tampil.
 */
class BerandaPublikTest extends TestCase
{
    public function test_halaman_depan_terbuka_tanpa_login(): void
    {
        $this->get('/')
            ->assertStatus(200)
            ->assertSee('<html lang="id"', false);
    }

    public function test_halaman_depan_menampilkan_menu_harga_dan_outlet(): void
    {
        $produk = Produk::where('aktif', true)->firstOrFail();
        $outlet = Outlet::where('aktif', true)->firstOrFail();

        $this->get('/')
            ->assertStatus(200)
            ->assertSee($produk->nama)
            ->assertSee($outlet->nama);
    }

    public function test_halaman_depan_menampilkan_jam_buka(): void
    {
        // Halaman depan menjanjikan jam buka di deskripsi dan tombolnya. Kalau
        // outlet_time kosong, janjinya violated dan pelanggan datang ke toko
        // yang sebenarnya tutup.
        $outlet = Outlet::where('aktif', true)
            ->whereHas('outletTimes', fn ($q) => $q->where('status', true))
            ->first();

        if (! $outlet) {
            $this->markTestSkipped('Belum ada jam buka yang diaktifkan untuk outlet mana pun.');
        }

        $html = $this->get('/')->assertStatus(200)->getContent();

        $jam = $outlet->outletTimes()->where('status', true)->first();

        $this->assertStringContainsString(
            substr($jam->waktu_buka, 0, 5),
            $html,
            'Jam buka outlet tidak muncul di halaman depan.'
        );
    }

    public function test_halaman_depan_tidak_membocorkan_data_transaksi(): void
    {
        // Struk dan pesanan hanya boleh dibaca setelah login. Halaman depan
        // harus tetap jalan walau tabel pesanan berisi data.
        $pesananId = DB::table('pesanan')->insertGetId([
            'outlet_id' => Outlet::first()->id,
            'no_struk' => 'RENDER-UJI-001',
            'kasir_id' => Pengguna::where('username', 'kasir1')->value('id'),
            'waktu' => now(),
            'jenis_pesanan' => 'bungkus',
            'nama_pelanggan' => 'PelangganRahasiaUji',
            'total' => 15000,
            'status' => 'dibayar',
        ]);

        $html = $this->get('/')->assertStatus(200)->getContent();

        $this->assertStringNotContainsString('PelangganRahasiaUji', $html);
        $this->assertStringNotContainsString('RENDER-UJI-001', $html);

        DB::table('pesanan')->where('id', $pesananId)->delete();
    }

    public function test_halaman_depan_tidak_menampilkan_data_karang(): void
    {
        $html = $this->get('/')->assertStatus(200)->getContent();

        foreach (['lorem', 'ipsum', 'placeholder', 'contoh produk'] as $tiruan) {
            $this->assertStringNotContainsStringIgnoringCase($tiruan, $html);
        }
    }

    public function test_owner_yang_sudah_login_diarahkan_ke_dashboard(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();

        $this->actingAs($owner)->get('/')->assertRedirect(route('web.dashboard'));
    }
}
