<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AturanBonus extends Model
{
    use HasFactory;

    protected $table = 'aturan_bonus';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'nama',
        'outlet_id',
        'tipe',
        'omset_min',
        'omset_maks',
        'persen',
        'nominal',
        'pembagian',
        'min_hari_hadir',
        'maks_menit_telat',
        'berlaku_mulai',
        'berlaku_sampai',
        'aktif',
    ];

    protected function casts(): array
    {
        return [
            'omset_min' => 'decimal:2',
            'omset_maks' => 'decimal:2',
            'persen' => 'decimal:3',
            'nominal' => 'decimal:2',
            'min_hari_hadir' => 'integer',
            'maks_menit_telat' => 'integer',
            'berlaku_mulai' => 'date',
            'berlaku_sampai' => 'date',
            'aktif' => 'boolean',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_id');
    }
}
