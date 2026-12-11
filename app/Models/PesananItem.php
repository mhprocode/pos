<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PesananItem extends Model
{
    use HasFactory;

    protected $table = 'pesanan_item';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'pesanan_id',
        'produk_id',
        'nama_produk',
        'harga_satuan',
        'harga_opsi',
        'jumlah',
        'subtotal',
        'hpp',
        'catatan',
    ];

    protected function casts(): array
    {
        return [
            'harga_satuan' => 'decimal:2',
            'harga_opsi' => 'decimal:2',
            'jumlah' => 'decimal:3',
            'subtotal' => 'decimal:2',
            'hpp' => 'decimal:2',
        ];
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class, 'pesanan_id');
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class, 'produk_id', 'id_produk');
    }

    public function opsi(): HasMany
    {
        return $this->hasMany(PesananItemOpsi::class, 'pesanan_item_id');
    }

    public function tanpa(): HasMany
    {
        return $this->hasMany(PesananItemTanpa::class, 'pesanan_item_id');
    }
}
