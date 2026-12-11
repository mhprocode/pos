<?php

namespace Tests\Feature;

use App\Models\Outlet;
use App\Models\Pengguna;
use App\Models\Shift;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

/**
 * Penutupan form stok shift (`POST /stok-shift/{id}/tutup`) dan perhitungannya.
 *
 * Ini jalur yang menyentuh angka stok sungguhan. Kalau tidak diuji, dua skenario
 * berbahaya bisa lolos:
 *
 * 1. Shift ditutup padahal masih ada bahan yang belum dihitung fisik — stok
 *    jadi adjusts dengan tebakan, dan selisih yang sebenarnya hilang.
 * 2. Shift ditutup dua kali — mutasi penyesuaian terhitung dua kali, jadi stok
 *    bergeser dua kali lipat tanpa jejak.
 *
 * Ditambah bonus dan kasbon, karena keduanya memotong gaji dan sama-sama punya
 * aturan "sudah final tidak boleh diubah".
 */
class StokShiftTutupTest extends TestCase
{
    use BukaKunciOutlet;

    private function owner(): Pengguna
    {
        return Pengguna::where('username', 'owner')->firstOrFail();
    }

    private function outletAktif(): Outlet
    {
        return Outlet::where('aktif', true)->orderBy('id')->firstOrFail();
    }

    /** Buka form stok shift untuk tanggal yang pasti belum dipakai. */
    private function bukaStokShift(string $tanggal): int
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);

        $outlet = $this->outletAktif();
        $shift = Shift::where('outlet_id', $outlet->id)->where('aktif', true)->orderBy('id')->firstOrFail();

        $resp = $this->actingAs($owner)->post('/stok-shift/buka', [
            'outlet_id' => $outlet->id,
            'tanggal' => $tanggal,
            'shift_id' => $shift->id,
            'pic_karyawan_id' => '',
        ]);

        $resp->assertSessionHas('sukses');

        $id = DB::table('stok_shift')
            ->where('tanggal', $tanggal)
            ->where('outlet_id', $outlet->id)
            ->value('id');

        $this->assertNotNull($id, 'Form stok shift tidak terbentuk.');

        return (int) $id;
    }

    /**
     * Isi sisa fisik semua bahan, memakai `faktor` dari sisa seharusnya.
     *
     * Input disimpan dalam satuan_stok lalu dikonversi ke satuan_resep, jadi
     * angka yang dikirim ke server harus dibagi konversi.
     */
    private function isiFisikSepenuhnya(int $stokShiftId, float $faktor = 0.9): void
    {
        $fisik = [];

        foreach (DB::table('stok_shift_detail')->where('stok_shift_id', $stokShiftId)->get() as $baris) {
            $konversi = (float) (DB::table('bahan')->where('id_bahan', $baris->bahan_id)->value('konversi') ?: 1);
            $fisik[$baris->bahan_id] = round((float) $baris->sisa_seharusnya * $faktor / $konversi, 3);
        }

        $this->actingAs($this->owner())
            ->post("/stok-shift/{$stokShiftId}/simpan-fisik", ['fisik' => $fisik])
            ->assertSessionHas('sukses');
    }

    public function test_shift_tidak_bisa_ditutup_sambil_bahan_masih_kosong(): void
    {
        $stokShiftId = $this->bukaStokShift('2026-11-10');

        // Tidak isi fisik sama sekali.
        $resp = $this->actingAs($this->owner())->post("/stok-shift/{$stokShiftId}/tutup");

        $resp->assertSessionHas('error');
        $this->assertStringContainsString('belum diinput', session('error'));

        $this->assertSame(
            'berjalan',
            DB::table('stok_shift')->where('id', $stokShiftId)->value('status'),
            'Stok shift tertutup padahal bahan belum dihitung.'
        );
    }

    public function test_penutupan_mencatat_mutasi_penyesuaian(): void
    {
        $this->simpanStok();
        $stokShiftId = $this->bukaStokShift('2026-11-11');
        $this->isiFisikSepenuhnya($stokShiftId);

        $mutasiSebelum = DB::table('mutasi_stok')->count();

        $this->actingAs($this->owner())
            ->post("/stok-shift/{$stokShiftId}/tutup")
            ->assertSessionHas('sukses');

        $this->assertSame(
            'selesai',
            DB::table('stok_shift')->where('id', $stokShiftId)->value('status')
        );

        // Selisih fisik 10% harus masuk buku mutasi sebagai penyesuaian, dan
        // setiap mutasi baru harus menunjuk form stok shift ini.
        $mutasiBaru = DB::table('mutasi_stok')
            ->where('referensi_tipe', 'stok_shift')
            ->where('referensi_id', $stokShiftId)
            ->get();

        $this->assertGreaterThan(
            0,
            $mutasiBaru->count(),
            'Penutupan tidak menulis mutasi penyesuaian.'
        );
        $this->assertGreaterThan(
            $mutasiSebelum,
            DB::table('mutasi_stok')->count(),
            'Jumlah mutasi tidak bertambah setelah penutupan.'
        );

        // Penyesuaian harus mengurangi stok: fisik-found 10% lebih sedikit.
        foreach ($mutasiBaru as $mutasi) {
            $sebelum = (float) DB::table('mutasi_stok')
                ->where('outlet_id', $mutasi->outlet_id)
                ->where('bahan_id', $mutasi->bahan_id)
                ->where('id', '<', $mutasi->id)
                ->orderByDesc('id')
                ->value('saldo_setelah');

            $this->assertLessThan(
                $sebelum,
                (float) $mutasi->saldo_setelah,
                "Mutasi penyesuaian bahan {$mutasi->bahan_id} tidak mengurangi stok."
            );
        }
    }

    public function test_stok_akhir_mengikuti_hasil_hitung_fisik(): void
    {
        $this->simpanStok();
        $stokShiftId = $this->bukaStokShift('2026-11-12');
        $this->isiFisikSepenuhnya($stokShiftId, 0.9);

        $detail = DB::table('stok_shift_detail')->where('stok_shift_id', $stokShiftId)->first();

        $this->actingAs($this->owner())
            ->post("/stok-shift/{$stokShiftId}/tutup")
            ->assertSessionHas('sukses');

        // Setelah tutup, stok_bahan harus sama dengan sisa fisik yang dihitung.
        $stokAkhir = (float) DB::table('stok_bahan')
            ->where('outlet_id', $this->outletAktif()->id)
            ->where('bahan_id', $detail->bahan_id)
            ->value('jumlah');

        $this->assertEqualsWithDelta(
            (float) $detail->sisa_fisik,
            $stokAkhir,
            0.01,
            'Stok akhir tidak mengikuti hasil hitung fisik.'
        );
    }

    public function test_shift_yang_sudah_ditutup_tidak_bisa_ditutup_lagi(): void
    {
        $this->simpanStok();
        $stokShiftId = $this->bukaStokShift('2026-11-13');
        $this->isiFisikSepenuhnya($stokShiftId);

        $this->actingAs($this->owner())
            ->post("/stok-shift/{$stokShiftId}/tutup")
            ->assertSessionHas('sukses');

        $stokSetelahTutupPertama = DB::table('mutasi_stok')->count();

        $resp = $this->actingAs($this->owner())->post("/stok-shift/{$stokShiftId}/tutup");

        $resp->assertSessionHas('error');
        $this->assertStringContainsString('pernah ditutup', session('error'));

        $this->assertSame(
            $stokSetelahTutupPertama,
            DB::table('mutasi_stok')->count(),
            'Penutupan kedua tetap menulis mutasi: stok bergeser dua kali.'
        );
    }

    public function test_fisik_yang_tidak_diisi_tidak_bisa_menutup(): void
    {
        $stokShiftId = $this->bukaStokShift('2026-11-14');

        // Isi semua bahan kecuali satu.
        $detail = DB::table('stok_shift_detail')->where('stok_shift_id', $stokShiftId)->get();
        $fisik = [];
        foreach ($detail->skip(1) as $baris) {
            $konversi = (float) (DB::table('bahan')->where('id_bahan', $baris->bahan_id)->value('konversi') ?: 1);
            $fisik[$baris->bahan_id] = round((float) $baris->sisa_seharusnya / $konversi, 3);
        }

        $this->actingAs($this->owner())
            ->post("/stok-shift/{$stokShiftId}/simpan-fisik", ['fisik' => $fisik])
            ->assertSessionHas('sukses');

        $resp = $this->actingAs($this->owner())->post("/stok-shift/{$stokShiftId}/tutup");

        $resp->assertSessionHas('error');
        $this->assertSame('berjalan', DB::table('stok_shift')->where('id', $stokShiftId)->value('status'));
    }

    public function test_bonus_tidak_bisa_dihapus_setelah_penggajian_final(): void
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);

        $karyawan = DB::table('karyawan')->orderBy('id')->first();

        $bonusId = DB::table('bonus')->insertGetId([
            'karyawan_id' => $karyawan->id,
            'tanggal' => now()->toDateString(),
            'jumlah' => 250000,
            'alasan' => 'Uji proteksi bonus',
            'dibuat_oleh' => $owner->id,
        ]);

        $penggajianId = DB::table('penggajian')->insertGetId([
            'periode_mulai' => '2026-01-01',
            'periode_selesai' => '2026-01-31',
            'keterangan' => 'Uji proteksi bonus',
            'status' => 'draft',
            'dibuat_oleh' => $owner->id,
        ]);

        DB::table('bonus')->where('id', $bonusId)->update(['penggajian_id' => $penggajianId]);

        // Draft masih boleh dihapus.
        $this->actingAs($owner)->delete("/karyawan/bonus/{$bonusId}")->assertSessionHas('sukses');
        $this->assertSame(0, DB::table('bonus')->where('id', $bonusId)->count());

        // Buat lagi, lalu finalkan penggajiannya.
        $bonusId = DB::table('bonus')->insertGetId([
            'karyawan_id' => $karyawan->id,
            'tanggal' => now()->toDateString(),
            'jumlah' => 250000,
            'alasan' => 'Uji proteksi bonus',
            'dibuat_oleh' => $owner->id,
            'penggajian_id' => $penggajianId,
        ]);

        DB::table('penggajian')->where('id', $penggajianId)->update(['status' => 'final']);

        $resp = $this->actingAs($owner)->delete("/karyawan/bonus/{$bonusId}");

        $resp->assertSessionHas('error');
        $this->assertStringContainsString('sudah difinalkan', session('error'));
        $this->assertSame(1, DB::table('bonus')->where('id', $bonusId)->count(), 'Bonus terhapus padahal penggajian sudah final.');
    }

    public function test_penggajian_final_tidak_bisa_dihitung_ulang(): void
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);

        $penggajianId = DB::table('penggajian')->insertGetId([
            'periode_mulai' => '2026-02-01',
            'periode_selesai' => '2026-02-28',
            'keterangan' => 'Uji hitung ulang',
            'status' => 'final',
            'dibuat_oleh' => $owner->id,
        ]);

        $resp = $this->actingAs($owner)->post("/penggajian/{$penggajianId}/hitung");

        $resp->assertSessionHas('error');
        $this->assertStringContainsString('draft', session('error'));
    }

    public function test_kasbon_lunas_tidak_bisa_dilunasi_lagi(): void
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);

        $karyawan = DB::table('karyawan')->orderBy('id')->first();

        $kasbonId = DB::table('kasbon')->insertGetId([
            'karyawan_id' => $karyawan->id,
            'tanggal' => now()->toDateString(),
            'jumlah' => 500000,
            'keterangan' => 'Uji kasbon',
            'status' => 'belum_lunas',
            'dibuat_oleh' => $owner->id,
        ]);

        $this->actingAs($owner)->post("/kasbon/{$kasbonId}/lunasi")->assertSessionHas('sukses');
        $this->assertSame('lunas', DB::table('kasbon')->where('id', $kasbonId)->value('status'));

        // Lunasi kedua harus idempoten: tidak error dan tetap lunas. Yang penting
        // kasbon tidak berubah status lain atau terduplikasi.
        $this->actingAs($owner)->post("/kasbon/{$kasbonId}/lunasi")->assertSessionHas('sukses');
        $this->assertSame('lunas', DB::table('kasbon')->where('id', $kasbonId)->value('status'));
        $this->assertSame(1, DB::table('kasbon')->where('karyawan_id', $karyawan->id)->count());
    }
}
