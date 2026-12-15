<?php

namespace Tests\Feature;

use App\Models\GaleriLanding;
use App\Models\Pengguna;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GaleriLandingTest extends TestCase
{
    public function test_halaman_depan_menampilkan_galeri_aktif_dari_database(): void
    {
        $item = GaleriLanding::create([
            'judul' => 'Kebab Spesial Uji Dinamis',
            'kategori' => 'Kebab',
            'foto' => 'brand/galeri/kebab-daging.jpg',
            'crop' => false,
            'urutan' => 99,
            'aktif' => true,
        ]);

        $nonaktif = GaleriLanding::create([
            'judul' => 'Kebab Tersembunyi Uji',
            'kategori' => 'Kebab',
            'foto' => 'brand/galeri/kebab-ayam.jpg',
            'crop' => false,
            'urutan' => 100,
            'aktif' => false,
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee($item->judul)
            ->assertDontSee($nonaktif->judul);
    }

    public function test_admin_dan_kasir_ditolak_crud_galeri_landing(): void
    {
        $admin = Pengguna::where('peran', 'admin')->where('aktif', true)->firstOrFail();
        $kasir = Pengguna::where('peran', 'kasir')->where('aktif', true)->firstOrFail();
        $galeri = GaleriLanding::firstOrFail();

        $this->actingAs($admin)->post(route('web.pengaturan.galeri.store'), [
            'judul' => 'Uji Admin',
            'kategori' => 'Kebab',
        ])->assertStatus(403);

        $this->actingAs($kasir)->delete(route('web.pengaturan.galeri.destroy', $galeri->id))
            ->assertStatus(403);
    }

    public function test_owner_bisa_crud_galeri_landing_dengan_upload_foto(): void
    {
        Storage::fake('public');
        $owner = Pengguna::where('peran', 'owner')->where('aktif', true)->firstOrFail();

        // Pastikan tab Galeri Landing tampil di /pengaturan
        $this->actingAs($owner)
            ->get(route('web.pengaturan.index'))
            ->assertOk()
            ->assertSee('Galeri Landing');

        $foto = UploadedFile::fake()->image('kebab-baru.png', 600, 400);

        // Create
        $this->actingAs($owner)
            ->post(route('web.pengaturan.galeri.store'), [
                'judul' => 'Kebab Mozzarella Baru',
                'kategori' => 'Spesial',
                'urutan' => 10,
                'crop' => '1',
                'foto' => $foto,
            ])
            ->assertSessionHas('sukses');

        $created = GaleriLanding::where('judul', 'Kebab Mozzarella Baru')->firstOrFail();
        $this->assertTrue($created->crop);
        $this->assertTrue($created->aktif);
        $this->assertStringStartsWith('galeri/', $created->foto);
        Storage::disk('public')->assertExists($created->foto);

        // Update
        $fotoBaru = UploadedFile::fake()->image('kebab-revisi.jpg', 500, 500);
        $pathLama = $created->foto;

        $this->actingAs($owner)
            ->put(route('web.pengaturan.galeri.update', $created->id), [
                'judul' => 'Kebab Mozzarella Revisi',
                'kategori' => 'Favorit',
                'urutan' => 2,
                'crop' => '0',
                'aktif' => '1',
                'foto' => $fotoBaru,
            ])
            ->assertSessionHas('sukses');

        $created->refresh();
        $this->assertSame('Kebab Mozzarella Revisi', $created->judul);
        $this->assertSame('Favorit', $created->kategori);
        $this->assertFalse($created->crop);
        Storage::disk('public')->assertMissing($pathLama);
        Storage::disk('public')->assertExists($created->foto);

        // Toggle
        $this->actingAs($owner)
            ->post(route('web.pengaturan.galeri.toggle', $created->id))
            ->assertSessionHas('sukses');
        $this->assertFalse($created->fresh()->aktif);

        // Delete
        $pathAkhir = $created->foto;
        $this->actingAs($owner)
            ->delete(route('web.pengaturan.galeri.destroy', $created->id))
            ->assertSessionHas('sukses');

        $this->assertNull(GaleriLanding::find($created->id));
        Storage::disk('public')->assertMissing($pathAkhir);
    }
}
