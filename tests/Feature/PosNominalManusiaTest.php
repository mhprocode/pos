<?php

namespace Tests\Feature;

use App\Models\MetodeBayar;
use App\Models\Outlet;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Shift;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

/**
 * Nominal berformat Indonesia pada jalur pembayaran POS.
 *
 * Field uang di POS diberi label "(Rp)", jadi "50.000" adalah cara paling
 * wajar bagi kasir untuk mengetik uang yang diterima. Di sisi klien angka itu
 * sebelumnya berubah jadi 50 oleh parseFloat(), dan di sisi server lolos
 * aturan `numeric` sebagai 50 — kembalian jadi negatif, tombol Bayar mati,
 * dan diskon seribu rupiah menjadi satu rupiah.
 *
 * Tes ini mengirim bentuk yang diketik orang dan memeriksa angka yang benar
 *-benar sampai ke `pesanan`, bukan hanya "permintaan berhasil".
 */
class PosNominalManusiaTest extends TestCase
{
    use BukaKunciOutlet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pasangPinSemuaOutlet();
        $this->bersihkanKunci();
        $this->simpanStok();
        $this->tandaiBatasPesanan();
        $this->tanpaKunciUntukSemua(Pengguna::where('peran', '!=', 'kasir')->get()->all());
    }

    protected function tearDown(): void
    {
        $this->bersihkanPesananUji();
        $this->pulihkanStok();
        $this->bersihkanKunci();
        $this->bersihkanJejakAudit();

        parent::tearDown();
    }

    private function owner(): Pengguna
    {
        return Pengguna::where('username', 'owner')->firstOrFail();
    }

    private function outletPertama(): Outlet
    {
        return Outlet::where('kode', 'KB1')->firstOrFail();
    }

    private function shiftOutlet(Outlet $outlet): Shift
    {
        return Shift::where('outlet_id', $outlet->id)->where('aktif', true)->firstOrFail();
    }

    private function produkUji(): Produk
    {
        return Produk::where('kode', 'KBB-01')->firstOrFail();
    }

    /** Payload POS web yang valid; override dipakai untuk mengetik angka lain. */
    private function payloadPos(array $ganti = []): array
    {
        $outlet = $this->outletPertama();

        return array_merge([
            'outlet_id' => $outlet->id,
            'shift_id' => $this->shiftOutlet($outlet)->id,
            'jenis_pesanan' => 'makan_di_tempat',
            'metode_bayar_id' => MetodeBayar::where('jenis', 'tunai')->firstOrFail()->id,
            'uang_diterima' => '100.000',
            'items' => [
                ['produk_id' => $this->produkUji()->id_produk, 'jumlah' => 1, 'opsi_ids' => [], 'tanpa_bahan_ids' => []],
            ],
        ], $ganti);
    }

    // ---- POS web ----

    public function test_pos_web_uang_diterima_ribuan_dihitung_benar(): void
    {
        $res = $this->actingAs($this->owner())
            ->postJson('/kasir/bayar', $this->payloadPos([
                'kunci_unik' => (string) Str::uuid(),
                'uang_diterima' => '50.000',
            ]));

        $res->assertStatus(200);
        $res->assertJsonPath('sukses', true);

        $total = (float) $res->json('total');
        $kembalian = (float) $res->json('kembalian');

        $this->assertEqualsWithDelta(
            $total,
            15000.0,
            1.0,
            'Acuan test: produk KBB-01 harus berharga Rp 15.000.',
        );

        $this->assertEqualsWithDelta(
            35000.0,
            $kembalian,
            0.01,
            '"50.000" harus menghasilkan kembalian Rp 35.000, bukan '.var_export($kembalian, true),
        );

        $pesanan = DB::table('pesanan')->orderByDesc('id')->first();

        $this->assertSame(
            50000.0,
            (float) $pesanan->uang_diterima,
            'uang_diterima tersimpan sebagai '.var_export($pesanan->uang_diterima, true),
        );
    }

    public function test_pos_web_diskon_ribuan_dihitung_benar(): void
    {
        $res = $this->actingAs($this->owner())
            ->postJson('/kasir/bayar', $this->payloadPos([
                'kunci_unik' => (string) Str::uuid(),
                'uang_diterima' => '50.000',
                'diskon' => '3.000',
                'diskon_alasan' => 'Uji nominal berformat Indonesia',
            ]));

        $res->assertStatus(200);
        $res->assertJsonPath('sukses', true);

        $pesanan = DB::table('pesanan')->orderByDesc('id')->first();

        $this->assertSame(
            3000.0,
            (float) $pesanan->diskon,
            '"3.000" harus jadi diskon Rp 3.000, bukan '.var_export($pesanan->diskon, true),
        );

        // 15.000 - 3.000 = 12.000, jadi kembalian dari 50.000 adalah 38.000.
        $this->assertEqualsWithDelta(12000.0, (float) $pesanan->total, 0.01);
        $this->assertEqualsWithDelta(38000.0, (float) $res->json('kembalian'), 0.01);
    }

    public function test_pos_web_pemisah_koma_ribuan_tetap_benar(): void
    {
        $res = $this->actingAs($this->owner())
            ->postJson('/kasir/bayar', $this->payloadPos([
                'kunci_unik' => (string) Str::uuid(),
                'uang_diterima' => 'Rp 50.000',
            ]));

        $res->assertStatus(200);

        $this->assertEqualsWithDelta(35000.0, (float) $res->json('kembalian'), 0.01);
    }

    // ---- API POS (Android dan klien lain) ----

    public function test_api_pos_uang_diterima_ribuan_benar(): void
    {
        $kasir = Pengguna::where('username', 'kasir1')->firstOrFail();
        $token = $kasir->createToken('uji')->plainTextToken;

        $res = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/pesanan', [
                'kunci_unik' => (string) Str::uuid(),
                'jenis_pesanan' => 'makan_di_tempat',
                'item' => [
                    ['produk_id' => $this->produkUji()->id_produk, 'jumlah' => 1],
                ],
            ]);

        $res->assertStatus(201);
        $id = (int) $res->json('pesanan_id');

        $bayar = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/v1/pesanan/{$id}/bayar", [
                'metode_bayar_id' => MetodeBayar::where('jenis', 'tunai')->firstOrFail()->id,
                'uang_diterima' => '50.000',
            ]);

        $bayar->assertStatus(200);

        $this->assertSame(
            50000.0,
            (float) DB::table('pesanan')->where('id', $id)->value('uang_diterima'),
        );
    }

    public function test_api_pos_diskon_dan_potongan_platform_ribuan_benar(): void
    {
        $kasir = Pengguna::where('username', 'kasir1')->firstOrFail();
        $token = $kasir->createToken('uji')->plainTextToken;

        $res = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/pesanan', [
                'kunci_unik' => (string) Str::uuid(),
                'jenis_pesanan' => 'online',
                'platform_online' => 'GoFood',
                'potongan_platform' => '5.000',
                'diskon' => '1.000',
                'diskon_alasan' => 'Uji nominal berformat Indonesia',
                'item' => [
                    ['produk_id' => $this->produkUji()->id_produk, 'jumlah' => 1],
                ],
            ]);

        $res->assertStatus(201);

        $this->assertSame(5000.0, (float) $res->json('potongan_platform'));
        $this->assertSame(1000.0, (float) $res->json('diskon'));

        $id = (int) $res->json('pesanan_id');

        $this->assertSame(1000.0, (float) DB::table('pesanan')->where('id', $id)->value('diskon'));
    }

    /**
     * Antrean offline Android mengirim banyak pesanan sekaligus, jadi nominalnya
     * bersarang di dalam `pesanan.*` — jalur yang tidak boleh terlewat.
     */
    public function test_api_antrean_offline_nominal_bersarang_benar(): void
    {
        $kasir = Pengguna::where('username', 'kasir1')->firstOrFail();

        $res = $this->actingAs($kasir)->postJson('/api/v1/pesanan/bulk', [
            'pesanan' => [
                [
                    'kunci_unik' => (string) Str::uuid(),
                    'jenis_pesanan' => 'makan_di_tempat',
                    'diskon' => '1.000',
                    'diskon_alasan' => 'Uji nominal bersarang',
                    'item' => [
                        ['produk_id' => $this->produkUji()->id_produk, 'jumlah' => 1],
                    ],
                ],
            ],
        ]);

        $res->assertStatus(200);
        $res->assertJsonPath('hasil.0.sukses', true);

        $this->assertSame(
            1000.0,
            (float) $res->json('hasil.0.diskon'),
            'Diskon bersarang "1.000" harus jadi 1000, bukan '.var_export($res->json('hasil.0.diskon'), true),
        );
    }
}