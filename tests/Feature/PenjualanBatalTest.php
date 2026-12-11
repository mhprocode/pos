<?php

namespace Tests\Feature;

use App\Models\Outlet;
use App\Models\Pesanan;
use App\Models\Pengguna;
use App\Models\Shift;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

/**
 * Pembatalan pesanan (`POST /penjualan/{id}/batalkan`) dan halaman detailnya.
 *
 * Endpoint ini paling berbahaya di antara yang belum punya tes: dia membatalkan
 * struk yang SUDAH dibayar, jadi menyentuh uang (laci kas), stok, dan jejak
 * audit. Tiga hal yang dijaga di sini:
 *
 * 1. Stok benar-benar kembali kalau `kembalikan_stok` diminta, dan tidak
 *    bergeser kalau tidak.
 * 2. Pesanan batal hilang dari perhitungan omzet — laporan tidak boleh tetap
 *    menghitung struk yang sudah dibatalkan.
 * 3. Penghapusan laci kas tidak dilakukan diam-diam. Kalau uang cash sudah
 *    diambil dari pelanggan, pembatalan TIDAK menyentuh saldo shift; yang
 *    berubah adalah `kas_seharusnya` di `v_kas_shift`, sehingga selisih uang
 *    fisik versus sisa expectation tetap terlihat saat shift ditutup. Itu
 *    perilaku yang benar: uang yang sudah keluar laci harus terlihat sebagai
 *    selisih, bukan hilang begitu saja.
 */
class PenjualanBatalTest extends TestCase
{
    use BukaKunciOutlet;

    private function owner(): Pengguna
    {
        return Pengguna::where('username', 'owner')->firstOrFail();
    }

    /** Buat pesanan sudah dibayar beserta satu item dan mutasi stoknya. */
    private function pesananDibayar(int $bahanId, float $harga, string $metodeJenis = 'tunai'): Pesanan
    {
        $outlet = Outlet::where('aktif', true)->orderBy('id')->firstOrFail();
        $shift = Shift::where('outlet_id', $outlet->id)->where('aktif', true)->orderBy('id')->firstOrFail();
        $metode = DB::table('metode_bayar')->where('jenis', $metodeJenis)->where('aktif', 1)->first();
        $kasir = Pengguna::where('username', 'kasir1')->firstOrFail();
        $produk = DB::table('produk')->where('aktif', 1)->orderBy('id_produk')->first();

        $id = DB::table('pesanan')->insertGetId([
            'outlet_id' => $outlet->id,
            'no_struk' => 'BATAL-UJI-' . uniqid(),
            'shift_id' => $shift->id,
            'kasir_id' => $kasir->id,
            'waktu' => now(),
            'jenis_pesanan' => 'bungkus',
            'subtotal' => $harga,
            'diskon' => 0,
            'total' => $harga,
            'metode_bayar_id' => $metode->id,
            'uang_diterima' => $harga,
            'status' => 'dibayar',
            'dibayar_pada' => now(),
        ]);

        DB::table('pesanan_item')->insert([
            'pesanan_id' => $id,
            'produk_id' => $produk->id_produk,
            'nama_produk' => $produk->nama,
            'harga_satuan' => $harga,
            'harga_opsi' => 0,
            'jumlah' => 1,
            'subtotal' => $harga,
            'hpp' => 0,
        ]);

        // Mutasi penjualan harus ada, karena sp_batalkan_pesanan membaca dari
        // buku mutasi berapa bahan yang harus dikembalikan — bukan dari resep.
        // Kalau tidak ada mutasi, pembatalan tidak mengembalikan apa pun.
        DB::statement('CALL sp_catat_mutasi_stok(?, ?, ?, ?, ?, ?, ?, ?)', [
            $outlet->id,
            $bahanId,
            'penjualan',
            -100,
            'pesanan',
            $id,
            $kasir->id,
            'Uji pembatalan',
        ]);

        return Pesanan::findOrFail($id);
    }

    /**
     * Total omset harian untuk satu outlet.
     *
     * View `v_omset_harian` mengekspos kolomnya dengan nama alias
     * `sum(...) AS omset`, bukan `omzet`. Nama itu dibaca sebagai fungsi MySQL
     * lama yang sudah dihapus, jadi saat view di-merge ke query luar dengan
     * nama kolom diberi backtick — seperti yang selalu dilakukan query builder
     * Laravel — MySQL tidak mengenali kolomnya dan query gagal. Karena itu
     * select mentah tanpa backtick, dan hasilnya dibaca lewat array cast.
     */
    private function omsetHarian(int $outletId, string $tanggal): float
    {
        $nilai = DB::select(
            'SELECT omset FROM v_omset_harian WHERE outlet_id = ? AND tanggal = ?',
            [$outletId, $tanggal]
        );

        if ($nilai === []) {
            return 0.0;
        }

        return (float) (((array) $nilai[0])['omset'] ?? 0);
    }

    private function bahan(): int
    {
        $baris = DB::table('stok_bahan')->where('jumlah', '>', 0)->orderBy('bahan_id')->first();
        $this->assertNotNull($baris, 'Butuh bahan dengan stok untuk menguji pembatalan.');

        return (int) $baris->bahan_id;
    }

    private function stok(int $bahanId): float
    {
        return (float) DB::table('stok_bahan')
            ->where('outlet_id', Outlet::where('aktif', true)->orderBy('id')->value('id'))
            ->where('bahan_id', $bahanId)
            ->value('jumlah');
    }

    public function test_pembatalan_dengan_pengembalian_stok_mengembalikan_bahan(): void
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);
        $this->simpanStok();
        $this->tandaiBatasPesanan();

        $bahanId = $this->bahan();

        // Stok dihitung SEBELUM pesanan dibuat: pembuatan pesanan memotong 100,
        // jadi kalau diukur sesudahnya, pembatalan akan terlihat seperti tidak
        // mengembalikan apa pun.
        $stokAwal = $this->stok($bahanId);
        $pesanan = $this->pesananDibayar($bahanId, 50000);

        $this->assertEqualsWithDelta(
            $stokAwal - 100,
            $this->stok($bahanId),
            0.001,
            'Penjualan seharusnya memotong bahan.'
        );

        $resp = $this->actingAs($owner)->post("/penjualan/{$pesanan->id}/batalkan", [
            'alasan' => 'Pelanggan membatalkan',
            'kembalikan_stok' => true,
        ]);

        $resp->assertSessionHas('sukses');

        $pesanan->refresh();
        $this->assertSame('batal', $pesanan->status);
        $this->assertSame('Pelanggan membatalkan', $pesanan->alasan_batal);
        $this->assertNotNull($pesanan->dibatalkan_pada);
        $this->assertSame($owner->id, (int) $pesanan->dibatalkan_oleh);

        $this->assertEqualsWithDelta(
            $stokAwal,
            $this->stok($bahanId),
            0.001,
            'Bahan tidak kembali ke stok setelah pembatalan.'
        );

        $mutasiBatal = DB::table('mutasi_stok')
            ->where('referensi_tipe', 'pesanan')
            ->where('referensi_id', $pesanan->id)
            ->where('jenis', 'batal_jual')
            ->get();
        $this->assertCount(1, $mutasiBatal);
        $this->assertEqualsWithDelta(100.0, (float) $mutasiBatal->first()->jumlah, 0.001);

        // Pembatalan uang dan stok harus bisa ditelusuri.
        $jejak = DB::table('log_aktivitas')->where('aksi', 'pesanan.batal')->first();
        $this->assertNotNull($jejak, 'Pembatalan tidak menulis jejak audit.');
        $this->assertSame((string) $pesanan->id, (string) $jejak->referensi_id);
    }

    public function test_pembatalan_tanpa_pengembalian_stok_tidak_menggerakkan_bahan(): void
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);
        $this->simpanStok();
        $this->tandaiBatasPesanan();

        $bahanId = $this->bahan();
        $stokAwal = $this->stok($bahanId);
        $pesanan = $this->pesananDibayar($bahanId, 50000);

        $this->actingAs($owner)->post("/penjualan/{$pesanan->id}/batalkan", [
            'alasan' => 'Barang sudah dimakan, tidak bisa dikembalikan',
            'kembalikan_stok' => false,
        ])->assertSessionHas('sukses');

        $pesanan->refresh();
        $this->assertSame('batal', $pesanan->status);

        // Stok tetap terkurang: barang benar-benar sudah keluar.
        $this->assertEqualsWithDelta(
            $stokAwal - 100,
            $this->stok($bahanId),
            0.001,
            'Bahan kembali ke stok padahal pembatalan diminta tanpa pengembalian.'
        );

        $this->assertSame(0, DB::table('mutasi_stok')
            ->where('referensi_tipe', 'pesanan')
            ->where('referensi_id', $pesanan->id)
            ->where('jenis', 'batal_jual')
            ->count());
    }

    public function test_pesanan_yang_sudah_dibatalkan_tidak_bisa_dibatalkan_lagi(): void
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);
        $this->simpanStok();
        $this->tandaiBatasPesanan();

        $pesanan = $this->pesananDibayar($this->bahan(), 50000);

        $this->actingAs($owner)->post("/penjualan/{$pesanan->id}/batalkan", [
            'alasan' => 'Pembatalan pertama',
            'kembalikan_stok' => false,
        ])->assertSessionHas('sukses');

        // Batal kedua harus ditolak dengan pesan jelas, bukan diam-diam menimpa.
        $resp = $this->actingAs($owner)->post("/penjualan/{$pesanan->id}/batalkan", [
            'alasan' => 'Pembatalan kedua',
            'kembalikan_stok' => false,
        ]);

        $resp->assertSessionHas('error');
        $this->assertStringContainsString(
            'sudah dibatalkan',
            session('error')
        );

        $pesanan->refresh();
        $this->assertSame('Pembatalan pertama', $pesanan->alasan_batal, 'Alasan tertimpa oleh pembatalan kedua.');
    }

    public function test_pembatalan_menuntut_alasan(): void
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);
        $this->simpanStok();
        $this->tandaiBatasPesanan();

        $pesanan = $this->pesananDibayar($this->bahan(), 50000);

        // Tanpa alasan, pembatalan tidak boleh jalan: audit tanpa alasan tidak
        // bisa ditindaklanjuti.
        $this->actingAs($owner)->post("/penjualan/{$pesanan->id}/batalkan", [
            'kembalikan_stok' => true,
        ])->assertSessionHasErrors('alasan');

        $this->assertSame('dibayar', $pesanan->fresh()->status);
    }

    public function test_struk_yang_dibatalkan_hilang_dari_omset_harian(): void
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);
        $this->simpanStok();
        $this->tandaiBatasPesanan();

        $pesanan = $this->pesananDibayar($this->bahan(), 50000);

        $sebelum = $this->omsetHarian($pesanan->outlet_id, $pesanan->tanggal->toDateString());
        $this->assertGreaterThanOrEqual(50000, $sebelum, 'Omzet harian harus menghitung pesanan yang baru dibuat.');

        $this->actingAs($owner)->post("/penjualan/{$pesanan->id}/batalkan", [
            'alasan' => 'Pelanggan batal',
            'kembalikan_stok' => false,
        ])->assertSessionHas('sukses');

        $sesudah = $this->omsetHarian($pesanan->outlet_id, $pesanan->tanggal->toDateString());

        $this->assertEqualsWithDelta($sebelum - 50000, $sesudah, 0.001, 'Omzet harian masih menghitung struk yang dibatalkan.');
    }

    public function test_pembatalan_menurunkan_kas_seharusnya_tanpa_menyentuh_laci(): void
    {
        // Uang cash tidak dihapus dari laci oleh pembatalan; yang berubah adalah
        // ekspektasi. Kalau uangnya sudah kembali ke pelanggan, selisih fisik
        // versus ekspektasi akan menunjukinya saat shift ditutup — dan itu lebih
        // aman daripada menghapus uang secara diam-diam.
        $owner = $this->owner();
        $this->tanpaKunci($owner);
        $this->simpanStok();
        $this->tandaiBatasPesanan();

        $pesanan = $this->pesananDibayar($this->bahan(), 50000, 'tunai');

        $kasShiftId = DB::table('kas_shift')->insertGetId([
            'outlet_id' => $pesanan->outlet_id,
            'tanggal' => $pesanan->tanggal,
            'shift_id' => $pesanan->shift_id,
            'kasir_id' => $pesanan->kasir_id,
            'modal_awal' => 100000,
        ]);

        $sebelum = (float) DB::table('v_kas_shift')->where('id', $kasShiftId)->value('kas_seharusnya');
        $this->assertEqualsWithDelta(150000, $sebelum, 0.001, 'Modal awal + penjualan cash harus masuk kas seharusnya.');

        $this->actingAs($owner)->post("/penjualan/{$pesanan->id}/batalkan", [
            'alasan' => 'Pelanggan mengembalikan uang',
            'kembalikan_stok' => false,
        ])->assertSessionHas('sukses');

        $sesudah = (float) DB::table('v_kas_shift')->where('id', $kasShiftId)->value('kas_seharusnya');

        $this->assertEqualsWithDelta(
            $sebelum - 50000,
            $sesudah,
            0.001,
            'Kas seharusnya harus turun sebesar nilai struk yang dibatalkan.'
        );
    }

    public function test_halaman_detail_struk_dan_tiket_bisa_diakses(): void
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);
        $this->simpanStok();
        $this->tandaiBatasPesanan();

        $pesanan = $this->pesananDibayar($this->bahan(), 50000);

        $this->actingAs($owner)->get("/penjualan/{$pesanan->id}")->assertStatus(200);
        $this->actingAs($owner)->get("/penjualan/{$pesanan->id}/tiket")->assertStatus(200);
    }
}
