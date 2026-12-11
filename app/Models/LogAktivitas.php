<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LogAktivitas extends Model
{
    use HasFactory;

    protected $table = 'log_aktivitas';
    protected $primaryKey = 'id';
    public $timestamps = false;

    const CREATED_AT = 'dibuat_pada';
    const UPDATED_AT = null;

    protected $fillable = [
        'pengguna_id',
        'aksi',
        'tabel',
        'referensi_id',
        'keterangan',
    ];

    protected function casts(): array
    {
        return [
            'dibuat_pada' => 'datetime',
        ];
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'pengguna_id');
    }

    public static function rekam(?int $penggunaId, string $aksi, ?string $tabel = null, ?string $refId = null, ?string $keterangan = null): self
    {
        return self::create([
            'pengguna_id' => $penggunaId,
            'aksi' => $aksi,
            'tabel' => $tabel,
            'referensi_id' => $refId,
            'keterangan' => $keterangan,
        ]);
    }
}
