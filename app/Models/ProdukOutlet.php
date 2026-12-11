<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProdukOutlet extends Model
{
    use HasFactory;

    protected $table = 'produk_outlet';
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = ['produk_id', 'outlet_id'];

    protected $fillable = [
        'produk_id',
        'outlet_id',
        'harga_jual',
        'harga_online',
        'tersedia',
        'habis_manual',
    ];

    protected function casts(): array
    {
        return [
            'harga_jual' => 'decimal:2',
            'harga_online' => 'decimal:2',
            'tersedia' => 'boolean',
            'habis_manual' => 'boolean',
        ];
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class, 'produk_id', 'id_produk');
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_id');
    }
}
