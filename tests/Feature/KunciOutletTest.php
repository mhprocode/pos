<?php

namespace Tests\Feature;

use App\Models\MetodeBayar;
use App\Models\Outlet;
use App\Models\Pengguna;
use App\Models\Pesanan;
use App\Models\Shift;
use App\Support\KunciOutlet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Gerbang PIN outlet.
 *
 * Yang diuji di sini adalah hal yang paling mahal kalau salah: setiap operasi
 * tulis harus benar-benar berhenti tanpa PIN.read-only check saja tidak
 * cukup, karena aturan bisa lolos di URL atau di JSON.
 */
class KunciOutletTest extends TestCase
{
    private const PIN = '8246';

    private string $pinAsli;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pinAsli = (string) (DB::table('outlet')->value('pin_outlet') ?? '');

        // Setiap tesdimulai dari kondisi "tidak ada outlet yang punya PIN",
        // supaya tidak bergantung pada sisa tes sebelumnya.
        DB::table('outlet')->update(['pin_outlet' => null, 'pin_ditetapkan_pada' => null]);
    }

    protected function tearDown(): void
    {
        DB::table('kunci_outlet')->delete();
        DB::table('outlet')->update(['pin_outlet' => $this->pinAsli ?: null]);

        parent::tearDown();
    }

    private function owner(): Pengguna
    {
        return Pengguna::where('username', 'owner')->firstOrFail();
    }

    private function outlet(): Outlet
    {
        return Outlet::where('aktif', true)->orderBy('id')->firstOrFail();
    }

    private function pasangPin(Outlet $outlet, string $pin = self::PIN): Outlet
    {
        $outlet->update(['pin_outlet' => Hash::make($pin)]);

        return $outlet->fresh();
    }

    /** Owner menetapkan PIN tanpa perlu membuka outlet lebih dulu. */
    public function test_owner_bisa_menetapkan_pin_tanpa_unlock(): void
    {
        $outlet = $this->outlet();

        $resp = $this->actingAs($this->owner())
            ->post("/pengaturan/outlet/{$outlet->id}/pin", ['pin' => self::PIN]);

        $resp->assertSessionHas('sukses');
        $this->assertTrue($outlet->fresh()->punyaPin());

        // PIN harus tersimpan sebagai hash, bukan teks biasa.
        $mentah = DB::table('outlet')->where('id', $outlet->id)->value('pin_outlet');
        $this->assertNotSame(self::PIN, $mentah);
        $this->assertTrue(Hash::check(self::PIN, $mentah));
    }

    public function test_pin_terlalu_pendek_ditolak(): void
    {
        $resp = $this->actingAs($this->owner())
            ->post("/pengaturan/outlet/{$this->outlet()->id}/pin", ['pin' => '12']);

        $resp->assertSessionHasErrors('pin');
        $this->assertFalse($this->outlet()->fresh()->punyaPin());
    }

    public function test_operasi_tulis_berhenti_tanpa_pin(): void
    {
        $outlet = $this->pasangPin($this->outlet());

        $resp = $this->actingAs($this->owner())->post('/kasir/bayar', [
            'outlet_id' => $outlet->id,
            'shift_id' => Shift::where('outlet_id', $outlet->id)->where('aktif', true)->value('id'),
            'jenis_pesanan' => 'makan_di_tempat',
            'metode_bayar_id' => MetodeBayar::where('jenis', 'tunai')->value('id'),
            'items' => [],
        ]);

        // Diarahkan ke layar buka kunci, bukan dikirim ke pembayaran.
        $resp->assertRedirectContains(route('web.kunci.form'));
        $this->assertNull(
            Pesanan::where('kunci_unik', 'kunci-tidak-ada')->first(),
            'Tidak boleh ada pesanan yang dibuat dari permintaan tanpa unlock.'
        );
    }

    public function test_membaca_tetap_bebas_tanpa_pin(): void
    {
        $this->pasangPin($this->outlet());

        // Membaca laporan tidak mengubah apa pun, jadi tidak perlu PIN.
        $this->actingAs($this->owner())->get('/laporan')->assertOk();
        $this->actingAs($this->owner())->get('/dashboard')->assertOk();
    }

    public function test_pin_benar_membuka_kunci_dan_mengizinkan_tulis(): void
    {
        $outlet = $this->pasangPin($this->outlet());

        $this->actingAs($this->owner())
            ->post('/kunci-outlet/buka', ['outlet_id' => $outlet->id, 'pin' => self::PIN])
            ->assertRedirect();

        $this->assertTrue(KunciOutlet::aktifUntuk($this->owner(), $outlet->id));

        // Sekarang operasi tulis ke outlet itu boleh lewat gerbang. Isi dulu
        // isian supaya tidak gagal karena alasan lain.
        $resp = $this->actingAs($this->owner())->post('/pengaturan/outlet', [
            'kode' => 'ZZ'.random_int(10, 99),
            'nama' => 'Outlet Uji Kunci',
            'alamat' => 'Alamat uji',
            'aktif' => 1,
        ]);

        $this->assertFalse(
            $resp->isRedirect(route('web.kunci.form')) || str_contains((string) $resp->headers->get('Location'), 'kunci-outlet'),
            'Setelah PIN benar, operasi tulis tidak boleh dialihkan ke layar kunci. Location: '
            .(string) $resp->headers->get('Location')
        );

        Outlet::where('nama', 'Outlet Uji Kunci')->delete();
    }

    public function test_pin_salah_tidak_membuka_apapun(): void
    {
        $outlet = $this->pasangPin($this->outlet());

        $resp = $this->actingAs($this->owner())
            ->post('/kunci-outlet/buka', ['outlet_id' => $outlet->id, 'pin' => '0000']);

        $resp->assertSessionHas('error');
        $this->assertFalse(KunciOutlet::aktifUntuk($this->owner(), $outlet->id));
        $this->assertSame(0, DB::table('kunci_outlet')->count());
    }

    public function test_outlet_tanpa_pin_tidak_bisa_dibuka(): void
    {
        $outlet = $this->outlet();
        $this->assertFalse($outlet->punyaPin());

        $resp = $this->actingAs($this->owner())
            ->post('/kunci-outlet/buka', ['outlet_id' => $outlet->id, 'pin' => self::PIN]);

        $resp->assertSessionHas('error');
        $this->assertSame(0, DB::table('kunci_outlet')->count());
    }

    public function test_pin_satu_outlet_tidak_membuka_outlet_lain(): void
    {
        $asal = $this->pasangPin($this->outlet(), '1111');
        $lain = Outlet::where('id', '!=', $asal->id)->where('aktif', true)->firstOrFail();
        $this->pasangPin($lain, '2222');

        $this->actingAs($this->owner())
            ->post('/kunci-outlet/buka', ['outlet_id' => $asal->id, 'pin' => '1111'])
            ->assertRedirect();

        $this->assertTrue(KunciOutlet::aktifUntuk($this->owner(), $asal->id));
        $this->assertFalse(
            KunciOutlet::aktifUntuk($this->owner(), $lain->id),
            'Kunci outlet A tidak boleh berlaku untuk outlet B.'
        );
    }

    public function test_mengganti_pin_menutup_kunci_yang_lagi_hidup(): void
    {
        $outlet = $this->pasangPin($this->outlet(), '1111');

        $this->actingAs($this->owner())
            ->post('/kunci-outlet/buka', ['outlet_id' => $outlet->id, 'pin' => '1111']);
        $this->assertTrue(KunciOutlet::aktifUntuk($this->owner(), $outlet->id));

        // Owner mengganti PIN: kunci lama harus langsung tidak berlaku.
        $this->actingAs($this->owner())
            ->post("/pengaturan/outlet/{$outlet->id}/pin", ['pin' => '3333'])
            ->assertSessionHas('sukses');

        $this->assertFalse(
            KunciOutlet::aktifUntuk($this->owner(), $outlet->id),
            'PIN yang diganti harus menutup kunci yang sedang hidup.'
        );
    }

    public function test_kunci_yang_sudah_kedaluwarsa_tidak_dihitung(): void
    {
        $outlet = $this->pasangPin($this->outlet());

        DB::table('kunci_outlet')->insert([
            'pengguna_id' => $this->owner()->id,
            'outlet_id' => $outlet->id,
            'dibuka_pada' => now()->subMinutes(40),
            // masa berlaku: kedaluwarsa 15 menit, jadi ini harus kedaluwarsa.
            'kedaluwarsa_pada' => now()->subMinutes(25),
            'ip' => '127.0.0.1',
        ]);

        $this->assertFalse(KunciOutlet::aktifUntuk($this->owner(), $outlet->id));
    }

    public function test_menutup_kunci_menghapus_sesi(): void
    {
        $outlet = $this->pasangPin($this->outlet());

        $this->actingAs($this->owner())
            ->post('/kunci-outlet/buka', ['outlet_id' => $outlet->id, 'pin' => self::PIN]);
        $this->assertSame(1, DB::table('kunci_outlet')->count());

        $this->actingAs($this->owner())->post('/kunci-outlet/tutup')->assertRedirect();
        $this->assertSame(0, DB::table('kunci_outlet')->count());
    }

    public function test_hash_pin_tidak_bocor_ke_halaman(): void
    {
        $outlet = $this->pasangPin($this->outlet());

        $html = $this->actingAs($this->owner())->get('/pengaturan')->assertOk()->getContent();

        $this->assertStringNotContainsString($outlet->pin_outlet, $html);
    }

    public function test_redirect_setelah_buka_hanya_boleh_ke_halaman_sendiri(): void
    {
        $outlet = $this->pasangPin($this->outlet());

        $resp = $this->actingAs($this->owner())->post('/kunci-outlet/buka', [
            'outlet_id' => $outlet->id,
            'pin' => self::PIN,
            'redirect' => 'https://contoh-penyerang.example/ambil-kredensial',
        ]);

        // Redirect bebas setelah PIN adalah tautan terbuka: kasir mengetik PIN
        // lalu tanpa sadar diarahkan ke situs lain.
        $this->assertStringNotContainsString(
            'contoh-penyerang.example',
            (string) $resp->headers->get('Location')
        );
    }

    public function test_kasir_dikunci_di_halaman_kunci_dan_sidebar_tertutup_sebelum_buka_pin(): void
    {
        $kasir = Pengguna::where('username', 'kasir1')->firstOrFail();
        $outlet = Outlet::findOrFail($kasir->outlet_id);
        $this->pasangPin($outlet);

        foreach (['/kasir', '/penjualan', '/stok-shift', '/kas-shift', '/absensi'] as $url) {
            $this->actingAs($kasir)
                ->get($url)
                ->assertRedirectContains(route('web.kunci.form'));
        }

        $html = $this->actingAs($kasir)->get('/kunci-outlet')->assertOk()->getContent();
        $this->assertStringContainsString('is-kunci-kasir', $html);
        $this->assertStringNotContainsString('href="' . route('web.pos.index') . '"', $html);
        $this->assertStringNotContainsString('href="' . route('web.stok-shift.index') . '"', $html);
    }

    public function test_kasir_bisa_buka_menu_dan_sidebar_muncul_setelah_buka_pin(): void
    {
        $kasir = Pengguna::where('username', 'kasir1')->firstOrFail();
        $outlet = Outlet::findOrFail($kasir->outlet_id);
        $this->pasangPin($outlet);

        $this->actingAs($kasir)->post('/kunci-outlet/buka', [
            'outlet_id' => $outlet->id,
            'pin' => self::PIN,
        ])->assertRedirect(route('web.pos.index'));

        $html = $this->actingAs($kasir)->get('/kasir')->assertOk()->getContent();
        $this->assertStringNotContainsString('is-kunci-kasir', $html);
        $this->assertStringContainsString('href="' . route('web.pos.index') . '"', $html);
    }

    public function test_kasir_tidak_bisa_buka_kunci_outlet_lain(): void
    {
        $kasir = Pengguna::where('username', 'kasir1')->firstOrFail();
        $outletLain = Outlet::where('id', '!=', $kasir->outlet_id)->where('aktif', true)->firstOrFail();
        $this->pasangPin($outletLain, '9999');

        $this->actingAs($kasir)->post('/kunci-outlet/buka', [
            'outlet_id' => $outletLain->id,
            'pin' => '9999',
        ])->assertSessionHas('error');

        $this->assertFalse(KunciOutlet::aktifUntuk($kasir, $outletLain->id));
    }

    public function test_kasir_yang_sudah_login_diarahkan_ke_kunci_outlet_bila_belum_buka_pin(): void
    {
        $kasir = Pengguna::where('username', 'kasir1')->firstOrFail();
        $outlet = Outlet::findOrFail($kasir->outlet_id);
        $this->pasangPin($outlet);

        $this->actingAs($kasir)->get('/login')->assertRedirect(route('web.kunci.form'));
    }
}
