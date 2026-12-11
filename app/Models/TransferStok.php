<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Transfer bahan antar outlet.
 *
 * Tanpa tabel ini, memindahkan bahan dari outlet A ke B harus dicatat sebagai
 * pembelian di kedua outlet — dua transaksi palsu yang membuat HPP dan laba
 * rugi per outlet menyesatkan.
 */
class TransferStok extends Model
{
    use HasFactory;

    protected $table = 'transfer_stok';

    protected $primaryKey = 'id';

    const CREATED_AT = 'dibuat_pada';

    const UPDATED_AT = 'diubah_pada';

    protected $fillable = [
        'kode',
        'outlet_asal_id',
        'outlet_tujuan_id',
        'tanggal',
        'status',
        'catatan',
        'diminta_oleh',
        'diproses_oleh',
        'diproses_pada',
        'dibatalkan_oleh',
        'dibatalkan_pada',
        'alasan_batal',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'diproses_pada' => 'datetime',
            'dibatalkan_pada' => 'datetime',
        ];
    }

    public function outletAsal(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_asal_id');
    }

    public function outletTujuan(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_tujuan_id');
    }

    public function pemohon(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'diminta_oleh');
    }

    public function pemroses(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'diproses_oleh');
    }

    public function pembatal(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'dibatalkan_oleh');
    }

    public function item(): HasMany
    {
        return $this->hasMany(TransferStokItem::class, 'transfer_id');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function sudahDiproses(): bool
    {
        return $this->status === 'diproses';
    }

    /** Nomor urut harian per outlet asal, mengikuti gaya penomoran struk. */
    public static function kodeBerikutnya(int $outletId, string $tanggal): string
    {
        $prefix = 'TRF'.substr($tanggal, 2, 6);

        $terakhir = static::where('kode', 'like', $prefix.'%')
            ->orderByDesc('kode')
            ->value('kode');

        $urutan = $terakhir ? ((int) substr($terakhir, -3)) + 1 : 1;

        return $prefix.str_pad((string) $urutan, 3, '0', STR_PAD_LEFT);
    }
}
