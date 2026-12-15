<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('galeri_landing')) {
            Schema::create('galeri_landing', function (Blueprint $table) {
                $table->id();
                $table->string('judul', 100);
                $table->string('kategori', 60)->default('Menu');
                $table->string('foto', 255);
                $table->boolean('crop')->default(false);
                $table->unsignedInteger('urutan')->default(0);
                $table->boolean('aktif')->default(true);
                $table->timestamp('dibuat_pada')->useCurrent();
                $table->timestamp('diubah_pada')->useCurrent()->useCurrentOnUpdate();

                $table->index(['aktif', 'urutan'], 'idx_galeri_landing_aktif_urutan');
            });
        }

        if (DB::table('galeri_landing')->count() === 0) {
            DB::table('galeri_landing')->insert([
                [
                    'judul' => 'Kebab Spesial & Kentang',
                    'kategori' => 'Kebab',
                    'foto' => 'brand/galeri/kebab-spesial-kentang.jpg',
                    'crop' => false,
                    'urutan' => 1,
                    'aktif' => true,
                ],
                [
                    'judul' => 'Kebab Daging',
                    'kategori' => 'Kebab',
                    'foto' => 'brand/galeri/kebab-daging.jpg',
                    'crop' => false,
                    'urutan' => 2,
                    'aktif' => true,
                ],
                [
                    'judul' => 'Kebab Ayam',
                    'kategori' => 'Kebab',
                    'foto' => 'brand/galeri/kebab-ayam.jpg',
                    'crop' => false,
                    'urutan' => 3,
                    'aktif' => true,
                ],
                [
                    'judul' => 'Kebab Keju Lumer',
                    'kategori' => 'Kebab',
                    'foto' => 'brand/galeri/kebab-keju.jpg',
                    'crop' => false,
                    'urutan' => 4,
                    'aktif' => true,
                ],
                [
                    'judul' => 'Roti Maryam Original',
                    'kategori' => 'Roti Maryam',
                    'foto' => 'brand/galeri/roti-maryam-original.jpg',
                    'crop' => true,
                    'urutan' => 5,
                    'aktif' => true,
                ],
                [
                    'judul' => 'Roti Maryam Coklat Keju',
                    'kategori' => 'Roti Maryam',
                    'foto' => 'brand/galeri/roti-maryam-coklat-keju.jpg',
                    'crop' => true,
                    'urutan' => 6,
                    'aktif' => true,
                ],
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('galeri_landing');
    }
};
