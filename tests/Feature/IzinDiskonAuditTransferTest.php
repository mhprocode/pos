<?php

namespace Tests\Feature;

use App\Models\Bahan;
use App\Models\MetodeBayar;
use App\Models\Outlet;
use App\Models\Pengaturan;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Shift;
use App\Models\TransferStok;
use App\Support\Diskon;
use App\Support\Izin;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

/**
 * Kontrol internal: matriks izin, plafon diskon, jejak audit, transfer outlet.
 *
 * Keempatnya diuji lewat endpoint sungguhan, bukan dengan memanggil kelas
 * pendukung secara langsung. Alasannya persis yang ditemukan sebelumnya: aturan
 * yang "benar" di kelasnya bisa tetap tidak berlaku kalau tidak ada yang
 * memanggilnya dari rute yang dilindungi middleware.
 *
 * Semua tes membersihkan sisa barisnya sendiri. Baris uji tidak boleh
 * tersisa karena satu eksekusi berikutnya akan ikut membacanya dan gagal tanpa
 * alasan yang jelas.
 */
class IzinDiskonAuditTransferTest extends TestCase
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

    private function admin(): Pengguna
    {
        return Pengguna::where('peran', 'admin')->firstOrFail();
    }

    private function outletPertama(): Outlet
    {
        return Outlet::orderBy('id')->firstOrFail();
    }

    private function outletKedua(): Outlet
    {
        return Outlet::where('id', '!=', $this->outletPertama()->id)->firstOrFail();
    }

    private function shiftOutlet(Outlet $outlet): Shift
    {
        return Shift::where('outlet_id', $outlet->id)->where('aktif', true)->firstOrFail();
    }

    protected function tearDown(): void
    {
        // Pulihkan stok dulu: sekaligus membuang mutasi yatim dan pembelian uji
        // yang dibuat tes. Kalau dilewati, setiap `php artisan test` menambah
        // koreksi ke buku mutasi dan stock_ledger tidak lagi cocok dengan stok.
        $this->pulihkanStok();

        // Jejak audit yang ditulis tes dibersihkan berdasarkan penanda di
        // keterangan, jadi log asli tidak ikut terhapus.
        DB::table('log_aktivitas')
            ->where('keterangan', 'like', '%[UJI-AUDIT]%')
            ->delete();

        // Transfer harus dihapus lengkap dengan item dan mutasinya. Kalau
        // hanya tabel transfer yang dikosongkan, mutasi yatimnya akan membuat
        // laporan mutasi stok salah pada eksekusi berikutnya.
        $ids = DB::table('transfer_stok')->pluck('id');

        if ($ids->isNotEmpty()) {
            DB::table('mutasi_stok')
                ->where('referensi_tipe', 'transfer_stok')
                ->whereIn('referensi_id', $ids)
                ->delete();

            DB::table('transfer_stok')->whereIn('id', $ids)->delete();
        }

        $this->bersihkanPesananUji();

        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // 1. Matriks hak akses (PRD 9.1)
    // ------------------------------------------------------------------

    public function test_admin_ditolak_membuka_halaman_pengaturan(): void
    {
        $this->actingAs($this->admin())
            ->get('/pengaturan')
            ->assertForbidden();
    }

    public function test_admin_ditolak_menulis_pengaturan_walau_mengetik_url(): void
    {
        $jumlahAwal = Outlet::count();

        // Menembak endpoint langsung adalah cara menyamarkan UI tidak
        // berlaku sebagai proteksi.
        $this->actingAs($this->admin())
            ->post('/pengaturan/outlet', [
                'kode' => 'ZZZ',
                'nama' => 'Outlet Ilegal [UJI-AUDIT]',
                'alamat' => 'Alamat uji',
            ])
            ->assertForbidden();

        $this->assertSame($jumlahAwal, Outlet::count(), 'Admin tidak boleh membuat outlet.');
        $this->assertDatabaseMissing('outlet', ['nama' => 'Outlet Ilegal [UJI-AUDIT]']);
    }

    public function test_admin_tidak_bisa_menulis_penggajian_tetapi_bisa_membaca(): void
    {
        $admin = $this->admin();

        // PRD 9.1: Penggajian = "Lihat" untuk admin.
        $this->actingAs($admin)->get('/penggajian')->assertOk();

        $this->actingAs($admin)
            ->post('/penggajian', [
                'periode_mulai' => now()->startOfMonth()->toDateString(),
                'periode_selesai' => now()->endOfMonth()->toDateString(),
            ])
            ->assertForbidden();
    }

    public function test_admin_tidak_bisa_membaca_jejak_audit(): void
    {
        $this->actingAs($this->admin())->get('/log-aktivitas')->assertForbidden();
        $this->actingAs($this->admin())->get('/log-aktivitas/data')->assertForbidden();
    }

    public function test_owner_tetap_bisa_semua_yang_dikunci(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->get('/pengaturan')->assertOk();
        $this->actingAs($owner)->get('/penggajian')->assertOk();
        $this->actingAs($owner)->get('/log-aktivitas')->assertOk();
        $this->actingAs($owner)->get('/transfer')->assertOk();
    }

    public function test_menu_pengaturan_tidak_muncul_untuk_admin(): void
    {
        // Menu dan penolakan server harus sepakat. Kalau menu masih muncul,
        // admin akan kissedback 403 dan menganggap aplikasinya rusak.
        $halaman = $this->actingAs($this->admin())->get('/dashboard')->assertOk();

        $html = $halaman->getContent();
        $this->assertStringNotContainsString(route('web.pengaturan.index'), $html);
        $this->assertStringNotContainsString(route('web.log.index'), $html);
        // Tapi modul yang boleh dibuka admin tetap ada.
        $this->assertStringContainsString(route('web.penjualan.index'), $html);
    }

    public function test_peta_izin_berhenti_di_batas_titik(): void
    {
        // Aturan penggajian (admin tidak boleh tulis) tidak boleh ikut
        // menyentuh modul lain yang namanya diawali sama, mis. absensi.
        $this->assertFalse(Izin::boleh('web.karyawan.penggajian.finalkan', 'POST', 'admin'));
        $this->assertTrue(Izin::boleh('web.karyawan.penggajian.slip', 'GET', 'admin'));
        $this->assertTrue(Izin::boleh('web.karyawan.absensi.jadwal.store', 'POST', 'admin'));
        $this->assertTrue(Izin::boleh('web.karyawan.index.update', 'PUT', 'admin'));

        $this->assertTrue(Izin::boleh('web.pengaturan.index', 'GET', 'owner'));
        $this->assertFalse(Izin::boleh('web.pengaturan.index', 'GET', 'admin'));
        // Rute tanpa nama dibiarkan lewat: menutupnya akan memberi 403 pada
        // hal yang tidak ada kaitannya dengan hak akses.
        $this->assertTrue(Izin::boleh(null, 'GET', 'admin'));
    }

    // ------------------------------------------------------------------
    // 2. Plafon diskon manual
    // ------------------------------------------------------------------

    public function test_diskon_di_bawah_ambang_tidak_perlu_alasan(): void
    {
        $hasil = Diskon::proses(2000, 100000, null, $this->admin());

        $this->assertSame(2000.0, $hasil['diskon']);
        $this->assertSame(2.0, $hasil['diskon_persen']);
        $this->assertNull($hasil['diskon_disetujui_oleh']);
    }

    public function test_diskon_di_atas_ambang_wajib_alasan(): void
    {
        $this->expectException(ValidationException::class);

        // 10% melewati ambang 5% tapi masih di bawah plafon 10%... tepat di
        // plafon, jadi pakai 8% supaya yang diuji adalah aturan alasan.
        Diskon::proses(8000, 100000, null, $this->admin());
    }

    public function test_diskon_di_atas_plafon_hanya_boleh_owner(): void
    {
        try {
            Diskon::proses(30000, 100000, 'Diskon merchandising', $this->admin());
            $this->fail('Admin seharusnya ditolak saat diskon melewati plafon.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('owner', $e->getMessage());
        }

        // Owner boleh, dan tercatat sebagai diskon yang disetujui atasan.
        $hasil = Diskon::proses(30000, 100000, 'Diskon merchandising', $this->owner());

        $this->assertSame(30.0, $hasil['diskon_persen']);
        $this->assertSame($this->owner()->id, $hasil['diskon_disetujui_oleh']);
        $this->assertSame($this->owner()->id, $hasil['diskon_oleh']);
    }

    public function test_diskon_lebih_besar_dari_belanjaan_ditolak(): void
    {
        $this->expectException(ValidationException::class);

        Diskon::proses(50000, 10000, 'ubah hasil', $this->owner());
    }

    public function test_pembayaran_pos_menolak_diskon_di_atas_plafon_dari_admin(): void
    {
        $outlet = $this->outletPertama();

        $produk = Produk::where('aktif', 1)->firstOrFail();

        // Diskon SETENGAH subtotal: cukup di bawah total (jadi bukan-trigger
        // aturan "diskon melebihi belanjaan"), tapi 50% — jauh di atas plafon.
        $harga = (float) (Produk::find($produk->id_produk)->harga_jual ?: 10000);

        $resp = $this->actingAs($this->admin())->post('/kasir/bayar', [
            'outlet_id' => $outlet->id,
            'shift_id' => $this->shiftOutlet($outlet)->id,
            'jenis_pesanan' => 'makan_di_tempat',
            'metode_bayar_id' => MetodeBayar::where('jenis', 'tunai')->value('id'),
            'diskon' => $harga / 2,
            'diskon_alasan' => 'diskon uji',
            'items' => [['produk_id' => $produk->id_produk, 'jumlah' => 1]],
        ]);

        // Tidak boleh 500, dan tidak boleh mencatat pembayaran. Kasir harus
        // melihat alasan penolakan, bukan galat database generik.
        $this->assertContains($resp->status(), [302, 422]);
        $resp->assertSessionHas('error');

        $pesan = session('error');
        $this->assertStringContainsString('melewati batas', (string) $pesan);
        $this->assertStringContainsString('owner', (string) $pesan);

        // Penolakan diskon terjadi SETELAH header pesanan dibuat, jadi draf
        // itu harus ikut dibuang. Kalau tidak, setiap diskon yang ditolak
        // menyisakan pesanan yang tidak pernah dibayar di daftar kasir dan
        // nomor struk berikutnya meloncat.
        $this->assertSame(0, DB::table('pesanan')->where('id', '>', $this->batasPesanan)->count());
    }

    public function test_plafon_diskon_bisa_diubah_owner_dan_tercatat(): void
    {
        $sebelum = Pengaturan::get('diskon_maks_persen');

        $resp = $this->actingAs($this->owner())->post('/pengaturan/sistem', [
            'pajak_persen' => Pengaturan::get('pajak_persen', 0),
            'potongan_telat_per_menit' => Pengaturan::get('potongan_telat_per_menit', 0),
            'hari_kerja_per_bulan' => Pengaturan::get('hari_kerja_per_bulan', 26),
            'diskon_maks_persen' => 25,
            'diskon_wajib_alasan_persen' => 5,
        ]);

        $resp->assertSessionHas('sukses');
        $this->assertSame('25', Pengaturan::get('diskon_maks_persen'));

        $this->assertDatabaseHas('log_aktivitas', [
            'aksi' => 'pengaturan.sistem',
            'tabel' => 'pengaturan',
        ]);

        Pengaturan::updateOrCreate(['kunci' => 'diskon_maks_persen'], ['nilai' => (string) $sebelum]);
    }

    // ------------------------------------------------------------------
    // 3. Jejak audit
    // ------------------------------------------------------------------

    public function test_koreksi_stok_menulis_jejak_dengan_nilai_lama_dan_baru(): void
    {
        $outlet = $this->outletPertama();
        $bahan = Bahan::where('aktif', 1)->firstOrFail();

        $stokRow = DB::table('stok_bahan')
            ->where('outlet_id', $outlet->id)->where('bahan_id', $bahan->id_bahan)->first();

        // Harus BERUBAH dari stok sekarang: koreksi dengan angka yang sama
        // memang tidak dicatat sama sekali (dan itu perilaku yang benar).
        $target = $stokRow
            ? ((float) $stokRow->jumlah / max((float) $bahan->konversi, 1)) + 2
            : 3.0;

        $resp = $this->actingAs($this->admin())->post('/bahan/koreksi', [
            'outlet_id' => $outlet->id,
            'bahan_id' => $bahan->id_bahan,
            'stok_fisik' => $target,
            'alasan' => 'Koreksi uji [UJI-AUDIT]',
        ]);

        $resp->assertSessionHas('sukses');

        // Dicari lewat tabel + referensi, bukan penanda teks di keterangan:
        // keterangan dipotong 255 karakter, jadi penanda di ujung kalimat bisa
        // hilang tanpa membuat jejaknya salah.
        $baris = DB::table('log_aktivitas')
            ->where('aksi', 'stok.koreksi')
            ->where('tabel', 'stok_bahan')
            ->where('referensi_id', $bahan->id_bahan.'/'.$outlet->id)
            ->where('pengguna_id', $this->admin()->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($baris, 'Koreksi stok harus meninggalkan jejak.');
        $this->assertNotNull($baris->sesudah, 'Jejak harus menyimpan nilai baru.');
        $this->assertNotNull($baris->sebelum, 'Jejak harus menyimpan nilai lama.');
        $this->assertSame($this->admin()->id, (int) $baris->pengguna_id);
    }

    public function test_halaman_log_menyaring_berdasarkan_aksi_dan_pengguna(): void
    {
        $aksiUnik = 'uji.filter.'.uniqid();

        DB::table('log_aktivitas')->insert([
            'pengguna_id' => $this->admin()->id,
            'aksi' => $aksiUnik,
            'tabel' => 'bahan',
            'keterangan' => 'baris uji filter [UJI-AUDIT]',
            'ip' => '127.0.0.1',
            'dibuat_pada' => now(),
        ]);

        $resp = $this->actingAs($this->owner())
            ->get('/log-aktivitas/data?draw=1&start=0&length=10&aksi='.$aksiUnik)
            ->assertOk();

        $json = $resp->json();
        $this->assertSame(1, $json['recordsFiltered']);
        // Kolom tabel dirender jadi HTML (badge), jadi yang diperiksa adalah
        // isinya, bukan string mentah.
        $this->assertStringContainsString($aksiUnik, $json['data'][0]['aksi']);

        DB::table('log_aktivitas')->where('aksi', $aksiUnik)->delete();
    }

    public function test_aksi_tidak_dikenal_tetap_ditampilkan_tanpa_membocorkan_sql(): void
    {
        $aksiUnik = "uji'; DROP TABLE bahan; -- ".uniqid();

        DB::table('log_aktivitas')->insert([
            'pengguna_id' => null,
            'aksi' => $aksiUnik,
            'keterangan' => 'xss [UJI-AUDIT]',
            'dibuat_pada' => now(),
        ]);

        $resp = $this->actingAs($this->owner())
            ->get('/log-aktivitas/data?draw=1&start=0&length=10&aksi='.urlencode($aksiUnik))
            ->assertOk();

        // Kalau filter tidak divalidasi, nilai ini jadi SQL dan seluruh
        // kueri gagal.
        $this->assertSame(1, $resp->json()['recordsFiltered']);
        $this->assertDatabaseCount('bahan', Bahan::count());

        DB::table('log_aktivitas')->where('aksi', $aksiUnik)->delete();
    }

    // ------------------------------------------------------------------
    // 4. Transfer antar outlet
    // ------------------------------------------------------------------

    public function test_transfer_draf_tidak_menggerakkan_stok(): void
    {
        [$transfer, $bahan, $asal, $tujuan] = $this->buatTransferDraf();

        $stokAsalSebelum = $this->stok($bahan->id_bahan, $asal->id);
        $stokTujuanSebelum = $this->stok($bahan->id_bahan, $tujuan->id);

        $this->assertSame('draft', $transfer->status);
        $this->assertSame($stokAsalSebelum, $this->stok($bahan->id_bahan, $asal->id));
        $this->assertSame($stokTujuanSebelum, $this->stok($bahan->id_bahan, $tujuan->id));
    }

    public function test_memproses_transfer_memindahkan_stok_dua_arah(): void
    {
        [$transfer, $bahan, $asal, $tujuan] = $this->buatTransferDraf();

        $asalSebelum = $this->stok($bahan->id_bahan, $asal->id);
        $tujuanSebelum = $this->stok($bahan->id_bahan, $tujuan->id);
        $jumlah = (float) $transfer->item->first()->jumlah;

        $resp = $this->actingAs($this->admin())
            ->post("/transfer/{$transfer->id}/proses")
            ->assertRedirect();

        $resp->assertSessionHas('sukses');

        $transfer->refresh();
        $this->assertSame('diproses', $transfer->status);

        $this->assertEqualsWithDelta(
            $asalSebelum - $jumlah,
            $this->stok($bahan->id_bahan, $asal->id),
            0.001,
            'Stok outlet asal harus berkurang.'
        );
        $this->assertEqualsWithDelta(
            $tujuanSebelum + $jumlah,
            $this->stok($bahan->id_bahan, $tujuan->id),
            0.001,
            'Stok outlet tujuan harus bertambah.'
        );

        // Dua baris mutasi: keluar dari asal, masuk ke tujuan.
        $mutasi = DB::table('mutasi_stok')
            ->where('referensi_tipe', 'transfer_stok')
            ->where('referensi_id', $transfer->id)
            ->get();

        $this->assertCount(2, $mutasi);
        $this->assertEqualsCanonicalizing(
            ['transfer_keluar', 'transfer_masuk'],
            $mutasi->pluck('jenis')->all()
        );
        $this->assertEqualsWithDelta(
            $jumlah,
            abs((float) $mutasi->first()->jumlah),
            0.001,
            'Keluar harus negatif dan masuk positif dengan besar sama.'
        );

        $this->assertDatabaseHas('log_aktivitas', [
            'aksi' => 'stok.transfer',
            'tabel' => 'transfer_stok',
            'referensi_id' => (string) $transfer->id,
        ]);
    }

    public function test_transfer_ditolak_kalau_stok_asal_kurang(): void
    {
        [$transfer, $bahan, $asal] = $this->buatTransferDraf();

        // Naikkan jumlah melewati stok yang tersedia.
        $transfer->item->first()->update([
            'jumlah' => $this->stok($bahan->id_bahan, $asal->id) + 1000,
        ]);

        $resp = $this->actingAs($this->admin())->post("/transfer/{$transfer->id}/proses");

        $resp->assertSessionHas('error');
        $transfer->refresh();
        $this->assertSame('draft', $transfer->status, 'Transfer gagal tidak boleh jadi terproses.');
        $this->assertSame(
            0,
            DB::table('mutasi_stok')->where('referensi_tipe', 'transfer_stok')->where('referensi_id', $transfer->id)->count()
        );
    }

    public function test_transfer_tidak_bisa_berkedua_outlet_sama(): void
    {
        $asal = $this->outletPertama();

        $resp = $this->actingAs($this->admin())->post('/transfer', [
            'outlet_asal_id' => $asal->id,
            'outlet_tujuan_id' => $asal->id,
            'tanggal' => now()->toDateString(),
            'bahan_id' => [Bahan::where('aktif', 1)->value('id_bahan')],
            'jumlah' => [1],
        ]);

        $resp->assertSessionHasErrors('outlet_tujuan_id');
        $this->assertSame(0, TransferStok::where('outlet_asal_id', $asal->id)->where('outlet_tujuan_id', $asal->id)->count());
    }

    public function test_transfer_yang_sudah_diproses_tidak_bisa_diproses_lagi(): void
    {
        [$transfer] = $this->buatTransferDraf();

        $this->actingAs($this->admin())->post("/transfer/{$transfer->id}/proses")->assertSessionHas('sukses');

        $resp = $this->actingAs($this->admin())->post("/transfer/{$transfer->id}/proses");
        $resp->assertSessionHas('error');

        $mutasi = DB::table('mutasi_stok')
            ->where('referensi_tipe', 'transfer_stok')
            ->where('referensi_id', $transfer->id)
            ->count();

        // Kalau diproses dua kali, stok akan berkurang dua kali.
        $this->assertSame(2, $mutasi);
    }

    public function test_transfer_sudah_diproses_tidak_bisa_dibatalkan(): void
    {
        [$transfer] = $this->buatTransferDraf();

        $this->actingAs($this->admin())->post("/transfer/{$transfer->id}/proses")->assertSessionHas('sukses');

        $resp = $this->actingAs($this->admin())->post("/transfer/{$transfer->id}/batal");
        $resp->assertSessionHas('error');

        $transfer->refresh();
        $this->assertSame('diproses', $transfer->status);
    }

    public function test_draf_bisa_dibatalkan_tanpa_menyentuh_stok(): void
    {
        [$transfer, $bahan, $asal] = $this->buatTransferDraf();
        $stokSebelum = $this->stok($bahan->id_bahan, $asal->id);

        $this->actingAs($this->admin())->post("/transfer/{$transfer->id}/batal")->assertSessionHas('sukses');

        $transfer->refresh();
        $this->assertSame('dibatalkan', $transfer->status);
        $this->assertSame($stokSebelum, $this->stok($bahan->id_bahan, $asal->id));
    }

    // ------------------------------------------------------------------
    // Helper
    // ------------------------------------------------------------------

    /** @return array{0:TransferStok,1:Bahan,2:Outlet,3:Outlet} */
    private function buatTransferDraf(): array
    {
        $asal = $this->outletPertama();
        $tujuan = $this->outletKedua();

        // Pilih bahan yang stoknya di outlet asal cukup untuk 1 (satuan resep).
        $bahan = DB::table('bahan as b')
            ->join('stok_bahan as sb', function ($j) use ($asal) {
                $j->on('sb.bahan_id', '=', 'b.id_bahan')->where('sb.outlet_id', '=', $asal->id);
            })
            ->where('b.aktif', 1)
            ->where('sb.jumlah', '>', 1)
            ->select('b.*')
            ->first();

        $this->assertNotNull($bahan, 'Butuh minimal satu bahan dengan stok di outlet asal.');
        $bahan = Bahan::findOrFail($bahan->id_bahan);

        $resp = $this->actingAs($this->admin())->post('/transfer', [
            'outlet_asal_id' => $asal->id,
            'outlet_tujuan_id' => $tujuan->id,
            'tanggal' => now()->toDateString(),
            'catatan' => 'Transfer uji [UJI-AUDIT]',
            'bahan_id' => [$bahan->id_bahan],
            // Diketik dalam satuan stok; database menyimpan satuan resep.
            'jumlah' => [(string) (1 / max((float) $bahan->konversi, 1))],
        ]);

        $resp->assertSessionHas('sukses');

        $transfer = TransferStok::orderByDesc('id')->firstOrFail();
        $transfer->load('item');

        return [$transfer, $bahan, $asal, $tujuan];
    }

    private function stok(int $bahanId, int $outletId): float
    {
        return (float) (DB::table('stok_bahan')
            ->where('bahan_id', $bahanId)
            ->where('outlet_id', $outletId)
            ->value('jumlah') ?? 0);
    }
}
