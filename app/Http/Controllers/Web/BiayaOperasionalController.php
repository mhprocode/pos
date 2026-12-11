<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BiayaOperasional;
use App\Models\Outlet;
use App\Support\Angka;
use App\Support\ServerTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BiayaOperasionalController extends Controller
{
    /** Kategori default. Bisa ditambah dari Pengaturan nanti. */
    public const KATEGORI = [
        'Sewa Tempat',
        'Listrik & Air',
        'Gas LPG',
        'Es Batu & Plastik',
        'Kebersihan & Keamanan',
        'Transportasi & Logistik',
        'Lain-lain',
    ];

    public function index(Request $request)
    {
        $outlets = Outlet::where('aktif', true)->orderBy('nama')->get();
        $bulan = (string) $request->query('bulan', now()->format('Y-m'));
        $kategoriList = self::KATEGORI;

        // Analisis per kategori untuk bulan yang dipilih. Halaman ini memakai
        // tabel server-side (isi tabel datang dari /biaya/data), jadi angka di
        // kartu ini harus dihitung terpisah — itulah alasan ia tidak ikut di
        // payload DataTables.
        $kategoriBreakdown = DB::table('biaya_operasional')
            ->whereRaw('tanggal >= ? AND tanggal < ?', [$bulan.'-01', date('Y-m-d', strtotime($bulan.'-01 +1 month'))])
            ->selectRaw('kategori, COUNT(*) as frekuensi, SUM(jumlah) as total')
            ->groupBy('kategori')
            ->orderByDesc('total')
            ->get();
        $totalAnalisis = (float) $kategoriBreakdown->sum('total');

        return view('keuangan.biaya', compact('outlets', 'bulan', 'kategoriBreakdown', 'totalAnalisis', 'kategoriList'));
    }

    /** Sumber data biaya operasional — server-side. */
    public function data(Request $request)
    {
        return ServerTable::respond($request, function () use ($request) {
            $bulan = (string) $request->input('bulan', now()->format('Y-m'));

            $q = DB::table('biaya_operasional as b')
                ->leftJoin('outlet as o', 'o.id', '=', 'b.outlet_id')
                ->leftJoin('pengguna as u', 'u.id', '=', 'b.dibuat_oleh')
                ->select([
                    'b.id', 'b.tanggal', 'b.kategori', 'b.jumlah', 'b.keterangan', 'b.outlet_id',
                    'o.nama as outlet_nama', 'u.username as dibuat_oleh',
                ])
                ->whereRaw("DATE_FORMAT(b.tanggal, '%Y-%m') = ?", [$bulan]);

            if ($request->filled('outlet_id')) {
                $q->where('b.outlet_id', (int) $request->input('outlet_id'));
            }
            if ($request->filled('kategori')) {
                $q->where('b.kategori', (string) $request->input('kategori'));
            }

            return ServerTable::query(
                $request,
                $q,
                searchColumns: ['b.keterangan', 'b.kategori', 'o.nama'],
                orderColumns: [0 => 'b.tanggal', 1 => 'b.kategori', 2 => 'b.jumlah'],
                countersResolver: function (Builder $query) use ($bulan) {
                    $a = ServerTable::agregat(clone $query, "
                            COUNT(*) AS jumlah,
                            COALESCE(SUM(b.jumlah), 0) AS total,
                            COUNT(DISTINCT b.kategori) AS kategori,
                            COALESCE(MAX(b.jumlah), 0) AS terbesar
                        ");

                    // Omset bulan yang sama, untuk melihat rasio biaya : omset.
                    // Tanpa pembanding ini, total biaya tidak berarti apa-apa —
                    // Rp 2 juta itu murah atau mahal tergantung gyro omset.
                    $omset = DB::table('pesanan')
                        ->where('status', 'dibayar')
                        ->whereRaw("DATE_FORMAT(tanggal, '%Y-%m') = ?", [$bulan])
                        ->sum('total');

                    $total = (float) $a->total;

                    return [
                        'jumlah' => (int) $a->jumlah,
                        'total' => $total,
                        'kategori' => (int) $a->kategori,
                        'terbesar' => (float) $a->terbesar,
                        'omset' => (float) $omset,
                        'rasio' => (float) $omset > 0 ? round($total / (float) $omset * 100, 1) : 0.0,
                        'laba' => (float) $omset - $total,
                        'bulan' => $bulan,
                    ];
                },
                keyColumn: 'b.id',
                mapRow: fn ($rows) => $rows->map(fn ($r) => [
                    'tanggal' => '<span class="pos-cell-title nowrap">' . e(Angka::tanggal($r->tanggal)) . '</span>'
                        . '<div class="pos-cell-sub">' . e($r->dibuat_oleh ?: '-') . '</div>',
                    'kategori' => '<span class="pos-badge pos-badge-neutral">' . e($r->kategori) . '</span>',
                    'keterangan' => '<span class="text-xs">' . e($r->keterangan ?: '-') . '</span>',
                    'outlet' => '<span class="nowrap">' . e($r->outlet_nama ?: '-') . '</span>',
                    'jumlah' => '<span class="pos-cell-money text-[var(--negative-700)]">' . e(Angka::rupiah($r->jumlah)) . '</span>',
                    'aksi' => '<div class="pos-row-actions">'
                        // Tombol edit mengisi modal yang sama dengan "Catat Biaya"
                        // lewat peta data-row-action, jadi tidak ada dua form.
                        . '<button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" data-edit-biaya=\'' . json_encode([
                            'id' => (int) $r->id,
                            'tanggal' => $r->tanggal,
                            'kategori' => $r->kategori,
                            'jumlah' => (float) $r->jumlah,
                            'outlet_id' => (int) $r->outlet_id,
                            'keterangan' => $r->keterangan,
                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . '\' title="Edit catatan biaya">'
                        . '<i class="fa-solid fa-pen" aria-hidden="true"></i></button>'
                        . '<form method="POST" action="' . route('web.biaya.destroy', $r->id) . '" class="m-0" data-confirm-delete="biaya ' . e($r->kategori) . '">'
                        . csrf_field() . method_field('DELETE')
                        . '<button type="submit" class="pos-btn pos-btn-secondary pos-btn-sm"'
                        . ' data-confirm-delete="biaya ' . e($r->kategori) . ' tanggal ' . e(Angka::tanggal($r->tanggal)) . '"'
                        . ' title="Hapus catatan biaya"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>'
                        . '</form></div>',
                ])->all(),
            );
        });
    }

    public function store(Request $request)
    {
        if ($request->has('jumlah')) {
            $request->merge(['jumlah' => $this->cleanNumber($request->jumlah)]);
        }

        $validated = $request->validate([
            'outlet_id' => 'required|exists:outlet,id',
            'tanggal' => 'required|date',
            'kategori' => 'required|string|max:50',
            'jumlah' => 'required|numeric|min:1',
            'keterangan' => 'nullable|string|max:255',
        ]);

        $validated['dibuat_oleh'] = auth()->id();

        BiayaOperasional::create($validated);

        return redirect()->route('web.biaya.index', [
            'outlet_id' => $validated['outlet_id'],
            'bulan' => date('Y-m', strtotime($validated['tanggal'])),
        ])->with('sukses', 'Biaya operasional berhasil dicatat.');
    }

    public function update(Request $request, $id)
    {
        $biaya = BiayaOperasional::findOrFail($id);

        if ($request->has('jumlah')) {
            $request->merge(['jumlah' => $this->cleanNumber($request->jumlah)]);
        }

        $validated = $request->validate([
            'outlet_id' => 'required|exists:outlet,id',
            'tanggal' => 'required|date',
            'kategori' => 'required|string|max:50',
            'jumlah' => 'required|numeric|min:1',
            'keterangan' => 'nullable|string|max:255',
        ]);

        $biaya->update($validated);

        return redirect()->route('web.biaya.index', [
            'outlet_id' => $validated['outlet_id'],
            'bulan' => date('Y-m', strtotime($validated['tanggal'])),
        ])->with('sukses', 'Catatan biaya operasional berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $biaya = BiayaOperasional::findOrFail($id);
        $biaya->delete();

        return back()->with('sukses', 'Biaya operasional berhasil dihapus.');
    }
}
