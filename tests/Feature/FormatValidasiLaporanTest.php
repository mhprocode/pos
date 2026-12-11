<?php

namespace Tests\Feature;

use App\Models\Karyawan;
use App\Models\Outlet;
use App\Models\Pengguna;
use App\Models\Shift;
use App\Support\Angka;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

/**
 * Format rupiah, validasi input, dan kejujuran laporan keuangan.
 *
 * Tiga hal yang diuji di sini semuanya pernah rusak diam-diam — tidak ada
 * error, hanya angka yang salah tampil:
 *
 *   1. Tanda minus ganda. View menempel "-Rp " di depan nilai yang sudah
 *      negatif, sehingga tabel Laba/Rugi menampilkan "-Rp -10.000.000".
 *   2. Laba kotor dipangkas dengan max(0, ...). Bulan yang rugi tampil
 *      "Laba Kotor Rp 0 / 0%" padahal tabel di bawahnya menulis minus.
 *   3. PHP dan JavaScript membulatkan rupiah dengan aturan berbeda, sehingga
 *      satu nilai tampil beda di server-render dan di DataTables.
 *
 * Ditambah validasi: jam shift harus berformat waktu. Kolomnya TIME, tapi
 * validasi lama `required|string` menerima "pagi" lalu meledak di level DB.
 */
class FormatValidasiLaporanTest extends TestCase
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

    public function test_rupiah_menegakkan_tanda_minus_sekali(): void
    {
        $this->assertSame('Rp 1.500.000', Angka::rupiah(1500000));
        $this->assertSame('-Rp 1.500.000', Angka::rupiah(-1500000));
        $this->assertSame('Rp 0', Angka::rupiah(0));

        // Nilai negatif tidak boleh menghasilkan tanda ganda "-Rp -...".
        $this->assertStringNotContainsString('-Rp -', Angka::rupiah(-1));
        $this->assertStringNotContainsString('-Rp -', Angka::rupiahTanda(-1));
        $this->assertStringNotContainsString('Rp -', Angka::rupiah(-1500000));
    }

    public function test_rupiah_pakai_aturan_pembulatan_yang_sama_dengan_js(): void
    {
        // Kasus batas yang membedakan `$n == (int) $n` (versi lama) dari
        // pembulatan-dua-desimal-dulu (versi baru).
        $this->assertSame('Rp 12.500', Angka::rupiah(12500.004));
        $this->assertSame('Rp 12.500,01', Angka::rupiah(12500.005));
        $this->assertSame('Rp 1.000,50', Angka::rupiah(1000.5));
        $this->assertSame('Rp 4.110,89', Angka::rupiah(4110.885));
    }

    public function test_angka_dan_rupiah_ringkas_konsisten(): void
    {
        $this->assertSame('1.234.567', Angka::angka(1234567));
        $this->assertSame('-1.234.567', Angka::angkaTanda(-1234567));
        $this->assertSame('Rp 1,5 jt', Angka::rupiahRingkas(1500000));
        $this->assertSame('-Rp 1,5 jt', Angka::rupiahRingkas(-1500000));
    }

    /**
     * JS dan PHP harus menghasilkan string yang sama untuk nilai yang sama.
     *
     * Fungsi JS-nya dibaca dari berkas aslinya, bukan disalin ke dalam tes:
     * menyalin hanya akan menguji salinannya, bukan kode yang benar-benar
     * dipakai peramban.
     */
    public function test_format_js_sama_dan_rupiah_php(): void
    {
        $nilai = [1500000, -1500000, 0, 12500.004, 12500.005, 1000.5, 15000, 4110.885];

        $isi = file_get_contents(base_path('resources/js/modules/format.js'));

        if (! preg_match('/export function formatRupiah\b.*?\n\}/s', $isi, $cocok)) {
            $this->fail('formatRupiah() tidak ditemukan di resources/js/modules/format.js');
        }

        $skrip = "const FMT_BULAT = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });\n"
            ."const FMT_PECAHAN = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });\n"
            .str_replace('export function', 'function', $cocok[0])."\n"
            // Dibungkus arrow function, bukan .map(formatRupiah): .map() mengirim
            // indeks sebagai argumen kedua, dan argumen kedua formatRupiah adalah
            // withPrefix — indeks 0 membuat elemen pertama kehilangan "Rp ".
            .'console.log(JSON.stringify('.json_encode($nilai).'.map((n) => formatRupiah(n))));'."\n";

        // Ditulis ke berkas sementara supaya tidak bergantung pada cara shell
        // setempat meng-escape kutip (cmd.exe dan bash berbeda).
        $berkas = tempnam(sys_get_temp_dir(), 'fmt').'.mjs';
        file_put_contents($berkas, $skrip);

        $keluaran = shell_exec('node '.escapeshellarg($berkas).' 2>&1');
        @unlink($berkas);

        if (! is_string($keluaran) || ! str_starts_with(ltrim($keluaran), '[')) {
            $this->markTestSkipped('Node tidak tersedia untuk membandingkan format PHP vs JS.');
        }

        $dariJs = json_decode(trim($keluaran), true);
        $dariPhp = array_map(fn ($n) => Angka::rupiah($n), $nilai);

        $this->assertSame($dariPhp, $dariJs, 'Format rupiah PHP dan JS berbeda — satu angka, dua tampilan.');
    }

    public function test_laporan_tidak_memangkas_laba_kotor_negatif(): void
    {
        $outlet = Outlet::where('aktif', true)->firstOrFail();

        $resp = $this->actingAs($this->owner())->get('/laporan?outlet_id='.$outlet->id);
        $resp->assertOk();

        $ringkasan = $resp->viewData('ringkasanFinansial');

        // Rumusnya harus identik dengan v_laba_rugi_bulanan, tanpa max(0, ...).
        $labaRugi = DB::table('v_laba_rugi_bulanan')->where('outlet_id', $outlet->id)->limit(12)->get();
        $harap = (float) $labaRugi->sum('pendapatan')
            - (float) $labaRugi->sum('potongan_platform')
            - (float) $labaRugi->sum('hpp');

        $this->assertSame(round($harap, 2), round((float) $ringkasan['total_laba_kotor'], 2));
        $this->assertArrayHasKey('total_potongan', $ringkasan);

        $harapBersih = $harap - (float) $labaRugi->sum('biaya_operasional') - (float) $labaRugi->sum('gaji');
        $this->assertSame(round($harapBersih, 2), round((float) $ringkasan['total_laba_bersih'], 2));
    }

    public function test_laporan_menandai_bahan_tanpa_harga(): void
    {
        $resp = $this->actingAs($this->owner())->get('/laporan');
        $resp->assertOk();

        $sehat = $resp->viewData('kesehatanHpp');
        $this->assertArrayHasKey('bahan_tanpa_harga', $sehat);
        $this->assertArrayHasKey('produk_hpp_bermasalah', $sehat);

        $harap = DB::table('resep_produk as r')
            ->join('bahan as b', 'b.id_bahan', '=', 'r.bahan_id')
            ->join('produk as p', 'p.id_produk', '=', 'r.produk_id')
            ->where('b.aktif', true)
            ->where('p.aktif', true)
            ->where(fn ($q) => $q->whereNull('b.harga_beli_terakhir')->orWhere('b.harga_beli_terakhir', '<=', 0))
            ->distinct()
            ->count('b.id_bahan');

        $this->assertSame($harap, (int) $sehat['bahan_tanpa_harga']);
    }

    public function test_shift_menolak_jam_yang_bukan_format_waktu(): void
    {
        $outlet = Outlet::where('aktif', true)->firstOrFail();

        $resp = $this->actingAs($this->owner())->post('/pengaturan/shift', [
            'outlet_id' => $outlet->id,
            'nama' => 'Shift Uji Format',
            'jam_mulai' => 'pagi',
            'jam_selesai' => '17:00',
            'toleransi_telat_menit' => 15,
        ]);

        $resp->assertSessionHasErrors('jam_mulai');
        $this->assertNull(Shift::where('nama', 'Shift Uji Format')->first());
    }

    public function test_shift_menerima_format_hh_mm_dan_hh_mm_ss(): void
    {
        $outlet = Outlet::where('aktif', true)->firstOrFail();

        $resp = $this->actingAs($this->owner())->post('/pengaturan/shift', [
            'outlet_id' => $outlet->id,
            'nama' => 'Shift Uji Format OK',
            'jam_mulai' => '09:30',
            'jam_selesai' => '17:30:00',
            'toleransi_telat_menit' => 10,
        ]);

        $resp->assertSessionHasNoErrors();

        $shift = Shift::where('nama', 'Shift Uji Format OK')->first();
        $this->assertNotNull($shift, 'Shift dengan jam berformat benar harus tersimpan.');
        $this->assertSame('09:30', substr((string) $shift->jam_mulai, 0, 5));

        $shift->delete();
    }

    public function test_shift_menolak_toleransi_telat_berlebihan(): void
    {
        $outlet = Outlet::where('aktif', true)->firstOrFail();

        $resp = $this->actingAs($this->owner())->post('/pengaturan/shift', [
            'outlet_id' => $outlet->id,
            'nama' => 'Shift Uji Toleransi',
            'jam_mulai' => '09:00',
            'jam_selesai' => '17:00',
            'toleransi_telat_menit' => 99999,
        ]);

        $resp->assertSessionHasErrors('toleransi_telat_menit');
    }

    public function test_karyawan_menerima_tipe_gaji_per_jam(): void
    {
        $outlet = Outlet::where('aktif', true)->firstOrFail();

        $resp = $this->actingAs($this->owner())->post('/karyawan', [
            'nip' => 'UJI-PJ-'.random_int(10000, 99999),
            'outlet_id' => $outlet->id,
            'nama' => 'Karyawan Per Jam Uji',
            'jabatan' => 'Kasir',
            'tanggal_masuk' => now()->toDateString(),
            'tipe_gaji' => 'per_jam',
            'gaji_pokok' => 20000,
            'tarif_lembur_per_jam' => 0,
        ]);

        $resp->assertSessionHasNoErrors();

        $karyawan = Karyawan::where('nama', 'Karyawan Per Jam Uji')->first();
        $this->assertNotNull($karyawan, 'Tipe gaji per_jam harus diterima — enum DB & sp_hitung_penggajian mendukungnya.');
        $this->assertSame('per_jam', $karyawan->tipe_gaji);

        $karyawan->delete();
    }
    protected function tearDown(): void
    {
        $this->pulihkanStok();
        $this->bersihkanKunci();
        $this->bersihkanJejakAudit();

        parent::tearDown();
    }
}
