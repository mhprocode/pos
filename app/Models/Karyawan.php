<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Karyawan extends Model
{
    use HasFactory;

    protected $table = 'karyawan';
    protected $primaryKey = 'id';
    public $timestamps = false;

    const CREATED_AT = 'dibuat_pada';
    const UPDATED_AT = 'diubah_pada';

    protected $fillable = [
        'outlet_id',
        'nip',
        'nama',
        'jabatan',
        'no_telepon',
        'tanggal_masuk',
        'tanggal_keluar',
        'status',
        'tipe_gaji',
        'gaji_pokok',
        'tarif_lembur_per_jam',
        'bank',
        'no_rekening',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_masuk' => 'date',
            'tanggal_keluar' => 'date',
            'gaji_pokok' => 'decimal:2',
            'tarif_lembur_per_jam' => 'decimal:2',
            'dibuat_pada' => 'datetime',
            'diubah_pada' => 'datetime',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_id');
    }

    public function pengguna(): HasOne
    {
        return $this->hasOne(Pengguna::class, 'karyawan_id');
    }

    public function absensi(): HasMany
    {
        return $this->hasMany(Absensi::class, 'karyawan_id');
    }

    public function jadwal(): HasMany
    {
        return $this->hasMany(JadwalKaryawan::class, 'karyawan_id');
    }

    /** Baris gaji karyawan ini di setiap periode penggajian. */
    public function penggajianDetail(): HasMany
    {
        return $this->hasMany(PenggajianDetail::class, 'karyawan_id');
    }

    /** Bonus manual sebelum dan sesudah masuk periode gaji. */
    public function bonus(): HasMany
    {
        return $this->hasMany(Bonus::class, 'karyawan_id');
    }

    /** Sesi form stok yang menjadikan karyawan ini penanggung jawabnya. */
    public function stokShiftSebagaiPic(): HasMany
    {
        return $this->hasMany(StokShift::class, 'pic_karyawan_id');
    }
}
