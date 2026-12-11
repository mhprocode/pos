<?php

namespace Tests\Feature;

use App\Models\BiayaOperasional;
use App\Models\Outlet;
use App\Models\Pengguna;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

/**
 * Penjaga kesehatan halaman.
 *
 * Tes status 200 saja tidak cukup: view bisa mengembalikan 200 sambil
 * menyisipkan halaman exception Laravel, dan itu baru ketahuan saat user
 * membukanya. TestCase::withoutExceptionHandling() membuat exception apa pun
 * menggagalkan tes di sini, bukan di tangan user.
 */
class KesehatanHalamanTest extends TestCase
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

    /** Halaman yang wajib bisa dibuka setiap hari oleh owner/admin. */
    private function halamanUmum(): array
    {
        return [
            '/dashboard',
            '/kasir',
            '/penjualan',
            '/bahan',
            '/bahan/mutasi',
            '/produk',
            '/pembelian',
            '/pembelian/create',
            '/karyawan',
            '/absensi',
            '/penggajian',
            '/kas-shift',
            '/biaya',
            '/stok-shift',
            '/stok-shift/selisih',
            '/laporan',
            '/pengaturan',
        ];
    }

    public function test_halaman_dirender_tanpa_exception(): void
    {
        $owner = $this->owner();
        $gagal = [];

        foreach ($this->halamanUmum() as $url) {
            $res = $this->actingAs($owner)->get($url);

            if ($res->status() !== 200) {
                $gagal[] = $url.' → HTTP '.$res->status();
                continue;
            }

            // Guard tambahan: controller bisa mengembalikan 200 sambil
            // merender halaman exception. Itu bukan "sehat".
            $html = $res->getContent();
            foreach (['Whoops, looks like something went wrong', 'Undefined variable', 'Whoops, this looks bad'] as $pola) {
                if (stripos($html, $pola) !== false) {
                    $gagal[] = $url.' → memuat "'.$pola.'"';
                }
            }
        }

        $this->assertSame([], $gagal, "Halaman rusak:\n - ".implode("\n - ", $gagal));
    }

    public function test_halaman_detail_dirender_tanpa_exception(): void
    {
        $owner = $this->owner();

        $pesanan = DB::table('pesanan')->min('id');
        $beli = DB::table('pembelian')->min('id');
        $produk = DB::table('produk')->min('id_produk');

        if ($pesanan) {
            $this->actingAs($owner)->get('/penjualan/'.$pesanan)->assertStatus(200);
        }
        if ($beli) {
            $this->actingAs($owner)->get('/pembelian/'.$beli)->assertStatus(200);
        }
        if ($produk) {
            $this->actingAs($owner)->get('/produk/'.$produk.'/resep')->assertStatus(200);
        }

        $this->assertTrue(true);
    }

    /**
     * Regresi: saat redesign, kolom "Analisis Pengeluaran per Kategori" hilang
     * dari /biaya dan controller berhenti mengirim $kategoriBreakdown, sehingga
     * pemilik tidak bisa melihat ke mana uang operasional pergi.
     */
    public function test_biaya_menampilkan_analisis_per_kategori(): void
    {
        $res = $this->actingAs($this->owner())->get('/biaya');

        $res->assertStatus(200);
        $res->assertSee('Analisis Pengeluaran per Kategori');

        // Kalau ada biaya bulan ini, kategori yang muncul harus benar-benar
        // berisi angka — bukan sekadar kerangka kartu kosong.
        $ada = BiayaOperasional::where('tanggal', '>=', now()->startOfMonth())->exists();
        if ($ada) {
            $kategori = BiayaOperasional::where('tanggal', '>=', now()->startOfMonth())
                ->value('kategori');
            $res->assertSee($kategori);
        }
    }

    /**
     * Regresi: tombol edit di baris /biaya dihapus saat redesign, membuat
     * BiayaOperasionalController::update() tidak terjangkau dari UI.
     */
    public function test_baris_biaya_memiliki_aksi_edit(): void
    {
        $res = $this->actingAs($this->owner())->get('/biaya/data', [
            'draw' => 1, 'start' => 0, 'length' => 5,
        ]);

        $res->assertStatus(200);
        $data = $res->json();

        $this->assertGreaterThan(0, $data['recordsTotal'] ?? 0, 'Harus ada biaya untuk diuji.');
        $aksi = $data['data'][0]['aksi'] ?? '';
        $this->assertStringContainsString('data-edit-biaya', $aksi,
            'Kolom aksi /biaya harus memuat tombol edit; tanpa itu update() tak terjangkau.');
    }

    /**
     * Alur edit yang dulu hilang: pemilik salah catat nominal, harus bisa
     * memperbaikinya tanpa menghapus dan membuat ulang catatan.
     */
    public function test_pemilik_bisa_memperbaiki_catatan_biaya(): void
    {
        $owner = $this->owner();
        $outlet = Outlet::first();

        $biaya = BiayaOperasional::create([
            'outlet_id' => $outlet->id,
            'tanggal' => now()->toDateString(),
            'kategori' => 'Listrik',
            'jumlah' => 100000,
            'keterangan' => 'Nilai salah eja',
            'dibuat_oleh' => $owner->id,
        ]);

        $res = $this->actingAs($owner)->put('/biaya/'.$biaya->id, [
            'outlet_id' => $outlet->id,
            'tanggal' => now()->toDateString(),
            'kategori' => 'Listrik',
            'jumlah' => 175000,
            'keterangan' => 'Sudah dikoreksi',
        ]);

        $res->assertSessionHas('sukses');
        $this->assertDatabaseHas('biaya_operasional', [
            'id' => $biaya->id,
            'jumlah' => 175000,
            'keterangan' => 'Sudah dikoreksi',
        ]);

        $biaya->delete();
    }

    /**
     * Pengaman kasir: halaman kasir harus bisa dibuka, tapi endpoint pembayaran
     * menolak keranjang kosong — bukan melempar 500.
     */
    public function test_pembayaran_menolak_keranjang_kosong(): void
    {
        $owner = $this->owner();
        $outlet = Outlet::first();
        $shift = DB::table('shift')->min('id');

        if (! $shift) {
            $this->markTestSkipped('Belum ada shift.');
        }

        $res = $this->actingAs($owner)->postJson('/kasir/bayar', [
            'outlet_id' => $outlet->id,
            'shift_id' => $shift,
            'jenis_pesanan' => 'bungkus',
            'metode_bayar_id' => 1,
            'items' => [],
        ]);

        $this->assertTrue(in_array($res->status(), [422, 419], true),
            'Keranjang kosong harus ditolak dengan 422, bukan '.$res->status());
    }
    protected function tearDown(): void
    {
        $this->pulihkanStok();
        $this->bersihkanKunci();
        $this->bersihkanJejakAudit();

        parent::tearDown();
    }
}