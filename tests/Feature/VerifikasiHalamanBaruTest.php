<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

class VerifikasiHalamanBaruTest extends TestCase
{
    use BukaKunciOutlet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pasangPinSemuaOutlet();
        $this->bersihkanKunci();
        $this->simpanStok();
        $this->tanpaKunciUntukSemua(Pengguna::where('peran', '!=', 'kasir')->get()->all());
    }

    protected function tearDown(): void
    {
        $this->pulihkanStok();
        $this->bersihkanKunci();
        $this->bersihkanJejakAudit();
        parent::tearDown();
    }

    public function test_semua_halaman_baru_dirender(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        $gagal = [];
        $urls = [
            '/supplier', '/supplier/data?draw=1&start=0&length=5',
            '/promo', '/promo/data?draw=1&start=0&length=5',
            '/member', '/member/data?draw=1&start=0&length=5',
            '/kasbon', '/kasbon/data?draw=1&start=0&length=5',
            '/laporan/export-excel?type=laba_rugi',
            '/laporan/export-excel?type=kas_shift',
        ];
        foreach ($urls as $url) {
            $res = $this->actingAs($owner)->get($url);
            if ($res->status() !== 200) {
                $gagal[] = $url . ' → ' . $res->status();
            }
        }
        $pesananId = DB::table('pesanan')->min('id');
        if ($pesananId) {
            $res = $this->actingAs($owner)->get("/penjualan/{$pesananId}/tiket");
            if ($res->status() !== 200) $gagal[] = "/penjualan/{$pesananId}/tiket → " . $res->status();
        }
        $draftId = DB::table('pesanan')->where('status', 'draft')->min('id');
        if ($draftId) {
            $res = $this->actingAs($owner)->get("/penjualan/{$draftId}/edit");
            if ($res->status() !== 200) $gagal[] = "/penjualan/{$draftId}/edit → " . $res->status();
        }
        $this->assertSame([], $gagal, 'Halaman baru rusak: ' . implode(', ', $gagal));
    }
}
