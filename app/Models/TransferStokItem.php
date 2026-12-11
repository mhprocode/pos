<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris bahan dalam transfer antar outlet.
 *
 * `jumlah` disimpan dalam SATUAN RESEP (gram/ml), sama seperti `stok_bahan`
 * dan `mutasi_stok`. Formulir mengetik dalam satuan stok (kg, liter), jadi
 * konversi terjadi di boundary form, bukan di dalam tabel — kalau tidak,
 * transfer 20 kg akan terbaca sebagai 20 gram.
 */
class TransferStokItem extends Model
{
    use HasFactory;

    protected $table = 'transfer_stok_item';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'transfer_id',
        'bahan_id',
        'jumlah',
        'catatan',
    ];

    protected function casts(): array
    {
        return [
            'jumlah' => 'float',
        ];
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(TransferStok::class, 'transfer_id');
    }

    public function bahan(): BelongsTo
    {
        return $this->belongsTo(Bahan::class, 'bahan_id', 'id_bahan');
    }
}
