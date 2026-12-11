<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Penggajian extends Model
{
    use HasFactory;

    protected $table = 'penggajian';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'periode_mulai',
        'periode_selesai',
        'keterangan',
        'status',
        'dibuat_oleh',
        'difinalkan_pada',
        'dibayar_pada',
    ];

    protected function casts(): array
    {
        return [
            'periode_mulai' => 'date',
            'periode_selesai' => 'date',
            'difinalkan_pada' => 'datetime',
            'dibayar_pada' => 'datetime',
        ];
    }

    public function details(): HasMany
    {
        return $this->hasMany(PenggajianDetail::class, 'penggajian_id');
    }

    public function dibuatOleh(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'dibuat_oleh');
    }

    /** Bonus manual yang sudah dikunci ke periode ini (dipakai finalkan). */
    public function bonus(): HasMany
    {
        return $this->hasMany(Bonus::class, 'penggajian_id');
    }

    public function isFinal(): bool
    {
        return $this->status !== 'draft';
    }
}
