<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MutasiStok extends Model
{
    use HasFactory;

    protected $table = 'mutasi_stok';
    protected $primaryKey = 'id';
    public $timestamps = false;

    const CREATED_AT = 'waktu';
    const UPDATED_AT = null;

    protected $fillable = [
        'outlet_id',
        'bahan_id',
        'waktu',
        'jenis',
        'jumlah',
        'saldo_setelah',
        'referensi_tipe',
        'referensi_id',
        'pengguna_id',
        'catatan',
    ];

    protected function casts(): array
    {
        return [
            'waktu' => 'datetime',
            'jumlah' => 'decimal:3',
            'saldo_setelah' => 'decimal:3',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_id');
    }

    public function bahan(): BelongsTo
    {
        return $this->belongsTo(Bahan::class, 'bahan_id', 'id_bahan');
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'pengguna_id');
    }
}
