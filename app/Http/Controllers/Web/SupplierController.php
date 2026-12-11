<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Support\Angka;
use App\Support\ServerTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupplierController extends Controller
{
    public function index()
    {
        return view('supplier.index');
    }

    public function data(Request $request)
    {
        return ServerTable::respond($request, function () use ($request) {
            $q = DB::table('supplier')->select(['id', 'nama', 'kontak', 'alamat', 'aktif']);

            if ($request->filled('status')) {
                $q->where('aktif', $request->input('status') === 'aktif');
            }

            return ServerTable::query(
                $request,
                $q,
                searchColumns: ['nama', 'kontak', 'alamat'],
                orderColumns: [0 => 'nama', 1 => 'kontak'],
                countersResolver: function (Builder $query) {
                    $a = ServerTable::agregat(clone $query, 'COUNT(*) AS total, SUM(aktif = 1) AS aktif');
                    return ['total' => (int) $a->total, 'aktif' => (int) $a->aktif];
                },
                keyColumn: 'id',
                mapRow: fn ($rows) => $rows->map(fn ($r) => [
                    'nama' => '<span class="pos-cell-title">' . e($r->nama) . '</span>'
                        . '<div class="pos-cell-sub">' . e($r->alamat ?: '-') . '</div>',
                    'kontak' => e($r->kontak ?: '-'),
                    'status' => '<span class="pos-badge pos-badge-' . ($r->aktif ? 'positive' : 'neutral') . '">'
                        . ($r->aktif ? 'Aktif' : 'Nonaktif') . '</span>',
                    'aksi' => '<div class="pos-row-actions">'
                        . '<button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" data-edit-supplier=\'' . json_encode([
                            'id' => (int) $r->id, 'nama' => $r->nama,
                            'kontak' => $r->kontak, 'alamat' => $r->alamat, 'aktif' => (int) $r->aktif,
                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . '\'><i class="fa-solid fa-pen" aria-hidden="true"></i></button>'
                        . '<form method="POST" action="' . route('web.supplier.destroy', $r->id) . '" class="m-0" data-confirm-delete="supplier ' . e($r->nama) . '">'
                        . csrf_field() . method_field('DELETE')
                        . '<button type="submit" class="pos-btn pos-btn-secondary pos-btn-sm" data-confirm-delete="supplier ' . e($r->nama) . '"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>'
                        . '</form></div>',
                ])->all(),
            );
        });
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:100|unique:supplier,nama',
            'kontak' => 'nullable|string|max:50',
            'alamat' => 'nullable|string|max:255',
        ]);
        $validated['aktif'] = true;
        Supplier::create($validated);

        return back()->with('sukses', 'Supplier berhasil ditambahkan.');
    }

    public function update(Request $request, $id)
    {
        $supplier = Supplier::findOrFail($id);
        $validated = $request->validate([
            'nama' => 'required|string|max:100|unique:supplier,nama,' . $supplier->id,
            'kontak' => 'nullable|string|max:50',
            'alamat' => 'nullable|string|max:255',
            'aktif' => 'nullable|boolean',
        ]);
        $validated['aktif'] = $request->boolean('aktif', true);
        // Checkbox unchecked tidak terkirim — anggap nonaktif bila field ada tapi kosong?
        // Form edit selalu kirim aktif=1/0 via hidden+checkbox, jadi boolean di atas cukup.
        $supplier->update($validated);

        return back()->with('sukses', 'Supplier berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $supplier = Supplier::findOrFail($id);
        if ($supplier->pembelian()->exists()) {
            $supplier->update(['aktif' => false]);

            return back()->with('sukses', 'Supplier punya riwayat pembelian — dinonaktifkan, bukan dihapus.');
        }
        $supplier->delete();

        return back()->with('sukses', 'Supplier berhasil dihapus.');
    }
}
