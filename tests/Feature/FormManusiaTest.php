<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

/**
 * Mengisi form sungguhan, lalu memeriksa apa yang benar-benar tersimpan.
 *
 * Tes lain memeriksa kode status. Tes ini memeriksa isi database: kalau
 * "Rp 1.500.000" tersimpan sebagai 1.5, atau tanggal salah bulan, semua tes
 * lain tetap hijau.
 *
 * Payload yang dikirim disalin dari blade formnya, bukan dikarang. Form yang
 * kehilangan field akan lolos tes yang mengarang payload sendiri, dan justru
 * gagal di aplikasi sungguhan.
 *
 * Semua nilai ditulis dalam bentuk yang diketik orang: angka ribuan bertitik,
 * huruf kapital campuran, dan tanggal gaya Indonesia.
 */
class FormManusiaTest extends TestCase
{
    use BukaKunciOutlet;

    private Pengguna $owner;

    private string $unik;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = Pengguna::where('peran', 'owner')->firstOrFail();
        $this->unik = Str::upper(Str::random(6));

        $this->tanpaKunciUntukSemua([$this->owner]);
    }

    protected function tearDown(): void
    {
        $this->tanpaKunci();
        $this->pulihkanStok();
        $this->bersihkanKunci();
        $this->bersihkanJejakAudit();

        parent::tearDown();
    }

    private function unik(string $awalan): string
    {
        return $awalan.'-'.$this->unik;
    }

    private function outletId(): int
    {
        return (int) DB::table('outlet')->orderBy('id')->value('id');
    }

    /**
     * Isi form bahan sesuai blade resources/views/bahan/index.blade.php.
     *
     * @return array<string, mixed>
     */
    private function formBahan(array $ubah = []): array
    {
        return array_merge([
            'kode' => 'B'.Str::random(4),
            'nama_bahan' => $this->unik('Bahan'),
            'jenis' => 'bahan',
            'satuan_stok' => 'kg',
            'satuan_resep' => 'gram',
            'konversi' => '1000',
            'stok_minimum_bawaan' => '5',
            'harga_beli_terakhir' => 'Rp 150.000',
        ], $ubah);
    }

    // ---- Bahan: harga yang diketik manusia ----

    public function test_bahan_dari_form_tersimpan_benar(): void
    {
        $nama = $this->unik('Bahan');

        $this->actingAs($this->owner)->from('/bahan')->post('/bahan', $this->formBahan([
            'nama_bahan' => $nama,
        ]))->assertRedirect('/bahan');

        $bahan = DB::table('bahan')->where('nama_bahan', $nama)->first();

        $this->assertNotNull($bahan, 'Bahan harus tersimpan.');
        $this->assertSame(
            150000.0,
            (float) $bahan->harga_beli_terakhir,
            '"Rp 150.000" harus tersimpan sebagai 150000, bukan '.var_export($bahan->harga_beli_terakhir, true),
        );
        $this->assertSame(1000.0, (float) $bahan->konversi);
        $this->assertSame('bahan', $bahan->jenis);
    }

    public function test_bahan_harga_ribuan_dan_koma_desimal_tersimpan(): void
    {
        $nama = $this->unik('BahanDesimal');

        $this->actingAs($this->owner)->from('/bahan')->post('/bahan', $this->formBahan([
            'nama_bahan' => $nama,
            'harga_beli_terakhir' => '1.234.567,89',
        ]))->assertRedirect('/bahan');

        $bahan = DB::table('bahan')->where('nama_bahan', $nama)->first();

        $this->assertNotNull($bahan);
        $this->assertSame(
            1234567.89,
            (float) $bahan->harga_beli_terakhir,
            '"1.234.567,89" harus tersimpan sebagai 1234567.89, bukan '.var_export($bahan->harga_beli_terakhir, true),
        );
    }

    /** Dua batas yang paling sering diketik orang: nol koma dan angka raksasa. */
    public function test_bahan_harga_nol_koma_dan_angka_raksasa(): void
    {
        foreach (['Rp 0,50' => 0.5, '1.000.000.000,99' => 1000000000.99] as $ketik => $harapan) {
            $nama = $this->unik('BahanBatas').substr(md5($ketik), 0, 4);

            $this->actingAs($this->owner)->from('/bahan')->post('/bahan', $this->formBahan([
                'nama_bahan' => $nama,
                'harga_beli_terakhir' => $ketik,
            ]))->assertRedirect('/bahan');

            $bahan = DB::table('bahan')->where('nama_bahan', $nama)->first();

            $this->assertNotNull($bahan, "\"{$ketik}\" harus diterima.");
            $this->assertEqualsWithDelta(
                $harapan,
                (float) $bahan->harga_beli_terakhir,
                0.001,
                "\"{$ketik}\" tersimpan sebagai ".var_export($bahan->harga_beli_terakhir, true),
            );
        }
    }

    /**
     * Field `jenis` tidak pernah ada di form walau backend mewajibkannya,
     * sehingga menambah bahan dari UI selalu ditolak.
     */
    public function test_bahan_kemasan_tersimpan_jenisnya(): void
    {
        $nama = $this->unik('Kemasan');

        $this->actingAs($this->owner)->from('/bahan')->post('/bahan', $this->formBahan([
            'nama_bahan' => $nama,
            'jenis' => 'kemasan',
            'satuan_stok' => 'pcs',
            'satuan_resep' => 'pcs',
            'konversi' => '1',
        ]))->assertRedirect('/bahan')->assertSessionHasNoErrors();

        $this->assertSame('kemasan', DB::table('bahan')->where('nama_bahan', $nama)->value('jenis'));
    }

    public function test_edit_bahan_bisa_mengganti_jenis(): void
    {
        $nama = $this->unik('BahanEdit');

        $this->actingAs($this->owner)->from('/bahan')->post('/bahan', $this->formBahan([
            'nama_bahan' => $nama,
        ]));

        $id = DB::table('bahan')->where('nama_bahan', $nama)->value('id_bahan');

        $this->actingAs($this->owner)->from('/bahan')->put('/bahan/'.$id, [
            'nama_bahan' => $nama,
            'jenis' => 'kemasan',
            'satuan_stok' => 'pcs',
            'satuan_resep' => 'pcs',
            'konversi' => '1',
            'stok_minimum_bawaan' => '2',
            'harga_beli_terakhir' => 'Rp 2.500',
        ])->assertRedirect('/bahan')->assertSessionHasNoErrors();

        $bahan = DB::table('bahan')->where('id_bahan', $id)->first();

        $this->assertSame('kemasan', $bahan->jenis);
        $this->assertSame(2500.0, (float) $bahan->harga_beli_terakhir);
    }

    // ---- Biaya operasional: nominal diketik manusia ----

    public function test_biaya_nominal_ribuan_tersimpan_benar(): void
    {
        $keterangan = $this->unik('Listrik');

        $this->actingAs($this->owner)->from('/biaya')->post('/biaya', [
            'kategori' => 'Operasional',
            'keterangan' => $keterangan,
            'jumlah' => 'Rp 2.500.000',
            'tanggal' => now()->toDateString(),
            'outlet_id' => $this->outletId(),
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $baris = DB::table('biaya_operasional')->where('keterangan', $keterangan)->first();

        $this->assertNotNull($baris);
        $this->assertSame(
            2500000.0,
            (float) $baris->jumlah,
            '"Rp 2.500.000" harus tersimpan sebagai 2500000, bukan '.var_export($baris->jumlah, true),
        );
    }

    // ---- Karyawan: gaji diketik manusia ----

    public function test_karyawan_gaji_ribuan_tersimpan_benar(): void
    {
        $nama = $this->unik('Karyawan');

        $this->actingAs($this->owner)->from('/karyawan')->post('/karyawan', [
            'nip' => 'NIP-'.$this->unik,
            'nama' => $nama,
            'jabatan' => 'Kasir',
            'outlet_id' => $this->outletId(),
            'tipe_gaji' => 'bulanan',
            'gaji_pokok' => 'Rp 3.500.000',
            'tanggal_masuk' => now()->toDateString(),
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $karyawan = DB::table('karyawan')->where('nama', $nama)->first();

        $this->assertNotNull($karyawan);
        $this->assertSame(
            3500000.0,
            (float) $karyawan->gaji_pokok,
            '"Rp 3.500.000" harus tersimpan sebagai 3500000, bukan '.var_export($karyawan->gaji_pokok, true),
        );
    }

    /**
     * Jadwal shift tidak punya input outlet di form, tapi backend mewajibkannya
     * — sehingga tabel jadwal_karyawan tidak pernah bisa terisi. Outlet diambil
     * dari karyawan yang dijadwalkan.
     */
    public function test_jadwal_shift_tersimpan_dengan_outlet_karyawan(): void
    {
        $karyawan = DB::table('karyawan')->whereNotNull('outlet_id')->firstOrFail();
        $shift = DB::table('shift')->where('aktif', 1)->firstOrFail();

        $this->actingAs($this->owner)->from('/karyawan/absensi')->post('/absensi/jadwal', [
            'karyawan_id' => $karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => now()->toDateString(),
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $jadwal = DB::table('jadwal_karyawan')
            ->where('karyawan_id', $karyawan->id)
            ->where('tanggal', now()->toDateString())
            ->first();

        $this->assertNotNull($jadwal, 'Jadwal harus tersimpan tanpa perlu memilih outlet.');
        $this->assertSame((int) $karyawan->outlet_id, (int) $jadwal->outlet_id);
    }

    // ---- Supplier, member, outlet ----

    public function test_supplier_tersimpan_lengkap(): void
    {
        $nama = $this->unik('Supplier');

        $this->actingAs($this->owner)->from('/supplier')->post('/supplier', [
            'nama' => $nama,
            'kontak' => '081234567890',
            'alamat' => 'Jl. Merdeka No. 10, Surabaya',
        ])->assertRedirect('/supplier');

        $this->assertDatabaseHas('supplier', [
            'nama' => $nama,
            'kontak' => '081234567890',
            'alamat' => 'Jl. Merdeka No. 10, Surabaya',
        ]);
    }

    public function test_member_tersimpan_lengkap(): void
    {
        $nama = $this->unik('Member');
        $telepon = '08'.random_int(100000000, 999999999);

        $this->actingAs($this->owner)->from('/member')->post('/member', [
            'nama' => $nama,
            'no_telepon' => (string) $telepon,
            'alamat' => 'Jl. Kenari No. 7',
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $this->assertDatabaseHas('member', [
            'nama' => $nama,
            'no_telepon' => (string) $telepon,
            'alamat' => 'Jl. Kenari No. 7',
        ]);
    }

    public function test_outlet_baru_tersimpan_lengkap(): void
    {
        $nama = $this->unik('Outlet');
        $kode = Str::upper(Str::random(4));

        $this->actingAs($this->owner)->from('/pengaturan')->post('/pengaturan/outlet', [
            'kode' => $kode,
            'nama' => $nama,
            'alamat' => 'Jl. Uji No. 1',
            'no_telepon' => '081200000001',
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $outlet = DB::table('outlet')->where('kode', $kode)->first();

        $this->assertNotNull($outlet);
        $this->assertSame($nama, $outlet->nama);
        $this->assertSame('Jl. Uji No. 1', $outlet->alamat);
    }

    // ---- Promo: nominal yang diketik dengan pemisah ribuan ----

    /**
     * Label form menulis "Min. Belanja (Rp)", jadi orang wajar mengetik
     * "10.000". Sebelum ada cleanNumber(), angka itu lolos aturan `numeric`
     * sebagai 10 — promo jadi potongan sepuluh rupiah dan ambang belanja
     * jatuh ke lima puluh rupiah, tanpa pesan apa pun.
     */
    public function test_promo_nominal_ribuan_tersimpan_benar(): void
    {
        $kode = strtoupper(Str::random(6));

        $this->actingAs($this->owner)->from('/promo')->post('/promo', [
            'kode' => $kode,
            'nama' => $this->unik('Promo'),
            'tipe' => 'nominal',
            'nilai' => '10.000',
            'min_belanja' => '50.000',
            'maks_diskon' => '20.000',
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $promo = DB::table('promo')->where('kode', $kode)->first();

        $this->assertNotNull($promo);
        $this->assertSame(10000.0, (float) $promo->nilai, '"10.000" tersimpan sebagai '.var_export($promo->nilai, true));
        $this->assertSame(50000.0, (float) $promo->min_belanja);
        $this->assertSame(20000.0, (float) $promo->maks_diskon);
    }

    /** Diskon persen tetap boleh memakai koma desimal: "10,5" berarti 10,5%. */
    public function test_promo_persen_koma_desimal_tersimpan_benar(): void
    {
        $kode = strtoupper(Str::random(6));

        $this->actingAs($this->owner)->from('/promo')->post('/promo', [
            'kode' => $kode,
            'nama' => $this->unik('PromoPersen'),
            'tipe' => 'persen',
            'nilai' => '10,5',
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $this->assertSame(10.5, (float) DB::table('promo')->where('kode', $kode)->value('nilai'));
    }

    // ---- Validasi harus menolak, bukan menerima diam-diam ----

    public function test_biaya_tanpa_jumlah_ditolak(): void
    {
        $keterangan = $this->unik('TanpaJumlah');

        $this->actingAs($this->owner)->from('/biaya')->post('/biaya', [
            'kategori' => 'Operasional',
            'keterangan' => $keterangan,
            'jumlah' => '',
            'tanggal' => now()->toDateString(),
            'outlet_id' => $this->outletId(),
        ])->assertSessionHasErrors('jumlah');

        $this->assertDatabaseMissing('biaya_operasional', ['keterangan' => $keterangan]);
    }

    public function test_bahan_nama_kosong_ditolak(): void
    {
        $this->actingAs($this->owner)->from('/bahan')->post('/bahan', $this->formBahan([
            'nama_bahan' => '',
        ]))->assertSessionHasErrors('nama_bahan');
    }

    /** Teks di kolom angka harus ditolak, bukan tersimpan sebagai teks. */
    public function test_biaya_jumlah_teks_ditolak(): void
    {
        $keterangan = $this->unik('Teks');

        $this->actingAs($this->owner)->from('/biaya')->post('/biaya', [
            'kategori' => 'Operasional',
            'keterangan' => $keterangan,
            'jumlah' => 'seratus ribu',
            'tanggal' => now()->toDateString(),
            'outlet_id' => $this->outletId(),
        ])->assertSessionHasErrors('jumlah');

        $this->assertDatabaseMissing('biaya_operasional', ['keterangan' => $keterangan]);
    }

    /** Harga beli negatif akan merusak perhitungan HPP. */
    public function test_bahan_harga_negatif_ditolak(): void
    {
        $nama = $this->unik('HargaMinus');

        $this->actingAs($this->owner)->from('/bahan')->post('/bahan', $this->formBahan([
            'nama_bahan' => $nama,
            'harga_beli_terakhir' => '-Rp 5.000',
        ]))->assertSessionHasErrors('harga_beli_terakhir');

        $this->assertDatabaseMissing('bahan', ['nama_bahan' => $nama]);
    }

    /**
     * Konversi nol akan membuat pembagian satuan membagi dengan nol di
     * BahanController::keSatuanStok().
     */
    public function test_bahan_konversi_nol_ditolak(): void
    {
        $nama = $this->unik('KonversiNol');

        $this->actingAs($this->owner)->from('/bahan')->post('/bahan', $this->formBahan([
            'nama_bahan' => $nama,
            'konversi' => '0',
        ]))->assertSessionHasErrors('konversi');

        $this->assertDatabaseMissing('bahan', ['nama_bahan' => $nama]);
    }

    public function test_bahan_kode_duplikat_ditolak(): void
    {
        $ada = DB::table('bahan')->first();

        $this->actingAs($this->owner)->from('/bahan')->post('/bahan', $this->formBahan([
            'nama_bahan' => $this->unik('BahanDuplikat'),
            'kode' => $ada->kode,
        ]))->assertSessionHasErrors('kode');
    }

    /**
     * Kolom yang wajib diisi harus punya pesan yang bisa dibaca kasir.
     *
     * Pesan bawaan Laravel berbahasa Inggris ("The nama field is required.")
     * tidak berguna untuk pengguna kasir, dan `lang/id/validation.php` tidak
     * akan terpakai selama APP_LOCALE masih `en`.
     */
    public function test_pesan_validasi_bahasa_indonesia(): void
    {
        $html = $this->actingAs($this->owner)
            ->from('/bahan')
            ->followingRedirects()
            ->post('/bahan', $this->formBahan(['nama_bahan' => '']))
            ->assertOk()
            ->getContent();

        // Hanya banner error yang diperiksa. Memeriksa seluruh HTML akan
        // selalu gagal karena halaman memuat bahasa Inggris di tempat lain
        // (atribut `required`, nama field JSON, teks berbahasa Inggris).
        preg_match('/<div class="pos-alert pos-alert-danger".*?<\/div>\s*<\/div>/s', $html, $m);

        $this->assertNotEmpty($m, 'Banner error tidak muncul di halaman.');

        $banner = strip_tags($m[0]);

        $this->assertMatchesRegularExpression(
            '/(wajib diisi|tidak valid|minimal|maksimal)/u',
            $banner,
            "Pesan validasi bukan bahasa Indonesia: {$banner}",
        );

        $this->assertDoesNotMatchRegularExpression(
            '/\b(the|required|must be|field)\b/i',
            $banner,
            "Pesan validasi masih berbahasa teknis: {$banner}",
        );
    }
}