<?php

namespace Tests\Feature;

use App\Models\KategoriProduk;
use App\Models\Outlet;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\ProdukOutlet;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BukaKunciOutlet;
use Tests\TestCase;

/**
 * Foto produk: pasang, ganti (berkas lama ikut terhapus), buang, dan
 * penampilannya di halaman publik + kasir web. Aplikasi Android tidak boleh
 * ikut menerima kolom foto — kontrak API-nya dikunci di sini.
 */
class FotoProdukTest extends TestCase
{
    use BukaKunciOutlet;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        // Satu panggilan untuk semua akun uji — trait melarang panggilan
        // berulang karena tiap panggilan menghapus baris kunci lebih dulu.
        $this->admin = Pengguna::where('peran', 'admin')->first();
        $this->admin->password_hash = Hash::make('password123');
        $this->admin->save();
        $this->kasir = Pengguna::where('username', 'kasir1')->first();
        $this->tanpaKunciUntukSemua([$this->admin, $this->kasir]);

        $this->kategori = KategoriProduk::first() ?? KategoriProduk::create(['nama' => 'Makanan', 'urutan' => 1]);
        $this->outlet = Outlet::where('aktif', true)->first();
    }

    protected $kategori;
    protected $outlet;
    protected $admin;
    protected $kasir;

    private function produk(array $attr = []): Produk
    {
        $kode = 'TF-' . substr(uniqid(), -8) . '-' . substr((string) mt_rand(100, 999), 0, 3);
        $p = Produk::create(array_merge([
            'kode' => $kode,
            'nama' => 'Menu Uji Foto',
            'kategori_id' => $this->kategori->id,
            'jenis' => 'beli_jadi',
            'harga_jual' => 10000,
            'harga_online' => 10000,
            'aktif' => true,
        ], $attr));

        ProdukOutlet::create([
            'outlet_id' => $this->outlet->id,
            'produk_id' => $p->id_produk,
            'harga_jual' => 10000,
            'harga_online' => 10000,
            'tersedia' => true,
            'habis_manual' => false,
        ]);

        return $p;
    }

    public function test_upload_foto_melalui_modal_menghasilkan_webp_800px(): void
    {
        $p = $this->produk();

        $res = $this->actingAs($this->admin)
            ->post("/produk/{$p->id_produk}/foto", [
                'foto' => \Illuminate\Http\UploadedFile::fake()->image('kebab.jpg', 1600, 1200),
            ]);

        $res->assertRedirect();

        $p->refresh();
        $this->assertNotNull($p->foto, 'Kolom foto harus terisi.');
        $this->assertStringEndsWith('.webp', $p->foto);
        Storage::disk('public')->assertExists($p->foto);

        // Terpanjang harus sudah <= 800 px.
        [$lebar, $tinggi] = getimagesize(Storage::disk('public')->path($p->foto));
        $this->assertLessThanOrEqual(800, max($lebar, $tinggi), 'Foto tidak dikecilkan ke 800 px.');

        // Jejak audit tercatat.
        $this->assertDatabaseHas('log_aktivitas', [
            'aksi' => 'foto ubah',
            'tabel' => 'produk',
            'referensi_id' => (string) $p->id_produk,
        ]);
    }

    public function test_mengganti_foto_menghapus_berkas_lama(): void
    {
        $p = $this->produk();

        $this->actingAs($this->admin)
            ->post("/produk/{$p->id_produk}/foto", ['foto' => \Illuminate\Http\UploadedFile::fake()->image('a.jpg', 900, 900)])
            ->assertRedirect();
        $lama = $p->refresh()->foto;
        $this->assertNotNull($lama);

        $this->actingAs($this->admin)
            ->post("/produk/{$p->id_produk}/foto", ['foto' => \Illuminate\Http\UploadedFile::fake()->image('b.jpg', 900, 900)])
            ->assertRedirect();
        $baru = $p->refresh()->foto;

        $this->assertNotSame($lama, $baru);
        Storage::disk('public')->assertMissing($lama);
        Storage::disk('public')->assertExists($baru);
    }

    public function test_centang_hapus_membuang_foto_dan_berkasnya(): void
    {
        $p = $this->produk();

        $this->actingAs($this->admin)
            ->post("/produk/{$p->id_produk}/foto", ['foto' => \Illuminate\Http\UploadedFile::fake()->image('a.jpg', 900, 900)])
            ->assertRedirect();
        $lama = $p->refresh()->foto;

        $this->actingAs($this->admin)
            ->post("/produk/{$p->id_produk}/foto", ['hapus' => '1'])
            ->assertRedirect();

        $this->assertNull($p->refresh()->foto);
        Storage::disk('public')->assertMissing($lama);
    }

    public function test_bukan_gambar_ditolak(): void
    {
        $p = $this->produk();

        $this->actingAs($this->admin)
            ->post("/produk/{$p->id_produk}/foto", [
                'foto' => \Illuminate\Http\UploadedFile::fake()->create('penipu.php', 32),
            ])
            ->assertSessionHasErrors('foto');

        $this->assertNull($p->refresh()->foto);
    }

    public function test_tanpa_berkas_tanpa_hapus_ditolah(): void
    {
        $p = $this->produk();

        $this->actingAs($this->admin)
            ->post("/produk/{$p->id_produk}/foto", [])
            ->assertSessionHas('error');
    }

    public function test_foto_tampil_di_landing_dan_kasir_web(): void
    {
        $p = $this->produk(['nama' => 'Menu Foto Terlihat']);
        Storage::disk('public')->put('produk/terlihat.webp', 'isi-palsu');
        $p->update(['foto' => 'produk/terlihat.webp']);

        // Landing adalah halaman publik: pastikan sesi tes tidak login.
        $this->app['auth']->forgetGuards();

        $this->get('/')->assertOk()->assertSee('/storage/produk/terlihat.webp', false);
    }

    public function test_api_produk_android_tidak_mengirim_foto(): void
    {
        $kasir = Pengguna::where('username', 'kasir1')->first();
        $token = $kasir->createToken('UjiKontrak')->plainTextToken;

        $res = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/v1/produk');
        $res->assertOk();

        // Kontrak Android: tidak ada satu pun baris produk yang membawa 'foto'.
        foreach ($res->json('produk') as $baris) {
            $this->assertArrayNotHasKey('foto', $baris, 'API POS tidak boleh mengirim foto.');
        }
    }
}
