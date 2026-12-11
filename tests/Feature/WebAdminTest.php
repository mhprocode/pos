<?php

namespace Tests\Feature;

use App\Models\Bahan;
use App\Models\Outlet;
use App\Models\Pengguna;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

class WebAdminTest extends TestCase
{
    use \Tests\Concerns\BukaKunciOutlet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pasangPinSemuaOutlet();
        $this->bersihkanKunci();

        $this->simpanStok();
        $this->tandaiBatasPesanan();

        $this->tanpaKunciUntukSemua(
            \App\Models\Pengguna::where('peran', '!=', 'kasir')->get()->all()
        );
    }

    public function test_login_page_is_accessible(): void
    {
        $response = $this->get('/login');
        $response->assertStatus(200);
        $response->assertSee('Bang Amir Kebab');
    }

    public function test_owner_can_login_and_access_dashboard(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();

        // Tes memakai database pengembangan yang sama dengan aplikasi, jadi
        // password tidak boleh diasumsikan sudah tertentu: tetapkan dulu
        // sebelum login agar tes tidak bergantung pada state DB lokal.
        $owner->password_hash = Hash::make('password123');
        $owner->save();

        $response = $this->post('/login', [
            'username' => 'owner',
            'password' => 'password123',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($owner);

        $dashResponse = $this->actingAs($owner)->get('/dashboard');
        $dashResponse->assertStatus(200);
        $dashResponse->assertSee('Tren Omset 7 Hari Terakhir');
    }

    public function test_menu_katalog_is_accessible(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();

        $response = $this->actingAs($owner)->get('/produk');
        $response->assertStatus(200);
        // Blade meng-escape '&' jadi '&amp;', jadi cocokkan tanpa escape ganda.
        $response->assertSee('Menu &amp; Resep', false);
    }

    public function test_bahan_stok_and_koreksi(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();
        $bahan = Bahan::first();

        $response = $this->actingAs($owner)->get('/bahan?outlet_id=' . $outlet->id);
        $response->assertStatus(200);
        $response->assertSee('Bahan &amp; Stok', false);

        // Test koreksi stok
        $koreksiResponse = $this->from('/bahan')->actingAs($owner)->post('/bahan/koreksi', [
            'outlet_id' => $outlet->id,
            'bahan_id' => $bahan->id_bahan,
            'stok_fisik' => 15,
            'alasan' => 'Audit stok otomatis testing',
        ]);

        $koreksiResponse->assertSessionHas('sukses');
    }

    public function test_pembelian_flow_with_stored_procedure(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();
        $bahan = Bahan::first();

        $invNo = 'INV-TEST-' . uniqid();
        $createResponse = $this->actingAs($owner)->post('/pembelian', [
            'outlet_id' => $outlet->id,
            'tanggal' => date('Y-m-d'),
            'nama_supplier' => 'CV Sumber Makmur',
            'no_faktur' => $invNo,
            'catatan' => 'Testing Pengadaan',
            'items' => [
                [
                    'bahan_id' => $bahan->id_bahan,
                    'jumlah' => 10,
                    'harga_satuan' => 50000,
                ],
            ],
        ]);

        $createResponse->assertRedirect('/pembelian');
        $createResponse->assertSessionHas('sukses');

        $pembelian = \App\Models\Pembelian::where('no_faktur', $invNo)->first();
        $this->assertNotNull($pembelian);
        $this->assertEquals('draft', $pembelian->status);

        // 2. Terima Pembelian (calls sp_terima_pembelian)
        $terimaResponse = $this->actingAs($owner)->post("/pembelian/{$pembelian->id}/terima");
        $terimaResponse->assertRedirect("/pembelian/{$pembelian->id}");
        $terimaResponse->assertSessionHas('sukses');

        $pembelian->refresh();
        $this->assertEquals('diterima', $pembelian->status);

        // sinkronSupplier() membuat master dari nama di atas — hapus jejaknya
        // beserta transaksinya agar menu Supplier tak menumpuk baris uji.
        DB::table('pembelian_item')->where('pembelian_id', $pembelian->id)->delete();
        DB::table('pembelian')->where('id', $pembelian->id)->delete();
        \App\Models\Supplier::where('nama', 'CV Sumber Makmur')->delete();
    }

    public function test_laporan_is_accessible(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();

        $response = $this->actingAs($owner)->get('/laporan');
        $response->assertStatus(200);
        $response->assertSee('Laporan Laba / Rugi Bulanan');
    }

    public function test_kasir_cannot_access_admin_dashboard(): void
    {
        $kasir = Pengguna::where('username', 'kasir1')->first();

        $response = $this->actingAs($kasir)->get('/dashboard');
        $response->assertStatus(403);
    }

    public function test_biaya_operasional_flow(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();

        $response = $this->actingAs($owner)->get('/biaya');
        $response->assertStatus(200);
        $response->assertSee('Biaya Operasional');

        $storeResponse = $this->actingAs($owner)->post('/biaya', [
            'outlet_id' => $outlet->id,
            'tanggal' => date('Y-m-d'),
            'kategori' => 'Gas LPG',
            'jumlah' => 45000,
            'keterangan' => 'Beli tabung gas 3kg untuk outlet testing',
        ]);

        $storeResponse->assertRedirect();
        $storeResponse->assertSessionHas('sukses');

        $this->assertDatabaseHas('biaya_operasional', [
            'outlet_id' => $outlet->id,
            'kategori' => 'Gas LPG',
            'jumlah' => 45000,
        ]);
    }

    public function test_kas_shift_web_flow(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();
        $shift = \App\Models\Shift::first();

        $response = $this->actingAs($owner)->get('/kas-shift');
        $response->assertStatus(200);
        $response->assertSee('Kas Laci Shift');

        // Buka kas laci dengan tanggal test khusus
        $testDate = '2025-01-15';
        \App\Models\KasShift::where('outlet_id', $outlet->id)
            ->where('tanggal', $testDate)
            ->where('shift_id', $shift->id)
            ->delete();

        $openResponse = $this->actingAs($owner)->post('/kas-shift', [
            'outlet_id' => $outlet->id,
            'tanggal' => $testDate,
            'shift_id' => $shift->id,
            'modal_awal' => 200000,
            'catatan' => 'Uang modal kembalian kasir testing',
        ]);

        $openResponse->assertRedirect();
        $openResponse->assertSessionHas('sukses');

        $kasShift = \App\Models\KasShift::where('outlet_id', $outlet->id)
            ->where('tanggal', $testDate)
            ->where('shift_id', $shift->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($kasShift);
        $this->assertEquals(200000, (float)$kasShift->modal_awal);

        // Tutup kas laci
        $closeResponse = $this->actingAs($owner)->post("/kas-shift/{$kasShift->id}/tutup", [
            'kas_fisik' => 200000,
            'catatan' => 'Uang fisik pas',
        ]);

        $closeResponse->assertSessionHas('sukses');
        $kasShift->refresh();
        $this->assertEquals(200000, (float)$kasShift->kas_fisik);
    }

    public function test_pengaturan_flow(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();

        $response = $this->actingAs($owner)->get('/pengaturan');
        $response->assertStatus(200);
        $response->assertSee('Pengaturan Sistem');
        // Enam tab harus benar-benar ada sebagai tab ARIA, bukan sekadar
        // div yang disembunyikan lewat style.display.
        foreach (['tabOutlet', 'tabMetode', 'tabSistem', 'tabPengguna', 'tabShift', 'tabBonus'] as $tab) {
            $response->assertSee('data-tab-target="'.$tab.'"', false);
            $response->assertSee('id="'.$tab.'"', false);
        }

        // Update sistem pengaturan
        $updateResponse = $this->actingAs($owner)->post('/pengaturan/sistem', [                'pajak_persen' => 0,
                'potongan_telat_per_menit' => 500,
                'hari_kerja_per_bulan' => 26,
                'diskon_maks_persen' => 10,
                'diskon_wajib_alasan_persen' => 5,
            ]);
        $updateResponse->assertSessionHas('sukses');

        $this->assertEquals('500', \App\Models\Pengaturan::get('potongan_telat_per_menit'));

        // Tambah metode pembayaran
        $danaName = 'DANA e-Wallet ' . uniqid();
        $metodeResponse = $this->actingAs($owner)->post('/pengaturan/metode', [
            'nama' => $danaName,
            'jenis' => 'non_tunai',
        ]);
        $metodeResponse->assertSessionHas('sukses');

        $this->assertDatabaseHas('metode_bayar', [
            'nama' => $danaName,
            'jenis' => 'non_tunai',
        ]);

        // Suite ini berjalan di database pengembangan yang sama dengan
        // aplikasi. Metode yang dibiarkan akan tampil di /pengaturan dan
        // menambah bobot halaman setiap kali suite dijalankan.
        \App\Models\MetodeBayar::where('nama', $danaName)->delete();

        // Tambah akun pengguna baru
        $usernameUji = 'kasir_test_' . uniqid();
        $userResponse = $this->actingAs($owner)->post('/pengaturan/pengguna', [
            'username' => $usernameUji,
            'password' => 'password123',
            'peran' => 'kasir',
            'outlet_id' => Outlet::first()->id,
        ]);
        $userResponse->assertSessionHas('sukses');

        // Bersihkan lagi: tes ini berjalan di database pengembangan yang sama
        // dengan aplikasi, jadi akun yang dibiarkan akan menumpuk di sana
        // setiap kali suite dijalankan.
        Pengguna::where('username', $usernameUji)->delete();
    }

    public function test_kas_shift_api_flow(): void
    {
        $kasir = Pengguna::where('username', 'kasir1')->first();
        $token = $kasir->createToken('test-token')->plainTextToken;
        $shift = \App\Models\Shift::first();

        // 1. Status kas shift saat ini
        $statusResponse = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/v1/kas-shift/status');
        $statusResponse->assertStatus(200);

        // 2. Buka kas shift via API
        $bukaResponse = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/v1/kas-shift/buka', [
                'shift_id' => $shift->id,
                'modal_awal' => 150000,
                'catatan' => 'Modal awal dari HP kasir',
            ]);

        // Bisa 201 atau 422 jika sudah dibuka
        $this->assertTrue(in_array($bukaResponse->status(), [201, 422]));

        $kasShift = \App\Models\KasShift::where('outlet_id', $kasir->outlet_id)
            ->where('tanggal', date('Y-m-d'))
            ->where('shift_id', $shift->id)
            ->first();

        $this->assertNotNull($kasShift);

        // 3. Tutup kas shift via API
        $tutupResponse = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/v1/kas-shift/tutup', [
                'kas_shift_id' => $kasShift->id,
                'kas_fisik' => 150000,
                'catatan' => 'Tutup kas via HP kasir',
            ]);

        $tutupResponse->assertStatus(200);
        $tutupResponse->assertJsonStructure(['pesan', 'rekap_kas']);
    }

    public function test_grup_opsi_and_opsi_flow(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $produk = \App\Models\Produk::first();

        // 1. Tambah Grup Opsi
        $grupResp = $this->actingAs($owner)->post("/produk/{$produk->id_produk}/grup-opsi", [
            'nama' => 'Pilihan Saus Test',
            'tipe' => 'pilih_satu',
            'wajib_pilih' => 1,
            'urutan' => 1,
        ]);
        $grupResp->assertSessionHas('sukses');

        $grup = \App\Models\GrupOpsi::where('produk_id', $produk->id_produk)
            ->where('nama', 'Pilihan Saus Test')
            ->first();
        $this->assertNotNull($grup);

        // 2. Tambah Opsi di Grup
        $opsiResp = $this->actingAs($owner)->post("/produk/{$produk->id_produk}/grup-opsi/{$grup->id}/opsi", [
            'nama' => 'Saus BBQ Spesial',
            'harga_tambah' => 2000,
            'urutan' => 1,
        ]);
        $opsiResp->assertSessionHas('sukses');

        $opsi = \App\Models\OpsiProduk::where('grup_id', $grup->id)
            ->where('nama', 'Saus BBQ Spesial')
            ->first();
        $this->assertNotNull($opsi);

        // 3. Hapus Opsi & Grup Opsi
        $delOpsi = $this->actingAs($owner)->delete("/produk/{$produk->id_produk}/opsi/{$opsi->id}");
        $delOpsi->assertSessionHas('sukses');

        $delGrup = $this->actingAs($owner)->delete("/produk/{$produk->id_produk}/grup-opsi/{$grup->id}");
        $delGrup->assertSessionHas('sukses');
    }

    public function test_catat_rusak_and_update_bahan(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();
        $bahan = Bahan::first();

        // 1. Catat bahan rusak
        $rusakResp = $this->actingAs($owner)->post('/bahan/rusak', [
            'outlet_id' => $outlet->id,
            'bahan_id' => $bahan->id_bahan,
            'jumlah' => 1,
            'alasan' => 'Bahan kedaluwarsa uji coba',
        ]);
        $rusakResp->assertSessionHas('sukses');

        // 2. Update data master bahan
        $updateResp = $this->actingAs($owner)->put("/bahan/{$bahan->id_bahan}", [
            'nama_bahan' => $bahan->nama_bahan,
            'jenis' => $bahan->jenis,
            'satuan_stok' => $bahan->satuan_stok,
            'satuan_resep' => $bahan->satuan_resep,
            'konversi' => $bahan->konversi,
            'stok_minimum_bawaan' => 10,
            'harga_beli_terakhir' => $bahan->harga_beli_terakhir,
        ]);
        $updateResp->assertSessionHas('sukses');
    }

    public function test_karyawan_update_and_absensi_manual(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $karyawan = \App\Models\Karyawan::first();
        $shift = \App\Models\Shift::first();

        // Tes ini menyentuh baris karyawan nyata, jadi nilai aslinya disimpan
        // dulu dan dikembalikan setelah asserts. Tanpa ini, setiap putaran test
        // mengganti jabatan, gaji, dan rekening karyawan dev — termasuk saat
        // tes dijalankan untuk memeriksa modul lain.
        $asliKaryawan = $karyawan->only([
            'nama', 'jabatan', 'no_telepon', 'tipe_gaji', 'gaji_pokok',
            'tarif_lembur_per_jam', 'status', 'bank', 'no_rekening',
        ]);
        $tanggalUji = '2025-06-15';
        $asliAbsensi = DB::table('absensi')
            ->where('tanggal', $tanggalUji)->get()->map(fn ($b) => (array) $b)->all();

        // Kolom hitungan (durasi_menit) dihitung ulang oleh MySQL, jadi tidak
        // boleh ikut di-insert — hanya kolom yang benar-benar disimpan yang
        // dipulihkan.
        $kolomHitung = collect(DB::select('show columns from absensi'))
            ->filter(fn ($c) => str_contains(strtolower((string) $c->Extra), 'generated'))
            ->pluck('Field')->all();
        foreach ($asliAbsensi as $i => $baris) {
            $asliAbsensi[$i] = array_diff_key($baris, array_flip($kolomHitung));
        }

        try {
            // 1. Update data karyawan
            $updateKar = $this->actingAs($owner)->put("/karyawan/{$karyawan->id}", [
                'nama' => $karyawan->nama,
                'jabatan' => 'Senior Barista & Kasir',
                'no_telepon' => '081299998888',
                'tipe_gaji' => 'bulanan',
                'gaji_pokok' => 3200000,
                'tarif_lembur_per_jam' => 20000,
                'status' => 'aktif',
                'bank' => 'BCA',
                'no_rekening' => '8880001234',
            ]);
            $updateKar->assertSessionHas('sukses');

            // 2. Input absensi manual
            $absensiResp = $this->actingAs($owner)->post('/absensi/manual', [
                'karyawan_id' => $karyawan->id,
                'tanggal' => $tanggalUji,
                'shift_id' => $shift->id,
                'clock_in' => '08:50',
                'clock_out' => '17:00',
                'status' => 'hadir',
                'catatan' => 'Input koreksi absensi manual testing',
            ]);
            $absensiResp->assertSessionHas('sukses');

            // 3. Tandai alpha
            $alphaResp = $this->actingAs($owner)->post('/absensi/tandai-alpha', [
                'tanggal' => $tanggalUji,
            ]);
            $alphaResp->assertSessionHas('sukses');
        } finally {
            $karyawan->forceFill($asliKaryawan)->save();

            // sp_tandai_alpha menambah/mengubah baris absensi tanggal itu juga,
            // jadi tanggalnya dikembalikan utuh: hapus yang dibuat tes, lalu
            // kembalikan baris asli apa adanya.
            DB::table('absensi')->where('tanggal', $tanggalUji)->delete();
            foreach ($asliAbsensi as $baris) {
                DB::table('absensi')->insert($baris);
            }
        }
    }

    public function test_penggajian_detail_update_and_slip_print(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $penggajian = \App\Models\Penggajian::where('status', 'draft')->first();

        if ($penggajian && $penggajian->details->isNotEmpty()) {
            $detail = $penggajian->details->first();

            // 1. Edit penyesuaian manual
            $adjResp = $this->actingAs($owner)->post("/penggajian/{$penggajian->id}/detail/{$detail->id}", [
                'tunjangan' => 50000,
                'potongan_lain' => 25000,
                'bonus_manual' => 100000,
                'catatan' => 'Uji penyesuaian kasbon',
            ]);
            $adjResp->assertSessionHas('sukses');

            // 2. Akses halaman slip gaji cetak
            $slipResp = $this->actingAs($owner)->get("/penggajian/{$penggajian->id}/slip/{$detail->id}");
            $slipResp->assertStatus(200);
            $slipResp->assertSee('SLIP GAJI KARYAWAN');

            // 3. Export CSV penggajian
            $csvResp = $this->actingAs($owner)->get("/penggajian/{$penggajian->id}/export-csv");
            $csvResp->assertStatus(200);
            $this->assertStringContainsString('text/csv', $csvResp->headers->get('Content-Type'));
        }
    }

    public function test_laporan_export_csv(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();

        // 1. Export CSV Laba Rugi
        $respLR = $this->actingAs($owner)->get('/laporan/export-csv?type=laba_rugi');
        $respLR->assertStatus(200);
        $this->assertStringContainsString('text/csv', $respLR->headers->get('Content-Type'));

        // 2. Export CSV Omset
        $respOmset = $this->actingAs($owner)->get('/laporan/export-csv?type=omset');
        $respOmset->assertStatus(200);
        $this->assertStringContainsString('text/csv', $respOmset->headers->get('Content-Type'));
    }

    public function test_pengaturan_shift_and_bonus(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $shift = \App\Models\Shift::first();

        // 1. Update Shift
        $shiftResp = $this->actingAs($owner)->put("/pengaturan/shift/{$shift->id}", [
            'jam_mulai' => '08:30:00',
            'jam_selesai' => '16:30:00',
            'toleransi_telat_menit' => 15,
        ]);
        $shiftResp->assertSessionHas('sukses');

        // 2. Tambah Aturan Bonus
        $bonusName = 'Bonus Penjualan Ramadhan ' . uniqid();
        $bonusResp = $this->actingAs($owner)->post('/pengaturan/aturan-bonus', [
            'nama' => $bonusName,
            'tipe' => 'target_omset',
            'omset_min' => 25000000,
            'nominal' => 750000,
            'pembagian' => 'rata',
            'min_hari_hadir' => 18,
            'berlaku_mulai' => '2026-03-01',
        ]);
        $bonusResp->assertSessionHas('sukses');
        $this->assertDatabaseHas('aturan_bonus', ['nama' => $bonusName]);

        // Aturan bonus ikut memengaruhi payroll, jadi jangan dibiarkan di
        // database pengembangan: setiap suite akan menambah satu baris baru
        // ke tab Aturan Bonus Omset.
        \App\Models\AturanBonus::where('nama', $bonusName)->delete();
    }

    public function test_jadwal_karyawan_store_and_destroy(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $karyawan = \App\Models\Karyawan::first();
        $outlet = Outlet::first();
        $shift = \App\Models\Shift::first();

        // 1. Simpan penugasan jadwal
        $testDate = '2026-11-20';
        $storeResp = $this->actingAs($owner)->post('/absensi/jadwal', [
            'karyawan_id' => $karyawan->id,
            'outlet_id' => $outlet->id,
            'shift_id' => $shift->id,
            'tanggal' => $testDate,
        ]);
        $storeResp->assertSessionHas('sukses');

        $jadwal = \App\Models\JadwalKaryawan::where('karyawan_id', $karyawan->id)
            ->where('tanggal', $testDate)
            ->first();
        $this->assertNotNull($jadwal);
        $this->assertEquals($shift->id, $jadwal->shift_id);

        // 2. Hapus jadwal
        $delResp = $this->actingAs($owner)->delete("/absensi/jadwal/{$jadwal->id}");
        $delResp->assertSessionHas('sukses');
        $this->assertNull(\App\Models\JadwalKaryawan::find($jadwal->id));
    }

    public function test_produk_outlet_pricing_update(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $produk = \App\Models\Produk::first();
        $outlet = Outlet::first();

        $updateResp = $this->actingAs($owner)->put("/produk/{$produk->id_produk}/outlet/{$outlet->id}", [
            'harga_jual' => 17500,
            'harga_online' => 21000,
            'tersedia' => 1,
        ]);
        $updateResp->assertSessionHas('sukses');

        $po = \App\Models\ProdukOutlet::where('produk_id', $produk->id_produk)
            ->where('outlet_id', $outlet->id)
            ->first();
        $this->assertEquals(17500, (float)$po->harga_jual);
        $this->assertEquals(21000, (float)$po->harga_online);
        $this->assertEquals(1, $po->tersedia);

        // Kembalikan harga semula agar tidak mengganggu test API lain
        \App\Models\ProdukOutlet::where('produk_id', $produk->id_produk)
            ->where('outlet_id', $outlet->id)
            ->update(['harga_jual' => 15000, 'harga_online' => 18000, 'tersedia' => 1]);
    }

    public function test_laporan_export_harian_csv(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();

        $resp = $this->actingAs($owner)->get('/laporan/export-csv?type=harian');
        $resp->assertStatus(200);
        $this->assertStringContainsString('text/csv', $resp->headers->get('Content-Type'));
    }

    public function test_seluruh_modul_halaman_web_200_ok(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $urls = [
            '/dashboard',
            '/produk',
            '/produk/1/resep',
            '/bahan',
            '/bahan/mutasi',
            '/pembelian',
            '/pembelian/create',
            '/stok-shift',
            '/stok-shift/selisih',
            '/kas-shift',
            '/penjualan',
            '/karyawan',
            '/absensi',
            '/penggajian',
            '/biaya',
            '/laporan',
            '/pengaturan',
        ];

        foreach ($urls as $url) {
            $resp = $this->actingAs($owner)->get($url);
            $resp->assertStatus(200);
        }

        // Assert Dashboard Counters & Indicators
        $dashResp = $this->actingAs($owner)->get('/dashboard');
        $dashResp->assertSee('Tren Omset 7 Hari Terakhir');
        $dashResp->assertSee('Omset Hari Ini');
        $dashResp->assertSee('Laba Bersih');
        $dashResp->assertSee('Biaya Operasional');
        $dashResp->assertSee('Karyawan Hadir');

        // Assert Financial Analytics & Cash Drawer Reconciliation in Laporan
        $lapResp = $this->actingAs($owner)->get('/laporan');
        $lapResp->assertSee('Total Pendapatan Bersih');
        $lapResp->assertSee('Total HPP (Bahan Baku)');
        $lapResp->assertSee('Gross Margin %');
        $lapResp->assertSee('Net Margin %');
        $lapResp->assertSee('Audit Rekonsiliasi Kas Laci Shift');
        $lapResp->assertSee('Kas Shift CSV');

        // Assert Financial Cost Breakdown & Edit in Biaya
        $biayaResp = $this->actingAs($owner)->get('/biaya');
        $biayaResp->assertSee('Analisis Pengeluaran');
        // Modal edit kini berbagi form dengan "Catat Biaya" dan judulnya
        // menyesuaikan mode; keberadaan tombol edit di barang dicek lebih
        // tajam di KesehatanHalamanTest::test_baris_biaya_memiliki_aksi_edit.
        $biayaResp->assertSee('Edit Biaya Operasional');

        // Assert Dynamic Settings & CRUD in Pengaturan.
        // Cek penanda yang bisa dipakai mesin (id modal / data-tab-target),
        // bukan label tombol — label teks memang bebas berubah sewaktu-waktu.
        $pengResp = $this->actingAs($owner)->get('/pengaturan');
        $pengResp->assertSee('id="modalTambahOutlet"', false);
        $pengResp->assertSee('id="modalTambahShift"', false);
        $pengResp->assertSee('id="modalTambahMetode"', false);
        $pengResp->assertSee('data-tab-target="tabShift"', false);
        $pengResp->assertSee('data-tab-target="tabMetode"', false);
    }

    public function test_produk_and_kategori_dynamic_crud(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();

        // 1. Tambah kategori baru
        $katResp = $this->actingAs($owner)->post('/kategori-produk', [
            'nama' => 'Kategori Unik Test',
            'urutan' => 99,
        ]);
        $katResp->assertSessionHas('sukses');
        $kategori = \App\Models\KategoriProduk::where('nama', 'Kategori Unik Test')->first();
        $this->assertNotNull($kategori);

        // 2. Ubah kategori
        $katUpdate = $this->actingAs($owner)->put("/kategori-produk/{$kategori->id}", [
            'nama' => 'Kategori Unik Diubah',
            'urutan' => 88,
        ]);
        $katUpdate->assertSessionHas('sukses');
        $kategori->refresh();
        $this->assertEquals('Kategori Unik Diubah', $kategori->nama);

        // 3. Tambah produk dengan kategori dinamis
        $prodResp = $this->actingAs($owner)->post('/produk', [
            'kategori_id' => $kategori->id,
            'nama' => 'Kebab Test Dinamis',
            'kode' => 'KTD-' . rand(1000, 9999),
            'jenis' => 'racikan',
            'harga_jual' => 22000,
            'harga_online' => 25000,
        ]);
        $prodResp->assertRedirect('/produk');
        $prodResp->assertSessionHas('sukses');

        $produk = \App\Models\Produk::where('nama', 'Kebab Test Dinamis')->first();
        $this->assertNotNull($produk);

        // Verifikasi produk_outlet otomatis terhubung ke seluruh outlet
        $outletCount = Outlet::count();
        $poCount = \App\Models\ProdukOutlet::where('produk_id', $produk->id_produk)->count();
        $this->assertEquals($outletCount, $poCount);

        // 4. Hapus produk
        $delProd = $this->actingAs($owner)->delete("/produk/{$produk->id_produk}");
        $delProd->assertSessionHas('sukses');
        $this->assertDatabaseMissing('produk', ['id_produk' => $produk->id_produk]);

        // 5. Hapus kategori
        $delKat = $this->actingAs($owner)->delete("/kategori-produk/{$kategori->id}");
        $delKat->assertSessionHas('sukses');
        $this->assertDatabaseMissing('kategori_produk', ['id' => $kategori->id]);
    }

    public function test_bahan_crud_and_delete_lifecycle(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();

        // 1. Tambah bahan baru
        $storeResp = $this->actingAs($owner)->post('/bahan', [
            'kode' => 'BTD-' . rand(1000, 9999),
            'nama_bahan' => 'Bahan Baku Test Dinamis',
            'jenis' => 'bahan',
            'satuan_stok' => 'kg',
            'satuan_resep' => 'gr',
            'konversi' => 1000,
            'stok_minimum_bawaan' => 3,
            'harga_beli_terakhir' => 15000,
        ]);
        $storeResp->assertRedirect('/bahan');
        $storeResp->assertSessionHas('sukses');

        $bahan = Bahan::where('nama_bahan', 'Bahan Baku Test Dinamis')->first();
        $this->assertNotNull($bahan);

        // 2. Verifikasi stok_bahan diinisialisasi
        $outletCount = Outlet::count();
        $sbCount = \App\Models\StokBahan::where('bahan_id', $bahan->id_bahan)->count();
        $this->assertEquals($outletCount, $sbCount);

        // 3. Hapus bahan
        $delResp = $this->actingAs($owner)->delete("/bahan/{$bahan->id_bahan}");
        $delResp->assertSessionHas('sukses');
        $this->assertDatabaseMissing('bahan', ['id_bahan' => $bahan->id_bahan]);
    }

    public function test_karyawan_crud_and_delete_lifecycle(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();

        // 1. Tambah karyawan
        $nip = 'NIP-' . rand(1000, 9999);
        $storeResp = $this->actingAs($owner)->post('/karyawan', [
            'outlet_id' => $outlet->id,
            'nip' => $nip,
            'nama' => 'Karyawan Test CRUD',
            'jabatan' => 'Kasir',
            'no_telepon' => '081299998888',
            'tanggal_masuk' => date('Y-m-d'),
            'tipe_gaji' => 'bulanan',
            'gaji_pokok' => 2000000,
        ]);
        $storeResp->assertRedirect('/karyawan');
        $storeResp->assertSessionHas('sukses');

        $karyawan = \App\Models\Karyawan::where('nip', $nip)->first();
        $this->assertNotNull($karyawan);

        // 2. Hapus karyawan
        $delResp = $this->actingAs($owner)->delete("/karyawan/{$karyawan->id}");
        $delResp->assertSessionHas('sukses');
        $this->assertDatabaseMissing('karyawan', ['id' => $karyawan->id]);
    }

    public function test_biaya_operasional_update_lifecycle(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();

        $biaya = \App\Models\BiayaOperasional::create([
            'outlet_id' => $outlet->id,
            'tanggal' => date('Y-m-d'),
            'kategori' => 'Listrik & Air',
            'jumlah' => 150000,
            'keterangan' => 'Tagihan listrik pra-bayar',
            'dibuat_oleh' => $owner->id,
        ]);

        $updateResp = $this->actingAs($owner)->put("/biaya/{$biaya->id}", [
            'outlet_id' => $outlet->id,
            'tanggal' => date('Y-m-d'),
            'kategori' => 'Listrik & Air',
            'jumlah' => 175000,
            'keterangan' => 'Tagihan listrik pra-bayar penyesuaian',
        ]);
        $updateResp->assertSessionHas('sukses');

        $biaya->refresh();
        $this->assertEquals(175000, (float)$biaya->jumlah);

        $biaya->delete();
    }

    public function test_kas_shift_delete_lifecycle(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();
        $shift = \App\Models\Shift::where('outlet_id', $outlet->id)->first();

        $kasShift = \App\Models\KasShift::create([
            'outlet_id' => $outlet->id,
            'shift_id' => $shift->id,
            'kasir_id' => $owner->id,
            'tanggal' => date('Y-m-d'),
            'modal_awal' => 50000,
            'catatan' => 'Test modal shift',
        ]);

        $delResp = $this->actingAs($owner)->delete("/kas-shift/{$kasShift->id}");
        $delResp->assertSessionHas('sukses');
        $this->assertDatabaseMissing('kas_shift', ['id' => $kasShift->id]);
    }

    public function test_pengaturan_outlet_auto_initialization_and_delete(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $namaOutlet = 'Outlet Cabang Test ' . rand(100, 999);

        // Tambah outlet baru
        $kodeOutlet = 'OUT-' . rand(100, 999);
        $storeResp = $this->actingAs($owner)->post('/pengaturan/outlet', [
            'kode' => $kodeOutlet,
            'nama' => $namaOutlet,
            'alamat' => 'Jl. Pengujian Sistem POS No. 12',
            'no_telepon' => '081234567890',
            'radius_meter' => 100,
        ]);
        $storeResp->assertSessionHas('sukses');

        $outlet = Outlet::where('nama', $namaOutlet)->first();
        $this->assertNotNull($outlet);

        // Verifikasi Shift 1 & 2 otomatis dibuat
        $shifts = \App\Models\Shift::where('outlet_id', $outlet->id)->get();
        $this->assertCount(2, $shifts);

        // Verifikasi produk_outlet dan stok_bahan otomatis diinisialisasi
        $prodCount = \App\Models\Produk::where('aktif', true)->count();
        $poCount = \App\Models\ProdukOutlet::where('outlet_id', $outlet->id)->count();
        $this->assertEquals($prodCount, $poCount);

        $bahanCount = Bahan::where('aktif', true)->count();
        $sbCount = \App\Models\StokBahan::where('outlet_id', $outlet->id)->count();
        $this->assertEquals($bahanCount, $sbCount);

        // Hapus outlet
        $delResp = $this->actingAs($owner)->delete("/pengaturan/outlet/{$outlet->id}");
        $delResp->assertSessionHas('sukses');
        $this->assertDatabaseMissing('outlet', ['id' => $outlet->id]);
    }

    public function test_pengaturan_metode_bayar_crud(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();

        // 1. Tambah metode bayar
        $namaMetode = 'E-Wallet Test ' . rand(10, 99);
        $storeResp = $this->actingAs($owner)->post('/pengaturan/metode', [
            'nama' => $namaMetode,
            'jenis' => 'non_tunai',
        ]);
        $storeResp->assertSessionHas('sukses');

        $metode = \App\Models\MetodeBayar::where('nama', $namaMetode)->first();
        $this->assertNotNull($metode);

        // 2. Ubah metode bayar
        $updateResp = $this->actingAs($owner)->put("/pengaturan/metode/{$metode->id}", [
            'nama' => $namaMetode . ' Diubah',
            'jenis' => 'non_tunai',
            'aktif' => 1,
        ]);
        $updateResp->assertSessionHas('sukses');
        $metode->refresh();
        $this->assertEquals($namaMetode . ' Diubah', $metode->nama);

        // 3. Hapus metode bayar
        $delResp = $this->actingAs($owner)->delete("/pengaturan/metode/{$metode->id}");
        $delResp->assertSessionHas('sukses');
        $this->assertDatabaseMissing('metode_bayar', ['id' => $metode->id]);
    }

    public function test_laporan_kas_shift_csv_export(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();

        $resp = $this->actingAs($owner)->get('/laporan/export-csv?type=kas_shift');
        $resp->assertStatus(200);
        $this->assertStringContainsString('text/csv', $resp->headers->get('Content-Type'));
    }

    public function test_web_pos_screen_and_cash_payment(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();
        $shift = \App\Models\Shift::where('outlet_id', $outlet->id)->first();
        $produk = \App\Models\Produk::where('aktif', true)->first();
        $metode = \App\Models\MetodeBayar::where('aktif', true)->where('jenis', 'tunai')->first();

        // 1. Check POS screen loads with menu catalog, keranjang, dan tombol bayar
        $posResp = $this->actingAs($owner)->get('/kasir');
        $posResp->assertStatus(200);
        $posResp->assertSee('Kasir POS');
        $posResp->assertSee('id="posProductGrid"', false);
        $posResp->assertSee('id="btnPosBayar"', false);
        // Layout kasir tidak boleh memakai grid fixed-width: itu yang membuat
        // halaman melebar 846px di layar HP 373px.
        $posResp->assertDontSee('grid-template-columns: 1fr 420px', false);

        // 2. Submit payment via Web POS
        $payResp = $this->actingAs($owner)->postJson('/kasir/bayar', [
            'outlet_id' => $outlet->id,
            'shift_id' => $shift->id,
            'jenis_pesanan' => 'bungkus',
            'nama_pelanggan' => 'Pelanggan POS Web',
            'no_telepon_pelanggan' => '081234567890',
            'metode_bayar_id' => $metode->id,
            'uang_diterima' => 50000,
            'items' => [
                [
                    'produk_id' => $produk->id_produk,
                    'jumlah' => 1,
                    'opsi_ids' => [],
                    'tanpa_bahan_ids' => [],
                    'catatan' => 'Pedas sedikit',
                ]
            ]
        ]);

        $payResp->assertStatus(200);
        $data = $payResp->json();
        $this->assertTrue($data['sukses']);
        $this->assertNotEmpty($data['no_struk']);
        $this->assertGreaterThanOrEqual(0, $data['kembalian']);
    }

    public function test_penggajian_destroy_draft(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();

        // Buat draft penggajian
        $resp = $this->actingAs($owner)->post('/penggajian', [
            'periode_mulai' => '2026-11-01',
            'periode_selesai' => '2026-11-30',
            'keterangan' => 'Gaji Test Draft Hapus',
        ]);
        $resp->assertSessionHas('sukses');

        $penggajian = \App\Models\Penggajian::where('keterangan', 'Gaji Test Draft Hapus')->first();
        $this->assertNotNull($penggajian);
        $this->assertEquals('draft', $penggajian->status);

        // Hapus draft penggajian
        $delResp = $this->actingAs($owner)->delete("/penggajian/{$penggajian->id}");
        $delResp->assertSessionHas('sukses');
        $this->assertDatabaseMissing('penggajian', ['id' => $penggajian->id]);
    }

    public function test_pengguna_destroy_safety(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();

        // 1. Buat pengguna baru yang belum punya transaksi
        // uniqid, bukan rand(100,999): rentang 900 nilai itu mudah bentrok
        // dengan sisa run sebelumnya dan membuat tes gagal dengan pesan
        // "username sudah dipakai" yang menyesatkan.
        $username = 'kasir_temp_' . uniqid();
        $createResp = $this->actingAs($owner)->post('/pengaturan/pengguna', [
            'username' => $username,
            'password' => 'password123',
            'peran' => 'kasir',
            'outlet_id' => Outlet::first()->id,
        ]);
        $createResp->assertSessionHas('sukses');

        $user = Pengguna::where('username', $username)->first();
        $this->assertNotNull($user);

        // 2. Hapus pengguna yang belum punya aktivitas -> hard delete berhasil
        $delResp = $this->actingAs($owner)->delete("/pengaturan/pengguna/{$user->id}");
        $delResp->assertSessionHas('sukses');
        $this->assertDatabaseMissing('pengguna', ['id' => $user->id]);

        // 3. Coba hapus akun owner -> harus ditolak
        $delOwnerResp = $this->actingAs($owner)->delete("/pengaturan/pengguna/{$owner->id}");
        $delOwnerResp->assertSessionHas('error');
        $this->assertDatabaseHas('pengguna', ['id' => $owner->id]);
    }

    public function test_pembelian_destroy_draft(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();
        $bahan = Bahan::first();

        // Buat draft pembelian
        $resp = $this->actingAs($owner)->post('/pembelian', [
            'outlet_id' => $outlet->id,
            'nama_supplier' => 'Vendor Test Hapus',
            'no_faktur' => 'INV-TEST-DEL',
            'tanggal' => date('Y-m-d'),
            'items' => [
                [
                    'bahan_id' => $bahan->id_bahan,
                    'jumlah' => 10,
                    'harga_satuan' => 10000,
                ]
            ]
        ]);
        $resp->assertSessionHas('sukses');

        $po = \App\Models\Pembelian::where('no_faktur', 'INV-TEST-DEL')->first();
        $this->assertNotNull($po);
        $this->assertEquals('draft', $po->status);

        // Hapus draft pembelian
        $delResp = $this->actingAs($owner)->delete("/pembelian/{$po->id}");
        $delResp->assertSessionHas('sukses');
        $this->assertDatabaseMissing('pembelian', ['id' => $po->id]);
        \App\Models\Supplier::where('nama', 'Vendor Test Hapus')->delete();
    }

    public function test_outlet_update_status_and_toggle(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();

        // 1. Update outlet status ke nonaktif (ditutup sementara)
        $resp = $this->actingAs($owner)->put("/pengaturan/outlet/{$outlet->id}", [
            'nama' => $outlet->nama,
            'alamat' => 'Alamat Update Testing',
            'no_telepon' => '089988776655',
            'latitude' => -7.3111,
            'longitude' => 112.7888,
            'radius_meter' => 150,
            'aktif' => '0',
        ]);
        $resp->assertSessionHas('sukses');

        $outlet->refresh();
        $this->assertFalse((bool)$outlet->aktif);

        // 2. Toggle outlet status kembali menjadi aktif
        $toggleResp = $this->actingAs($owner)->post("/pengaturan/outlet/{$outlet->id}/toggle");
        $toggleResp->assertSessionHas('sukses');

        $outlet->refresh();
        $this->assertTrue((bool)$outlet->aktif);
    }

    public function test_outlet_jam_operasional_schedule_get_and_update(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();

        // 1. Get 7-day schedule JSON
        $getResp = $this->actingAs($owner)->getJson("/pengaturan/outlet/{$outlet->id}/jam-operasional");
        $getResp->assertStatus(200);
        $getResp->assertJsonPath('sukses', true);
        $getResp->assertJsonCount(7, 'jadwal');

        // 2. Update 7-day schedule
        $updateResp = $this->actingAs($owner)->put("/pengaturan/outlet/{$outlet->id}/jam-operasional", [
            'jadwal' => [
                ['hari' => 'Senin', 'waktu_buka' => '09:00', 'waktu_tutup' => '21:00', 'status' => '1'],
                ['hari' => 'Selasa', 'waktu_buka' => '09:00', 'waktu_tutup' => '21:00', 'status' => '1'],
                ['hari' => 'Rabu', 'waktu_buka' => '09:00', 'waktu_tutup' => '21:00', 'status' => '1'],
                ['hari' => 'Kamis', 'waktu_buka' => '09:00', 'waktu_tutup' => '21:00', 'status' => '1'],
                ['hari' => 'Jumat', 'waktu_buka' => '13:00', 'waktu_tutup' => '23:00', 'status' => '1'],
                ['hari' => 'Sabtu', 'waktu_buka' => '10:00', 'waktu_tutup' => '23:00', 'status' => '1'],
                ['hari' => 'Minggu', 'waktu_buka' => '10:00', 'waktu_tutup' => '20:00', 'status' => '0'], // Tutup hari minggu
            ]
        ]);
        $updateResp->assertSessionHas('sukses');

        $this->assertDatabaseHas('outlet_time', [
            'id_outlet' => $outlet->id,
            'hari' => 'Senin',
            'waktu_buka' => '09:00:00',
            'waktu_tutup' => '21:00:00',
            'status' => 1,
        ]);

        $this->assertDatabaseHas('outlet_time', [
            'id_outlet' => $outlet->id,
            'hari' => 'Minggu',
            'status' => 0,
        ]);
    }

    public function test_shift_update_and_toggle(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();

        // 1. Buat shift baru
        $storeResp = $this->actingAs($owner)->post('/pengaturan/shift', [
            'outlet_id' => $outlet->id,
            'nama' => 'Shift Custom Testing',
            'jam_mulai' => '07:00',
            'jam_selesai' => '15:00',
            'toleransi_telat_menit' => 10,
        ]);
        $storeResp->assertSessionHas('sukses');

        $shift = \App\Models\Shift::where('nama', 'Shift Custom Testing')->first();
        $this->assertNotNull($shift);

        // 2. Update shift (nama, jam, toleransi, aktif)
        $updateResp = $this->actingAs($owner)->put("/pengaturan/shift/{$shift->id}", [
            'nama' => 'Shift Pagi Updated',
            'jam_mulai' => '06:30',
            'jam_selesai' => '14:30',
            'toleransi_telat_menit' => 20,
            'aktif' => '1',
        ]);
        $updateResp->assertSessionHas('sukses');

        $shift->refresh();
        $this->assertEquals('Shift Pagi Updated', $shift->nama);
        $this->assertEquals('06:30:00', $shift->jam_mulai);
        $this->assertEquals(20, $shift->toleransi_telat_menit);

        // 3. Toggle shift
        $toggleResp = $this->actingAs($owner)->post("/pengaturan/shift/{$shift->id}/toggle");
        $toggleResp->assertSessionHas('sukses');
        $shift->refresh();
        $this->assertFalse((bool)$shift->aktif);

        // Cleanup
        $shift->delete();
    }

    public function test_aturan_bonus_update(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();

        // 1. Buat aturan bonus baru
        $storeResp = $this->actingAs($owner)->post('/pengaturan/aturan-bonus', [
            'nama' => 'Bonus Testing Awal',
            'tipe' => 'target_omset',
            'omset_min' => 20000000,
            'nominal' => 300000,
            'pembagian' => 'rata',
            'min_hari_hadir' => 15,
            'berlaku_mulai' => date('Y-m-01'),
        ]);
        $storeResp->assertSessionHas('sukses');

        $bonus = \App\Models\AturanBonus::where('nama', 'Bonus Testing Awal')->first();
        $this->assertNotNull($bonus);

        // 2. Update aturan bonus
        $updateResp = $this->actingAs($owner)->put("/pengaturan/aturan-bonus/{$bonus->id}", [
            'nama' => 'Bonus Testing Terupdate',
            'tipe' => 'persen_omset',
            'omset_min' => 25000000,
            'persen' => 3.5,
            'pembagian' => 'sesuai_hari_hadir',
            'min_hari_hadir' => 20,
            'berlaku_mulai' => date('Y-m-01'),
        ]);
        $updateResp->assertSessionHas('sukses');

        $bonus->refresh();
        $this->assertEquals('Bonus Testing Terupdate', $bonus->nama);
        $this->assertEquals('persen_omset', $bonus->tipe);
        $this->assertEquals(25000000, $bonus->omset_min);
        $this->assertEquals(3.5, (float)$bonus->persen);

        // Cleanup
        $bonus->delete();
    }

    public function test_kas_shift_update(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();
        $shift = \App\Models\Shift::first();

        // 1. Buat kas shift
        $storeResp = $this->actingAs($owner)->post('/kas-shift', [
            'outlet_id' => $outlet->id,
            'tanggal' => '2026-11-20',
            'shift_id' => $shift->id,
            'modal_awal' => 200000,
            'catatan' => 'Modal awal awal',
        ]);
        $storeResp->assertSessionHas('sukses');

        $kas = \App\Models\KasShift::where('modal_awal', 200000)->latest('id')->first();
        $this->assertNotNull($kas);

        // 2. Update kas shift
        $updateResp = $this->actingAs($owner)->put("/kas-shift/{$kas->id}", [
            'modal_awal' => 250000,
            'kas_fisik' => 500000,
            'catatan' => 'Catatan revisi kas shift',
        ]);
        $updateResp->assertSessionHas('sukses');

        $kas->refresh();
        $this->assertEquals(250000, (float)$kas->modal_awal);
        $this->assertEquals(500000, (float)$kas->kas_fisik);
        $this->assertEquals('Catatan revisi kas shift', $kas->catatan);

        // Cleanup
        $kas->delete();
    }

    public function test_stok_shift_update_and_destroy_berjalan(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();
        $shift = \App\Models\Shift::first();
        $karyawan = \App\Models\Karyawan::first();

        // 1. Buka shift baru
        $bukaResp = $this->actingAs($owner)->post('/stok-shift/buka', [
            'outlet_id' => $outlet->id,
            'tanggal' => '2026-10-31', // tanggal unik untuk tes
            'shift_id' => $shift->id,
            'pic_karyawan_id' => $karyawan?->id,
        ]);
        $bukaResp->assertSessionHas('sukses');

        $stokShift = \App\Models\StokShift::where('tanggal', '2026-10-31')->where('outlet_id', $outlet->id)->first();
        $this->assertNotNull($stokShift);
        $this->assertEquals('berjalan', $stokShift->status);

        // 2. Update info shift (catatan & PIC)
        $updateResp = $this->actingAs($owner)->put("/stok-shift/{$stokShift->id}", [
            'pic_karyawan_id' => $karyawan?->id,
            'catatan' => 'Catatan operasional tes shift',
        ]);
        $updateResp->assertSessionHas('sukses');

        $stokShift->refresh();
        $this->assertEquals('Catatan operasional tes shift', $stokShift->catatan);

        // 3. Batalkan & Hapus shift berjalan
        $delResp = $this->actingAs($owner)->delete("/stok-shift/{$stokShift->id}");
        $delResp->assertSessionHas('sukses');
        $this->assertDatabaseMissing('stok_shift', ['id' => $stokShift->id]);
        $this->assertDatabaseMissing('stok_shift_detail', ['stok_shift_id' => $stokShift->id]);
    }

    public function test_edit_produk_with_formatted_currency(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $produk = \App\Models\Produk::first();
        $origHarga = (float)$produk->harga_jual;
        $origNama = $produk->nama;

        $resp = $this->actingAs($owner)->put("/produk/{$produk->id_produk}", [
            'kode' => $produk->kode,
            'nama' => $produk->nama . ' (Revisi)',
            'kategori_id' => $produk->kategori_id,
            'jenis' => $produk->jenis,
            'harga_jual' => '25.000', // format ribuan dengan titik
            'harga_online' => 'Rp 30.000', // format Rp dan titik
            'aktif' => '1',
        ]);

        $resp->assertSessionHas('sukses');
        $produk->refresh();
        $this->assertEquals(25000, (float)$produk->harga_jual);
        $this->assertEquals(30000, (float)$produk->harga_online);

        // Kembalikan harga dan nama asli agar tidak mempengaruhi tes API POS lainnya
        $produk->update(['harga_jual' => $origHarga, 'nama' => $origNama]);
        \App\Models\ProdukOutlet::where('produk_id', $produk->id_produk)->update(['harga_jual' => $origHarga]);
    }

    public function test_karyawan_update_with_formatted_salary_and_valid_enum(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $karyawan = \App\Models\Karyawan::first();

        $resp = $this->actingAs($owner)->put("/karyawan/{$karyawan->id}", [
            'nama' => $karyawan->nama,
            'jabatan' => $karyawan->jabatan,
            'tipe_gaji' => 'bulanan',
            'gaji_pokok' => '3.500.000', // format titik ribuan
            'tarif_lembur_per_jam' => '25.000',
            'status' => 'aktif',
            'bank' => 'BCA',
            'no_rekening' => '1234567890',
        ]);

        $resp->assertSessionHas('sukses');
        $karyawan->refresh();
        $this->assertEquals(3500000, (float)$karyawan->gaji_pokok);
        $this->assertEquals(25000, (float)$karyawan->tarif_lembur_per_jam);
    }

    public function test_jam_operasional_closed_days_with_empty_hours_does_not_fail(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();

        $jadwalData = [
            ['hari' => 'Senin', 'waktu_buka' => '10:00', 'waktu_tutup' => '22:00', 'status' => '1'],
            ['hari' => 'Selasa', 'waktu_buka' => '10:00', 'waktu_tutup' => '22:00', 'status' => '1'],
            ['hari' => 'Rabu', 'waktu_buka' => '10:00', 'waktu_tutup' => '22:00', 'status' => '1'],
            ['hari' => 'Kamis', 'waktu_buka' => '10:00', 'waktu_tutup' => '22:00', 'status' => '1'],
            ['hari' => 'Jumat', 'waktu_buka' => '13:00', 'waktu_tutup' => '22:00', 'status' => '1'],
            ['hari' => 'Sabtu', 'waktu_buka' => '10:00', 'waktu_tutup' => '23:00', 'status' => '1'],
            ['hari' => 'Minggu', 'waktu_buka' => '', 'waktu_tutup' => '', 'status' => '0'], // Tutup dan jam kosong
        ];

        $resp = $this->actingAs($owner)->put("/pengaturan/outlet/{$outlet->id}/jam-operasional", [
            'jadwal' => $jadwalData,
        ]);

        $resp->assertSessionHas('sukses');
        $this->assertDatabaseHas('outlet_time', [
            'id_outlet' => $outlet->id,
            'hari' => 'Minggu',
            'status' => 0,
        ]);
    }

    public function test_biaya_operasional_update_with_formatted_currency(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();
        $biaya = \App\Models\BiayaOperasional::first();

        $resp = $this->actingAs($owner)->put("/biaya/{$biaya->id}", [
            'outlet_id' => $outlet->id,
            'tanggal' => date('Y-m-d'),
            'kategori' => 'Gas LPG',
            'jumlah' => 'Rp 175.000',
            'keterangan' => 'Beli tabung 3kg 3 tabung',
        ]);

        $resp->assertSessionHas('sukses');
        $biaya->refresh();
        $this->assertEquals(175000, (float)$biaya->jumlah);
    }

    public function test_pengaturan_sistem_with_indonesian_tax_and_penalty(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();

        $resp = $this->actingAs($owner)->post('/pengaturan/sistem', [
            'pajak_persen' => '11,5',
            'potongan_telat_per_menit' => '1.500',
            'hari_kerja_per_bulan' => 26,
            // Kontrol diskon ikut wajib karena form Pengaturan selalu
            // mengirimnya; plafon dan ambang alasan tidak boleh diisi 0 diam-diam.
            'diskon_maks_persen' => '15',
            'diskon_wajib_alasan_persen' => '7',
        ]);

        $resp->assertSessionHas('sukses');
        $this->assertDatabaseHas('pengaturan', ['kunci' => 'pajak_persen', 'nilai' => '11.5']);
        $this->assertDatabaseHas('pengaturan', ['kunci' => 'potongan_telat_per_menit', 'nilai' => '1500']);
        $this->assertDatabaseHas('pengaturan', ['kunci' => 'diskon_maks_persen', 'nilai' => '15']);

        // Revert pajak_persen back to 0 for subsequent POS tests
        \App\Models\Pengaturan::updateOrCreate(['kunci' => 'pajak_persen'], ['nilai' => '0']);
        \App\Models\Pengaturan::updateOrCreate(['kunci' => 'diskon_maks_persen'], ['nilai' => '10']);
        \App\Models\Pengaturan::updateOrCreate(['kunci' => 'diskon_wajib_alasan_persen'], ['nilai' => '5']);
    }

    public function test_ambang_alasan_diskon_tidak_boleh_lebih_besar_dari_plafon(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();

        $resp = $this->actingAs($owner)->post('/pengaturan/sistem', [
            'pajak_persen' => 0,
            'potongan_telat_per_menit' => 1500,
            'hari_kerja_per_bulan' => 26,
            'diskon_maks_persen' => 5,
            'diskon_wajib_alasan_persen' => 20,
        ]);

        $resp->assertSessionHas('error');
        $this->assertDatabaseHas('pengaturan', ['kunci' => 'diskon_maks_persen', 'nilai' => '10']);
    }

    public function test_update_outlet_with_indonesian_coordinates(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();

        $resp = $this->actingAs($owner)->put("/pengaturan/outlet/{$outlet->id}", [
            'nama' => $outlet->nama,
            'alamat' => $outlet->alamat,
            'no_telepon' => '08123456789',
            'latitude' => '-6,2088',
            'longitude' => '106,8456',
            'radius_meter' => 120,
            'aktif' => '1',
        ]);

        $resp->assertSessionHas('sukses');
        $outlet->refresh();
        $this->assertEquals(-6.2088, (float)$outlet->latitude);
        $this->assertEquals(106.8456, (float)$outlet->longitude);
    }

    public function test_stok_shift_update_pic_with_empty_string(): void
    {
        $owner = Pengguna::where('username', 'owner')->first();
        $outlet = Outlet::first();
        $shift = \App\Models\Shift::first();

        // 1. Buka shift dengan pic_karyawan_id string kosong ""
        $bukaResp = $this->actingAs($owner)->post('/stok-shift/buka', [
            'outlet_id' => $outlet->id,
            'tanggal' => '2026-11-01',
            'shift_id' => $shift->id,
            'pic_karyawan_id' => '',
        ]);

        $bukaResp->assertSessionHas('sukses');
        $stokShift = \App\Models\StokShift::where('tanggal', '2026-11-01')->where('outlet_id', $outlet->id)->first();
        $this->assertNotNull($stokShift);
        $this->assertNull($stokShift->pic_karyawan_id);

        // 2. Update shift dengan pic_karyawan_id string kosong ""
        $resp = $this->actingAs($owner)->put("/stok-shift/{$stokShift->id}", [
            'pic_karyawan_id' => '',
            'catatan' => 'Shift update pic testing',
        ]);

        $resp->assertSessionHas('sukses');
        $stokShift->refresh();
        $this->assertNull($stokShift->pic_karyawan_id);

        // Cleanup
        $this->actingAs($owner)->delete("/stok-shift/{$stokShift->id}");
    }
    protected function tearDown(): void
    {
        $this->pulihkanStok();
        $this->bersihkanPesananUji();
        $this->bersihkanKunci();
        $this->bersihkanJejakAudit();

        parent::tearDown();
    }
}

