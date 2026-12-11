<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Produk;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

/**
 * Alur POS lengkap untuk tiap peran, lewat API — jalur yang benar-benar
 * dipakai kasir di Android.
 *
 * Tes web tidak pernah menyentuh ini: semua transaksi di WebAdminTest lewat
 * form web. Padahal API adalah tempat surface error paling tinggi (token,
 * idempotensi, outlet, pembayaran), dan kasir tidak punya akses web sama
 * sekali — jadi kalau API ini rusak, tidak ada tes lain yang menangkap.
 */
class MatriksPeranApiTest extends TestCase
{
    use BukaKunciOutlet;

    private Pengguna $kasir;

    private Pengguna $owner;

    private string $token;

    /** Id pesanan tertinggi sebelum tes — penanda baris uji. */
    private int $batasPesanan = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->kasir = Pengguna::where('peran', 'kasir')->whereNotNull('karyawan_id')->firstOrFail();
        $this->owner = Pengguna::where('peran', 'owner')->firstOrFail();

        $this->token = $this->kasir->createToken('uji')->plainTextToken;
        $this->batasPesanan = (int) DB::table('pesanan')->max('id');

        $this->simpanStok();
        $this->tanpaKunci();
    }

    protected function tearDown(): void
    {
        $this->tanpaKunci();
        $this->bersihkanPesananUji();
        $this->pulihkanStok();
        $this->bersihkanKunci();
        $this->bersihkanJejakAudit();

        DB::table('personal_access_tokens')->where('name', 'uji')->delete();

        parent::tearDown();
    }

    private function denganToken(?string $token = null): static
    {
        auth()->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.($token ?? $this->token))
            ->withHeader('Accept', 'application/json');
    }

    /**
     * Beralih ke token milik pengguna lain.
     *
     * `forgetGuards()` itu wajib, bukan tambahan — dan berlaku untuk SEMUA
     * helper di kelas ini. Dalam satu method tes, container Laravel dipakai
     * ulang antar permintaan sehingga objek guard auth masih menyimpan
     * pengguna dari permintaan sebelumnya. Tanpa itu, permintaan kedua yang
     * memakai token kasir masih diaudit sebagai owner: pesanan untuk outlet 2
     * tersimpan di outlet 1, dan endpoint yang harus 403 membalas 422.
     */
    private function sebagaiPengguna(Pengguna $pengguna): static
    {
        auth()->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$pengguna->createToken('uji')->plainTextToken)
            ->withHeader('Accept', 'application/json');
    }

    private function shiftKasir(): ?object
    {
        return DB::table('shift')
            ->where('outlet_id', $this->kasir->outlet_id)
            ->where('aktif', 1)
            ->orderBy('id')
            ->first();
    }

    /**
     * Produk aktif yang masih bisa dijual di outlet kasir.
     *
     * Jumlah porsi TIDAK disimpan per produk: `produk_outlet.tersedia` hanya
     * bendera 0/1, sedangkan sisa sebenarnya dihitung `v_stok_produk.sisa_porsi`
     * dari stok bahan lewat resep. Mengambil dari view itu, bukan dari
     * `produk_outlet` — membandingkan `tersedia > 5` selalu salah.
     */
    private function produkSiapJual(): Produk
    {
        $produkId = DB::table('v_stok_produk')
            ->where('outlet_id', $this->kasir->outlet_id)
            ->where('bisa_dijual', 1)
            ->where('sisa_porsi', '>', 5)
            ->orderByDesc('sisa_porsi')
            ->value('produk_id');

        $produk = $produkId === null ? null : Produk::find($produkId);

        if (! $produk) {
            $this->markTestSkipped('Tidak ada produk aktif dengan stok cukup.');
        }

        return $produk;
    }

    private function metodeTunai(): int
    {
        $id = DB::table('metode_bayar')->where('jenis', 'tunai')->value('id');

        if ($id === null) {
            $this->markTestSkipped('Tidak ada metode pembayaran tunai.');
        }

        return (int) $id;
    }

    private function outletLain(): ?int
    {
        $id = DB::table('outlet')->where('id', '!=', $this->kasir->outlet_id)->value('id');

        return $id === null ? null : (int) $id;
    }

    // ---------- Endpoint yang harus terbuka untuk kasir ----------

    public function test_kasir_bisa_membaca_seluruh_endpoint_pos(): void
    {
        $endpoint = [
            '/api/v1/me',
            '/api/v1/produk',
            '/api/v1/metode-bayar',
            '/api/v1/member/search',
            '/api/v1/absensi/hari-ini',
            '/api/v1/dashboard/ringkasan',
            '/api/v1/pesanan',
            '/api/v1/kas-shift/status',
            '/api/v1/stok-shift/aktif',
        ];

        foreach ($endpoint as $url) {
            $this->denganToken()
                ->getJson($url)
                ->assertOk("kasir harusnya boleh membaca {$url}");
        }
    }

    public function test_tanpa_token_ditolak(): void
    {
        $this->getJson('/api/v1/produk')->assertUnauthorized();
        $this->getJson('/api/v1/pesanan')->assertUnauthorized();
    }

    public function test_token_tidak_valid_ditolak(): void
    {
        $this->denganToken('token-palsu-ngawur')
            ->getJson('/api/v1/produk')
            ->assertUnauthorized();
    }

    /** Modul owner tidak punya endpoint API sama sekali. */
    public function test_kasir_tidak_bisa_membuka_modul_owner_lewat_api(): void
    {
        $this->denganToken()->getJson('/api/v1/pengguna')->assertNotFound();
        $this->denganToken()->getJson('/api/v1/laporan')->assertNotFound();
    }

    /**
     * Endpoint promo MENGCEK kode, bukan mendaftar promo.
     *
     * Android mengirim `?kode=` (ApiService.cekPromo). Tanpa kode, kode kosong
     * tidak akan cocok dengan satu pun baris promo dan jawabannya 404.
     */
    public function test_cek_promo_tanpa_kode_ditolak(): void
    {
        $this->denganToken()->getJson('/api/v1/promo')
            ->assertNotFound()
            ->assertJson(['pesan' => 'Promo tidak valid.']);

        $this->denganToken()->getJson('/api/v1/promo?kode=PASTI-TIDAK-ADA')
            ->assertNotFound();
    }

    // ---------- Alur transaksi nyata ----------

    public function test_kasir_bisa_membuat_dan_membayar_pesanan(): void
    {
        $produk = $this->produkSiapJual();

        $draf = $this->denganToken()->postJson('/api/v1/pesanan', [
            'jenis_pesanan' => 'makan_di_tempat',
            'shift_id' => $this->shiftKasir()?->id,
            'item' => [
                ['produk_id' => $produk->id_produk, 'jumlah' => 1],
            ],
        ]);

        $draf->assertCreated();
        $pesananId = (int) $draf->json('pesanan_id');

        $this->assertGreaterThan(0, $pesananId);
        $this->assertDatabaseHas('pesanan', [
            'id' => $pesananId,
            'status' => 'draft',
            'outlet_id' => (int) $this->kasir->outlet_id,
        ]);

        $bayar = $this->denganToken()->postJson("/api/v1/pesanan/{$pesananId}/bayar", [
            'metode_bayar_id' => $this->metodeTunai(),
            'uang_diterima' => 100000,
        ]);

        $bayar->assertOk();
        $this->assertDatabaseHas('pesanan', ['id' => $pesananId, 'status' => 'dibayar']);
    }

    /** Kunci idempotensi: pengiriman ulang tidak boleh membuat pesanan kedua. */
    public function test_kunci_unik_mencegah_pesanan_ganda(): void
    {
        $produk = $this->produkSiapJual();

        // Panjang maksimum kolom kunci_unik = 36 karakter.
        $kunciUnik = substr('uji-'.uniqid('', true), 0, 36);

        $payload = [
            'kunci_unik' => $kunciUnik,
            'jenis_pesanan' => 'makan_di_tempat',
            'shift_id' => $this->shiftKasir()?->id,
            'item' => [['produk_id' => $produk->id_produk, 'jumlah' => 1]],
        ];

        $pertama = $this->denganToken()->postJson('/api/v1/pesanan', $payload);
        $pertama->assertCreated();

        $kedua = $this->denganToken()->postJson('/api/v1/pesanan', $payload);
        $kedua->assertOk();

        $this->assertSame(
            (int) $pertama->json('pesanan_id'),
            (int) $kedua->json('pesanan_id'),
            'Kunci unik harus mengembalikan pesanan yang sama, bukan membuat baru.',
        );

        $this->assertSame(
            1,
            DB::table('pesanan')->where('kunci_unik', $kunciUnik)->count(),
        );
    }

    /**
 * Kasir yang mengirim outlet_id milik orang lain DITOLAK, bukan dialihkan.
 *
 * Sebelumnya outlet_id diabaikan diam-diam dan pesanan tetap dibuat di outlet
 * kasir dengan HTTP 201 — kasir mengira ia menjual di outlet lain padahal
 * rekap kas outlet itu tidak pernah bertambah.
 */
public function test_kasir_ditolak_mencatat_ke_outlet_lain(): void
    {
        $produk = $this->produkSiapJual();
        $outletLain = $this->outletLain();

        if ($outletLain === null) {
            $this->markTestSkipped('Butuh minimal 2 outlet.');
        }

        $jumlahSebelum = DB::table('pesanan')->count();

        $response = $this->denganToken()->postJson('/api/v1/pesanan', [
            'outlet_id' => $outletLain,
            'jenis_pesanan' => 'makan_di_tempat',
            'shift_id' => $this->shiftKasir()?->id,
            'item' => [['produk_id' => $produk->id_produk, 'jumlah' => 1]],
        ]);

        $response->assertForbidden();

        // Penolakan tidak boleh meninggalkan pesanan sama sekali.
        $this->assertSame($jumlahSebelum, DB::table('pesanan')->count());
    }

/** Outlet miliknya sendiri tetap boleh dipakai secara eksplisit. */
public function test_kasir_boleh_menulis_ke_outlet_sendiri(): void
    {
        $produk = $this->produkSiapJual();

        $this->denganToken()->postJson('/api/v1/pesanan', [
            'outlet_id' => (int) $this->kasir->outlet_id,
            'jenis_pesanan' => 'makan_di_tempat',
            'shift_id' => $this->shiftKasir()?->id,
            'item' => [['produk_id' => $produk->id_produk, 'jumlah' => 1]],
        ])->assertCreated();
    }

/** Antrean offline menolak baris yang Toward outlet lain. */
public function test_antrean_offline_menolak_outlet_lain(): void
    {
        $produk = $this->produkSiapJual();
        $outletLain = $this->outletLain();

        if ($outletLain === null) {
            $this->markTestSkipped('Butuh minimal 2 outlet.');
        }

        $kunci = substr('antrean-'.uniqid('', true), 0, 36);

        $response = $this->denganToken()->postJson('/api/v1/pesanan/bulk', [
            'pesanan' => [[
                'kunci_unik' => $kunci,
                'outlet_id' => $outletLain,
                'jenis_pesanan' => 'makan_di_tempat',
                'item' => [['produk_id' => $produk->id_produk, 'jumlah' => 1]],
            ]],
        ]);

        $response->assertOk();
        $this->assertFalse($response->json('hasil.0.sukses'));
        $this->assertDatabaseMissing('pesanan', ['kunci_unik' => $kunci]);
    }

    /** Jumlah melebihi stok yang tersedia harus ditolak. */
    public function test_pesanan_melebihi_stok_ditolak(): void
    {
        $produk = Produk::where('aktif', 1)->first();

        if (! $produk) {
            $this->markTestSkipped('Tidak ada produk aktif.');
        }

        $this->denganToken()->postJson('/api/v1/pesanan', [
            'jenis_pesanan' => 'makan_di_tempat',
            'shift_id' => $this->shiftKasir()?->id,
            'item' => [['produk_id' => $produk->id_produk, 'jumlah' => 999999]],
        ])->assertStatus(422);
    }

    /** Produk tidak ada harus ditolak oleh validasi. */
    public function test_produk_tidak_ada_ditolak(): void
    {
        $this->denganToken()->postJson('/api/v1/pesanan', [
            'jenis_pesanan' => 'makan_di_tempat',
            'shift_id' => $this->shiftKasir()?->id,
            'item' => [['produk_id' => 99999999, 'jumlah' => 1]],
        ])->assertStatus(422);
    }

    /** Absensi butuh karyawan_id + outlet_id. */
    public function test_absensi_clock_in_menggunakan_outlet_kasir(): void
    {
        $shift = $this->shiftKasir();

        if (! $shift) {
            $this->markTestSkipped('Belum ada shift aktif untuk outlet kasir.');
        }

        $tanggalBisnis = DB::scalar('SELECT DATE(DATE_SUB(NOW(), INTERVAL 4 HOUR))');

        DB::table('absensi')->where('karyawan_id', $this->kasir->karyawan_id)->delete();

        // Absensi wajib kirim koordinat: pakai titik outlet kasir itu sendiri.
        $outletKasir = \App\Models\Outlet::find($this->kasir->outlet_id);
        $payload = ['shift_id' => $shift->id];
        if ($outletKasir && $outletKasir->latitude !== null && $outletKasir->longitude !== null) {
            $payload['latitude'] = (float) $outletKasir->latitude;
            $payload['longitude'] = (float) $outletKasir->longitude;
        }
        $this->denganToken()->postJson('/api/v1/absensi/clock-in', $payload)->assertOk();

        $this->assertDatabaseHas('absensi', [
            'karyawan_id' => $this->kasir->karyawan_id,
            'tanggal' => $tanggalBisnis,
            'shift_id' => $shift->id,
        ]);
    }

    /** Pembatalan wajib menyertakan alasan. */
    public function test_batal_pesanan_wajib_ada_alasan(): void
    {
        $produk = $this->produkSiapJual();

        $draf = $this->denganToken()->postJson('/api/v1/pesanan', [
            'jenis_pesanan' => 'makan_di_tempat',
            'shift_id' => $this->shiftKasir()?->id,
            'item' => [['produk_id' => $produk->id_produk, 'jumlah' => 1]],
        ])->assertCreated();

        $this->denganToken()
            ->postJson('/api/v1/pesanan/'.(int) $draf->json('pesanan_id').'/batal')
            ->assertStatus(422)
            ->assertJsonValidationErrors('alasan');
    }

    /** Pesanan milik outlet lain tidak boleh bisa dibatalkan. */
    public function test_kasir_tidak_bisa_membatalkan_pesanan_outlet_lain(): void
    {
        $outletLain = $this->outletLain();

        if ($outletLain === null) {
            $this->markTestSkipped('Butuh minimal 2 outlet.');
        }

        $produk = Produk::where('aktif', 1)->first();

        if (! $produk) {
            $this->markTestSkipped('Tidak ada produk aktif.');
        }

        // Draf dibuat owner supaya benar-benar milik outlet lain.
        $draf = $this->sebagaiPengguna($this->owner)
            ->postJson('/api/v1/pesanan', [
                'outlet_id' => $outletLain,
                'jenis_pesanan' => 'makan_di_tempat',
                'item' => [['produk_id' => $produk->id_produk, 'jumlah' => 1]],
            ])->assertCreated();

        $id = (int) $draf->json('pesanan_id');

        // Guardi: pesanan ini harus benar-benar milik outlet lain. Kalau tidak,
        // tes di bawah menguji hal yang salah tanpa menyadarinya.
        $this->assertDatabaseHas('pesanan', [
            'id' => $id,
            'outlet_id' => $outletLain,
            'status' => 'draft',
        ]);

        $this->denganToken()
            ->postJson("/api/v1/pesanan/{$id}/batal", ['alasan' => 'Uji lintas outlet'])
            ->assertForbidden();

        // Penolakan otorisasi tidak boleh membatalkan apa pun.
        $this->assertDatabaseHas('pesanan', ['id' => $id, 'status' => 'draft']);
    }
}