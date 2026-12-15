<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Promo;
use App\Support\Angka;
use App\Support\ServerTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PromoController extends Controller
{
    public function index()
    {
        return view('promo.index');
    }

    public function data(Request $request)
    {
        return ServerTable::respond($request, function () use ($request) {
            $q = DB::table('promo')->select(['id', 'kode', 'nama', 'tipe', 'nilai', 'min_belanja', 'maks_diskon', 'berlaku_mulai', 'berlaku_sampai', 'aktif']);

            return ServerTable::query(
                $request, $q,
                searchColumns: ['kode', 'nama'],
                orderColumns: [0 => 'kode', 1 => 'nama'],
                countersResolver: function (Builder $query) {
                    $a = ServerTable::agregat(clone $query, 'COUNT(*) AS total, SUM(aktif=1) AS aktif');

                    return ['total' => (int) $a->total, 'aktif' => (int) $a->aktif];
                },
                keyColumn: 'id',
                mapRow: fn ($rows) => $rows->map(fn ($r) => [
                    'kode' => '<span class="pos-cell-code">'.e($r->kode).'</span>',
                    'nama' => '<span class="pos-cell-title">'.e($r->nama).'</span>',
                    'nilai' => '<span class="pos-badge pos-badge-primary">'.e($r->tipe === 'persen' ? rtrim(rtrim(number_format($r->nilai, 2, ',', '.'), '0'), ',').'%' : Angka::rupiah($r->nilai)).'</span>',
                    'syarat' => '<span class="text-xs">Min '.e(Angka::rupiah($r->min_belanja)).'</span>',
                    'berlaku' => '<span class="text-xs">'.e(($r->berlaku_mulai ?: '?').' s/d '.($r->berlaku_sampai ?: '?')).'</span>',
                    'status' => '<span class="pos-badge pos-badge-'.($r->aktif ? 'positive' : 'neutral').'">'.($r->aktif ? 'Aktif' : 'Nonaktif').'</span>',
                    'aksi' => '<div class="pos-row-actions">'
                        .'<button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" data-edit-promo=\''.json_encode([
                            'id' => (int) $r->id, 'kode' => $r->kode, 'nama' => $r->nama, 'tipe' => $r->tipe,
                            'nilai' => (float) $r->nilai, 'min_belanja' => (float) $r->min_belanja,
                            'maks_diskon' => $r->maks_diskon === null ? '' : (float) $r->maks_diskon,
                            'berlaku_mulai' => $r->berlaku_mulai, 'berlaku_sampai' => $r->berlaku_sampai,
                            'aktif' => (int) $r->aktif,
                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP).'\'><i class="fa-solid fa-pen" aria-hidden="true"></i></button>'
                        .'<form method="POST" action="'.route('web.promo.destroy', $r->id).'" class="m-0" data-confirm-delete="promo '.e($r->kode).'">'
                        .csrf_field().method_field('DELETE')
                        .'<button type="submit" class="pos-btn pos-btn-secondary pos-btn-sm" data-confirm-delete="promo '.e($r->kode).'"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>'
                        .'</form></div>',
                ])->all(),
            );
        });
    }

    private function aturan(): array
    {
        return [
            'kode' => 'required|string|max:30|alpha_dash',
            'nama' => 'required|string|max:100',
            'tipe' => 'required|in:persen,nominal',
            'nilai' => ['required', 'numeric', 'min:0', function (string $attr, mixed $val, \Closure $fail) {
                if (request('tipe') === 'persen' && (float) $val > 100) {
                    $fail('Nilai promo persen tidak boleh melebihi 100%.');
                }
            }],
            'min_belanja' => 'nullable|numeric|min:0',
            'maks_diskon' => 'nullable|numeric|min:0',
            'berlaku_mulai' => 'nullable|date',
            'berlaku_sampai' => 'nullable|date|after_or_equal:berlaku_mulai',
            'aktif' => 'nullable|boolean',
        ];
    }

    /**
     * Parse nominal yang diketik orang sebelum divalidasi.
     *
     * Tanpa ini "Rp 10.000" lolos aturan `numeric` sebagai angka 10 — bukan
     * 10000. Promo jadi hanya potongan sepuluh rupiah, dan "Min. Belanja Rp
     * 50.000" berubah jadi lima puluh rupiah sehingga semua orang memenuhi
     * syaratnya. Silently salah, tanpa pesan apa pun.
     */
    private function bersihkanNominal(Request $request): void
    {
        foreach (['nilai', 'min_belanja', 'maks_diskon'] as $kolom) {
            if ($request->has($kolom)) {
                $request->merge([$kolom => $this->cleanNumber($request->input($kolom))]);
            }
        }
    }

    public function store(Request $request)
    {
        $this->bersihkanNominal($request);

        // `array_replace`, bukan `+`: operator `+` hanya mengisi kunci yang belum
        // ada, jadi aturan `kode` dari aturan() menang dan aturan `unique` di
        // sini tidak pernah dipakai. Akibatnya kode promo duplikat lolos
        // validasi lalu ditabrak unique index database — kasir melihat 500,
        // bukan pesan "kode sudah dipakai".
        $v = $request->validate(array_replace($this->aturan(), [
            'kode' => 'required|string|max:30|alpha_dash|unique:promo,kode',
        ]));
        $v['min_belanja'] = $v['min_belanja'] ?? 0;
        $v['aktif'] = $request->boolean('aktif', true);
        Promo::create($v);

        return back()->with('sukses', 'Promo berhasil ditambahkan.');
    }

    public function update(Request $request, $id)
    {
        $promo = Promo::findOrFail($id);

        $this->bersihkanNominal($request);

        $v = $request->validate(array_replace($this->aturan(), [
            'kode' => 'required|string|max:30|alpha_dash|unique:promo,kode,'.$promo->id,
        ]));
        $v['min_belanja'] = $v['min_belanja'] ?? 0;
        $v['aktif'] = $request->boolean('aktif', true);
        $promo->update($v);

        return back()->with('sukses', 'Promo berhasil diperbarui.');
    }

    public function destroy($id)
    {
        Promo::findOrFail($id)->delete();

        return back()->with('sukses', 'Promo berhasil dihapus.');
    }
}
