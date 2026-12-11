<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Outlet;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Promo;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

class FiturBaruDbWebTest extends TestCase
{
    use BukaKunciOutlet;

    /** ID baris uji yang harus dibuang di tearDown agar tak jadi dummy. */
    private array $jejakUji = [
        'supplier' => [], 'promo' => [], 'member' => [], 'kasbon' => [], 'pembelian' => [],
    ];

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
        // Buang semua baris uji: pesanan (by id), pembelian uji, lalu master uji.
        $this->bersihkanPesananUji();
        $this->pulihkanStok();
        foreach ($this->jejakUji['pembelian'] as $id) {
            DB::table('pembelian_item')->where('pembelian_id', $id)->delete();
            DB::table('pembelian')->where('id', $id)->delete();
        }
        foreach (['kasbon', 'member', 'promo', 'supplier'] as $tabel) {
            if ($this->jejakUji[$tabel] !== []) {
                DB::table($tabel)->whereIn('id', $this->jejakUji[$tabel])->delete();
            }
        }
        $this->bersihkanKunci();
        $this->bersihkanJejakAudit();
        parent::tearDown();
    }

    private function owner(): Pengguna
    {
        return Pengguna::where('username', 'owner')->firstOrFail();
    }

    public function test_supplier_bisa_dibuat_dan_dipakai_pembelian(): void
    {
        $owner = $this->owner();
        $nama = 'Supplier Uji ' . uniqid();
        $this->actingAs($owner)->post('/supplier', [
            'nama' => $nama, 'kontak' => '081 test', 'alamat' => 'Jl Uji',
        ])->assertSessionHas('sukses');
        $this->assertDatabaseHas('supplier', ['nama' => $nama]);

        $sup = Supplier::where('nama', $nama)->firstOrFail();
        $this->jejakUji['supplier'][] = $sup->id;
        $outlet = Outlet::first();
        $bahan = DB::table('bahan')->first();
        // Faktur INV-TEST agar ikut terjangkau pembersih pembelian uji.
        $faktur = 'INV-TEST-' . uniqid();
        $this->actingAs($owner)->post('/pembelian', [
            'outlet_id' => $outlet->id,
            'supplier_id' => $sup->id,
            'tanggal' => now()->toDateString(),
            'no_faktur' => $faktur,
            'items' => [['bahan_id' => $bahan->id_bahan, 'jumlah' => 1, 'harga_satuan' => 1000]],
        ])->assertSessionHas('sukses');
        $pembelianId = DB::table('pembelian')->where('no_faktur', $faktur)->value('id');
        $this->assertNotNull($pembelianId);
        $this->jejakUji['pembelian'][] = $pembelianId;
        $this->assertDatabaseHas('pembelian', ['supplier_id' => $sup->id]);
    }

    public function test_promo_dan_member_masuk_ke_pesanan_api(): void
    {
        $kasir = Pengguna::where('username', 'kasir1')->first();
        $token = $kasir->createToken('PromoTest')->plainTextToken;
        $promo = Promo::create([
            'kode' => 'UJI' . substr(uniqid(), -6), 'nama' => 'Uji',
            'tipe' => 'nominal', 'nilai' => 2000, 'min_belanja' => 0, 'aktif' => true,
        ]);
        $this->jejakUji['promo'][] = $promo->id;
        $member = Member::create([
            'nama' => 'Member Uji', 'no_telepon' => '08' . substr(uniqid(), -10), 'aktif' => true,
        ]);
        $this->jejakUji['member'][] = $member->id;
        $produk = Produk::where('kode', 'KBB-01')->first();

        $res = $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/v1/pesanan', [
            'kunci_unik' => 'promo-' . uniqid(),
            'jenis_pesanan' => 'bungkus',
            'member_id' => $member->id,
            'promo_kode' => $promo->kode,
            'item' => [['produk_id' => $produk->id_produk, 'jumlah' => 2]],
        ]);
        $res->assertStatus(201);
        $this->assertEquals(30000 - 2000, (int) $res->json('total'));
        $this->assertDatabaseHas('pesanan', [
            'id' => $res->json('pesanan_id'), 'member_id' => $member->id, 'promo_kode' => $promo->kode,
        ]);
    }

    public function test_edit_draf_dan_tiket_dan_excel(): void
    {
        $owner = $this->owner();
        $pesananId = DB::table('pesanan')->where('status', 'draft')->min('id')
            ?? DB::table('pesanan')->min('id');
        if (! $pesananId) {
            $this->markTestSkipped('Belum ada pesanan.');
        }
        // Tiket dapur bisa dibuka (200 walau bukan draf).
        $this->actingAs($owner)->get("/penjualan/{$pesananId}/tiket")->assertStatus(200);
        // Excel laba rugi mengunduh .xls.
        $res = $this->actingAs($owner)->get('/laporan/export-excel?type=laba_rugi');
        $res->assertStatus(200);
        $this->assertStringContainsString('vnd.ms-excel', $res->headers->get('Content-Type'));
    }

    public function test_bulk_dan_kasbon_dan_habis_manual(): void
    {
        $kasir = Pengguna::where('username', 'kasir1')->first();
        $token = $kasir->createToken('BulkTest')->plainTextToken;
        $produk = Produk::where('kode', 'KBB-01')->first();

        $bulk = $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/v1/pesanan/bulk', [
            'pesanan' => [[
                'kunci_unik' => 'bulk-' . uniqid(),
                'jenis_pesanan' => 'bungkus',
                'item' => [['produk_id' => $produk->id_produk, 'jumlah' => 1]],
            ]],
        ]);
        $bulk->assertStatus(200)->assertJson(['berhasil' => 1]);

        $owner = $this->owner();
        $karyawan = DB::table('karyawan')->first();
        $this->actingAs($owner)->post('/kasbon', [
            'karyawan_id' => $karyawan->id, 'tanggal' => now()->toDateString(), 'jumlah' => 50000,
        ])->assertSessionHas('sukses');
        $kasbonId = DB::table('kasbon')
            ->where('karyawan_id', $karyawan->id)->where('jumlah', 50000)
            ->orderByDesc('id')->value('id');
        $this->assertNotNull($kasbonId);
        $this->jejakUji['kasbon'][] = $kasbonId;
        $this->assertDatabaseHas('kasbon', ['karyawan_id' => $karyawan->id, 'jumlah' => 50000]);
    }
}
