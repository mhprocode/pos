<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PesananItemOpsi extends Model
{
    use HasFactory;

    protected $table = 'pesanan_item_opsi';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'pesanan_item_id',
        'opsi_id',
        'nama_opsi',
        'harga_tambah',
    ];

    protected function casts(): array
    {
        return [
            'harga_tambah' => 'decimal:2',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(PesananItem::class, 'pesanan_item_id');
    }

    public function opsi(): BelongsTo
    {
        return $this->belongsTo(OpsiProduk::class, 'opsi_id');
    }
}
