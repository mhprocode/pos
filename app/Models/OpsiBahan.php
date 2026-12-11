<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpsiBahan extends Model
{
    use HasFactory;

    protected $table = 'opsi_bahan';
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = ['opsi_id', 'bahan_id'];

    protected $fillable = [
        'opsi_id',
        'bahan_id',
        'jumlah',
    ];

    protected function casts(): array
    {
        return [
            'jumlah' => 'decimal:3',
        ];
    }

    public function opsi(): BelongsTo
    {
        return $this->belongsTo(OpsiProduk::class, 'opsi_id');
    }

    public function bahan(): BelongsTo
    {
        return $this->belongsTo(Bahan::class, 'bahan_id', 'id_bahan');
    }
}
