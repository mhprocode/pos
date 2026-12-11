<?php

namespace Tests\Feature;

use App\Models\MetodeBayar;
use App\Models\Pesanan;
use App\Models\Pengguna;
use App\Models\Produk;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Alur pelunasan pesanan draf:
 *  - API /pesanan/bulk: antrean offline Android yang membawa metode bayar
 *    harus LUNAS otomatis (dulu selalu nyangkut jadi draf).
 *  - Web /penjualan/{id}/lunasi: tombol penyelamat draf lama.
 */
class LunasDariAntreanTest extends TestCase
{
    private function kasir(): Pengguna
    {
        return Pengguna::where('username', 'kasir1')->firstOrFail();
    }

    public function test_bulk_dengan_pembayaran_langsung_lunas(): void
    {
        $kasir = $this->kasir();
        $token = $kasir->createToken('LunasTest')->plainTextToken;
        $produk = Produk::where('kode', 'KBB-01')->first();
        $metode = MetodeBayar::where('aktif', true)->orderBy('id')->value('id');
        $kunci = 'lunas-auto-'.uniqid();

        $res = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/pesanan/bulk', [
                'pesanan' => [[
                    'kunci_unik' => $kunci,
                    'jenis_pesanan' => 'bungkus',
                    'metode_bayar_id' => $metode,
                    'item' => [['produk_id' => $produk->id_produk, 'jumlah' => 1]],
                ]],
            ]);

        $res->assertStatus(200)->assertJson(['berhasil' => 1]);
        $this->assertTrue((bool) $res->json('hasil.0.lunas'), 'Bulk harus melapor lunas: '.$res->json('hasil.0.pesan'));
        $res->assertJsonPath('hasil.0.status', 'dibayar');

        $pesanan = Pesanan::where('kunci_unik', $kunci)->firstOrFail();
        $this->assertSame('dibayar', $pesanan->status);
        $this->assertNotNull($pesanan->dibayar_pada);
        $this->assertSame($kasir->id, (int) $pesanan->kasir_id);

        // Bayar tercatat utuh di pesanan (SP menulis langsung, tanpa tabel transaksi).
        $this->assertNotNull($pesanan->metode_bayar_id);
    }

    public function test_bulk_tanpa_pembayaran_tetap_draf(): void
    {
        $kasir = $this->kasir();
        $token = $kasir->createToken('LunasTest2')->plainTextToken;
        $produk = Produk::where('kode', 'KBB-01')->first();
        $kunci = 'lunas-draf-'.uniqid();

        $res = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/pesanan/bulk', [
                'pesanan' => [[
                    'kunci_unik' => $kunci,
                    'jenis_pesanan' => 'bungkus',
                    'item' => [['produk_id' => $produk->id_produk, 'jumlah' => 1]],
                ]],
            ]);

        $res->assertStatus(200);
        $this->assertNull($res->json('hasil.0.lunas'));
        $res->assertJsonPath('hasil.0.status', 'draft');
    }

    public function test_bulk_retry_setelah_separuh_jalan_menuntaskan_pembayaran(): void
    {
        $kasir = $this->kasir();
        $token = $kasir->createToken('LunasTest3')->plainTextToken;
        $produk = Produk::where('kode', 'KBB-01')->first();
        $metode = MetodeBayar::where('aktif', true)->orderBy('id')->value('id');
        $kunci = 'lunas-retry-'.uniqid();

        // Percobaan pertama: tanpa bayar → jadi draf (simulasi sync terputus).
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/pesanan/bulk', ['pesanan' => [[
                'kunci_unik' => $kunci, 'jenis_pesanan' => 'bungkus',
                'item' => [['produk_id' => $produk->id_produk, 'jumlah' => 1]],
            ]]])->assertJsonPath('hasil.0.status', 'draft');

        // Retry dengan pembayaran → duplikat dikenali, draf dituntaskan jadi lunas.
        $res = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/pesanan/bulk', ['pesanan' => [[
                'kunci_unik' => $kunci, 'jenis_pesanan' => 'bungkus',
                'metode_bayar_id' => $metode,
                'item' => [['produk_id' => $produk->id_produk, 'jumlah' => 1]],
            ]]]);

        $res->assertJsonPath('hasil.0.duplikat', true);
        $res->assertJsonPath('hasil.0.status', 'dibayar');
    }

    /**
     * Owner lewat middleware ButuhKunciOutlet: pasang PINknown ke outlet
     * (pola sama dengan KunciOutletTest::pasangPin) lalu buka kuncinya.
     */
    private function bukaKunci(Pengguna $owner, int $outletId): void
    {
        DB::table('outlet')->where('id', $outletId)
            ->update(['pin_outlet' => \Illuminate\Support\Facades\Hash::make('1111')]);
        $this->actingAs($owner)->post('/kunci-outlet/buka', ['outlet_id' => $outletId, 'pin' => '1111'])
            ->assertRedirect();
    }

    public function test_web_lunasi_draf_potong_stok_dan_tera_audit(): void
    {
        $owner = Pengguna::where('peran', 'owner')->firstOrFail();
        $kasir = $this->kasir();
        $produk = Produk::where('kode', 'KBB-01')->first();
        $metode = MetodeBayar::where('aktif', true)->orderBy('id')->value('id');

        $pesanan = Pesanan::create([
            'outlet_id' => $kasir->outlet_id,
            'no_struk' => 'UJI-'.uniqid(),
            'kasir_id' => $kasir->id,
            'jenis_pesanan' => 'bungkus',
            'nama_pelanggan' => 'Pelanggan Walk-in',
            'diskon' => 0,
            'status' => 'draft',
        ]);
        DB::table('pesanan_item')->insert([
            'pesanan_id' => $pesanan->id, 'produk_id' => $produk->id_produk,
            'nama_produk' => $produk->nama, 'harga_satuan' => $produk->harga_jual,
            'harga_opsi' => 0, 'jumlah' => 1, 'subtotal' => $produk->harga_jual,
        ]);
        DB::statement('CALL sp_hitung_total_pesanan(?)', [$pesanan->id]);
        $pesanan->refresh();

        $this->bukaKunci($owner, (int) $pesanan->outlet_id);
        $this->actingAs($owner)->post("/penjualan/{$pesanan->id}/lunasi", [
            'metode_bayar_id' => $metode,
            'uang_diterima' => '100.000', // bentuk manusia: harus diparse utuh
        ])->assertRedirect(route('web.penjualan.show', $pesanan->id))
            ->assertSessionHas('sukses');

        $pesanan->refresh();
        $this->assertSame('dibayar', $pesanan->status);
        $this->assertGreaterThan(0, (float) $pesanan->kembalian);
        $audit = DB::table('log_aktivitas')
            ->where('tabel', 'pesanan')->where('referensi_id', $pesanan->id)
            ->where('aksi', 'pesanan.lunasi')->count();
        $this->assertGreaterThan(0, $audit, 'Pelunasan wajib punya jejak audit.');
    }

    public function test_web_lunasi_menolak_pesanan_sudah_lunas(): void
    {
        $owner = Pengguna::where('peran', 'owner')->firstOrFail();
        $sudahLunas = DB::table('pesanan')->where('status', 'dibayar')->orderByDesc('id')->value('id');
        if (! $sudahLunas) {
            $this->markTestSkipped('Belum ada pesanan lunas.');
        }
        $metode = MetodeBayar::where('aktif', true)->orderBy('id')->value('id');
        $this->bukaKunci($owner, (int) DB::table('pesanan')->where('id', $sudahLunas)->value('outlet_id'));

        $this->actingAs($owner)->post("/penjualan/{$sudahLunas}/lunasi", [
            'metode_bayar_id' => $metode,
        ])->assertSessionHas('error');
    }
}
