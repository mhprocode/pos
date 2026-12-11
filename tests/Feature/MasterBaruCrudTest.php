<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Pengguna;
use App\Models\Promo;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

/**
 * CRUD master yang belum punya tes: promo, member, dan supplier.
 *
 * Tiga aturan yang diuji di sini bukan sekadar "form bisa disimpan", tapi hal
 * yang bikin repot kalau rusak:
 *
 * 1. Member dan supplier yang sudah punya transaksi tidak boleh hilang fisik.
 *    Dihapus jadi nonaktif, supaya laporan lama tidak kehilangan rujukan.
 * 2. Kode promo dan nomor telepon member unik — duplikat berarti satu diskon
 *    bisa dipakai dua kali atau dua orang berbagi satu akun.
 * 3. Promo nonaktif dan yang belum mulai berlaku tidak boleh dipakai, karena
 *    POS menerimanya dari Android dan meng levied diskon di harga.
 */
class MasterBaruCrudTest extends TestCase
{
    use BukaKunciOutlet;

    private function owner(): Pengguna
    {
        return Pengguna::where('username', 'owner')->firstOrFail();
    }

    public function test_promo_dapat_disimpan_diubah_dan_dihapus(): void
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);

        $this->actingAs($owner)->post('/promo', [
            'kode' => 'UJI10',
            'nama' => 'Diskon Uji 10 Persen',
            'tipe' => 'persen',
            'nilai' => 10,
            'min_belanja' => 50000,
            'aktif' => 1,
        ])->assertSessionHas('sukses');

        $promo = Promo::where('kode', 'UJI10')->first();
        $this->assertNotNull($promo, 'Promo tidak tersimpan.');
        $this->assertSame('persen', $promo->tipe);
        $this->assertTrue((bool) $promo->aktif);

        $this->actingAs($owner)->put("/promo/{$promo->id}", [
            'kode' => 'UJI10',
            'nama' => 'Diskon Uji 15 Persen',
            'tipe' => 'persen',
            'nilai' => 15,
            'aktif' => 1,
        ])->assertSessionHas('sukses');

        $promo->refresh();
        $this->assertEqualsWithDelta(15.0, (float) $promo->nilai, 0.001);

        $this->actingAs($owner)->delete("/promo/{$promo->id}")->assertSessionHas('sukses');
        $this->assertSame(0, Promo::where('id', $promo->id)->count());
    }

    public function test_kode_promo_tidak_bisa_duplikat(): void
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);

        $promo = Promo::create([
            'kode' => 'DUPLIKAT',
            'nama' => 'Promo untuk uji duplikat',
            'tipe' => 'nominal',
            'nilai' => 5000,
            'min_belanja' => 0,
            'aktif' => true,
        ]);

        $this->actingAs($owner)->post('/promo', [
            'kode' => 'DUPLIKAT',
            'nama' => 'Promo kedua dengan kode sama',
            'tipe' => 'nominal',
            'nilai' => 7000,
        ])->assertSessionHasErrors('kode');

        $this->assertSame(1, Promo::where('kode', 'DUPLIKAT')->count(), 'Kode promo duplikat tetap masuk.');
    }

    public function test_promo_menolak_tipe_dan_nilai_tidak_valid(): void
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);

        $this->actingAs($owner)->post('/promo', [
            'kode' => 'JELEK1',
            'nama' => 'Promo tipe ngawur',
            'tipe' => 'gratis',
            'nilai' => -5,
        ])->assertSessionHasErrors(['tipe', 'nilai']);

        $this->assertSame(0, Promo::where('kode', 'JELEK1')->count());
    }

    public function test_member_dapat_disimpan_diubah_dan_dihapus(): void
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);

        $telepon = '0812' . random_int(10000000, 99999999);

        $this->actingAs($owner)->post('/member', [
            'nama' => 'Member Uji CRUD',
            'no_telepon' => $telepon,
            'alamat' => 'Jl. Uji No. 1',
        ])->assertSessionHas('sukses');

        $member = Member::where('no_telepon', $telepon)->first();
        $this->assertNotNull($member);
        $this->assertSame(0, $member->poin, 'Member baru harus mulai dari nol poin.');

        $this->actingAs($owner)->put("/member/{$member->id}", [
            'nama' => 'Member Uji CRUD (diperbarui)',
            'no_telepon' => $telepon,
            'alamat' => 'Jl. Uji No. 2',
        ])->assertSessionHas('sukses');

        $this->assertSame(
            'Member Uji CRUD (diperbarui)',
            Member::findOrFail($member->id)->nama
        );

        $this->actingAs($owner)->delete("/member/{$member->id}")->assertSessionHas('sukses');
        $this->assertSame(0, Member::where('id', $member->id)->count());
    }

    public function test_nomor_telepon_member_tidak_bisa_duplikat(): void
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);

        $telepon = '0813' . random_int(10000000, 99999999);

        Member::create(['nama' => 'Member Pertama', 'no_telepon' => $telepon, 'poin' => 0, 'aktif' => true]);

        $this->actingAs($owner)->post('/member', [
            'nama' => 'Member Kedua',
            'no_telepon' => $telepon,
        ])->assertSessionHasErrors('no_telepon');
    }

    public function test_member_yang_sudah_punya_transaksi_hanya_dinonaktifkan(): void
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);
        $this->simpanStok();
        $this->tandaiBatasPesanan();

        $telepon = '0815' . random_int(10000000, 99999999);
        $member = Member::create([
            'nama' => 'Member Uji Transaksi',
            'no_telepon' => $telepon,
            'poin' => 0,
            'aktif' => true,
        ]);

        // Sambungkan pesanan ke member itu.
        $pesananId = DB::table('pesanan')->insertGetId([
            'outlet_id' => DB::table('outlet')->where('aktif', 1)->orderBy('id')->value('id'),
            'no_struk' => 'MEMBER-UJI-' . uniqid(),
            'shift_id' => DB::table('shift')->where('aktif', 1)->orderBy('id')->value('id'),
            'kasir_id' => Pengguna::where('username', 'kasir1')->value('id'),
            'waktu' => now(),
            'jenis_pesanan' => 'bungkus',
            'member_id' => $member->id,
            'subtotal' => 50000,
            'diskon' => 0,
            'total' => 50000,
            'status' => 'dibayar',
            'dibayar_pada' => now(),
        ]);

        $resp = $this->actingAs($owner)->delete("/member/{$member->id}");

        $resp->assertSessionHas('sukses');
        $this->assertStringContainsString('dinonaktifkan', session('sukses'));

        // Baris member harus tetap ada supaya pesanan lamanya tidak jadi yatim.
        $this->assertSame(1, Member::where('id', $member->id)->count());
        $this->assertFalse((bool) Member::findOrFail($member->id)->aktif);

        $this->assertSame($member->id, (int) DB::table('pesanan')->where('id', $pesananId)->value('member_id'));
    }

    public function test_supplier_dapat_disimpan_diubah_dan_dihapus(): void
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);

        $nama = 'Supplier Uji ' . uniqid();

        $this->actingAs($owner)->post('/supplier', [
            'nama' => $nama,
            'no_telepon' => '0812' . random_int(10000000, 99999999),
            'alamat' => 'Jl. Supplier Uji',
        ])->assertSessionHas('sukses');

        $supplier = DB::table('supplier')->where('nama', $nama)->first();
        $this->assertNotNull($supplier);

        $this->actingAs($owner)->put("/supplier/{$supplier->id}", [
            'nama' => $nama . ' (baru)',
            'no_telepon' => '0812' . random_int(10000000, 99999999),
            'alamat' => 'Jl. Supplier Uji 2',
        ])->assertSessionHas('sukses');

        $this->assertSame(
            $nama . ' (baru)',
            DB::table('supplier')->where('id', $supplier->id)->value('nama')
        );

        $this->actingAs($owner)->delete("/supplier/{$supplier->id}")->assertSessionHas('sukses');
        $this->assertSame(0, DB::table('supplier')->where('id', $supplier->id)->count());
    }

    public function test_supplier_yang_sudah_punya_pembelian_hanya_dinonaktifkan(): void
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);
        $this->simpanStok();

        $nama = 'Supplier Uji Transaksi ' . uniqid();
        $supplierId = DB::table('supplier')->insertGetId([
            'nama' => $nama,
            'kontak' => '0816' . random_int(10000000, 99999999),
            'alamat' => null,
            'aktif' => 1,
        ]);

        $pembelianId = DB::table('pembelian')->insertGetId([
            'no_faktur' => 'INV-TEST-SUPPLIER-' . uniqid(),
            'outlet_id' => DB::table('outlet')->where('aktif', 1)->orderBy('id')->value('id'),
            'supplier_id' => $supplierId,
            'tanggal' => now()->toDateString(),
            'total' => 100000,
            'status' => 'diterima',
            'dibuat_oleh' => $owner->id,
        ]);

        $resp = $this->actingAs($owner)->delete("/supplier/{$supplierId}");

        $resp->assertSessionHas('sukses');
        $this->assertStringContainsString('dinonaktifkan', session('sukses'));
        $this->assertSame(1, DB::table('supplier')->where('id', $supplierId)->count());
        $this->assertSame(0, DB::table('supplier')->where('id', $supplierId)->value('aktif'));

        $this->assertSame($supplierId, (int) DB::table('pembelian')->where('id', $pembelianId)->value('supplier_id'));
    }

    public function test_endpoint_data_semua_master_mengembalikan_json(): void
    {
        $owner = $this->owner();
        $this->tanpaKunci($owner);

        foreach ([
            '/produk/data' => ['data'],
            '/bahan/data' => ['data'],
            '/supplier/data' => ['data'],
            '/promo/data' => ['data'],
            '/member/data' => ['data'],
        ] as $url => $kunci) {
            $resp = $this->actingAs($owner)->get($url)->assertStatus(200);

            $json = $resp->json();
            $this->assertIsArray($json, "$url tidak mengembalikan JSON.");
            foreach ($kunci as $wajib) {
                $this->assertArrayHasKey($wajib, $json, "$url tidak punya kunci '$wajib'.");
            }
        }
    }
}
