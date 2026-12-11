<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu sesi "outlet sudah dibuka".
 *
 * Disimpan di database, bukan di session cookie, supaya masa berlaku bisa
 * ditegakkan server-side dan owner bisa mencabut PIN tanpa menunggu sesi lain
 * berakhir.
 */
class KunciOutlet extends Model
{
    protected $table = 'kunci_outlet';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'pengguna_id',
        'outlet_id',
        'dibuka_pada',
        'kedaluwarsa_pada',
        'ip',
    ];

    protected function casts(): array
    {
        return [
            'dibuka_pada' => 'datetime',
            'kedaluwarsa_pada' => 'datetime',
        ];
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'pengguna_id');
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_id');
    }

    public function masihBerlaku(): bool
    {
        return $this->kedaluwarsa_pada !== null && $this->kedaluwarsa_pada->isFuture();
    }

    public function sisaMenit(): int
    {
        return max(0, (int) now()->diffInMinutes($this->kedaluwarsa_pada, false));
    }
}
