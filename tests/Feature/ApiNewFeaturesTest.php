<?php

namespace Tests\Feature;

use App\Models\Bahan;
use App\Models\Outlet;
use App\Models\Pengguna;
use App\Models\Pesanan;
use App\Models\Shift;
use App\Models\StokShift;
use App\Models\StokShiftDetail;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

class ApiNewFeaturesTest extends TestCase
{
    use BukaKunciOutlet {
        simpanStok as protected simpanStokApi;
        pulihkanStok as protected pulihkanStokApi;
    }

    protected Pengguna $kasir;
    protected Outlet $outlet;
    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->simpanStokApi();
        $this->tandaiBatasPesanan();

        $this->kasir = Pengguna::where('username', 'kasir1')->first();
        $this->outlet = Outlet::where('kode', 'KB1')->first();
        $this->token = $this->kasir->createToken('TestDevice')->plainTextToken;
    }

    protected function tearDown(): void
    {
        $this->pulihkanStokApi();
        $this->bersihkanPesananUji();

        parent::tearDown();
    }

    public function test_dashboard_ringkasan_mengembalikan_struktur_data_lengkap(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->getJson('/api/v1/dashboard/ringkasan');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'tanggal_bisnis',
                'outlet' => ['id', 'nama'],
                'omset_hari_ini',
                'total_transaksi',
                'kas_laci' => ['status', 'modal_awal', 'total_tunai', 'saldo_saat_ini'],
                'stok_menipis_count',
                'pesanan_terbaru',
            ]);
    }

    public function test_stok_shift_aktif_mengembalikan_status(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer ' . $this->token)
            ->getJson('/api/v1/stok-shift/aktif');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'aktif',
                'tanggal_bisnis',
            ]);
    }
}
