<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GaleriLanding extends Model
{
    protected $table = 'galeri_landing';

    protected $primaryKey = 'id';

    public const CREATED_AT = 'dibuat_pada';

    public const UPDATED_AT = 'diubah_pada';

    protected $fillable = [
        'judul',
        'kategori',
        'foto',
        'crop',
        'urutan',
        'aktif',
    ];

    protected function casts(): array
    {
        return [
            'crop' => 'boolean',
            'urutan' => 'integer',
            'aktif' => 'boolean',
            'dibuat_pada' => 'datetime',
            'diubah_pada' => 'datetime',
        ];
    }

    /** URL publik gambar: dukung aset bawaan `brand/` dan unggahan di `storage/`. */
    public function getFotoUrlAttribute(): string
    {
        if (str_starts_with($this->foto, 'brand/')) {
            return asset($this->foto);
        }

        return asset('storage/'.$this->foto);
    }
}
