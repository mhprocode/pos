<?php

namespace Tests\Feature;

use App\Models\MetodeBayar;
use App\Models\Pengguna;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Filter daftar Transaksi (/penjualan) sempat mati diam-diam: komponen
 * x-pos.select tidak mendeklarasikan prop `id`, sehingga selector yang
 * dipakai JS tabel (#trx-status dst.) tidak pernah ada di DOM dan listener
 * change tidak pernah terpasang. Tes ini mengunci dua lapis:
 *  - komponen merender id yang diberikan halaman;
 *  - endpoint data benar-benar menyaring status/jenis/metode_id.
 */
class FilterTransaksiTest extends TestCase
{
    private function owner(): Pengguna
    {
        return Pengguna::where('peran', 'owner')->firstOrFail();
    }

    public function test_komponen_select_merender_id_kustom(): void
    {
        $html = view('components.pos.select', [
            'name' => 'status', 'id' => 'trx-status',
            'options' => ['draft' => 'Draf'],
        ])->render();

        $this->assertStringContainsString('id="trx-status"', $html);
    }

    public function test_komponen_date_dan_bulan_merender_id_kustom(): void
    {
        $date = view('components.pos.date', ['name' => 'tanggal', 'id' => 'absen-tanggal'])->render();
        $bulan = view('components.pos.bulan', ['name' => 'bulan', 'id' => 'biaya-bulan'])->render();

        $this->assertStringContainsString('id="absen-tanggal"', $date);
        $this->assertStringContainsString('id="biaya-bulan"', $bulan);
    }

    /** Pasang PIN known lalu buka kunci outlet (middleware ButuhKunciOutlet). */
    private function bukaKunciOutlet(int $outletId): Pengguna
    {
        $owner = $this->owner();
        DB::table('outlet')->where('id', $outletId)
            ->update(['pin_outlet' => Hash::make('1111')]);
        $this->actingAs($owner)->post('/kunci-outlet/buka', ['outlet_id' => $outletId, 'pin' => '1111']);

        return $owner;
    }

    public function test_halaman_kasir_mengirim_peta_opsi_ke_browser(): void
    {
        $owner = $this->bukaKunciOutlet((int) DB::table('outlet')->value('id'));
        $res = $this->actingAs($owner)->get('/kasir');
        $res->assertStatus(200);
        $res->assertSee('const PRODUK_OPSI =', false);
        // Data lokal punya grup "Level Pedas" / "Extra / Tambahan" — buktinya
        // harus ikut masuk ke JSON yang dibaca JS, bukan cuma ada di DB.
        $html = $res->getContent();
        $this->assertTrue(
            str_contains($html, 'Level Pedas') || str_contains($html, 'Extra / Tambahan')
                || str_contains($html, 'Extra'),
            'Peta opsi kosong: grup_opsi tidak ikut dirender.'
        );
        $this->assertStringContainsString('modalProdukOpsi', $html);
    }

    public function test_endpoint_data_menyaring_status_jenis_dan_metode(): void
    {
        $outletId = (int) DB::table('outlet')->value('id');
        $owner = $this->bukaKunciOutlet($outletId);

        // ground truth dari DB TANPA scope tanggal (data() menyaring tanggal
        // hanya saat dari/sampai dikirim; baris < pageLength, aman paginasi)
        $draftSemua = DB::table('pesanan')->where('status', 'draft')->count();
        $bungkus = DB::table('pesanan')->where('status', 'draft')->where('jenis_pesanan', 'bungkus')->count();

        $res = $this->actingAs($owner)->getJson('/penjualan/data?status=draft')->assertStatus(200);
        $this->assertLessThan(25, $draftSemua, 'Asumsi: hasil di bawah pageLength.');
        $this->assertCount($draftSemua, $res->json('data'), 'Filter status=draft harus sebaris dengan DB.');

        $res2 = $this->actingAs($owner)->getJson('/penjualan/data?status=draft&jenis=bungkus')->assertStatus(200);
        $this->assertCount($bungkus, $res2->json('data'), 'Filter jenis=bungkus ikut bekerja.');

        $metodeQris = MetodeBayar::where('nama', 'like', '%QRIS%')->value('id')
            ?? MetodeBayar::orderBy('id')->value('id');
        $lunasMetode = DB::table('pesanan')->where('status', 'dibayar')->where('metode_bayar_id', $metodeQris)->count();
        $res3 = $this->actingAs($owner)->getJson('/penjualan/data?status=dibayar&metode_id='.$metodeQris)->assertStatus(200);
        $this->assertCount($lunasMetode, $res3->json('data'), 'Filter metode_id ikut bekerja.');
    }
}
