<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Produk extends Model
{
    use HasFactory;

    protected $table = 'produk';
    protected $primaryKey = 'id_produk';
    public $timestamps = false;

    const CREATED_AT = 'dibuat_pada';
    const UPDATED_AT = 'diubah_pada';

    protected $fillable = [
        'kode',
        'nama',
        'kategori_id',
        'jenis',
        'harga_jual',
        'harga_online',
        'foto',
        'urutan',
        'aktif',
    ];

    protected function casts(): array
    {
        return [
            'harga_jual' => 'decimal:2',
            'harga_online' => 'decimal:2',
            'urutan' => 'integer',
            'aktif' => 'boolean',
            'dibuat_pada' => 'datetime',
            'diubah_pada' => 'datetime',
        ];
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(KategoriProduk::class, 'kategori_id');
    }

    public function resep(): HasMany
    {
        return $this->hasMany(ResepProduk::class, 'produk_id', 'id_produk');
    }

    public function grupOpsi(): HasMany
    {
        return $this->hasMany(GrupOpsi::class, 'produk_id', 'id_produk')->orderBy('urutan');
    }

    /** Isi paket bila produk ini berjenis 'paket'. */
    public function komponenPaket(): HasMany
    {
        return $this->hasMany(KomponenPaket::class, 'paket_id', 'id_produk');
    }

    /** Produk ini dipakai sebagai komponen paket lain. */
    public function dipakaiSebagaiKomponen(): HasMany
    {
        return $this->hasMany(KomponenPaket::class, 'produk_id', 'id_produk');
    }

    public function pesananItem(): HasMany
    {
        return $this->hasMany(PesananItem::class, 'produk_id', 'id_produk');
    }

    public function produkOutlet(): HasMany
    {
        return $this->hasMany(ProdukOutlet::class, 'produk_id', 'id_produk');
    }
}
