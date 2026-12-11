<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Support\ServerTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MemberController extends Controller
{
    public function index()
    {
        return view('member.index');
    }

    public function data(Request $request)
    {
        return ServerTable::respond($request, function () use ($request) {
            $q = DB::table('member')->select(['id', 'nama', 'no_telepon', 'alamat', 'poin', 'aktif']);

            return ServerTable::query(
                $request, $q,
                searchColumns: ['nama', 'no_telepon'],
                orderColumns: [0 => 'nama', 1 => 'poin'],
                countersResolver: function (Builder $query) {
                    $a = ServerTable::agregat(clone $query, 'COUNT(*) AS total, COALESCE(SUM(poin),0) AS poin');
                    return ['total' => (int) $a->total, 'poin' => (int) $a->poin];
                },
                keyColumn: 'id',
                mapRow: fn ($rows) => $rows->map(fn ($r) => [
                    'nama' => '<span class="pos-cell-title">' . e($r->nama) . '</span><div class="pos-cell-sub">' . e($r->no_telepon) . '</div>',
                    'poin' => '<span class="pos-cell-money">' . (int) $r->poin . ' pts</span>',
                    'status' => '<span class="pos-badge pos-badge-' . ($r->aktif ? 'positive' : 'neutral') . '">' . ($r->aktif ? 'Aktif' : 'Nonaktif') . '</span>',
                    'aksi' => '<div class="pos-row-actions">'
                        . '<button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" data-edit-member=\'' . json_encode([
                            'id' => (int) $r->id, 'nama' => $r->nama, 'no_telepon' => $r->no_telepon,
                            'alamat' => $r->alamat, 'aktif' => (int) $r->aktif,
                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . '\'><i class="fa-solid fa-pen" aria-hidden="true"></i></button>'
                        . '<form method="POST" action="' . route('web.member.destroy', $r->id) . '" class="m-0" data-confirm-delete="member ' . e($r->nama) . '">'
                        . csrf_field() . method_field('DELETE')
                        . '<button type="submit" class="pos-btn pos-btn-secondary pos-btn-sm" data-confirm-delete="member ' . e($r->nama) . '"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>'
                        . '</form></div>',
                ])->all(),
            );
        });
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'nama' => 'required|string|max:100',
            'no_telepon' => 'required|string|max:20|unique:member,no_telepon',
            'alamat' => 'nullable|string|max:255',
        ]);
        $v['poin'] = 0;
        $v['aktif'] = true;
        Member::create($v);

        return back()->with('sukses', 'Member berhasil ditambahkan.');
    }

    public function update(Request $request, $id)
    {
        $member = Member::findOrFail($id);
        $v = $request->validate([
            'nama' => 'required|string|max:100',
            'no_telepon' => 'required|string|max:20|unique:member,no_telepon,' . $member->id,
            'alamat' => 'nullable|string|max:255',
            'aktif' => 'nullable|boolean',
        ]);
        $v['aktif'] = $request->boolean('aktif', true);
        $member->update($v);

        return back()->with('sukses', 'Member berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $member = Member::findOrFail($id);
        if ($member->pesanan()->exists()) {
            $member->update(['aktif' => false]);

            return back()->with('sukses', 'Member punya riwayat transaksi — dinonaktifkan.');
        }
        $member->delete();

        return back()->with('sukses', 'Member berhasil dihapus.');
    }
}
