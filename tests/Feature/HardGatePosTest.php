<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\KasShift;
use App\Models\MetodeBayar;
use App\Models\Pengguna;
use App\Models\Shift;
use App\Support\TanggalBisnis;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class HardGatePosTest extends TestCase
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

    public function test_kasir_ditolak_di_web_dan_api_sebelum_absen_dan_buka_kas_shift(): void
    {
        $kasir = Pengguna::where('peran', 'kasir')->where('aktif', true)->firstOrFail();
        $outletId = (int) $kasir->outlet_id;
        $shift = Shift::where('outlet_id', $outletId)->where('aktif', true)->firstOrFail();
        $metode = MetodeBayar::where('aktif', true)->firstOrFail();
        $this->bukaKunci($kasir, $outletId);

        $tanggalBisnis = TanggalBisnis::tanggal();
        $daftarTanggal = array_values(array_unique([$tanggalBisnis, TanggalBisnis::sekarang()->toDateString()]));

        // Pastikan kondisi bersih: belum absen & belum buka kas shift
        if ($kasir->karyawan_id) {
            Absensi::where('karyawan_id', $kasir->karyawan_id)->whereIn('tanggal', $daftarTanggal)->delete();
        }
        KasShift::where('outlet_id', $outletId)->whereIn('tanggal', $daftarTanggal)->whereNull('kas_fisik')->delete();

        $produkRow = DB::table('v_stok_produk')
            ->where('outlet_id', $outletId)
            ->where('tersedia', 1)
            ->where('habis_manual', 0)
            ->where(fn ($q) => $q->whereNull('sisa_bungkus')->orWhere('sisa_bungkus', '>=', 1))
            ->first();

        if (! $produkRow) {
            $this->markTestSkipped('Tidak ada produk tersedia di outlet kasir.');
        }

        // 1. Web POS menampilkan checklist 2 langkah
        $this->actingAs($kasir)
            ->get(route('web.pos.index'))
            ->assertOk()
            ->assertSee('Lengkapi 2 Langkah Sebelum Mulai Kasir');

        // 2. API Dashboard Ringkasan melaporkan gerbang_pos.lolos = false
        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/v1/dashboard/ringkasan')
            ->assertOk()
            ->assertJsonPath('gerbang_pos.lolos', false)
            ->assertJsonPath('gerbang_pos.sudah_buka_kas', false);

        // 3. API POST /pesanan ditolak 422
        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/v1/pesanan', [
                'kunci_unik' => (string) Str::uuid(),
                'jenis_pesanan' => 'bungkus',
                'item' => [['produk_id' => $produkRow->produk_id, 'jumlah' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('kode', 'gerbang_pos_belum_lengkap');

        // 4. Web POST /kasir/bayar ditolak
        $this->actingAs($kasir)
            ->postJson(route('web.pos.bayar'), [
                'outlet_id' => $outletId,
                'shift_id' => $shift->id,
                'jenis_pesanan' => 'bungkus',
                'metode_bayar_id' => $metode->id,
                'uang_diterima' => 50000,
                'items' => [['produk_id' => $produkRow->produk_id, 'jumlah' => 1]],
            ])
            ->assertStatus(422);

        // 5. Setelah absen masuk DAN buka kas shift -> kasir LOLOS
        if ($kasir->karyawan_id) {
            Absensi::create([
                'karyawan_id' => $kasir->karyawan_id,
                'outlet_id' => $outletId,
                'tanggal' => $tanggalBisnis,
                'shift_id' => $shift->id,
                'clock_in' => now(),
                'status' => 'hadir',
            ]);
        }
        KasShift::create([
            'outlet_id' => $outletId,
            'tanggal' => $tanggalBisnis,
            'shift_id' => $shift->id,
            'kasir_id' => $kasir->id,
            'modal_awal' => 100000,
            'kas_fisik' => null,
        ]);

        $this->actingAs($kasir)
            ->get(route('web.pos.index'))
            ->assertOk()
            ->assertDontSee('Lengkapi 2 Langkah Sebelum Mulai Kasir');

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/v1/dashboard/ringkasan')
            ->assertOk()
            ->assertJsonPath('gerbang_pos.lolos', true);

        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/v1/pesanan', [
                'kunci_unik' => (string) Str::uuid(),
                'jenis_pesanan' => 'bungkus',
                'item' => [['produk_id' => $produkRow->produk_id, 'jumlah' => 1]],
            ])
            ->assertStatus(201);
    }

    public function test_owner_selalu_bypass_gerbang_pos(): void
    {
        $owner = Pengguna::where('peran', 'owner')->where('aktif', true)->firstOrFail();

        $this->actingAs($owner)
            ->get(route('web.pos.index'))
            ->assertOk()
            ->assertDontSee('Lengkapi 2 Langkah Sebelum Mulai Kasir');
    }
}
