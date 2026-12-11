<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Outlet extends Model
{
    use HasFactory;

    protected $table = 'outlet';
    protected $primaryKey = 'id';
    public $timestamps = false;

    const CREATED_AT = 'dibuat_pada';
    const UPDATED_AT = 'diubah_pada';

    protected $fillable = [
        'kode',
        'nama',
        'alamat',
        'no_telepon',
        'footer_struk',
        'latitude',
        'longitude',
        'radius_meter',
        'pajak_persen',
        'aktif',
        'pin_outlet',
        'pin_ditetapkan_pada',
        'pin_diubah_oleh',
    ];

    /**
     * Hash PIN tidak pernah boleh ikut terbawa ke form, log, atau JSON
     * respons. Satu kebocoran kolom ini cukup untuk membuka semua outlet.
     */
    protected $hidden = [
        'pin_outlet',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'radius_meter' => 'integer',
            'aktif' => 'boolean',
            'dibuat_pada' => 'datetime',
            'diubah_pada' => 'datetime',
        ];
    }

    /** Outlet ini punya PIN yang bisa dipakai untuk membukanya? */
    public function punyaPin(): bool
    {
        return $this->pin_outlet !== null && $this->pin_outlet !== '';
    }

    /** Kompatibilitas atribut nama_outlet dengan kolom nama tabel outlet. */
    public function getNamaOutletAttribute(): string
    {
        return $this->nama ?? '';
    }

    /** Sesi buka yang masih hidup untuk outlet ini. */
    public function kunci()
    {
        return $this->hasMany(\App\Models\KunciOutlet::class, 'outlet_id');
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class, 'outlet_id');
    }

    public function karyawan(): HasMany
    {
        return $this->hasMany(Karyawan::class, 'outlet_id');
    }

    public function pengguna(): HasMany
    {
        return $this->hasMany(Pengguna::class, 'outlet_id');
    }

    public function produkOutlet(): HasMany
    {
        return $this->hasMany(ProdukOutlet::class, 'outlet_id');
    }

    public function outletTimes(): HasMany
    {
        return $this->hasMany(OutletTime::class, 'id_outlet');
    }

    public function getHariIniAttribute(): ?OutletTime
    {
        $daysMap = [
            'Monday' => 'Senin',
            'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu',
            'Thursday' => 'Kamis',
            'Friday' => 'Jumat',
            'Saturday' => 'Sabtu',
            'Sunday' => 'Minggu',
        ];
        $todayIndo = $daysMap[now()->format('l')] ?? 'Senin';
        return $this->outletTimes->firstWhere('hari', $todayIndo);
    }

    public function getJadwalTerurutAttribute()
    {
        $order = ['Senin' => 1, 'Selasa' => 2, 'Rabu' => 3, 'Kamis' => 4, 'Jumat' => 5, 'Sabtu' => 6, 'Minggu' => 7];
        return $this->outletTimes->sortBy(function ($item) use ($order) {
            return $order[$item->hari] ?? 99;
        })->values();
    }

    public function stokBahan(): HasMany
    {
        return $this->hasMany(StokBahan::class, 'outlet_id');
    }

    public function shiftKas(): HasMany
    {
        return $this->hasMany(KasShift::class, 'outlet_id');
    }

    public function stokShift(): HasMany
    {
        return $this->hasMany(StokShift::class, 'outlet_id');
    }

    public function pesanan(): HasMany
    {
        return $this->hasMany(Pesanan::class, 'outlet_id');
    }

    public function pembelian(): HasMany
    {
        return $this->hasMany(Pembelian::class, 'outlet_id');
    }

    public function biayaOperasional(): HasMany
    {
        return $this->hasMany(BiayaOperasional::class, 'outlet_id');
    }

    public function absensi(): HasMany
    {
        return $this->hasMany(Absensi::class, 'outlet_id');
    }

    public function jadwalKaryawan(): HasMany
    {
        return $this->hasMany(JadwalKaryawan::class, 'outlet_id');
    }

    public function aturanBonus(): HasMany
    {
        return $this->hasMany(AturanBonus::class, 'outlet_id');
    }

    public function penggajianDetail(): HasMany
    {
        return $this->hasMany(PenggajianDetail::class, 'outlet_id');
    }
}
