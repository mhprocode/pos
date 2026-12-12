<?php

namespace Tests\Feature;

use App\Models\Bahan;
use App\Models\GrupOpsi;
use App\Models\Karyawan;
use App\Models\KasShift;
use App\Models\MetodeBayar;
use App\Models\OpsiProduk;
use App\Models\Outlet;
use App\Models\Penggajian;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Shift;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

/**
 * Integritas uang & stok.
 *
 * Berbeda dari tes CRUD yang memeriksa "apakah tombolnya bekerja", berkas ini
 * mengunci aturan yang menjaga angka tetap benar: satu transaksi tidak boleh
 * tercatat dua kali, menu tidak boleh dijual dari outlet lain, stok yang tidak
 * cukup harus ditolak sebelum uang diterima, dan relasi yang menopang laporan
 * keuangan harus benar-benar terpasang di database.
 */
class IntegritasKeuanganStokTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->pasangPinSemuaOutlet();
        $this->bersihkanKunci();

        $this->simpanStok();
        $this->tandaiBatasPesanan();

        $this->tanpaKunciUntukSemua(
            Pengguna::where('peran', '!=', 'kasir')->get()->all()
        );
    }

    use BukaKunciOutlet;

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

    /** Payload pembayaran POS web yang valid (satu item, tunai). */
    private function payloadPos(array $ganti = []): array
    {
        $outlet = $this->outletPertama();
        $produk = Produk::where('kode', 'KBB-01')->firstOrFail();

        return array_merge([
            'outlet_id' => $outlet->id,
            'shift_id' => $this->shiftOutlet($outlet)->id,
            'jenis_pesanan' => 'makan_di_tempat',
            'nama_pelanggan' => 'Pelanggan Uji Integritas',
            'metode_bayar_id' => MetodeBayar::where('jenis', 'tunai')->firstOrFail()->id,
            'uang_diterima' => 100000,
            'items' => [
                ['produk_id' => $produk->id_produk, 'jumlah' => 1, 'opsi_ids' => [], 'tanpa_bahan_ids' => []],
            ],
        ], $ganti);
    }

    public function test_kiriman_ulang_pos_dengan_kunci_sama_tidak_membuat_struk_kedua(): void
    {
        $owner = $this->owner();
        $kunci = (string) Str::uuid();

        $pertama = $this->actingAs($owner)->postJson('/kasir/bayar', $this->payloadPos(['kunci_unik' => $kunci]));
        $pertama->assertStatus(200);
        $pertama->assertJsonPath('sukses', true);
        $this->assertFalse($pertama->json('ulang'));

        // Kasir menekan "Bayar" lagi karena jaringan putus — permintaan yang
        // sama persis. Server HARUS mengembalikan struk yang sama.
        $kedua = $this->actingAs($owner)->postJson('/kasir/bayar', $this->payloadPos(['kunci_unik' => $kunci]));
        $kedua->assertStatus(200);
        $kedua->assertJsonPath('sukses', true);
        $this->assertTrue($kedua->json('ulang'));

        $this->assertSame($pertama->json('pesanan_id'), $kedua->json('pesanan_id'));
        $this->assertSame($pertama->json('no_struk'), $kedua->json('no_struk'));

        // Satu kunci = satu pesanan. Kalau ini gagal, stok sudah terpotong dua
        // kali untuk satu penjualan.
        $this->assertSame(1, DB::table('pesanan')->where('kunci_unik', $kunci)->count());

        $pesananId = $pertama->json('pesanan_id');
        DB::table('pesanan_item')->where('pesanan_id', $pesananId)->delete();
        DB::table('pesanan')->where('id', $pesananId)->delete();
    }

    public function test_pos_menolak_menu_yang_ditandai_habis_di_outlet(): void
    {
        $owner = $this->owner();
        $outlet = $this->outletPertama();
        $produk = Produk::where('kode', 'KBB-01')->firstOrFail();

        DB::table('produk_outlet')
            ->where('produk_id', $produk->id_produk)
            ->where('outlet_id', $outlet->id)
            ->update(['habis_manual' => 1]);

        $res = $this->actingAs($owner)->postJson('/kasir/bayar', $this->payloadPos());

        $res->assertStatus(422);
        $res->assertJsonPath('sukses', false);
        $this->assertStringContainsString('tidak tersedia', (string) $res->json('pesan'));
        $this->assertSame(0, DB::table('pesanan')->where('kunci_unik', '!=', null)->where('nama_pelanggan', 'Pelanggan Uji Integritas')->count());

        DB::table('produk_outlet')
            ->where('produk_id', $produk->id_produk)
            ->where('outlet_id', $outlet->id)
            ->update(['habis_manual' => 0]);
    }

    public function test_pos_menolak_jumlah_melebihi_sisa_porsi(): void
    {
        $owner = $this->owner();

        $res = $this->actingAs($owner)->postJson('/kasir/bayar', $this->payloadPos([
            'items' => [[
                'produk_id' => Produk::where('kode', 'KBB-01')->firstOrFail()->id_produk,
                'jumlah' => 500,
                'opsi_ids' => [],
                'tanpa_bahan_ids' => [],
            ]],
        ]));

        $res->assertStatus(422);
        $this->assertStringContainsString('tersisa', (string) $res->json('pesan'));
    }

    public function test_pos_menolak_shift_milik_outlet_lain(): void
    {
        $owner = $this->owner();
        $outletLain = Outlet::where('kode', 'KB2')->firstOrFail();

        $res = $this->actingAs($owner)->postJson('/kasir/bayar', $this->payloadPos([
            'shift_id' => $this->shiftOutlet($outletLain)->id,
        ]));

        $res->assertStatus(422);
        $this->assertStringContainsString('Shift', (string) $res->json('pesan'));
    }

    /**
     * Relasi yang menopang laporan gaji & stok harus benar-benar ada di
     * database — bukan hanya di model. Tanpa foreign key, satu salah ketik id
     * membuat bonus menggantung di periode gaji yang tidak ada, atau form stok
     * memakai batas mutasi yang sudah dihapus.
     */
    public function test_relasi_keuangan_dan_stok_terpasang_di_database(): void
    {
        $harusAda = [
            ['bonus', 'penggajian_id', 'penggajian'],
            ['pembelian', 'diterima_oleh', 'pengguna'],
            ['stok_shift', 'mutasi_id_awal', 'mutasi_stok'],
        ];

        foreach ($harusAda as [$tabel, $kolom, $acuan]) {
            $ada = DB::table('information_schema.KEY_COLUMN_USAGE')
                ->where('TABLE_SCHEMA', DB::getDatabaseName())
                ->where('TABLE_NAME', $tabel)
                ->where('COLUMN_NAME', $kolom)
                ->where('REFERENCED_TABLE_NAME', $acuan)
                ->exists();

            $this->assertTrue($ada, "Foreign key {$tabel}.{$kolom} -> {$acuan} belum terpasang.");
        }
    }

    public function test_bonus_tidak_bisa_menunjuk_penggajian_yang_tidak_ada(): void
    {
        $karyawan = Karyawan::firstOrFail();
        $penggajian = Penggajian::first();

        $this->expectException(QueryException::class);

        DB::table('bonus')->insert([
            'karyawan_id' => $karyawan->id,
            'tanggal' => now()->toDateString(),
            'jumlah' => 50000,
            'alasan' => 'Bonus uji relasi',
            'penggajian_id' => $penggajian ? $penggajian->id + 999999 : 999999,
            'dibuat_oleh' => $this->owner()->id,
        ]);
    }

    public function test_penerima_pembelian_tercatat_saat_barang_diterima(): void
    {
        $owner = $this->owner();
        $outlet = $this->outletPertama();
        $bahan = Bahan::firstOrFail();

        $this->actingAs($owner)->post('/pembelian', [
            'outlet_id' => $outlet->id,
            'tanggal' => now()->toDateString(),
            'nama_supplier' => 'Supplier Uji Penerima',
            'no_faktur' => 'INV-UJI-PENERIMA',
            'items' => [['bahan_id' => $bahan->id_bahan, 'jumlah' => 1, 'harga_satuan' => 10000]],
        ])->assertSessionHas('sukses');

        $pembelian = DB::table('pembelian')->where('no_faktur', 'INV-UJI-PENERIMA')->latest('id')->first();
        $this->assertNotNull($pembelian);
        $this->assertNull($pembelian->diterima_oleh);

        $this->actingAs($owner)->post("/pembelian/{$pembelian->id}/terima")->assertSessionHas('sukses');

        $setelah = DB::table('pembelian')->where('id', $pembelian->id)->first();
        $this->assertSame('diterima', $setelah->status);
        // Jejak siapa yang memeriksa barang: bagian dari kontrol internal
        // pengadaan, bukan sekadar kolom pelengkap.
        $this->assertSame($owner->id, (int) $setelah->diterima_oleh);

        DB::table('pembelian_item')->where('pembelian_id', $pembelian->id)->delete();
        DB::table('pembelian')->where('id', $pembelian->id)->delete();
        // sinkronSupplier() otomatis membuat master dari nama di atas —
        // jangan biarkan baris uji menumpuk di menu Supplier.
        DB::table('supplier')->where('nama', 'Supplier Uji Penerima')->delete();
    }

    public function test_kas_shift_ganda_ditolak_dengan_pesan_jelas(): void
    {
        $owner = $this->owner();
        $outlet = $this->outletPertama();
        $shift = $this->shiftOutlet($outlet);
        $tanggal = now()->addDays(120)->toDateString();

        KasShift::where('outlet_id', $outlet->id)->where('tanggal', $tanggal)->delete();

        $payload = [
            'outlet_id' => $outlet->id,
            'tanggal' => $tanggal,
            'shift_id' => $shift->id,
            'modal_awal' => 100000,
        ];

        $this->actingAs($owner)->post('/kas-shift', $payload)->assertSessionHas('sukses');

        // Laci outlet + tanggal + shift yang sama hanya boleh punya satu
        // catatan. Yang kedua harus ditolak dengan pesan, bukan halaman error
        // dari pelanggaran UNIQUE di database.
        $this->actingAs($owner)->post('/kas-shift', $payload)
            ->assertSessionHas('error');

        $this->assertSame(1, KasShift::where('outlet_id', $outlet->id)->where('tanggal', $tanggal)->count());

        KasShift::where('outlet_id', $outlet->id)->where('tanggal', $tanggal)->delete();
    }

    public function test_tutup_kas_shift_tanpa_catatan_tetap_tersimpan(): void
    {
        $owner = $this->owner();
        $outlet = $this->outletPertama();
        $shift = $this->shiftOutlet($outlet);
        $tanggal = now()->addDays(121)->toDateString();

        KasShift::where('outlet_id', $outlet->id)->where('tanggal', $tanggal)->delete();

        $kas = KasShift::create([
            'outlet_id' => $outlet->id,
            'tanggal' => $tanggal,
            'shift_id' => $shift->id,
            'kasir_id' => $owner->id,
            'modal_awal' => 50000,
        ]);

        // Catatan penjelasan bersifat opsional saat uang fisik sudah cocok.
        $this->actingAs($owner)->post("/kas-shift/{$kas->id}/tutup", ['kas_fisik' => 50000])
            ->assertSessionHas('sukses');

        $this->assertEquals(50000, (float) $kas->fresh()->kas_fisik);

        $kas->delete();
    }

    public function test_grup_varian_bisa_diubah_tanpa_menghapus_pilihannya(): void
    {
        $owner = $this->owner();
        $produk = Produk::where('kode', 'KBB-01')->firstOrFail();

        $grup = GrupOpsi::create([
            'produk_id' => $produk->id_produk,
            'nama' => 'Grup Uji Ubah',
            'tipe' => 'tambahan',
            'wajib_pilih' => false,
            'urutan' => 9,
            'aktif' => true,
        ]);
        $opsi = OpsiProduk::create([
            'grup_id' => $grup->id,
            'nama' => 'Pilihan Uji Ubah',
            'harga_tambah' => 1000,
            'urutan' => 1,
            'aktif' => true,
        ]);

        $res = $this->actingAs($owner)->put("/produk/{$produk->id_produk}/grup-opsi/{$grup->id}", [
            'nama' => 'Grup Uji Sudah Diubah',
            'tipe' => 'pilih_satu',
            'wajib_pilih' => 1,
            'urutan' => 2,
            'aktif' => 1,
        ]);

        $res->assertSessionHas('sukses');
        $grup->refresh();
        $this->assertSame('Grup Uji Sudah Diubah', $grup->nama);
        $this->assertSame('pilih_satu', $grup->tipe);
        $this->assertTrue((bool) $grup->wajib_pilih);
        // Pilihan di dalamnya harus tetap ada: itu inti dari "ubah", bukan
        // "hapus lalu buat ulang".
        $this->assertSame(1, OpsiProduk::where('grup_id', $grup->id)->count());

        // Mematikan switch "Wajib dipilih" dan "Grup aktif" di modal (checkbox
        // tidak dikirim atau dikirim sebagai 0) harus benar-benar mematikan flag-nya.
        $resOff = $this->actingAs($owner)->put("/produk/{$produk->id_produk}/grup-opsi/{$grup->id}", [
            'nama' => 'Grup Uji Sudah Diubah',
            'tipe' => 'pilih_satu',
            'urutan' => 2,
        ]);
        $resOff->assertSessionHas('sukses');
        $grup->refresh();
        $this->assertFalse((bool) $grup->wajib_pilih);
        $this->assertFalse((bool) $grup->aktif);

        $opsi->delete();
        $grup->delete();
    }

    public function test_opsi_menu_lain_tidak_bisa_diubah_lewat_menu_ini(): void
    {
        $owner = $this->owner();
        $produkA = Produk::where('kode', 'KBB-01')->firstOrFail();
        $produkB = Produk::where('kode', 'KBB-02')->firstOrFail();

        $grupB = GrupOpsi::create([
            'produk_id' => $produkB->id_produk,
            'nama' => 'Grup Milik Menu B',
            'tipe' => 'tambahan',
            'wajib_pilih' => false,
            'urutan' => 1,
            'aktif' => true,
        ]);
        $opsiB = OpsiProduk::create([
            'grup_id' => $grupB->id,
            'nama' => 'Opsi Milik Menu B',
            'harga_tambah' => 1000,
            'urutan' => 1,
            'aktif' => true,
        ]);
        $namaAsli = $opsiB->nama;

        // Alamat menunjuk menu A, tapi id opsi milik menu B. Tanpa pencarian
        // lewat produk induk, ini akan mengubah harga varian menu lain.
        $this->actingAs($owner)->put("/produk/{$produkA->id_produk}/opsi/{$opsiB->id}", [
            'nama' => 'Opsi Dibajak',
            'harga_tambah' => 999999,
        ])->assertStatus(404);

        $this->assertSame($namaAsli, $opsiB->fresh()->nama);

        $opsiB->delete();
        $grupB->delete();
    }

    public function test_draft_pembelian_bisa_diperbaiki_bukan_dihapus_ulang(): void
    {
        $owner = $this->owner();
        $outlet = $this->outletPertama();
        $bahan = Bahan::firstOrFail();

        $this->actingAs($owner)->post('/pembelian', [
            'outlet_id' => $outlet->id,
            'tanggal' => now()->toDateString(),
            'nama_supplier' => 'Supplier Salah Ketik',
            'no_faktur' => 'INV-UJI-UBAH',
            'items' => [['bahan_id' => $bahan->id_bahan, 'jumlah' => 10, 'harga_satuan' => 10000]],
        ])->assertSessionHas('sukses');

        $pembelian = DB::table('pembelian')->where('no_faktur', 'INV-UJI-UBAH')->latest('id')->first();
        $this->assertNotNull($pembelian);
        $this->assertEquals(100000, (float) $pembelian->total);

        $res = $this->actingAs($owner)->put("/pembelian/{$pembelian->id}", [
            'outlet_id' => $outlet->id,
            'tanggal' => now()->toDateString(),
            'nama_supplier' => 'Supplier Sudah Diperbaiki',
            'no_faktur' => 'INV-UJI-UBAH',
            'items' => [['bahan_id' => $bahan->id_bahan, 'jumlah' => 3, 'harga_satuan' => 20000]],
        ]);

        $res->assertSessionHas('sukses');

        $setelah = DB::table('pembelian')->where('id', $pembelian->id)->first();
        $this->assertSame('Supplier Sudah Diperbaiki', $setelah->nama_supplier);
        // Total ikut dihitung ulang — kalau tidak, nilai utang ke supplier salah.
        $this->assertEquals(60000, (float) $setelah->total);
        $this->assertSame(1, DB::table('pembelian_item')->where('pembelian_id', $pembelian->id)->count());

        DB::table('pembelian_item')->where('pembelian_id', $pembelian->id)->delete();
        DB::table('pembelian')->where('id', $pembelian->id)->delete();
        DB::table('supplier')->whereIn('nama', ['Supplier Salah Ketik', 'Supplier Sudah Diperbaiki'])->delete();
    }

    public function test_bahan_yang_dipakai_varian_tidak_dihapus_permanen(): void
    {
        $owner = $this->owner();

        $bahan = Bahan::create([
            // Kolom kode hanya muat 20 karakter.
            'kode' => 'UOKB-'.random_int(100000, 999999),
            'nama_bahan' => 'Bahan Uji Opsi '.uniqid(),
            'jenis' => 'bahan',
            'tingkat' => 'mentah',
            'satuan_stok' => 'pcs',
            'satuan_resep' => 'pcs',
            'konversi' => 1,
            'stok_minimum_bawaan' => 0,
            'harga_beli_terakhir' => 1000,
            'aktif' => true,
        ]);

        $produk = Produk::where('kode', 'KBB-01')->firstOrFail();
        $grup = GrupOpsi::where('produk_id', $produk->id_produk)->firstOrFail();
        $opsi = OpsiProduk::where('grup_id', $grup->id)->firstOrFail();

        DB::table('opsi_bahan')->insert([
            'opsi_id' => $opsi->id,
            'bahan_id' => $bahan->id_bahan,
            'jumlah' => 1,
        ]);

        // Bahan yang masih dipakai di varian/resep/riwayat tidak boleh dihapus
        // maupun dinonaktifkan diam-diam: harus ditolak dengan alert error.
        $res = $this->actingAs($owner)->delete("/bahan/{$bahan->id_bahan}");
        $res->assertRedirect(route('web.bahan.index'));
        $res->assertSessionHas('error');

        $this->assertDatabaseHas('bahan', ['id_bahan' => $bahan->id_bahan, 'aktif' => 1]);

        DB::table('opsi_bahan')->where('opsi_id', $opsi->id)->where('bahan_id', $bahan->id_bahan)->delete();
        DB::table('bahan')->where('id_bahan', $bahan->id_bahan)->delete();
    }

    public function test_tombol_hapus_muncul_di_data_bahan(): void
    {
        $owner = $this->owner();
        $json = $this->actingAs($owner)->getJson('/bahan/data?draw=1&start=0&length=5')->assertOk()->json();
        $barisPertama = $json['data'][0] ?? null;

        $this->assertNotNull($barisPertama);
        $this->assertStringContainsString('data-confirm-delete=', $barisPertama['aksi']);
        $this->assertStringContainsString('name="_method" value="DELETE"', $barisPertama['aksi']);
    }

    public function test_kasir_tidak_bisa_membaca_struk_outlet_lain(): void
    {
        $owner = $this->owner();
        $outlet1 = $this->outletPertama();
        $shift = $this->shiftOutlet($outlet1);

        $order = DB::table('pesanan')->insertGetId([
            'outlet_id' => $outlet1->id,
            'no_struk' => 'UJI-STRUK-'.uniqid(),
            'shift_id' => $shift->id,
            'kasir_id' => $owner->id,
            'jenis_pesanan' => 'bungkus',
            'subtotal' => 15000,
            'total' => 15000,
            'status' => 'dibayar',
            'dibayar_pada' => now(),
        ]);

        $kasir2 = Pengguna::where('username', 'kasir2')->firstOrFail();
        $token = $kasir2->createToken('uji-struk-outlet-lain')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson("/api/v1/pesanan/{$order}/struk")
            ->assertStatus(403);

        DB::table('pesanan')->where('id', $order)->delete();
    }

    public function test_halaman_ubah_draft_pembelian_menampilkan_angka_tersimpan(): void
    {
        $owner = $this->owner();
        $outlet = $this->outletPertama();
        $bahan = Bahan::firstOrFail();

        $this->actingAs($owner)->post('/pembelian', [
            'outlet_id' => $outlet->id,
            'tanggal' => now()->toDateString(),
            'nama_supplier' => 'Supplier Prefill Uji',
            'no_faktur' => 'INV-UJI-PREFILL',
            'items' => [['bahan_id' => $bahan->id_bahan, 'jumlah' => 7, 'harga_satuan' => 12500]],
        ])->assertSessionHas('sukses');

        $pembelian = DB::table('pembelian')->where('no_faktur', 'INV-UJI-PREFILL')->latest('id')->first();
        $this->assertNotNull($pembelian);

        $res = $this->actingAs($owner)->get("/pembelian/{$pembelian->id}/edit");

        $res->assertStatus(200);
        $res->assertSee('Supplier Prefill Uji');
        $res->assertSee('Simpan Perubahan Draft');
        // Baris lama harus ikut terkirim sebagai data awal form; kalau tidak,
        // menyimpan perubahan akan menghapus semua baris yang tidak diketik ulang.
        $res->assertSee('const itemAwal =', false);
        $res->assertSee('"bahan_id":'.$bahan->id_bahan, false);

        DB::table('pembelian_item')->where('pembelian_id', $pembelian->id)->delete();
        DB::table('pembelian')->where('id', $pembelian->id)->delete();
        DB::table('supplier')->where('nama', 'Supplier Prefill Uji')->delete();
    }

    /**
     * Peta aksi baris ditulis sebagai JSON di dalam halaman. Satu koma salah
     * tempat membuat seluruh modal edit berhenti bekerja tanpa pesan apa pun,
     * jadi isinya diparse ulang di sini.
     */
    public function test_peta_aksi_baris_di_halaman_resep_bisa_dibaca(): void
    {
        $res = $this->actingAs($this->owner())->get('/produk/1/resep');
        $res->assertStatus(200);

        preg_match_all('/<script type="application\/json" data-row-action>(.*?)<\/script>/s', $res->getContent(), $cocok);

        $this->assertNotEmpty($cocok[1], 'Halaman resep tidak punya peta aksi baris sama sekali.');

        $peta = [];
        foreach ($cocok[1] as $json) {
            $isi = json_decode(trim($json), true);
            $this->assertIsArray($isi, 'Peta aksi baris berisi JSON yang rusak: '.$json);
            $peta += $isi;
        }

        $this->assertArrayHasKey('modalUbahGrupOpsi', $peta);
        $this->assertArrayHasKey('modalUbahOpsi', $peta);
        $this->assertSame('PUT', $peta['modalUbahGrupOpsi']['httpMethod']);
        $this->assertStringContainsString('/grup-opsi/', $peta['modalUbahGrupOpsi']['actionBase']);
        $this->assertStringContainsString('/opsi/', $peta['modalUbahOpsi']['actionBase']);
    }

    protected function tearDown(): void
    {
        $this->pulihkanStok();
        $this->bersihkanPesananUji();
        $this->bersihkanKunci();
        $this->bersihkanJejakAudit();

        parent::tearDown();
    }
}
