<?php

namespace Tests\Feature;

use App\Models\OpsiProduk;
use App\Models\Outlet;
use App\Models\Pengguna;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

/**
 * Tes untuk operasi UBAH yang sebelumnya tidak ada.
 *
 * Semua tabel master harus bisa dikoreksi dari aplikasi. Kalau tidak, satu
 * kesalahan ketik berarti menghapus lalu membuat ulang — yang memutus id dan
 * semua riwayat yang menunjuk ke sana. Tabel yang memang tidak boleh diubah
 * (pesanan, pembelian, penggajian, absensi) sengaja TIDAK diuji di sini:
 * immutable itu bagian dari integritas pembukuan, bukan kekurangan.
 */
class LengkapCrudTest extends TestCase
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

    /**
     * Buat akun uji. Database punya CHECK (peran <> 'kasir' OR outlet_id IS
     * NOT NULL), jadi akun kasir WAJIB diberi outlet.
     */
    private function buatAkun(string $prefix, string $peran = 'kasir'): Pengguna
    {
        return Pengguna::create([
            'username' => $prefix.uniqid(),
            'password_hash' => bcrypt('rahasia123'),
            'peran' => $peran,
            'outlet_id' => Outlet::first()->id,
            'aktif' => true,
            'wajib_ganti_password' => false,
        ]);
    }

    public function test_pemilik_bisa_menaikkan_peran_kasir_jadi_admin(): void
    {
        $owner = $this->owner();
        $kasir = $this->buatAkun('kasir_uji_');

        $res = $this->actingAs($owner)->put('/pengaturan/pengguna/'.$kasir->id, [
            'username' => $kasir->username,
            'peran' => 'admin',
            'outlet_id' => Outlet::first()->id,
        ]);

        $res->assertSessionHas('sukses');
        $this->assertDatabaseHas('pengguna', [
            'id' => $kasir->id,
            'peran' => 'admin',
        ]);

        $kasir->delete();
    }

    public function test_username_pengguna_harus_unik(): void
    {
        $owner = $this->owner();
        $kasir = $this->buatAkun('kasir_unik_');

        $res = $this->actingAs($owner)->put('/pengaturan/pengguna/'.$kasir->id, [
            'username' => $owner->username,   // sudah dipakai
            'peran' => 'kasir',
            'outlet_id' => Outlet::first()->id,
        ]);

        $res->assertSessionHasErrors('username');
        $this->assertDatabaseHas('pengguna', ['id' => $kasir->id, 'peran' => 'kasir']);

        $kasir->delete();
    }

    public function test_peran_owner_utama_tidak_bisa_diubah(): void
    {
        $owner = $this->owner();

        $res = $this->actingAs($owner)->put('/pengaturan/pengguna/'.$owner->id, [
            'username' => $owner->username,
            'peran' => 'kasir',
            'outlet_id' => Outlet::first()->id,
        ]);

        $res->assertSessionHas('error');
        // Owner utama harus tetap owner — kalau berubah, semua orang mengunci
        // diri dari halaman pengaturan.
        $this->assertDatabaseHas('pengguna', ['id' => $owner->id, 'peran' => 'owner']);
    }

    public function test_edit_pengguna_tidak_mengubah_password(): void
    {
        $owner = $this->owner();
        $kasir = $this->buatAkun('kasir_pw_');
        $sebelum = $kasir->password_hash;

        $this->actingAs($owner)->put('/pengaturan/pengguna/'.$kasir->id, [
            'username' => 'kasir_pw_'.uniqid().'_baru',
            'peran' => 'admin',
            'outlet_id' => Outlet::first()->id,
        ])->assertSessionHas('sukses');

        $this->assertSame($sebelum, $kasir->fresh()->password_hash,
            'Password tidak boleh ikut berubah lewat form edit — itu punya jalurnya sendiri.');

        $kasir->delete();
    }

    /**
     * Database punya CHECK (peran <> 'kasir' OR outlet_id IS NOT NULL).
     * Tanpa guard di controller, form edit akan jadi 500.
     */
    public function test_kasir_tanpa_outlet_ditolak_dengan_pesan_jelas(): void
    {
        $owner = $this->owner();
        $akun = $this->buatAkun('kasir_no_outlet_');

        $res = $this->actingAs($owner)->put('/pengaturan/pengguna/'.$akun->id, [
            'username' => $akun->username,
            'peran' => 'kasir',
            'outlet_id' => '',            // sengaja dikosongkan
        ]);

        $res->assertSessionHas('error');
        $this->assertStringContainsString(
            'wajib punya outlet',
            session('error')
        );

        $akun->delete();
    }

    public function test_pemilik_bisa_mengubah_jadwal_karyawan(): void
    {
        $owner = $this->owner();
        $karyawanId = DB::table('karyawan')->min('id');
        $shiftLain = DB::table('shift')->where('id', '!=', DB::table('shift')->min('id'))->min('id');

        if (! $karyawanId || ! $shiftLain) {
            $this->markTestSkipped('Butuh minimal 2 shift.');
        }

        $jadwal = DB::table('jadwal_karyawan')->insertGetId([
            'karyawan_id' => $karyawanId,
            'outlet_id' => Outlet::first()->id,
            'tanggal' => now()->addDays(30)->toDateString(),
            'shift_id' => DB::table('shift')->min('id'),
        ]);

        $res = $this->actingAs($owner)->put('/absensi/jadwal/'.$jadwal, [
            'shift_id' => $shiftLain,
            'tanggal' => now()->addDays(30)->toDateString(),
            'outlet_id' => Outlet::first()->id,
        ]);

        $res->assertSessionHas('sukses');
        $this->assertDatabaseHas('jadwal_karyawan', [
            'id' => $jadwal,
            'shift_id' => $shiftLain,
        ]);

        DB::table('jadwal_karyawan')->where('id', $jadwal)->delete();
    }

    public function test_jadwal_ganda_pada_tanggal_sama_ditolak(): void
    {
        $owner = $this->owner();
        $karyawanId = DB::table('karyawan')->min('id');
        if (! $karyawanId) {
            $this->markTestSkipped('Belum ada karyawan.');
        }
        $tanggal = now()->addDays(45)->toDateString();
        $shift = DB::table('shift')->min('id');
        // Bersihkan sisa dari run sebelumnya supaya tes tidak bergantung pada
        // keadaan awal database.
        DB::table('jadwal_karyawan')->where('karyawan_id', $karyawanId)->where('tanggal', $tanggal)->delete();

        $a = DB::table('jadwal_karyawan')->insertGetId([
            'karyawan_id' => $karyawanId, 'outlet_id' => Outlet::first()->id,
            'tanggal' => $tanggal, 'shift_id' => $shift,
        ]);
        // UNIQUE (karyawan_id, tanggal, shift_id): baris kedua harus beda shift.
        $shiftLain = DB::table('shift')->where('id', '!=', $shift)->min('id');
        if (! $shiftLain) {
            DB::table('jadwal_karyawan')->where('id', $a)->delete();
            $this->markTestSkipped('Butuh minimal 2 shift.');
        }
        $b = DB::table('jadwal_karyawan')->insertGetId([
            'karyawan_id' => $karyawanId, 'outlet_id' => Outlet::first()->id,
            'tanggal' => $tanggal, 'shift_id' => $shiftLain,
        ]);

        // Bentrok: geser jadwal B ke shift milik A.
        $res = $this->actingAs($owner)->put('/absensi/jadwal/'.$b, [
            'shift_id' => $shift, 'tanggal' => $tanggal, 'outlet_id' => Outlet::first()->id,
        ]);

        $res->assertSessionHas('error');

        DB::table('jadwal_karyawan')->whereIn('id', [$a, $b])->delete();
    }

    /**
     * Satu karyawan BOLEH punya dua shift di hari yang sama (pagi + malam) —
     * itulah sebabnya UNIQUE menyertakan shift_id, bukan hanya tanggal.
     */
    public function test_karyawan_boleh_punya_dua_shift_sehari(): void
    {
        $owner = $this->owner();
        $karyawanId = DB::table('karyawan')->min('id');
        if (! $karyawanId) {
            $this->markTestSkipped('Belum ada karyawan.');
        }
        $tanggal = now()->addDays(60)->toDateString();
        $shiftA = DB::table('shift')->min('id');
        $shiftB = DB::table('shift')->where('id', '!=', $shiftA)->min('id');
        DB::table('jadwal_karyawan')->where('karyawan_id', $karyawanId)->where('tanggal', $tanggal)->delete();
        if (! $shiftB) {
            $this->markTestSkipped('Butuh minimal 2 shift.');
        }

        $a = DB::table('jadwal_karyawan')->insertGetId([
            'karyawan_id' => $karyawanId, 'outlet_id' => Outlet::first()->id,
            'tanggal' => $tanggal, 'shift_id' => $shiftA,
        ]);

        $res = $this->actingAs($owner)->put('/absensi/jadwal/'.$a, [
            'shift_id' => $shiftB, 'tanggal' => $tanggal, 'outlet_id' => Outlet::first()->id,
        ]);

        $res->assertSessionHas('sukses');
        $this->assertDatabaseHas('jadwal_karyawan', ['id' => $a, 'shift_id' => $shiftB]);

        DB::table('jadwal_karyawan')->where('id', $a)->delete();
    }

    public function test_pemilik_bisa_mengubah_harga_opsi_produk(): void
    {
        $owner = $this->owner();
        $opsi = OpsiProduk::first();

        if (! $opsi) {
            $this->markTestSkipped('Belum ada opsi produk.');
        }

        $res = $this->actingAs($owner)->put('/produk/1/opsi/'.$opsi->id, [
            'nama' => $opsi->nama.' (diuji)',
            'harga_tambah' => 2500,
            'urutan' => $opsi->urutan,
        ]);

        $res->assertSessionHas('sukses');
        $this->assertDatabaseHas('opsi_produk', [
            'id' => $opsi->id,
            'harga_tambah' => 2500,
        ]);

        // Kembalikan seperti semula supaya tes tidak meninggalkan-jejak.
        $opsi->update(['nama' => rtrim($opsi->nama, ' (diuji)'), 'harga_tambah' => $opsi->harga_tambah]);
    }
    protected function tearDown(): void
    {
        $this->pulihkanStok();
        $this->bersihkanKunci();
        $this->bersihkanJejakAudit();

        parent::tearDown();
    }
}