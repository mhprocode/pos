<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Member extends Model
{
    protected $table = 'member';
    public $timestamps = false;

    protected $fillable = ['nama', 'no_telepon', 'alamat', 'poin', 'aktif'];

    protected function casts(): array
    {
        return ['poin' => 'integer', 'aktif' => 'boolean'];
    }

    public function pesanan(): HasMany
    {
        return $this->hasMany(Pesanan::class, 'member_id');
    }
}
