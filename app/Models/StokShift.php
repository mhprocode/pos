<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StokShift extends Model
{
    use HasFactory;

    protected $table = 'stok_shift';
    protected $primaryKey = 'id';
    public $timestamps = false;

    const CREATED_AT = 'dibuka_pada';
    const UPDATED_AT = null;

    protected $fillable = [
        'outlet_id',
        'tanggal',
        'shift_id',
        'pic_karyawan_id',
        'mutasi_id_awal',
        'dibuka_pada',
        'ditutup_pada',
        'status',
        'catatan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'mutasi_id_awal' => 'integer',
            'dibuka_pada' => 'datetime',
            'ditutup_pada' => 'datetime',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'pic_karyawan_id');
    }

    public function details(): HasMany
    {
        return $this->hasMany(StokShiftDetail::class, 'stok_shift_id');
    }

    /**
     * Catatan mutasi terakhir saat form dibuka. Inilah batas yang membuat
     * kolom Masuk/Keluar tidak menghitung mutasi lama dan tidak menghitung
     * dua kali mutasi yang sama — jadi relasinya harus bisa dibaca.
     */
    public function mutasiAwal(): BelongsTo
    {
        return $this->belongsTo(MutasiStok::class, 'mutasi_id_awal');
    }

    public function scopeBerjalan($query)
    {
        return $query->where('status', 'berjalan');
    }
}
