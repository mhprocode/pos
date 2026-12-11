<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResepProduk extends Model
{
    use HasFactory;

    protected $table = 'resep_produk';
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = ['produk_id', 'bahan_id'];

    protected $fillable = [
        'produk_id',
        'bahan_id',
        'jumlah',
        'wajib',
        'berlaku_untuk',
        'catatan',
    ];

    protected function casts(): array
    {
        return [
            'jumlah' => 'decimal:3',
            'wajib' => 'boolean',
        ];
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class, 'produk_id', 'id_produk');
    }

    public function bahan(): BelongsTo
    {
        return $this->belongsTo(Bahan::class, 'bahan_id', 'id_bahan');
    }
}
