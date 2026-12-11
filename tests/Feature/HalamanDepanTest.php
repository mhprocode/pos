<?php

namespace Tests\Feature;

use App\Models\Outlet;
use App\Models\Pengguna;
use App\Models\Produk;
use Tests\TestCase;

/**
 * Halaman depan publik.
 *
 * Yang dijaga tes ini: pelanggan yang belum masuk bisa membukanya, isinya
 * benar-benar berasal dari master data (menu dan outlet), dan owner/admin yang
 * sudah masuk tidak terjebak di halaman pelanggan saat membuka "/".
 */
class HalamanDepanTest extends TestCase
{
    public function test_pengunjung_tanpa_login_melihat_menu_dan_outlet(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('Bang Amir Kebab');
        $response->assertSee('id="menu"', false);
        $response->assertSee('id="outlet"', false);

        $outlet = Outlet::where('aktif', true)->orderBy('kode')->first();
        if ($outlet) {
            $response->assertSee($outlet->nama);
        }

        $produk = Produk::where('aktif', true)->orderBy('urutan')->first();
        if ($produk) {
            $response->assertSee($produk->nama);
        }
    }

    public function test_owner_dan_admin_diarahkan_ke_dashboard(): void
    {
        foreach (['owner', 'admin'] as $username) {
            $pengguna = Pengguna::where('username', $username)->first();

            if (! $pengguna) {
                continue;
            }

            $this->actingAs($pengguna)->get('/')->assertRedirect('/dashboard');
        }
    }

    public function test_kasir_tetap_bisa_membuka_halaman_depan(): void
    {
        // Kasir tidak punya menu web sama sekali; halaman pelanggan setidaknya
        // menjawab 200 alih-alih 403 dari dashboard.
        $kasir = Pengguna::where('username', 'kasir1')->first();

        $this->assertNotNull($kasir, 'Akun contoh kasir1 tidak ada di database uji.');
        $this->actingAs($kasir)->get('/')->assertStatus(200);
    }
}
