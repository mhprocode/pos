<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OutletTime extends Model
{
    use HasFactory;

    protected $table = 'outlet_time';
    protected $primaryKey = 'id_outlet_time';
    public $timestamps = false;

    protected $fillable = [
        'id_outlet',
        'hari',
        'waktu_buka',
        'waktu_tutup',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => 'boolean',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'id_outlet');
    }

    public function getJamBukaFormattedAttribute(): string
    {
        return $this->waktu_buka ? substr($this->waktu_buka, 0, 5) : '00:00';
    }

    public function getJamTutupFormattedAttribute(): string
    {
        return $this->waktu_tutup ? substr($this->waktu_tutup, 0, 5) : '00:00';
    }
}
