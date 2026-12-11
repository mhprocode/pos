<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pembelian extends Model
{
    use HasFactory;

    protected $table = 'pembelian';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'outlet_id',
        'supplier_id',
        'tanggal',
        'nama_supplier',
        'no_faktur',
        'status',
        'total',
        'catatan',
        'dibuat_oleh',
        'diterima_pada',
        'diterima_oleh',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'total' => 'decimal:2',
            'diterima_pada' => 'datetime',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PembelianItem::class, 'pembelian_id');
    }

    public function dibuatOleh(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'dibuat_oleh');
    }

    /**
     * Siapa yang menerima barang. Tanpa ini, pembelian yang sudah menambah
     * stok tidak bisa ditelusuri ke orang yang memeriksanya.
     */
    public function diterimaOleh(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'diterima_oleh');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }
}
