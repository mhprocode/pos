<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PesananItemTanpa extends Model
{
    use HasFactory;

    protected $table = 'pesanan_item_tanpa';
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = ['pesanan_item_id', 'bahan_id'];

    protected $fillable = [
        'pesanan_item_id',
        'bahan_id',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(PesananItem::class, 'pesanan_item_id');
    }

    public function bahan(): BelongsTo
    {
        return $this->belongsTo(Bahan::class, 'bahan_id', 'id_bahan');
    }
}
