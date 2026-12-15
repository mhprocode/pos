<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Karyawan;
use App\Models\Kasbon;
use App\Support\Angka;
use App\Support\ServerTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KasbonController extends Controller
{
    public function index()
    {
        $karyawanList = Karyawan::where('status', 'aktif')->orderBy('nama')->get();

        return view('kasbon.index', compact('karyawanList'));
    }

    public function data(Request $request)
    {
        return ServerTable::respond($request, function () use ($request) {
            $q = DB::table('kasbon as k')
                ->leftJoin('karyawan as kar', 'kar.id', '=', 'k.karyawan_id')
                ->select(['k.id', 'k.karyawan_id', 'k.tanggal', 'k.jumlah', 'k.keterangan', 'k.status', 'kar.nama as karyawan_nama']);

            if ($request->filled('status')) {
                $q->where('k.status', $request->input('status'));
            }
            if ($request->filled('karyawan_id')) {
                $q->where('k.karyawan_id', (int) $request->input('karyawan_id'));
            }

            return ServerTable::query(
                $request, $q,
                searchColumns: ['k.keterangan', 'kar.nama'],
                orderColumns: [0 => 'k.tanggal', 1 => 'k.jumlah'],
                countersResolver: function (Builder $query) {
                    $a = ServerTable::agregat(clone $query,
                        "COUNT(*) AS total, COALESCE(SUM(CASE WHEN k.status='belum_lunas' THEN k.jumlah ELSE 0 END),0) AS belum, COALESCE(SUM(k.jumlah),0) AS semua");

                    return ['total' => (int) $a->total, 'belum' => (float) $a->belum, 'semua' => (float) $a->semua];
                },
                keyColumn: 'k.id',
                mapRow: fn ($rows) => $rows->map(fn ($r) => [
                    'tanggal' => e(Angka::tanggal($r->tanggal)),
                    'karyawan' => '<span class="pos-cell-title">'.e($r->karyawan_nama ?? '-').'</span>',
                    'jumlah' => '<span class="pos-cell-money">'.e(Angka::rupiah($r->jumlah)).'</span>',
                    'keterangan' => e($r->keterangan ?: '-'),
                    'status' => '<span class="pos-badge pos-badge-'.($r->status === 'lunas' ? 'positive' : 'caution').'">'
                        .($r->status === 'lunas' ? 'Lunas' : 'Belum lunas').'</span>',
                    'aksi' => '<div class="pos-row-actions">'
                        .($r->status !== 'lunas'
                            ? '<form method="POST" action="'.route('web.kasbon.lunasi', $r->id).'" class="m-0">'
                              .csrf_field().'<button type="submit" class="pos-btn pos-btn-primary pos-btn-sm">Lunasi</button></form>' : '')
                        .'<form method="POST" action="'.route('web.kasbon.destroy', $r->id).'" class="m-0" data-confirm-delete="kasbon '.e(Angka::rupiah($r->jumlah)).'">'
                        .csrf_field().method_field('DELETE')
                        .'<button type="submit" class="pos-btn pos-btn-secondary pos-btn-sm" data-confirm-delete="kasbon '.e(Angka::rupiah($r->jumlah)).'"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>'
                        .'</form></div>',
                ])->all(),
            );
        });
    }

    public function store(Request $request)
    {
        if ($request->has('jumlah')) {
            $request->merge(['jumlah' => $this->cleanNumber($request->input('jumlah'))]);
        }

        $validated = $request->validate([
            'karyawan_id' => 'required|exists:karyawan,id',
            'tanggal' => 'required|date',
            'jumlah' => 'required|numeric|min:1',
            'keterangan' => 'nullable|string|max:255',
        ]);
        $validated['status'] = 'belum_lunas';
        $validated['dibuat_oleh'] = auth()->id();
        Kasbon::create($validated);

        return back()->with('sukses', 'Kasbon berhasil dicatat. Masukkan ke potongan_lain saat penggajian bila dipotong gaji.');
    }

    public function lunasi($id)
    {
        $kasbon = Kasbon::findOrFail($id);
        $kasbon->update(['status' => 'lunas']);

        return back()->with('sukses', 'Kasbon ditandai lunas.');
    }

    public function destroy($id)
    {
        Kasbon::findOrFail($id)->delete();

        return back()->with('sukses', 'Kasbon berhasil dihapus.');
    }
}
