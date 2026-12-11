<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GrupOpsi extends Model
{
    use HasFactory;

    protected $table = 'grup_opsi';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'produk_id',
        'nama',
        'tipe',
        'wajib_pilih',
        'urutan',
        'aktif',
    ];

    protected function casts(): array
    {
        return [
            'wajib_pilih' => 'boolean',
            'urutan' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class, 'produk_id', 'id_produk');
    }

    public function opsi(): HasMany
    {
        return $this->hasMany(OpsiProduk::class, 'grup_id')->orderBy('urutan');
    }
}
