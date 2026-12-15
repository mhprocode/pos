<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\Bahan;
use App\Models\Karyawan;
use App\Models\KasShift;
use App\Models\Outlet;
use App\Models\Penggajian;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\ProdukOutlet;
use App\Models\Promo;
use App\Models\Shift;
use App\Support\TanggalBisnis;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class Batch1PerbaikanTest extends TestCase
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

    public function test_timezone_asia_jakarta_dan_tanggal_bisnis_offset_empat_jam(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));

        Carbon::setTestNow(Carbon::create(2026, 12, 16, 2, 30, 0, 'Asia/Jakarta'));
        try {
            $this->assertSame('2026-12-15', TanggalBisnis::tanggal());
            $this->assertSame('2026-12', TanggalBisnis::bulan());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_v_kas_shift_menghitung_selisih_saat_kas_fisik_nol_dan_tolak_tutup_ulang(): void
    {
        $owner = Pengguna::where('peran', 'owner')->firstOrFail();
        $outlet = Outlet::where('aktif', true)->firstOrFail();
        $shift = Shift::where('outlet_id', $outlet->id)->where('aktif', true)->firstOrFail();
        $this->bukaKunci($owner, $outlet->id);

        $kasShift = KasShift::create([
            'outlet_id' => $outlet->id,
            'tanggal' => '2026-01-02',
            'shift_id' => $shift->id,
            'kasir_id' => $owner->id,
            'modal_awal' => 100000,
            'kas_fisik' => null,
        ]);

        // Tutup dengan kas fisik = 0 -> selisih harus -100000 (bukan NULL)
        $this->actingAs($owner)
            ->post(route('web.kas-shift.tutup', $kasShift->id), [
                'kas_fisik' => '0',
                'catatan' => 'Kas kosong uji',
            ])
            ->assertSessionHas('sukses');

        $viewRow = DB::table('v_kas_shift')->where('id', $kasShift->id)->first();
        $this->assertNotNull($viewRow->selisih);
        $this->assertEquals(-100000.0, (float) $viewRow->selisih);

        // Tutup ulang di Web harus ditolak
        $this->actingAs($owner)
            ->post(route('web.kas-shift.tutup', $kasShift->id), [
                'kas_fisik' => '50.000',
            ])
            ->assertSessionHas('error');

        // Tutup ulang di API harus ditolak 422
        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v1/kas-shift/tutup', [
                'kas_shift_id' => $kasShift->id,
                'kas_fisik' => '50.000',
            ])
            ->assertStatus(422);
    }

    public function test_clean_number_pada_kasbon_bonus_pembelian_transfer_dan_api_kas_shift(): void
    {
        $owner = Pengguna::where('peran', 'owner')->firstOrFail();
        $outlet1 = Outlet::where('aktif', true)->firstOrFail();
        $outlet2 = Outlet::where('aktif', true)->where('id', '!=', $outlet1->id)->first();
        $karyawan = Karyawan::firstOrFail();
        $bahan = Bahan::where('aktif', true)->firstOrFail();
        $shift = Shift::where('outlet_id', $outlet1->id)->where('aktif', true)->firstOrFail();

        $this->bukaKunci($owner, $outlet1->id);

        // Kasbon: "500.000" -> 500000
        $ketKasbon = 'UjiKasbon-'.Str::random(6);
        $this->actingAs($owner)
            ->post(route('web.kasbon.store'), [
                'karyawan_id' => $karyawan->id,
                'tanggal' => '2026-12-15',
                'jumlah' => '500.000',
                'keterangan' => $ketKasbon,
            ])
            ->assertSessionHas('sukses');
        $this->assertEquals(500000.0, (float) DB::table('kasbon')->where('keterangan', $ketKasbon)->value('jumlah'));

        // Bonus: "150.000" -> 150000
        $alasanBonus = 'UjiBonus-'.Str::random(6);
        $this->actingAs($owner)
            ->post(route('web.karyawan.bonus.store'), [
                'karyawan_id' => $karyawan->id,
                'tanggal' => '2026-12-15',
                'jumlah' => '150.000',
                'alasan' => $alasanBonus,
            ])
            ->assertSessionHas('sukses');
        $this->assertEquals(150000.0, (float) DB::table('bonus')->where('alasan', $alasanBonus)->value('jumlah'));

        // Pembelian: jumlah "2,5" & harga_satuan "50.000" -> total 125000
        $noFaktur = 'FKT-'.Str::random(6);
        $this->actingAs($owner)
            ->post(route('web.pembelian.store'), [
                'outlet_id' => $outlet1->id,
                'tanggal' => '2026-12-15',
                'no_faktur' => $noFaktur,
                'items' => [
                    [
                        'bahan_id' => $bahan->id_bahan,
                        'jumlah' => '2,5',
                        'harga_satuan' => '50.000',
                    ],
                ],
            ])
            ->assertRedirect();
        $this->assertEquals(125000.0, (float) DB::table('pembelian')->where('no_faktur', $noFaktur)->value('total'));

        // Transfer Stok: jumlah "2,5"
        if ($outlet2) {
            $this->actingAs($owner)
                ->post(route('web.transfer.store'), [
                    'outlet_asal_id' => $outlet1->id,
                    'outlet_tujuan_id' => $outlet2->id,
                    'tanggal' => '2026-12-15',
                    'bahan_id' => [$bahan->id_bahan],
                    'jumlah' => ['2,5'],
                ])
                ->assertRedirect();
        }

        // Api KasShift::buka dengan modal_awal "150.000" & validasi shift milik outlet
        $resp = $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v1/kas-shift/buka', [
                'outlet_id' => $outlet1->id,
                'shift_id' => $shift->id,
                'modal_awal' => '150.000',
            ]);
        if ($resp->status() === 201) {
            $this->assertEquals(150000.0, (float) $resp->json('kas_shift.modal_awal'));
        } else {
            // Jika shift hari ini sudah dibuka di DB, minimal pastikan bukan 500
            $this->assertSame(422, $resp->status());
        }
    }

    public function test_kasir_bisa_pakai_promo_resmi_di_atas_plafon_diskon_manual(): void
    {
        $kasir = Pengguna::where('peran', 'kasir')->where('aktif', true)->firstOrFail();
        $this->siapkanGerbangPos($kasir);
        $outletId = $kasir->outlet_id;
        $produkRow = DB::table('v_stok_produk')
            ->where('outlet_id', $outletId)
            ->where('tersedia', 1)
            ->where('habis_manual', 0)
            ->where(fn ($q) => $q->whereNull('sisa_bungkus')->orWhere('sisa_bungkus', '>=', 2))
            ->first();

        if (! $produkRow) {
            $this->markTestSkipped('Tidak ada produk tersedia di outlet kasir.');
        }

        $kodePromo = 'PR'.strtoupper(Str::random(6));
        Promo::create([
            'kode' => $kodePromo,
            'nama' => 'Promo Besar 25%',
            'tipe' => 'persen',
            'nilai' => 25,
            'min_belanja' => 0,
            'aktif' => true,
        ]);

        // Promo resmi 25% oleh kasir -> HARUS berhasil (201)
        $resPromo = $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/v1/pesanan', [
                'kunci_unik' => (string) Str::uuid(),
                'jenis_pesanan' => 'bungkus',
                'promo_kode' => $kodePromo,
                'item' => [
                    ['produk_id' => $produkRow->produk_id, 'jumlah' => 1],
                ],
            ]);
        $resPromo->assertStatus(201);
        $this->assertGreaterThan(0, (float) $resPromo->json('diskon'));

        // Diskon manual 20% oleh kasir (tanpa promo) -> tetap ditolak (422)
        $resManual = $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/v1/pesanan', [
                'kunci_unik' => (string) Str::uuid(),
                'jenis_pesanan' => 'bungkus',
                'diskon' => 50000,
                'diskon_alasan' => 'Diskon coba-coba',
                'item' => [
                    ['produk_id' => $produkRow->produk_id, 'jumlah' => 1],
                ],
            ]);
        $resManual->assertStatus(422);
    }

    public function test_bahan_konversi_stok_minimum_bawaan_dan_filter_mutasi(): void
    {
        $owner = Pengguna::where('peran', 'owner')->firstOrFail();
        $outlet = Outlet::where('aktif', true)->firstOrFail();
        $this->bukaKunci($owner, $outlet->id);

        $nama = 'BahanUji-'.Str::random(6);
        $this->actingAs($owner)
            ->post(route('web.bahan.store'), [
                'kode' => 'BU'.strtoupper(Str::random(4)),
                'nama_bahan' => $nama,
                'jenis' => 'bahan',
                'satuan_stok' => 'kg',
                'satuan_resep' => 'gram',
                'konversi' => '1000',
                'stok_minimum_bawaan' => '5',
                'harga_beli_terakhir' => '50.000',
            ])
            ->assertRedirect(route('web.bahan.index'));

        $bahan = Bahan::where('nama_bahan', $nama)->firstOrFail();
        $this->assertEquals(5000.0, (float) $bahan->stok_minimum_bawaan);

        // Update ulang dengan input 5 kg tetap tersimpan 5000 gram (tidak menyusut)
        $this->actingAs($owner)
            ->put(route('web.bahan.update', $bahan->id_bahan), [
                'kode' => $bahan->kode,
                'nama_bahan' => $nama,
                'jenis' => 'bahan',
                'satuan_stok' => 'kg',
                'satuan_resep' => 'gram',
                'konversi' => '1000',
                'stok_minimum_bawaan' => '5',
                'harga_beli_terakhir' => '50.000',
                'aktif' => '1',
            ])
            ->assertRedirect(route('web.bahan.index'));

        $bahan->refresh();
        $this->assertEquals(5000.0, (float) $bahan->stok_minimum_bawaan);

        // Endpoint data & mutasi tidak error
        $this->actingAs($owner)
            ->getJson(route('web.bahan.data', ['outlet_id' => $outlet->id]))
            ->assertOk();

        $this->actingAs($owner)
            ->getJson(route('web.bahan.mutasi.data', ['outlet_id' => $outlet->id, 'jenis_mutasi' => 'pembelian']))
            ->assertOk();

        $this->actingAs($owner)
            ->getJson(route('web.bahan.mutasi.data', ['outlet_id' => $outlet->id, 'jenis_mutasi' => 'masuk']))
            ->assertOk();
    }

    public function test_produk_update_pertahankan_harga_kustom_outlet(): void
    {
        $owner = Pengguna::where('peran', 'owner')->firstOrFail();
        $outlet = Outlet::where('aktif', true)->firstOrFail();
        $produk = Produk::where('aktif', true)->firstOrFail();
        $this->bukaKunci($owner, $outlet->id);

        $po = ProdukOutlet::where('produk_id', $produk->id_produk)
            ->where('outlet_id', $outlet->id)
            ->first();
        if (! $po) {
            $po = ProdukOutlet::create([
                'produk_id' => $produk->id_produk,
                'outlet_id' => $outlet->id,
                'harga_jual' => 99000,
                'harga_online' => 105000,
                'tersedia' => true,
            ]);
        } else {
            ProdukOutlet::where('produk_id', $produk->id_produk)
                ->where('outlet_id', $outlet->id)
                ->update(['harga_jual' => 99000, 'harga_online' => 105000]);
        }

        // Ubah harga master produk tanpa terapkan_semua_outlet (tanpa kirim kode, seperti modal UI)
        $this->actingAs($owner)
            ->put(route('web.produk.update', $produk->id_produk), [
                'nama' => $produk->nama,
                'kategori_id' => $produk->kategori_id,
                'jenis' => $produk->jenis,
                'harga_jual' => '27.500',
                'harga_online' => '31.000',
                'aktif' => '1',
            ])
            ->assertRedirect(route('web.produk.index'));

        $poSegar = ProdukOutlet::where('produk_id', $produk->id_produk)
            ->where('outlet_id', $outlet->id)
            ->firstOrFail();
        $this->assertEquals(99000.0, (float) $poSegar->harga_jual);
    }

    public function test_karyawan_absensi_telat_shift_malam_dan_duplikat_penggajian(): void
    {
        $owner = Pengguna::where('peran', 'owner')->firstOrFail();
        $karyawan = Karyawan::firstOrFail();
        $outlet = Outlet::findOrFail($karyawan->outlet_id);
        $shift = Shift::where('outlet_id', $outlet->id)->firstOrFail();
        $this->bukaKunci($owner, $outlet->id);

        // Shift lintas tengah malam 22:00 -> 06:00 harus 480 menit (bukan negatif)
        $this->actingAs($owner)
            ->post(route('web.karyawan.absensi.manual'), [
                'karyawan_id' => $karyawan->id,
                'tanggal' => '2026-02-10',
                'shift_id' => $shift->id,
                'clock_in' => '22:00',
                'clock_out' => '06:00',
                'status' => 'telat',
                'catatan' => 'Uji shift malam',
            ])
            ->assertSessionHas('sukses');

        $absen = Absensi::where('karyawan_id', $karyawan->id)
            ->where('tanggal', '2026-02-10')
            ->where('shift_id', $shift->id)
            ->firstOrFail();
        $this->assertSame(480, (int) $absen->durasi_menit);

        // Counter hadir di dataAbsensi harus menghitung status 'telat'
        $resAbs = $this->actingAs($owner)
            ->getJson(route('web.karyawan.absensi.data', ['tanggal' => '2026-02-10']))
            ->assertOk();
        $this->assertGreaterThanOrEqual(1, (int) $resAbs->json('counters.hadir'));

        // Duplikat periode penggajian tidak melempar 500
        Penggajian::create([
            'periode_mulai' => '2026-03-01',
            'periode_selesai' => '2026-03-31',
            'keterangan' => 'Gaji Uji',
            'status' => 'draft',
            'dibuat_oleh' => $owner->id,
        ]);

        $this->actingAs($owner)
            ->post(route('web.karyawan.penggajian.buat'), [
                'periode_mulai' => '2026-03-01',
                'periode_selesai' => '2026-03-31',
            ])
            ->assertSessionHas('error');
    }

    public function test_dashboard_dan_laporan_tetap_normal(): void
    {
        $owner = Pengguna::where('peran', 'owner')->firstOrFail();
        $this->actingAs($owner)->get(route('web.dashboard'))->assertOk();
        $this->actingAs($owner)->get(route('web.laporan.index'))->assertOk();
    }
}
