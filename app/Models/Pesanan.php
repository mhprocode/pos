<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pesanan extends Model
{
    use HasFactory;

    protected $table = 'pesanan';
    protected $primaryKey = 'id';
    public $timestamps = false;

    const CREATED_AT = 'waktu';
    const UPDATED_AT = null;

    protected $fillable = [
        'outlet_id',
        'no_struk',
        'kunci_unik',
        'shift_id',
        'kasir_id',
        'waktu',
        'jenis_pesanan',
        'platform_online',
        'nama_pelanggan',
        'no_telepon_pelanggan',
        'member_id',
        'promo_kode',
        'catatan',
        'subtotal',
        'diskon',
        'diskon_persen',
        'diskon_alasan',
        'diskon_oleh',
        'diskon_disetujui_oleh',
        'diskon_disetujui_pada',
        'pajak_persen',
        'pajak',
        'total',
        'potongan_platform',
        'metode_bayar_id',
        'uang_diterima',
        'status',
        'dibayar_pada',
        'dibatalkan_pada',
        'alasan_batal',
        'dibatalkan_oleh',
    ];

    protected function casts(): array
    {
        return [
            'waktu' => 'datetime',
            'tanggal' => 'date',
            'subtotal' => 'decimal:2',
            'diskon' => 'decimal:2',
            'pajak_persen' => 'decimal:2',
            'pajak' => 'decimal:2',
            'total' => 'decimal:2',
            'potongan_platform' => 'decimal:2',
            'uang_diterima' => 'decimal:2',
            'kembalian' => 'decimal:2',
            'dibayar_pada' => 'datetime',
            'dibatalkan_pada' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PesananItem::class, 'pesanan_id');
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    public function kasir(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'kasir_id');
    }

    public function metodeBayar(): BelongsTo
    {
        return $this->belongsTo(MetodeBayar::class, 'metode_bayar_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    public function dibatalkanOleh(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'dibatalkan_oleh');
    }
}
