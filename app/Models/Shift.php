<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    use HasFactory;

    protected $table = 'shift';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'outlet_id',
        'nama',
        'jam_mulai',
        'jam_selesai',
        'toleransi_telat_menit',
        'aktif',
    ];

    protected function casts(): array
    {
        return [
            'toleransi_telat_menit' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_id');
    }

    public function absensi(): HasMany
    {
        return $this->hasMany(Absensi::class, 'shift_id');
    }

    public function jadwal(): HasMany
    {
        return $this->hasMany(JadwalKaryawan::class, 'shift_id');
    }

    public function pesanan(): HasMany
    {
        return $this->hasMany(Pesanan::class, 'shift_id');
    }

    public function kasShift(): HasMany
    {
        return $this->hasMany(KasShift::class, 'shift_id');
    }

    public function stokShift(): HasMany
    {
        return $this->hasMany(StokShift::class, 'shift_id');
    }
}
