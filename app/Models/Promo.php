<?php

namespace App\Models;

use App\Support\TanggalBisnis;
use Illuminate\Database\Eloquent\Model;

class Promo extends Model
{
    protected $table = 'promo';

    public $timestamps = false;

    protected $fillable = [
        'kode', 'nama', 'tipe', 'nilai', 'min_belanja', 'maks_diskon',
        'berlaku_mulai', 'berlaku_sampai', 'aktif',
    ];

    protected function casts(): array
    {
        return [
            'nilai' => 'decimal:2', 'min_belanja' => 'decimal:2',
            'maks_diskon' => 'decimal:2',
            'berlaku_mulai' => 'date', 'berlaku_sampai' => 'date',
            'aktif' => 'boolean',
        ];
    }

    public function berlakuPada(?string $tanggal = null): bool
    {
        if (! $this->aktif) {
            return false;
        }
        $tgl = $tanggal ?: TanggalBisnis::tanggal();
        if ($this->berlaku_mulai && $tgl < $this->berlaku_mulai->toDateString()) {
            return false;
        }
        if ($this->berlaku_sampai && $tgl > $this->berlaku_sampai->toDateString()) {
            return false;
        }

        return true;
    }

    /** Hitung nominal diskon promo dari subtotal (sebelum digabung diskon manual). */
    public function hitungDiskon(float $subtotal): float
    {
        if ($subtotal < (float) $this->min_belanja) {
            return 0;
        }
        $diskon = $this->tipe === 'persen'
            ? round($subtotal * (float) $this->nilai / 100, 0)
            : (float) $this->nilai;
        if ($this->maks_diskon !== null) {
            $diskon = min($diskon, (float) $this->maks_diskon);
        }

        return min(max(0, $subtotal), max(0, $diskon));
    }
}
