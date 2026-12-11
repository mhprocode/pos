<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MetodeBayar extends Model
{
    use HasFactory;

    protected $table = 'metode_bayar';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'nama',
        'jenis',
        'aktif',
    ];

    protected function casts(): array
    {
        return [
            'aktif' => 'boolean',
        ];
    }

    /** Pesanan yang dibayar dengan metode ini — dasar rekap per metode. */
    public function pesanan(): HasMany
    {
        return $this->hasMany(Pesanan::class, 'metode_bayar_id');
    }

    public function scopeTunai($query)
    {
        return $query->where('jenis', 'tunai');
    }
}
