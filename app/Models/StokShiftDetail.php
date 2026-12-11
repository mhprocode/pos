<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StokShiftDetail extends Model
{
    use HasFactory;

    protected $table = 'stok_shift_detail';
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = ['stok_shift_id', 'bahan_id'];

    protected $fillable = [
        'stok_shift_id',
        'bahan_id',
        'awal',
        'masuk',
        'keluar_terjual',
        'keluar_lain',
        'penyesuaian',
        'sisa_fisik',
        'keterangan',
    ];

    protected function casts(): array
    {
        return [
            'awal' => 'decimal:3',
            'masuk' => 'decimal:3',
            'keluar_terjual' => 'decimal:3',
            'keluar_lain' => 'decimal:3',
            'penyesuaian' => 'decimal:3',
            'sisa_seharusnya' => 'decimal:3',
            'sisa_fisik' => 'decimal:3',
            'selisih' => 'decimal:3',
        ];
    }

    public function stokShift(): BelongsTo
    {
        return $this->belongsTo(StokShift::class, 'stok_shift_id');
    }

    public function bahan(): BelongsTo
    {
        return $this->belongsTo(Bahan::class, 'bahan_id', 'id_bahan');
    }
}
