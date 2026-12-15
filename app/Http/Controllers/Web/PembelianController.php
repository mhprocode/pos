<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Bahan;
use App\Models\Outlet;
use App\Models\Pembelian;
use App\Models\PembelianItem;
use App\Models\Supplier;
use App\Services\DatabaseProcedureService;
use App\Support\Angka;
use App\Support\ServerTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PembelianController extends Controller
{
    protected DatabaseProcedureService $dbProc;

    public function __construct(DatabaseProcedureService $dbProc)
    {
        $this->dbProc = $dbProc;
    }

    public function index(Request $request)
    {
        $outlets = Outlet::where('aktif', true)->orderBy('nama')->get();

        return view('pembelian.index', compact('outlets'));
    }

    /** Sumber data daftar pembelian — server-side. */
    public function data(Request $request)
    {
        return ServerTable::respond($request, function () use ($request) {
            $q = DB::table('pembelian as p')
                ->leftJoin('outlet as o', 'o.id', '=', 'p.outlet_id')
                ->select([
                    'p.id', 'p.tanggal', 'p.nama_supplier', 'p.no_faktur', 'p.status',
                    'p.total', 'p.catatan', 'p.outlet_id', 'p.diterima_pada',
                    'o.nama as outlet_nama',
                    DB::raw('(SELECT COUNT(*) FROM pembelian_item i WHERE i.pembelian_id = p.id) as jumlah_item'),
                ]);

            if ($request->filled('outlet_id')) {
                $q->where('p.outlet_id', (int) $request->input('outlet_id'));
            }
            if ($request->filled('status') && in_array($request->input('status'), ['draft', 'diterima', 'batal'], true)) {
                $q->where('p.status', $request->input('status'));
            }
            if ($request->filled('dari')) {
                $q->whereDate('p.tanggal', '>=', $request->input('dari'));
            }
            if ($request->filled('sampai')) {
                $q->whereDate('p.tanggal', '<=', $request->input('sampai'));
            }

            return ServerTable::query(
                $request,
                $q,
                searchColumns: ['p.nama_supplier', 'p.no_faktur', 'o.nama', 'p.catatan'],
                orderColumns: [
                    0 => 'p.tanggal',
                    1 => 'p.nama_supplier',
                    4 => 'p.total',
                ],
                countersResolver: function (Builder $query) {
                    $a = ServerTable::agregat(clone $query, "
                            COUNT(*) AS jumlah,
                            COALESCE(SUM(p.total), 0) AS total,
                            SUM(CASE WHEN p.status = 'diterima' THEN 1 ELSE 0 END) AS diterima,
                            SUM(CASE WHEN p.status = 'draft' THEN 1 ELSE 0 END) AS draft,
                            COALESCE(SUM(CASE WHEN p.status = 'diterima' THEN p.total ELSE 0 END), 0) AS total_diterima
                        ");

                    return [
                        'jumlah' => (int) $a->jumlah,
                        'total' => (float) $a->total,
                        'diterima' => (int) $a->diterima,
                        'draft' => (int) $a->draft,
                        'total_diterima' => (float) $a->total_diterima,
                    ];
                },
                keyColumn: 'p.id',
                mapRow: fn ($rows) => $rows->map(fn ($r) => [
                    'tanggal' => '<span class="pos-cell-title nowrap">'.e(Angka::tanggal($r->tanggal)).'</span>'
                        .'<div class="pos-cell-sub">'.e($r->no_faktur ?: 'Tanpa faktur').'</div>',
                    'supplier' => '<span class="pos-cell-title">'.e($r->nama_supplier ?: '-').'</span>'
                        .'<div class="pos-cell-sub">'.e(Angka::angka($r->jumlah_item)).' jenis bahan</div>',
                    'outlet' => '<span class="nowrap">'.e($r->outlet_nama ?: '-').'</span>',
                    'total' => '<span class="pos-cell-money">'.e(Angka::rupiah($r->total)).'</span>',
                    'status' => '<span class="pos-badge pos-badge-'.match ($r->status) {
                        'diterima' => 'positive',
                        'draft' => 'caution',
                        default => 'negative',
                    }.'"><i class="pos-badge-dot" aria-hidden="true"></i>'
                        .e(match ($r->status) {
                            'diterima' => 'Diterima',
                            'draft' => 'Draf',
                            'batal' => 'Dibatalkan',
                            default => ucfirst((string) $r->status),
                        }).'</span>',
                    'aksi' => '<div class="pos-row-actions">'
                        .'<a class="pos-btn pos-btn-secondary pos-btn-sm" href="'.route('web.pembelian.show', $r->id).'">'
                        .'<i class="fa-solid fa-eye" aria-hidden="true"></i> Detail</a>'
                        .($r->status === 'draft'
                            ? '<a class="pos-btn pos-btn-secondary pos-btn-sm" href="'.route('web.pembelian.edit', $r->id).'" title="Ubah draft">'
                                .'<i class="fa-solid fa-pen" aria-hidden="true"></i> Ubah</a>'
                            : '')
                        .'</div>',
                ])->all(),
            );
        });
    }

    public function create()
    {
        $outlets = Outlet::where('aktif', true)->orderBy('nama')->get();
        $bahanList = Bahan::where('aktif', true)->orderBy('nama_bahan')->get();
        $suppliers = Supplier::where('aktif', true)->orderBy('nama')->get();

        return view('pembelian.create', compact('outlets', 'bahanList', 'suppliers'));
    }

    public function store(Request $request)
    {
        $validated = $this->validasi($request);
        $supplierId = $this->sinkronSupplier($validated);

        $user = auth()->user();

        DB::transaction(function () use ($validated, $supplierId, $user) {
            $pembelian = Pembelian::create([
                'outlet_id' => $validated['outlet_id'],
                'supplier_id' => $supplierId,
                'tanggal' => $validated['tanggal'],
                'nama_supplier' => $validated['nama_supplier'] ?? null,
                'no_faktur' => $validated['no_faktur'] ?? null,
                'catatan' => $validated['catatan'] ?? null,
                'status' => 'draft',
                'total' => 0,
                'dibuat_oleh' => $user->id,
            ]);

            $total = 0;
            foreach ($validated['items'] as $item) {
                $subtotal = round($item['jumlah'] * $item['harga_satuan'], 2);
                $total += $subtotal;

                PembelianItem::create([
                    'pembelian_id' => $pembelian->id,
                    'bahan_id' => $item['bahan_id'],
                    'jumlah' => $item['jumlah'],
                    'harga_satuan' => $item['harga_satuan'],
                ]);
            }

            $pembelian->total = $total;
            $pembelian->save();
        });

        return redirect()->route('web.pembelian.index')->with('sukses', 'Draft pembelian berhasil dibuat.');
    }

    public function show($id)
    {
        $pembelian = Pembelian::with(['outlet', 'items.bahan', 'dibuatOleh', 'diterimaOleh'])->findOrFail($id);

        return view('pembelian.show', compact('pembelian'));
    }

    /**
     * Ubah draft pembelian.
     *
     * Sebelumnya satu salah ketik jumlah atau harga berarti draft harus
     * dihapus lalu dibuat ulang — nomor faktur dan tanggalnya ikut hilang.
     */
    public function edit($id)
    {
        $pembelian = Pembelian::with('items.bahan')->findOrFail($id);

        if ($pembelian->status !== 'draft') {
            return redirect()->route('web.pembelian.show', $pembelian->id)
                ->with('error', 'Pembelian yang sudah diterima tidak bisa diubah karena stoknya sudah masuk.');
        }

        $outlets = Outlet::where('aktif', true)->orderBy('nama')->get();

        // Bahan yang sudah dinonaktifkan tetap ikut kalau draft ini memakainya.
        // Tanpa itu, baris lama muncul sebagai pilihan kosong dan angkanya tidak
        // bisa diperbaiki — padahal inilah satu-satunya tempat memperbaikinya.
        $bahanList = Bahan::where(function ($q) use ($pembelian) {
            $q->where('aktif', true)
                ->orWhereIn('id_bahan', $pembelian->items->pluck('bahan_id')->all());
        })
            ->orderBy('nama_bahan')
            ->get();
        $suppliers = Supplier::where('aktif', true)->orderBy('nama')->get();

        return view('pembelian.create', compact('outlets', 'bahanList', 'pembelian', 'suppliers'));
    }

    public function update(Request $request, $id)
    {
        $pembelian = Pembelian::findOrFail($id);

        if ($pembelian->status !== 'draft') {
            return back()->with('error', 'Pembelian yang sudah diterima tidak bisa diubah — stoknya sudah bertambah.')->withInput();
        }

        $validated = $this->validasi($request);
        $supplierId = $this->sinkronSupplier($validated);

        DB::transaction(function () use ($pembelian, $validated, $supplierId) {
            $pembelian->update([
                'outlet_id' => $validated['outlet_id'],
                'supplier_id' => $supplierId,
                'tanggal' => $validated['tanggal'],
                'nama_supplier' => $validated['nama_supplier'] ?? null,
                'no_faktur' => $validated['no_faktur'] ?? null,
                'catatan' => $validated['catatan'] ?? null,
            ]);

            // Baris diganti utuh: draft tidak punya turunan lain, jadi cara ini
            // memastikan tidak ada baris lama yang tertinggal saat bahan dihapus
            // dari daftar. Total dihitung ulang dari daftar yang baru.
            PembelianItem::where('pembelian_id', $pembelian->id)->delete();

            $total = 0;
            foreach ($validated['items'] as $item) {
                $total += round($item['jumlah'] * $item['harga_satuan'], 2);
                PembelianItem::create([
                    'pembelian_id' => $pembelian->id,
                    'bahan_id' => $item['bahan_id'],
                    'jumlah' => $item['jumlah'],
                    'harga_satuan' => $item['harga_satuan'],
                ]);
            }

            $pembelian->total = $total;
            $pembelian->save();
        });

        return redirect()->route('web.pembelian.show', $pembelian->id)
            ->with('sukses', 'Draft pembelian berhasil diperbarui.');
    }

    /** Aturan validasi pembelian draft — dipakai store dan update. */
    private function validasi(Request $request): array
    {
        $items = $request->input('items');
        if (is_array($items)) {
            foreach ($items as $i => $item) {
                if (! is_array($item)) {
                    continue;
                }
                if (array_key_exists('jumlah', $item)) {
                    $items[$i]['jumlah'] = $this->cleanDecimal($item['jumlah']);
                }
                if (array_key_exists('harga_satuan', $item)) {
                    $items[$i]['harga_satuan'] = $this->cleanNumber($item['harga_satuan']);
                }
            }
            $request->merge(['items' => $items]);
        }

        return $request->validate([
            'outlet_id' => 'required|exists:outlet,id',
            'supplier_id' => 'nullable|exists:supplier,id',
            'tanggal' => 'required|date',
            'nama_supplier' => 'nullable|string|max:100',
            'no_faktur' => 'nullable|string|max:50',
            'catatan' => 'nullable|string|max:255',
            'items' => 'required|array|min:1',
            'items.*.bahan_id' => 'required|exists:bahan,id_bahan',
            'items.*.jumlah' => 'required|numeric|min:0.001',
            'items.*.harga_satuan' => 'required|numeric|min:0',
        ]);
    }

    /**
     * Sinkron supplier: pilih dari master bila supplier_id dikirim,
     * atau buat master baru bila nama baru diketik. Kembalikan id-nya.
     */
    private function sinkronSupplier(array &$validated): ?int
    {
        if (! empty($validated['supplier_id'])) {
            $sup = Supplier::find($validated['supplier_id']);
            if ($sup) {
                $validated['nama_supplier'] = $sup->nama;

                return $sup->id;
            }
        }
        $nama = trim((string) ($validated['nama_supplier'] ?? ''));
        if ($nama === '') {
            return null;
        }
        $sup = Supplier::firstOrCreate(['nama' => $nama], ['aktif' => true]);
        $validated['nama_supplier'] = $sup->nama;

        return $sup->id;
    }

    public function terima($id)
    {
        $user = auth()->user();
        $pembelian = Pembelian::findOrFail($id);

        if ($pembelian->status !== 'draft') {
            return back()->with('error', 'Pembelian sudah pernah diterima atau bukan berstatus draft.');
        }

        try {
            DB::statement('CALL sp_terima_pembelian(?, ?)', [$pembelian->id, $user->id]);

            return redirect()->route('web.pembelian.show', $pembelian->id)
                ->with('sukses', 'Pembelian berhasil diterima! Stok bahan telah bertambah secara otomatis.');
        } catch (\Exception $e) {
            return back()->with('error', $this->dbProc->mapErrorMessage($e));
        }
    }

    public function destroy($id)
    {
        $pembelian = Pembelian::findOrFail($id);

        if ($pembelian->status !== 'draft') {
            return back()->with('error', 'Hanya pembelian berstatus draft yang dapat dihapus.');
        }

        $pembelian->delete();

        return redirect()->route('web.pembelian.index')->with('sukses', 'Draft pembelian berhasil dihapus.');
    }
}
