<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OpsiProduk extends Model
{
    use HasFactory;

    protected $table = 'opsi_produk';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'grup_id',
        'nama',
        'harga_tambah',
        'urutan',
        'aktif',
    ];

    protected function casts(): array
    {
        return [
            'harga_tambah' => 'decimal:2',
            'urutan' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    public function grup(): BelongsTo
    {
        return $this->belongsTo(GrupOpsi::class, 'grup_id');
    }

    public function bahan(): HasMany
    {
        return $this->hasMany(OpsiBahan::class, 'opsi_id');
    }
}
