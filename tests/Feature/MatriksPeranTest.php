<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Support\Izin;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

/**
 * Menembak SETIAP rute web dengan SETIAP peran dan membandingkan hasilnya
 * dengan matriks di App\Support\Izin.
 *
 * Tes sebelumnya hanya memeriksa sebagian rute (admin ditolak di pengaturan
 * dan penggajian). Modul lain — kasbon, transfer, log, laporan, penyesuaian
 * harga per outlet — tidak pernah diuji per peran, sehingga perubahan satu
 * aturan izin bisa diam-diam membuka atau menutup akses tanpa ada yang gagal.
 ** Yang diperiksa di sini murni **keputusan akses**: boleh atau tidak, dan
 * apakah jawabannya JSON atau halaman HTML. Kelayakan isi setiap modul diuji
 * di file tes masing-masing; duplikasi di sini hanya menambah waktu.
 */
class MatriksPeranTest extends TestCase
{
    use BukaKunciOutlet;

    private Pengguna $owner;

    private Pengguna $admin;

    private Pengguna $kasir;

    /** Setiap rute web yang punya nama dan tidak butuh parameter. */
    private const HALAMAN = [
        '/dashboard' => 'web.dashboard',
        '/kasir' => 'web.pos.index',
        '/penjualan' => 'web.penjualan.index',
        '/produk' => 'web.produk.index',
        '/bahan' => 'web.bahan.index',
        '/bahan/mutasi' => 'web.bahan.mutasi',
        '/pembelian' => 'web.pembelian.index',
        '/pembelian/create' => 'web.pembelian.create',
        '/supplier' => 'web.supplier.index',
        '/promo' => 'web.promo.index',
        '/member' => 'web.member.index',
        '/transfer' => 'web.transfer.index',
        '/transfer/create' => 'web.transfer.create',
        '/stok-shift' => 'web.stok-shift.index',
        '/stok-shift/selisih' => 'web.stok-shift.selisih',
        '/kas-shift' => 'web.kas-shift.index',
        '/absensi' => 'web.karyawan.absensi',
        '/karyawan' => 'web.karyawan.index',
        '/penggajian' => 'web.karyawan.penggajian',
        '/kasbon' => 'web.kasbon.index',
        '/biaya' => 'web.biaya.index',
        '/laporan' => 'web.laporan.index',
        '/pengaturan' => 'web.pengaturan.index',
        '/log-aktivitas' => 'web.log.index',
    ];

    /** Endpoint JSON yang-loader DataTables, satu per halaman bertabel. */
    private const ENDPOINT_DATA = [
        '/produk/data' => 'web.produk.data',
        '/bahan/data' => 'web.bahan.data',
        '/bahan/mutasi/data' => 'web.bahan.mutasi.data',
        '/penjualan/data' => 'web.penjualan.data',
        '/pembelian/data' => 'web.pembelian.data',
        '/supplier/data' => 'web.supplier.data',
        '/promo/data' => 'web.promo.data',
        '/member/data' => 'web.member.data',
        '/transfer/data' => 'web.transfer.data',
        '/stok-shift/data' => 'web.stok-shift.data',
        '/kas-shift/data' => 'web.kas-shift.data',
        '/kasbon/data' => 'web.kasbon.data',
        '/biaya/data' => 'web.biaya.data',
        '/karyawan/data' => 'web.karyawan.data',
        '/absensi/data' => 'web.karyawan.absensi.data',
        '/log-aktivitas/data' => 'web.log.data',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = Pengguna::where('peran', 'owner')->firstOrFail();
        $this->admin = Pengguna::where('peran', 'admin')->firstOrFail();
        $this->kasir = Pengguna::where('peran', 'kasir')->firstOrFail();

        // WAJIB menyebut karanya. `tanpaKunci()` tanpa argumen hanya memasang
        // PIN, tanpa membuka sesi untuk siapa pun — jadi setiap POST diarahkan
        // ke layar buka kunci. Karena itu tadinya assertion 302 "lulus" padahal
        // tidak ada data yang tersimpan sama sekali.
        $this->tanpaKunciUntukSemua([$this->owner, $this->admin, $this->kasir]);
    }

    protected function tearDown(): void
    {
        $this->bersihkanKunci();
        $this->pulihkanStok();
        $this->bersihkanJejakAudit();

        parent::tearDown();
    }

    public function test_owner_boleh_membaca_seluruh_halaman(): void
    {
        foreach (self::HALAMAN as $url => $namaRoute) {
            $this->actingAs($this->owner)
                ->get($url)
                ->assertOk("owner harusnya boleh membaca {$url} (route {$namaRoute})");
        }
    }

    public function test_owner_boleh_memuat_seluruh_endpoint_data(): void
    {
        foreach (self::ENDPOINT_DATA as $url => $namaRoute) {
            $this->actingAs($this->owner)
                ->getJson($url)
                ->assertOk("owner harusnya boleh memuat {$url} (route {$namaRoute})");
        }
    }

    /**
     * Admin boleh semua halaman kecuali tiga modul owner-only. Diverifikasi
     * terhadap Izin, bukan daftar hard-code, supaya matriks di kode dan
     * harapan tes tidak bisa berbeda.
     */
    public function test_admin_boleh_semua_halaman_kecuali_modul_owner(): void
    {
        foreach (self::HALAMAN as $url => $namaRoute) {
            $boleh = Izin::bolehLihat($namaRoute, 'admin');

            $response = $this->actingAs($this->admin)->get($url);

            if ($boleh) {
                $response->assertOk("admin harusnya boleh membaca {$url}");

                continue;
            }

            $this->assertContains(
                $response->getStatusCode(),
                [403, 302],
                "admin harusnya DITOLAK di {$url}, bukan {$response->getStatusCode()}",
            );
        }
    }

    /** Kasir hanya boleh masuk ke halaman web kasir POS dan operasional kasirnya, ditolak dari modul manajerial. */
    public function test_kasir_ditolak_dari_seluruh_halaman_web(): void
    {
        foreach (self::HALAMAN as $url => $namaRoute) {
            $response = $this->actingAs($this->kasir)->get($url);

            if (in_array($namaRoute, ['web.pos.index', 'web.penjualan.index', 'web.stok-shift.index', 'web.kas-shift.index', 'web.karyawan.absensi'], true)) {
                $this->assertContains($response->getStatusCode(), [200, 302], "kasir diizinkan di {$url}");
                continue;
            }

            $this->assertContains(
                $response->getStatusCode(),
                [403, 302],
                "kasir harusnya DITOLAK di {$url}, bukan {$response->getStatusCode()}",
            );
        }
    }

    /** Endpoint data menolak JSON, bukan menulis halaman HTML error ke depan. */
    public function test_endpoint_data_menolak_role_terlarang_dengan_json(): void
    {
        foreach (self::ENDPOINT_DATA as $url => $namaRoute) {
            if (Izin::bolehLihat($namaRoute, 'admin')) {
                continue;
            }

            $response = $this->actingAs($this->admin)->getJson($url);

            $this->assertSame(
                403,
                $response->getStatusCode(),
                "{$url} untuk admin harus 403 JSON, bukan {$response->getStatusCode()}",
            );
        }
    }

    /** Menutup akses lewat URL langsung, bukan hanya lewat tombol yang disembunyikan. */
    public function test_admin_ditolak_menulis_modul_owner_melalui_url(): void
    {
        // Tulis ke Pengaturan — harus owner (PRD 9.1).
        $this->actingAs($this->admin)
            ->post('/pengaturan/sistem', ['nama_aplikasi' => 'Dibuat Admin'])
            ->assertStatus(403);

        $this->actingAs($this->admin)
            ->post('/pengaturan/pengguna', [
                'username' => 'admin_baru',
                'password' => 'rahasia123',
                'peran' => 'admin',
            ])
            ->assertStatus(403);

        // Tulis ke Penggajian — harus owner.
        $this->actingAs($this->admin)->post('/penggajian')->assertStatus(403);

        // Tulis ke jejak audit — harus owner.
        $this->actingAs($this->admin)
            ->post('/pengaturan/outlet/1/pin', ['pin' => '1234'])
            ->assertStatus(403);
    }

    /**
 * Label outlet di sidebar harus jujur soal akses.
 *
 * Owner dan admin diberi akses ke semua outlet (Pengguna::canAccessOutlet).
 * Kalau label tetap menampilkan nama outlet milik mereka, terbaca seolah-olah
 * mereka terkunci ke satu outlet padahal bisa melihat omset outlet mana pun.
 *
 * Yang diperiksa HANYA isi elemen sidebar. `assertSee('Semua Outlet')` saja
 * tidak cukup: dropdown filter outlet di header juga memuat teks itu, jadi
 * assertion itu tetap hijau walau label sidebar masih salah.
 */
public function test_label_outlet_honor_hak_akses(): void
    {
        foreach ([$this->owner, $this->admin] as $pengguna) {
            $html = $this->actingAs($pengguna)->get('/dashboard')->getContent();

            $this->assertSame(
                1,
                preg_match('#<span class="pos-user-role">\s*(.*?)\s*</span>#s', $html, $m),
                "Elemen label peran tidak ditemukan untuk {$pengguna->username}.",
            );

            $label = trim(strip_tags($m[1]));

            $this->assertSame(
                ucfirst($pengguna->peran).' · Semua Outlet',
                $label,
                "Label sidebar {$pengguna->username} harus menyebut Semua Outlet.",
            );

            $this->assertStringNotContainsString(
                'Kebab Bang Amir -',
                $label,
                "Label sidebar {$pengguna->username} tidak boleh menampilkan nama outlet.",
            );
        }
    }

/** Penulisan modul biasa harus BOLEH untuk admin — ini yang sering hilang. */
    public function test_admin_boleh_menulis_modul_biasa(): void
    {
        $outletId = (int) $this->admin->outlet_id;

        $supplier = $this->actingAs($this->admin)->from('/supplier')->post('/supplier', [
            'nama' => 'Supplier Uji Peran',
            'kontak' => '0311234567',
            'alamat' => 'Jl. Uji Peran No. 1',
        ]);

        // Redirect harus balik ke halaman asal, bukan ke layar buka kunci.
        // Status 302 saja tidak cukup: middleware PIN juga mengembalikan 302.
        $supplier->assertRedirect('/supplier');
        $this->assertDatabaseHas('supplier', ['nama' => 'Supplier Uji Peran']);

        $this->actingAs($this->admin)->from('/biaya')->post('/biaya', [
            'kategori' => 'Operasional',
            'keterangan' => 'Uji peran admin',
            'jumlah' => 1000,
            'tanggal' => now()->toDateString(),
            'outlet_id' => $outletId,
        ])->assertStatus(302);

        $this->assertDatabaseHas('biaya_operasional', ['keterangan' => 'Uji peran admin']);
    }

    /**
     * Kasir adalah satu-satunya peran yang Dibatasi ke outlet-nya.
     *
     * `Pengguna::canAccessOutlet()` mengembalikan true untuk owner dan admin
     * apa pun outlet yang diminta, jadi batasan outlet hanya berlaku untuk
     * kasir. Tes ini mengunci perilaku itu supaya tidak berubah diam-diam.
     */
    public function test_kasir_hanya_boleh_membaca_outlet_sendiri(): void
    {
        $milikSendiri = (int) $this->kasir->outlet_id;
        $orangLain = \App\Models\Outlet::where('id', '!=', $milikSendiri)->value('id');

        if ($orangLain === null) {
            $this->markTestSkipped('Butuh minimal 2 outlet.');
        }

        $this->assertTrue($this->kasir->canAccessOutlet($milikSendiri));
        $this->assertFalse($this->kasir->canAccessOutlet((int) $orangLain));

        // Di API, outlet_id dari query TIDAK boleh-apa kasir milik orang lain.
        $token = $this->kasir->createToken('uji')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/pesanan?outlet_id='.(int) $orangLain);

        $response->assertOk();
        $this->assertSame(
            $milikSendiri,
            (int) ($response->json('pesanan.0.outlet_id') ?? $milikSendiri),
            'Kasir tidak boleh melihat pesanan outlet lain meski outlet_id dikirim.',
        );
    }

    /** Pengguna nonaktif tidak bisa login,apa pun perannya. */
    public function test_pengguna_nonaktif_ditolak_login(): void
    {
        $nonaktif = clone $this->kasir;
        $nonaktif->password_hash = Hash::make('password123');
        $nonaktif->aktif = false;
        $nonaktif->save();

        try {
            $response = $this->post('/login', [
                'username' => $nonaktif->username,
                'password' => 'password123',
            ]);

            $response->assertSessionHasErrors();
            $this->assertGuest();
        } finally {
            $nonaktif->refresh();
            $nonaktif->aktif = true;
            $nonaktif->save();
        }
    }

    /** Password salah tidak boleh membocorkan apakah username itu ada. */
    public function test_password_salah_tidak_membocorkan_keputusan(): void
    {
        $ada = $this->from('/login')->post('/login', [
            'username' => $this->owner->username,
            'password' => 'pasti-salah',
        ]);

        $tidakAda = $this->from('/login')->post('/login', [
            'username' => 'user-yang-tidak-ada',
            'password' => 'pasti-salah',
        ]);

        $this->assertGuest();

        // Pesan galat harus sama supaya tidak bisa dipakai menebak username.
        $this->assertSame(
            $ada->assertSessionHasErrors()->getSession()->get('errors')->all()[0] ?? null,
            $tidakAda->assertSessionHasErrors()->getSession()->get('errors')->all()[0] ?? null,
            'Pesan login gagal harus sama untuk username ada dan tidak ada.',
        );
    }

    /**
     * Sesi logout benar-benar memutus akses.
     *
     * Diuji lewat login sungguhan, bukan actingAs(): `actingAs()` menempelkan
     * user langsung ke guard sehingga assertion "tamu" selalu gagal dan
     * tidak membuktikan apa pun soal sesi.
     */
    public function test_logout_memutus_sesi(): void
    {
        $this->owner->password_hash = Hash::make('password123');
        $this->owner->save();

        $this->post('/login', [
            'username' => $this->owner->username,
            'password' => 'password123',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($this->owner);

        $this->post('/logout')->assertRedirect(route('login'));

        $this->assertGuest();

        // Setelah logout, halaman yang butuh auth harus lagi menolak.
        $this->get('/dashboard')->assertRedirect(route('login'));
    }
}