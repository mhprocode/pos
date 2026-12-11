<?php

namespace Tests\Feature;

use App\Models\Bahan;
use App\Models\MetodeBayar;
use App\Models\Outlet;
use App\Models\Pengguna;
use App\Models\Produk;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

class ApiPosTest extends TestCase
{
    // API ini tidak melewati gerbang PIN web (kasir tidak memegang kunci
    // outlet), tapi tetap menguras stok nyata saat menjual — jadi snapshot dan
    // pemulihan stok tetap wajib.
    use BukaKunciOutlet {
        simpanStok as protected simpanStokApi;
        pulihkanStok as protected pulihkanStokApi;
    }

    protected Pengguna $kasir;
    protected Outlet $outlet;
    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->simpanStokApi();
        $this->tandaiBatasPesanan();

        $this->kasir = Pengguna::where('username', 'kasir1')->first();
        $this->outlet = Outlet::where('kode', 'KB1')->first();
        $this->token = $this->kasir->createToken('TestDevice')->plainTextToken;
    }

    protected function tearDown(): void
    {
        $this->pulihkanStokApi();
        $this->bersihkanPesananUji();

        parent::tearDown();
    }

    public function test_kasir_dapat_login_dan_menerima_token(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'username' => 'kasir1',
            'password' => 'password123',
            'nama_perangkat' => 'Device Test',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'token',
                'pengguna' => [
                    'id',
                    'username',
                    'peran',
                    'outlet_id',
                    'outlet' => [
                        'id',
                        'kode',
                        'nama',
                    ],
                ],
            ]);
    }

    public function test_login_gagal_jika_password_salah(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'username' => 'kasir1',
            'password' => 'password_salah',
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'pesan' => 'Username atau password salah',
                'kode' => 'kredensial_salah',
            ]);
    }

    public function test_kasir_dapat_melihat_daftar_produk_dan_stok(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->getJson('/api/v1/produk');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'diperbarui',
                'kategori',
                'produk' => [
                    '*' => [
                        'id',
                        'kode',
                        'nama',
                        'harga',
                        'stok',
                        'status_stok',
                        'grup_opsi',
                        'bahan_opsional',
                    ],
                ],
            ]);
    }

    public function test_alur_lengkap_pos_buat_pesanan_dan_bayar(): void
    {
        $produk = Produk::where('kode', 'KBB-01')->first();
        $metodeTunai = MetodeBayar::where('jenis', 'tunai')->first();

        // 1. Buat pesanan draft
        $orderResponse = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->postJson('/api/v1/pesanan', [
                'kunci_unik' => 'test-' . uniqid(),
                'jenis_pesanan' => 'bungkus',
                'nama_pelanggan' => 'Pelanggan Uji',
                'no_telepon_pelanggan' => '081234567899',
                'catatan' => 'Pesanan Uji Otomatis',
                'item' => [
                    [
                        'produk_id' => $produk->id_produk,
                        'jumlah' => 2,
                        'catatan' => 'Pedas sedang',
                    ],
                ],
            ]);

        $orderResponse->assertStatus(201)
            ->assertJsonStructure([
                'pesanan_id',
                'no_struk',
                'status',
                'subtotal',
                'total',
            ]);

        $pesananId = $orderResponse->json('pesanan_id');
        $total = $orderResponse->json('total');

        // Pastikan total sesuai 2 x 15000 = 30000
        $this->assertEquals(30000, $total);

        // 2. Bayar pesanan dengan uang pas / lebih
        $uangDiterima = 50000;
        $payResponse = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->postJson("/api/v1/pesanan/{$pesananId}/bayar", [
                'metode_bayar_id' => $metodeTunai->id,
                'uang_diterima' => $uangDiterima,
            ]);

        $payResponse->assertStatus(200)
            ->assertJson([
                'status' => 'dibayar',
                'total' => 30000,
                'uang_diterima' => 50000,
                'kembalian' => 20000,
            ]);

        // 3. Ambil data struk
        $strukResponse = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->getJson("/api/v1/pesanan/{$pesananId}/struk");

        $strukResponse->assertStatus(200)
            ->assertJsonStructure([
                'struk' => [
                    'pesanan_id',
                    'no_struk',
                    'outlet',
                    'kasir',
                    'total',
                    'kembalian',
                ],
                'items' => [
                    '*' => [
                        'nama_produk',
                        'jumlah',
                        'harga',
                        'subtotal',
                    ],
                ],
            ]);
    }

    public function test_pembayaran_kurang_ditolak_dengan_pesan_ramah(): void
    {
        $produk = Produk::where('kode', 'KBB-01')->first();
        $metodeTunai = MetodeBayar::where('jenis', 'tunai')->first();

        $orderResponse = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->postJson('/api/v1/pesanan', [
                'kunci_unik' => 'test-' . uniqid(),
                'jenis_pesanan' => 'makan_di_tempat',
                'nama_pelanggan' => 'Uji Kurang',
                'item' => [
                    [
                        'produk_id' => $produk->id_produk,
                        'jumlah' => 1,
                    ],
                ],
            ]);

        $pesananId = $orderResponse->json('pesanan_id');

        // Bayar kurang: harga 15.000, bayar 10.000
        $payResponse = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->postJson("/api/v1/pesanan/{$pesananId}/bayar", [
                'metode_bayar_id' => $metodeTunai->id,
                'uang_diterima' => 10000,
            ]);

        $payResponse->assertStatus(422)
            ->assertJson([
                'kode' => 'uang_kurang',
            ]);
    }

    /**
     * Aplikasi Android butuh batas stok per jenis pesanan. Tanpa dua kolom ini
     * kasir bisa memilih jumlah yang ditolak server (stok cukup untuk bungkus,
     * tidak untuk makan di tempat) dan pembayaran gagal di kasir.
     */
    public function test_daftar_produk_menyertakan_batas_stok_per_jenis_pesanan(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->getJson('/api/v1/produk');

        $response->assertStatus(200)->assertJsonStructure([
            'produk' => [
                '*' => [
                    'id',
                    'sisa_makan_di_tempat',
                    'sisa_bungkus',
                ],
            ],
        ]);

        // NIL berarti "tanpa batas" di v_stok_produk; nilainya harus diteruskan
        // apa adanya, bukan diubah jadi 0 (0 berarti produketan habis).
        $produk = collect($response->json('produk'))->firstWhere('id', Produk::where('kode', 'KBB-01')->first()->id_produk);
        $this->assertNotNull($produk);
        $this->assertTrue(
            $produk['sisa_makan_di_tempat'] === null || $produk['sisa_makan_di_tempat'] >= 0,
            'sisa_makan_di_tempat harus null atau angka non-negatif.'
        );
        $this->assertTrue(
            $produk['sisa_bungkus'] === null || $produk['sisa_bungkus'] >= 0,
            'sisa_bungkus harus null atau angka non-negatif.'
        );
    }

    /** Draf bisa di"Lanjutkan" dari Android, jadi struk harus menyebut asal item. */
    public function test_struk_item_menyertakan_id_asal_untuk_melanjutkan_draf(): void
    {
        $produk = Produk::where('kode', 'KBB-01')->first();

        $orderResponse = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->postJson('/api/v1/pesanan', [
                'kunci_unik' => 'test-' . uniqid(),
                'jenis_pesanan' => 'bungkus',
                'item' => [[
                    'produk_id' => $produk->id_produk,
                    'jumlah' => 1,
                    'opsi_ids' => DB::table('opsi_produk')->limit(1)->pluck('id')->all(),
                    'tanpa_bahan_ids' => DB::table('bahan')->limit(1)->pluck('id_bahan')->all(),
                ]],
            ]);
        $pesananId = $orderResponse->json('pesanan_id');

        $item = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->getJson("/api/v1/pesanan/{$pesananId}/struk")
            ->assertStatus(200)->json('items.0');

        $this->assertSame($produk->id_produk, (int) $item['produk_id']);
        $this->assertNotEmpty($item['opsi_ids']);
        $this->assertNotEmpty($item['tanpa_ids']);
    }

    /** Chip "Terlaris" di POS (PRD 11.2) memakai view v_produk_terlaris. */
    public function test_daftar_produk_menyertakan_daftar_terlaris(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->getJson('/api/v1/produk');

        $response->assertStatus(200)->assertJsonStructure(['terlaris']);

        $terlaris = $response->json('terlaris');
        $this->assertIsArray($terlaris);
        // Tidak boleh lebih dari yang dipesan POS, dan harus produk yang ada.
        $this->assertLessThanOrEqual(6, count($terlaris));
        $idsProduk = DB::table('produk')->pluck('id_produk')->map(fn ($i) => (int) $i)->all();
        foreach ($terlaris as $id) {
            $this->assertContains((int) $id, $idsProduk);
        }
    }

    /** Draf yang ditinggalkan kasir harus hilang, bukan jadi baris sia-sia. */
    public function test_draf_yang_dibuang_tidak_meninggalkan_baris(): void
    {
        $produk = Produk::where('kode', 'KBB-01')->first();

        $orderResponse = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->postJson('/api/v1/pesanan', [
                'kunci_unik' => 'test-' . uniqid(),
                'jenis_pesanan' => 'bungkus',
                'item' => [['produk_id' => $produk->id_produk, 'jumlah' => 1]],
            ]);
        $pesananId = $orderResponse->json('pesanan_id');

        $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->deleteJson("/api/v1/pesanan/{$pesananId}")
            ->assertStatus(200);

        $this->assertDatabaseMissing('pesanan', ['id' => $pesananId]);
        $this->assertSame(0, DB::table('pesanan_item')->where('pesanan_id', $pesananId)->count());
    }

    /** Pesanan yang sudah dibayar tidak boleh dihapus lewat endpoint draf. */
    public function test_pesanan_dibayar_tidak_bisa_dibuang(): void
    {
        $produk = Produk::where('kode', 'KBB-01')->first();
        $metodeTunai = MetodeBayar::where('jenis', 'tunai')->first();

        $pesananId = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->postJson('/api/v1/pesanan', [
                'kunci_unik' => 'test-' . uniqid(),
                'jenis_pesanan' => 'bungkus',
                'item' => [['produk_id' => $produk->id_produk, 'jumlah' => 1]],
            ])->json('pesanan_id');

        $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->postJson("/api/v1/pesanan/{$pesananId}/bayar", [
                'metode_bayar_id' => $metodeTunai->id,
                'uang_diterima' => 15000,
            ])->assertStatus(200);

        $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->deleteJson("/api/v1/pesanan/{$pesananId}")
            ->assertStatus(422);

        $this->assertDatabaseHas('pesanan', ['id' => $pesananId, 'status' => 'dibayar']);
    }
}
