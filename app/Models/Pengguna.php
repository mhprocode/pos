<?php

namespace App\Models;

use App\Support\Izin;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class Pengguna extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'pengguna';
    protected $primaryKey = 'id';
    public $timestamps = false;

    const CREATED_AT = 'dibuat_pada';
    const UPDATED_AT = null;

    protected $fillable = [
        'karyawan_id',
        'username',
        'password_hash',
        'peran',
        'outlet_id',
        'aktif',
        'wajib_ganti_password',
        'login_terakhir',
    ];

    protected $hidden = [
        'password_hash',
    ];

    protected function casts(): array
    {
        return [
            'aktif' => 'boolean',
            'wajib_ganti_password' => 'boolean',
            'login_terakhir' => 'datetime',
            'dibuat_pada' => 'datetime',
        ];
    }

    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    /** Nama tampilan pengguna: nama karyawan jika terhubung, atau username. */
    public function getNamaAttribute(): string
    {
        return $this->karyawan?->nama ?? $this->username;
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_id');
    }

    /** Transaksi yang dia tangani sebagai kasir (jejak uang per orang). */
    public function pesanan(): HasMany
    {
        return $this->hasMany(Pesanan::class, 'kasir_id');
    }

    /** Sesi laci kas yang dia buka. */
    public function kasShift(): HasMany
    {
        return $this->hasMany(KasShift::class, 'kasir_id');
    }

    /** Pembelian bahan yang dia buat. */
    public function pembelian(): HasMany
    {
        return $this->hasMany(Pembelian::class, 'dibuat_oleh');
    }

    /** Absensi yang dia input/koreksi secara manual. */
    public function absensiDiinput(): HasMany
    {
        return $this->hasMany(Absensi::class, 'diinput_oleh');
    }

    public function isOwner(): bool
    {
        return $this->peran === 'owner';
    }

    /**
     * Apakah pengguna ini boleh menjalankan aksi tertentu.
     *
     * Dipakai view untuk menyembunyikan tombol yang tidak akan berhasil
     * dijalankan. Ini semata tampilan — penolakan yang sesungguhnya terjadi di
     * App\Http\Middleware\CheckIzin.
     */
    public function boleh(string $namaRoute, string $method = 'POST'): bool
    {
        return Izin::boleh($namaRoute, $method, $this->peran);
    }

    /** Boleh membuka halaman / menjalankan ekspor. */
    public function bolehLihat(string $namaRoute): bool
    {
        return Izin::boleh($namaRoute, 'GET', $this->peran);
    }

    public function isAdmin(): bool
    {
        return $this->peran === 'admin';
    }

    public function isKasir(): bool
    {
        return $this->peran === 'kasir';
    }

    public function canAccessOutlet(?int $outletId): bool
    {
        if ($this->isOwner() || $this->isAdmin()) {
            return true;
        }
        return $this->outlet_id === $outletId;
    }
}
