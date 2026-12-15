<?php

namespace Tests\Feature;

use App\Models\Bahan;
use App\Models\MetodeBayar;
use App\Models\Outlet;
use App\Models\Pengguna;
use App\Models\Pesanan;
use App\Models\TransferStok;
use App\Models\TransferStokItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class Batch3Prioritas1Test extends TestCase
{
    private function bukaKunci(Pengguna $user, int $outletId): void
    {
        DB::table('kunci_outlet')->insert([
            'pengguna_id' => $user->id,
            'outlet_id' => $outletId,
            'dibuka_pada' => now(),
            'kedaluwarsa_pada' => now()->addMinutes(15),
        ]);
    }

    public function test_api_pesanan_batalkan_tolak_kasir_dan_sukses_owner(): void
    {
        $kasir = Pengguna::where('peran', 'kasir')->where('aktif', true)->firstOrFail();
        $this->siapkanGerbangPos($kasir);
        $owner = Pengguna::where('peran', 'owner')->where('aktif', true)->firstOrFail();
        $outletId = (int) $kasir->outlet_id;
        $metode = MetodeBayar::where('aktif', true)->firstOrFail();

        $produkRow = DB::table('v_stok_produk')
            ->where('outlet_id', $outletId)
            ->where('tersedia', 1)
            ->where('habis_manual', 0)
            ->where(fn ($q) => $q->whereNull('sisa_bungkus')->orWhere('sisa_bungkus', '>=', 1))
            ->first();

        if (! $produkRow) {
            $this->markTestSkipped('Tidak ada produk tersedia di outlet kasir.');
        }

        // Buat dan bayar pesanan sebagai kasir
        $buat = $this->actingAs($kasir, 'sanctum')->postJson('/api/v1/pesanan', [
            'kunci_unik' => (string) Str::uuid(),
            'jenis_pesanan' => 'bungkus',
            'item' => [['produk_id' => $produkRow->produk_id, 'jumlah' => 1]],
        ])->assertStatus(201);

        $pesananId = (int) $buat->json('pesanan_id');
        $total = (float) $buat->json('total');

        $this->actingAs($kasir, 'sanctum')->postJson("/api/v1/pesanan/{$pesananId}/bayar", [
            'metode_bayar_id' => $metode->id,
            'uang_diterima' => $total,
        ])->assertOk();

        // Kasir DILARANG membatalkan pesanan yang sudah dibayar via API
        $this->actingAs($kasir, 'sanctum')->postJson("/api/v1/pesanan/{$pesananId}/batal", [
            'alasan' => 'Coba batal oleh kasir',
            'kembalikan_stok' => true,
        ])->assertStatus(403);

        // Owner BERHAK membatalkan dan parameter SP berjalan benar (tidak 500)
        $this->actingAs($owner, 'sanctum')->postJson("/api/v1/pesanan/{$pesananId}/batal", [
            'alasan' => 'Salah input owner',
            'kembalikan_stok' => true,
        ])->assertOk()
            ->assertJsonPath('status', 'batal');

        $this->assertSame('batal', Pesanan::findOrFail($pesananId)->status);
    }

    public function test_kas_shift_data_cari_tidak_crash_sql(): void
    {
        $owner = Pengguna::where('peran', 'owner')->where('aktif', true)->firstOrFail();

        $this->actingAs($owner)
            ->getJson(route('web.kas-shift.data', ['cari' => 'Paiton']))
            ->assertOk();

        $this->actingAs($owner)
            ->getJson(route('web.kas-shift.data', ['cari' => 'Budi']))
            ->assertOk();
    }

    public function test_sp_proses_transfer_rollback_penuh_saat_item_kedua_gagal(): void
    {
        $owner = Pengguna::where('peran', 'owner')->where('aktif', true)->firstOrFail();
        $outlets = Outlet::where('aktif', true)->orderBy('id')->take(2)->get();
        if ($outlets->count() < 2) {
            $this->markTestSkipped('Butuh minimal 2 outlet aktif.');
        }

        $asal = $outlets[0];
        $tujuan = $outlets[1];
        $this->bukaKunci($owner, $asal->id);

        $bahanList = Bahan::where('aktif', true)->take(2)->get();
        if ($bahanList->count() < 2) {
            $this->markTestSkipped('Butuh minimal 2 bahan aktif.');
        }

        $bahan1 = $bahanList[0];
        $bahan2 = $bahanList[1];

        // Pastikan bahan1 punya stok cukup (100), bahan2 stok kurang (0) atau tidak ada baris
        DB::table('stok_bahan')->updateOrInsert(
            ['outlet_id' => $asal->id, 'bahan_id' => $bahan1->id_bahan],
            ['jumlah' => 100]
        );
        DB::table('stok_bahan')->where('outlet_id', $asal->id)->where('bahan_id', $bahan2->id_bahan)->delete();

        $stokAsal1Sebelum = (float) DB::table('stok_bahan')
            ->where('outlet_id', $asal->id)
            ->where('bahan_id', $bahan1->id_bahan)
            ->value('jumlah');
        $stokTujuan1Sebelum = (float) (DB::table('stok_bahan')
            ->where('outlet_id', $tujuan->id)
            ->where('bahan_id', $bahan1->id_bahan)
            ->value('jumlah') ?? 0);

        $transfer = TransferStok::create([
            'kode' => 'TRF-TEST-'.strtoupper(Str::random(5)),
            'outlet_asal_id' => $asal->id,
            'outlet_tujuan_id' => $tujuan->id,
            'tanggal' => '2026-12-15',
            'status' => 'draft',
            'dibuat_oleh' => $owner->id,
        ]);

        TransferStokItem::create([
            'transfer_id' => $transfer->id,
            'bahan_id' => $bahan1->id_bahan,
            'jumlah' => 5,
        ]);
        TransferStokItem::create([
            'transfer_id' => $transfer->id,
            'bahan_id' => $bahan2->id_bahan,
            'jumlah' => 5,
        ]);

        $this->actingAs($owner)
            ->post(route('web.transfer.proses', $transfer->id))
            ->assertSessionHas('error');

        $transfer->refresh();
        $this->assertSame('draft', $transfer->status);

        // Item ke-1 TIDAK boleh ikut terpotong / bertambah (rollback atomik)
        $stokAsal1Sesudah = (float) DB::table('stok_bahan')
            ->where('outlet_id', $asal->id)
            ->where('bahan_id', $bahan1->id_bahan)
            ->value('jumlah');
        $stokTujuan1Sesudah = (float) (DB::table('stok_bahan')
            ->where('outlet_id', $tujuan->id)
            ->where('bahan_id', $bahan1->id_bahan)
            ->value('jumlah') ?? 0);

        $this->assertEquals($stokAsal1Sebelum, $stokAsal1Sesudah);
        $this->assertEquals($stokTujuan1Sebelum, $stokTujuan1Sesudah);
    }
}
