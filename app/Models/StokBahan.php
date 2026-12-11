<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StokBahan extends Model
{
    use HasFactory;

    protected $table = 'stok_bahan';
    public $timestamps = false;
    public $incrementing = false;

    /*
     * Tabel ini berprimary key gabungan (outlet_id, bahan_id) dan Eloquent
     * TIDAK mendukung primary key array: `$model->save()` pada instance yang
     * belum ada akan membaca `$this->{$this->getKeyName()}[...]` dari array —
     * meledak "Cannot access offset of type array on array" (persis yang
     * terjadi saat menyimpan stok minimum). Jadi key-nya tetap satu kolom
     * (bahan_id) dan setiap penulisan WAJIB lewat where(outlet_id) eksplisit.
     */
    protected $primaryKey = 'bahan_id';
    protected $keyType = 'int';

    protected $fillable = [
        'outlet_id',
        'bahan_id',
        'jumlah',
        'stok_minimum',
    ];

    /**
     * Menolak penulisan lewat save() — dengan sengaja.
     *
     * Karena primary key-nya hanya satu kolom, Eloquent akan menyusun UPDATE
     * dari bahan_id saja dan savoryetkan kolom ke SEMUA outlet untuk bahan itu.
     * Yang benar: StokBahan::where('outlet_id', …)->where('bahan_id', …)
     *             ->update([...]) atau create().
     *
     * Melempar exception jauh lebih baik daripada diam-diam menulis ke baris
     * yang salah: tanpa ini, "setel minimum outlet 1" ikut mengubah semua outlet.
     */
    protected function performUpdate(\Illuminate\Database\Eloquent\Builder $query): bool
    {
        throw new \LogicException(
            'StokBahan tidak boleh disimpan lewat save() karena primary key-nya gabungan '
            . '(outlet_id, bahan_id). Gunakan update() dengan kedua kolom, atau create().'
        );
    }

    protected function casts(): array
    {
        return [
            'jumlah' => 'decimal:3',
            'stok_minimum' => 'decimal:3',
            'diubah_pada' => 'datetime',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'outlet_id');
    }

    public function bahan(): BelongsTo
    {
        return $this->belongsTo(Bahan::class, 'bahan_id', 'id_bahan');
    }

    /**
     * Saldo minimum efektif baris ini: nilai khusus outlet bila diisi,
     * kalau tidak jatuh ke bawaan bahan. Dipakai kartu status stok supaya
     * satu bahan tidak dianggap "kurang" di outlet yang punya minimum lain.
     */
    public function stokMinimumEfektif(): float
    {
        return (float) ($this->stok_minimum ?? $this->bahan?->stok_minimum_bawaan ?? 0);
    }
}
