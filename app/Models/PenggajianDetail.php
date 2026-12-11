<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenggajianDetail extends Model
{
    use HasFactory;

    protected $table = 'penggajian_detail';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'penggajian_id',
        'karyawan_id',
        'outlet_id',
        'hari_hadir',
        'hari_alpha',
        'menit_telat',
        'menit_lembur',
        'total_menit_kerja',
        'gaji_pokok',
        'lembur',
        'bonus_omset',
        'bonus_manual',
        'tunjangan',
        'potongan_telat',
        'potongan_alpha',
        'potongan_lain',
        'catatan',
    ];

    protected function casts(): array
    {
        return [
            'hari_hadir' => 'integer',
            'hari_alpha' => 'integer',
            'menit_telat' => 'integer',
            'menit_lembur' => 'integer',
            'total_menit_kerja' => 'integer',
            'gaji_pokok' => 'decimal:2',
            'lembur' => 'decimal:2',
            'bonus_omset' => 'decimal:2',
            'bonus_manual' => 'decimal:2',
            'tunjangan' => 'decimal:2',
            'potongan_telat' => 'decimal:2',
            'potongan_alpha' => 'decimal:2',
            'potongan_lain' => 'decimal:2',
            'gaji_bersih' => 'decimal:2',
        ];
    }

    public function penggajian(): BelongsTo
    {
        return $this->belongsTo(Penggajian::class, 'penggajian_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_id');
    }
}
