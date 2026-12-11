<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bahan extends Model
{
    use HasFactory;

    protected $table = 'bahan';
    protected $primaryKey = 'id_bahan';
    public $timestamps = false;

    protected $fillable = [
        'kode',
        'nama_bahan',
        'jenis',
        'tingkat',
        'satuan_stok',
        'satuan_resep',
        'konversi',
        'stok_minimum_bawaan',
        'harga_beli_terakhir',
        'urutan',
        'aktif',
    ];

    protected function casts(): array
    {
        return [
            'konversi' => 'decimal:3',
            'stok_minimum_bawaan' => 'decimal:3',
            'harga_beli_terakhir' => 'decimal:2',
            'urutan' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    public function stokBahan(): HasMany
    {
        return $this->hasMany(StokBahan::class, 'bahan_id', 'id_bahan');
    }

    public function mutasiStok(): HasMany
    {
        return $this->hasMany(MutasiStok::class, 'bahan_id', 'id_bahan');
    }

    public function resepProduk(): HasMany
    {
        return $this->hasMany(ResepProduk::class, 'bahan_id', 'id_bahan');
    }

    /** Bahan tambahan yang dipotong saat opsi/varian dipilih. */
    public function opsiBahan(): HasMany
    {
        return $this->hasMany(OpsiBahan::class, 'bahan_id', 'id_bahan');
    }

    /** Bahan yang diminta tanpa saat pelanggan memilih "tanpa ...". */
    public function pesananTanpa(): HasMany
    {
        return $this->hasMany(PesananItemTanpa::class, 'bahan_id', 'id_bahan');
    }

    /** Baris hitung fisik shift (dipakai untuk cek bahan sudah pernah dihitung). */
    public function stokShiftDetail(): HasMany
    {
        return $this->hasMany(StokShiftDetail::class, 'bahan_id', 'id_bahan');
    }

    public function pembelianItem(): HasMany
    {
        return $this->hasMany(PembelianItem::class, 'bahan_id', 'id_bahan');
    }
}
