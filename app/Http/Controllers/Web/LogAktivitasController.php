<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Outlet;
use App\Models\Pengguna;
use App\Support\Angka;
use App\Support\ServerTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pembaca jejak audit.
 *
 * Jejak audit yang hanya bisa ditulis tapi tidak bisa dibaca tidak berguna:
 * saat ada sengketa, pertanyaannya "siapa yang mengubah ini" dan jawabannya
 * harus bisa dicari, bukan dengan menelusuri log server.
 *
 * Halaman ini sengaja hanya bisa dibuka owner (lihat App\Support\Izin) —
 * isinya memuat siapa mengubah nominal gaji dan harga beli bahan.
 */
class LogAktivitasController extends Controller
{
    /** Label aksi supaya tabel tidak menampilkan nama teknis mentah. */
    public const AKSI = [
        'pesanan.batal' => 'Pembatalan Pesanan',
        'diskon.pemberian' => 'Pemberian Diskon',
        'stok.koreksi' => 'Koreksi Stok',
        'stok.rusak' => 'Bahan Rusak',
        'stok.transfer' => 'Transfer Stok',
        'stok.transfer.batal' => 'Transfer Dibatalkan',
        'pembelian.terima' => 'Penerimaan Pembelian',
        'stok-shift.tutup' => 'Penutupan Stok Shift',
        'kas-shift.tutup' => 'Penutupan Kas Laci',
        'penggajian.finalisasi' => 'Finalisasi Penggajian',
        'penggajian.penyesuaian' => 'Penyesuaian Slip Gaji',
        'pengaturan.sistem' => 'Pengaturan Sistem',
        'pengaturan.outlet' => 'Perubahan Outlet',
        'pengaturan.pengguna' => 'Perubahan Pengguna',
    ];

    public function index(Request $request)
    {
        $outlets = Outlet::orderBy('nama')->get(['id', 'nama']);
        $penggunaList = Pengguna::orderBy('username')->get(['id', 'username', 'peran']);

        $aksiList = DB::table('log_aktivitas')
            ->whereNotNull('aksi')
            ->distinct()
            ->orderBy('aksi')
            ->pluck('aksi');

        return view('log.index', compact('outlets', 'penggunaList', 'aksiList'));
    }

    /** Sumber data tabel jejak audit — server-side. */
    public function data(Request $request)
    {
        return ServerTable::respond($request, function () use ($request) {
            $q = DB::table('log_aktivitas as l')
                ->leftJoin('pengguna as u', 'u.id', '=', 'l.pengguna_id')
                ->select([
                    'l.id', 'l.pengguna_id', 'l.aksi', 'l.tabel', 'l.referensi_id',
                    'l.keterangan', 'l.dibuat_pada', 'l.ip',
                    'u.username as pengguna_username', 'u.peran as pengguna_peran',
                ]);

            // Setiap filter dicocokkan terhadap daftar yang diizinkan. Nilai
            // `aksi` datang dari peramban dan dipakai sebagai WHERE, jadi
            // tidak boleh lolos mentah ke kueri.
            if ($request->filled('aksi')) {
                $aksi = (string) $request->input('aksi');
                $q->where('l.aksi', DB::table('log_aktivitas')->select('aksi')->distinct()->where('aksi', $aksi)->value('aksi') ?? '__tidak_ada__');
            }
            if ($request->filled('pengguna_id')) {
                $q->where('l.pengguna_id', (int) $request->input('pengguna_id'));
            }
            if ($request->filled('tabel')) {
                $q->where('l.tabel', (string) $request->input('tabel'));
            }
            if ($request->filled('dari')) {
                $q->whereDate('l.dibuat_pada', '>=', (string) $request->input('dari'));
            }
            if ($request->filled('sampai')) {
                $q->whereDate('l.dibuat_pada', '<=', (string) $request->input('sampai'));
            }

            return ServerTable::query(
                $request,
                $q,
                searchColumns: ['l.keterangan', 'l.aksi', 'l.tabel', 'u.username', 'l.referensi_id'],
                orderColumns: [
                    0 => 'l.dibuat_pada',
                    1 => 'u.username',
                    2 => 'l.aksi',
                    3 => 'l.tabel',
                ],
                countersResolver: function (Builder $query) {
                    $agregat = ServerTable::agregat(clone $query, '
                        COUNT(*) AS total,
                        COUNT(DISTINCT l.pengguna_id) AS pelaku,
                        COUNT(DISTINCT l.aksi) AS jenis_aksi,
                        COUNT(DISTINCT DATE(l.dibuat_pada)) AS hari
                    ');

                    // Hari terakhir yang punya aktivitas — jawaban cepat untuk
                    // "sudah tidak ada yang diubah selama X hari".
                    $terakhir = ServerTable::agregat(clone $query, 'MAX(l.dibuat_pada) AS terakhir');

                    return [
                        'total' => (int) $agregat->total,
                        'pelaku' => (int) $agregat->pelaku,
                        'jenis_aksi' => (int) $agregat->jenis_aksi,
                        'hari' => (int) $agregat->hari,
                        'terakhir' => $terakhir->terakhir,
                    ];
                },
                keyColumn: 'l.id',
                mapRow: fn ($rows) => $rows->map(fn ($r) => [
                    'waktu' => '<span class="pos-cell-title nowrap">'.e(Angka::tanggalWaktu($r->dibuat_pada)).'</span>'
                        .'<div class="pos-cell-sub">'.e(Angka::jam($r->dibuat_pada)).'</div>',
                    'pelaku' => '<span class="pos-cell-title">'.e($r->pengguna_username ?: 'Sistem').'</span>'
                        .'<div class="pos-cell-sub">'.e(ucfirst((string) $r->pengguna_peran)).'</div>',
                    'aksi' => '<span class="pos-badge pos-badge-neutral">'
                        .e(self::labelAksi($r->aksi)).'</span>',
                    'target' => '<span class="pos-cell-title">'.e($r->tabel ?: '-').'</span>'
                        .($r->referensi_id
                            ? '<div class="pos-cell-sub">#'.e($r->referensi_id).'</div>'
                            : ''),
                    'keterangan' => '<span class="text-xs">'.e($r->keterangan ?: '-').'</span>'
                        .($r->ip ? '<div class="pos-cell-sub">'.e($r->ip).'</div>' : ''),
                ])->all(),
            );
        });
    }

    /**
     * Satu baris jejak dalam bentuk yang enak dibaca — dipakai panel detail di
     * halaman struk pesanan, supaya "kenapa diskon ini muncul" bisa dijawab
     * tanpa berpindah halaman.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function untukReferensi(string $tabel, int|string $referensiId, int $limit = 20): array
    {
        return DB::table('log_aktivitas as l')
            ->leftJoin('pengguna as u', 'u.id', '=', 'l.pengguna_id')
            ->where('l.tabel', $tabel)
            ->where('l.referensi_id', (string) $referensiId)
            ->orderByDesc('l.dibuat_pada')
            ->orderByDesc('l.id')
            ->limit($limit)
            ->get(['l.aksi', 'l.keterangan', 'l.dibuat_pada', 'u.username'])
            ->map(fn ($r) => [
                'aksi' => self::labelAksi($r->aksi),
                'keterangan' => $r->keterangan,
                'waktu' => Angka::tanggalWaktu($r->dibuat_pada),
                'oleh' => $r->username ?: 'Sistem',
            ])
            ->all();
    }

    /** Nama aksi yang bisa dibaca manusia, atau nama mentahnya kalau baru. */
    public static function labelAksi(?string $aksi): string
    {
        return $aksi === null ? '-' : (self::AKSI[$aksi] ?? $aksi);
    }
}
