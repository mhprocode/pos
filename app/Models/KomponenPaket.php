<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KomponenPaket extends Model
{
    use HasFactory;

    protected $table = 'komponen_paket';
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = ['paket_id', 'produk_id'];

    protected $fillable = [
        'paket_id',
        'produk_id',
        'jumlah',
    ];

    protected function casts(): array
    {
        return [
            'jumlah' => 'decimal:3',
        ];
    }

    public function paket(): BelongsTo
    {
        return $this->belongsTo(Produk::class, 'paket_id', 'id_produk');
    }

    public function komponen(): BelongsTo
    {
        return $this->belongsTo(Produk::class, 'produk_id', 'id_produk');
    }
}
