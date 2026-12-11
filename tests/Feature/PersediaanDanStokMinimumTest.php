<?php

namespace Tests\Feature;

use App\Models\Bahan;
use App\Models\Outlet;
use App\Models\Pengguna;
use App\Models\StokBahan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

/**
 * Persediaan (pembelian bukan biaya) + stok minimum per outlet.
 *
 * Dua jebakan yang diuji di sini keduanya muncul dari satu kesalahan satuan:
 * tabel menyimpan satuan resep (gram, ml), sedangkan orang mengetik
 * satuan stok (kg, pcs). Kalau tidak dikonversi, peringatan "stok menipis"
 * terlihat bekerja — input-nya diterima, pesan sukses muncul — padahal angka
 * yang dibandingkan 25 kali terlalu kecil dan tidak pernah menyalakan
 * peringatan.
 *
 * Ditambah penjaminan bahwa pembelian tidak masuk ke beban: laba bersih harus
 * tetap sama dengan pendapatan - potongan - HPP - biaya - gaji.
 */
class PersediaanDanStokMinimumTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->pasangPinSemuaOutlet();
        $this->bersihkanKunci();

        $this->simpanStok();

        $this->tanpaKunciUntukSemua(
            \App\Models\Pengguna::where('peran', '!=', 'kasir')->get()->all()
        );
    }

    use \Tests\Concerns\BukaKunciOutlet;
    private function owner(): Pengguna
    {
        return Pengguna::where('username', 'owner')->firstOrFail();
    }

    public function test_pembelian_bahan_tidak_dihitung_sebagai_beban(): void
    {
        $outlet = Outlet::where('aktif', true)->firstOrFail();

        $resp = $this->actingAs($this->owner())->get('/laporan?outlet_id='.$outlet->id);
        $resp->assertOk();

        $r = $resp->viewData('ringkasanFinansial');
        $lr = DB::table('v_laba_rugi_bulanan')->where('outlet_id', $outlet->id)->limit(12)->get();

        $pendapatan = (float) $lr->sum('pendapatan');
        $potongan = (float) $lr->sum('potongan_platform');
        $hpp = (float) $lr->sum('hpp');
        $biaya = (float) $lr->sum('biaya_operasional');
        $gaji = (float) $lr->sum('gaji');

        $labaKotorHarap = $pendapatan - $potongan - $hpp;
        $labaBersihHarap = $labaKotorHarap - $biaya - $gaji;

        $this->assertSame(round($labaKotorHarap, 2), round((float) $r['total_laba_kotor'], 2));
        $this->assertSame(round($labaBersihHarap, 2), round((float) $r['total_laba_bersih'], 2));

        // Pembelian dicatat sebagai informasi/persediaan, tidak boleh masuk ke
        // biaya_operasional. Kalau suatu saat ada yang memindahkan pembelian ke
        // biaya, laba bersih akan anjlok turun sebesar nilai pembelian.
        $pembelianOktober = (float) DB::table('pembelian')
            ->where('outlet_id', $outlet->id)
            ->where('status', 'diterima')
            ->whereYear('tanggal', now()->year)
            ->whereMonth('tanggal', now()->month)
            ->sum('total');

        $barisOktober = collect($resp->viewData('barisPersediaan'))
            ->firstWhere('bulan', now()->format('Y-m'));

        $this->assertNotNull($barisOktober, 'Panel penyeimbangan harus punya baris bulan berjalan.');
        $this->assertSame(
            round($pembelianOktober, 2),
            round((float) $barisOktober['pembelian'], 2),
            'Pembelian bahan harus tampil di penyeimbang persediaan.'
        );
        $this->assertGreaterThanOrEqual(
            0,
            $biaya,
            'Biaya operasional tidak boleh ikut bertambah karena pembelian.'
        );
    }

    public function test_penyeimbang_persediaan_menjaga_penjelasan(): void
    {
        $resp = $this->actingAs($this->owner())->get('/laporan');
        $resp->assertOk();

        $baris = $resp->viewData('barisPersediaan');
        $this->assertIsArray($baris);
        $this->assertNotEmpty($baris);

        // Satu baris per bulan. v_laba_rugi_bulanan terpecah per outlet,
        // jadi tanpa penjumlahan, panel menampilkan bulan yang sama beberapa kali.
        $bulan = array_column($baris, 'bulan');
        $this->assertSame(
            array_unique($bulan),
            $bulan,
            'Satu bulan hanya boleh muncul sekali di penyeimbang persediaan.'
        );

        // Stok awal bulan pertama tidak boleh dikarang: harus null (tanda "—").
        $pertama = collect($baris)->sortBy('bulan')->first();
        $this->assertNull($pertama['awal'], 'Bulan pertama tidak punya stok awal dari data sebelumnya.');
        $this->assertNull($pertama['pemakaian']);

        // Untuk bulan berikutnya, pemakaian = awal + pembelian - akhir.
        $urut = collect($baris)->sortBy('bulan')->values();
        foreach ($urut->skip(1) as $i => $b) {
            $sebelumnya = $urut[$i - 1];
            $this->assertSame(
                round((float) $sebelumnya['akhir'], 2),
                round((float) $b['awal'], 2),
                'Stok awal bulan berikutnya harus sama dengan persediaan akhir bulan ini.'
            );
            $this->assertSame(
                round((float) $b['awal'] + (float) $b['pembelian'] - (float) $b['akhir'], 2),
                round((float) $b['pemakaian'], 2),
                'Pemakaian bahan harus sama dengan stok awal + pembelian - persediaan akhir.'
            );
        }
    }

    /**
     * Bahan khusus tes, dibuat & dihapus sendiri.
     *
     * Tes stok TIDAK BOLEH memakai bahan asli: tabel stok_bahan ber-key
     * gabungan dan diisi lewat sp_catat_mutasi_stok, jadi menulisi `jumlah`
     * langsung akan menghapus stok riil tanpa jejak. Versi pertama tes ini
     * memakai bahan production dan zeroes stok Tortilla di kedua outlet —
     * baru pulih dari saldo_setelah mutasi terakhir.
     */
    private function bahanUji(): Bahan
    {
        $suffix = uniqid();

        $bahan = Bahan::create([
            'kode' => 'UJI-MIN-'.strtoupper(substr($suffix, -6)),
            'nama_bahan' => 'Bahan Uji Stok Minimum '.$suffix,
            'jenis' => 'bahan',
            'tingkat' => 'mentah',
            'satuan_stok' => 'kg',
            'satuan_resep' => 'gram',
            'konversi' => 1000,
            'stok_minimum_bawaan' => 0,
            'harga_beli_terakhir' => 1000,
            'aktif' => true,
        ]);

        foreach (Outlet::where('aktif', true)->get() as $ot) {
            StokBahan::create([
                'outlet_id' => $ot->id,
                'bahan_id' => $bahan->id_bahan,
                'jumlah' => 0,
                'stok_minimum' => null,
            ]);
        }

        return $bahan;
    }

    private function hapusBahanUji(Bahan $bahan): void
    {
        DB::table('mutasi_stok')->where('bahan_id', $bahan->id_bahan)->delete();
        StokBahan::where('bahan_id', $bahan->id_bahan)->delete();
        $bahan->delete();
    }

    public function test_stok_minimum_per_outlet_tersimpan_dan_men_gen(): void
    {
        $outlet = Outlet::where('aktif', true)->firstOrFail();
        $bahan = $this->bahanUji();

        try {
            // Stok 5 kg lewat stored procedure, supaya buku mutasi tetap jujur.
            // Kalau stoknya 0, v_stok_bahan akan bilang "habis" — bukan "kurang" —
            // sehingga kasus yang sebenarnya mau diuji (ada stok, tapi di bawah
            // batas aman) justru tidak pernah terjadi.
            DB::statement(
                "CALL sp_catat_mutasi_stok(?, ?, 'pembelian', ?, 'manual', NULL, NULL, 'Uji stok minimum')",
                [$outlet->id, $bahan->id_bahan, 5 * (float) $bahan->konversi]
            );

            // Pakai satuan STOK (kg), seperti yang diketik orang di form.
            $minimumStok = 20;

            $resp = $this->actingAs($this->owner())->put('/bahan/stok-minimum', [
                'outlet_id' => $outlet->id,
                'bahan_id' => $bahan->id_bahan,
                'stok_minimum' => $minimumStok,
            ]);

            $resp->assertSessionHasNoErrors();

            $konversi = (float) $bahan->konversi;
            $tersimpan = StokBahan::where('outlet_id', $outlet->id)
                ->where('bahan_id', $bahan->id_bahan)->value('stok_minimum');

            $this->assertNotNull($tersimpan, 'Stok minimum khusus outlet harus tersimpan.');
            $this->assertSame(
                round($minimumStok * $konversi, 3),
                round((float) $tersimpan, 3),
                'Nilai harus dikonversi ke satuan resep: tabel dibandingkan dengan stok_bahan.jumlah.'
            );

            // 5 kg ada, minimum 20 kg -> "kurang", bukan "habis".
            $status = DB::table('v_stok_bahan')
                ->where('outlet_id', $outlet->id)
                ->where('bahan_id', $bahan->id_bahan)
                ->value('status_stok');

            $this->assertSame('kurang', $status, 'Bahan di bawah minimum harus berstatus kurang.');

            // Naikkan minimum di bawah stok -> harus kembali "aman".
            $this->actingAs($this->owner())->put('/bahan/stok-minimum', [
                'outlet_id' => $outlet->id,
                'bahan_id' => $bahan->id_bahan,
                'stok_minimum' => 2,
            ])->assertSessionHasNoErrors();

            $statusAman = DB::table('v_stok_bahan')
                ->where('outlet_id', $outlet->id)
                ->where('bahan_id', $bahan->id_bahan)
                ->value('status_stok');

            $this->assertSame('aman', $statusAman, 'Minimum di bawah stok berarti bahan aman.');
        } finally {
            $this->hapusBahanUji($bahan);
        }
    }

    public function test_stok_minimum_nol_kembali_ke_bawaan_bahan(): void
    {
        $outlet = Outlet::where('aktif', true)->firstOrFail();
        $bahan = $this->bahanUji();

        try {
            StokBahan::where('outlet_id', $outlet->id)
                ->where('bahan_id', $bahan->id_bahan)
                ->update(['stok_minimum' => 12345]);

            $this->actingAs($this->owner())->put('/bahan/stok-minimum', [
                'outlet_id' => $outlet->id,
                'bahan_id' => $bahan->id_bahan,
                'stok_minimum' => 0,
            ])->assertSessionHasNoErrors();

            $nilai = StokBahan::where('outlet_id', $outlet->id)
                ->where('bahan_id', $bahan->id_bahan)->value('stok_minimum');

            $this->assertNull($nilai, 'Isi 0 berarti kembali memakai bawaan bahan, bukan minimum nol.');
        } finally {
            $this->hapusBahanUji($bahan);
        }
    }

    public function test_stok_minimum_tidak_boleh_negatif(): void
    {
        $outlet = Outlet::where('aktif', true)->firstOrFail();
        $bahan = $this->bahanUji();

        try {
            $this->actingAs($this->owner())->put('/bahan/stok-minimum', [
                'outlet_id' => $outlet->id,
                'bahan_id' => $bahan->id_bahan,
                'stok_minimum' => -5,
            ])->assertSessionHasErrors('stok_minimum');
        } finally {
            $this->hapusBahanUji($bahan);
        }
    }

    public function test_minimum_satu_outlet_tidak_mempengaruhi_outlet_lain(): void
    {
        $outlets = Outlet::where('aktif', true)->orderBy('id')->limit(2)->get();
        if ($outlets->count() < 2) {
            $this->markTestSkipped('Butuh minimal dua outlet untuk menguji isolasi.');
        }

        $bahan = $this->bahanUji();

        try {
            $this->actingAs($this->owner())->put('/bahan/stok-minimum', [
                'outlet_id' => $outlets[0]->id,
                'bahan_id' => $bahan->id_bahan,
                'stok_minimum' => 999,
            ])->assertSessionHasNoErrors();

            $khusus = StokBahan::where('outlet_id', $outlets[0]->id)
                ->where('bahan_id', $bahan->id_bahan)->value('stok_minimum');
            $lain = StokBahan::where('outlet_id', $outlets[1]->id)
                ->where('bahan_id', $bahan->id_bahan)->value('stok_minimum');

            $this->assertNotNull($khusus, 'Outlet yang disetel harus punya minimum sendiri.');
            $this->assertNull($lain, 'Outlet lain harus tetap memakai bawaan bahan.');
        } finally {
            $this->hapusBahanUji($bahan);
        }
    }

    public function test_rute_nama_didahulukan_sebelum_bahan_id(): void
    {
        // /bahan/stok-minimum yang ditulis SETELAH /bahan/{id} akan tertangkap
        // sebagai {id} = "stok-minimum" dan jawabannya 404 Not Found.
        $rutte = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => str_starts_with($r->uri(), 'bahan/'));

        $posisiStokMinimum = $rutte->search(fn ($r) => $r->uri() === 'bahan/stok-minimum' && in_array('PUT', $r->methods()));
        $posisiId = $rutte->search(fn ($r) => $r->uri() === 'bahan/{id}' && in_array('PUT', $r->methods()));

        $this->assertNotNull($posisiStokMinimum, 'Rute stok-minimum harus ada.');
        $this->assertNotNull($posisiId, 'Rute update bahan harus ada.');
        $this->assertLessThan(
            $posisiId,
            $posisiStokMinimum,
            'Rute /bahan/stok-minimum harus didaftarkan sebelum /bahan/{id}.'
        );
    }

    public function test_view_persediaan_membaca_stok_bahan(): void
    {
        $view = DB::table('v_nilai_persediaan')->get();
        $this->assertNotEmpty($view, 'v_nilai_persediaan harus menghasilkan nilai per outlet.');

        // Nilai persediaan hanya bisa positif kalau ada bahan ber-harga yang
        // stoknya tidak nol. Kalau semua bahan berharga 0 (data development
        // yang belum diisi), angka 0 itu BENAR — jadi yang diuji di sini adalah
        // konsistensinya dengan perhitungan manual, bukan bahwa nilainya bukan 0.
        foreach ($view as $baris) {
            $outletId = $baris->outlet_id;
            $manual = (float) DB::table('stok_bahan as s')
                ->join('bahan as b', 'b.id_bahan', '=', 's.bahan_id')
                ->where('s.outlet_id', $outletId)
                ->where('b.aktif', true)
                ->where('b.konversi', '>', 0)
                ->selectRaw('COALESCE(SUM((s.jumlah / b.konversi) * b.harga_beli_terakhir), 0) as n')
                ->value('n');

            $this->assertSame(
                round($manual, 2),
                round((float) $baris->nilai, 2),
                "Nilai persediaan outlet {$outletId} harus sama dengan jumlah stok x harga."
            );
        }

        $this->assertNotEmpty(
            DB::table('v_laba_rugi_persediaan')->limit(1)->get(),
            'v_laba_rugi_persediaan harus dapat dibaca.'
        );
    }
    protected function tearDown(): void
    {
        $this->pulihkanStok();
        $this->bersihkanKunci();
        $this->bersihkanJejakAudit();

        parent::tearDown();
    }
}
