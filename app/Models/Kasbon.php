<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Kasbon extends Model
{
    protected $table = 'kasbon';
    public $timestamps = false;

    protected $fillable = [
        'karyawan_id', 'tanggal', 'jumlah', 'keterangan', 'status', 'penggajian_id', 'dibuat_oleh',
    ];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jumlah' => 'decimal:2'];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }
}
