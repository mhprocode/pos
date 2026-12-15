<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\KasShift;
use App\Models\Outlet;
use App\Models\Shift;
use App\Support\Angka;
use App\Support\ServerTable;
use App\Support\TanggalBisnis;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KasShiftController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        $requestedOutletId = $request->query('outlet_id');
        if ($requestedOutletId && ! $user->canAccessOutlet((int) $requestedOutletId)) {
            $fallback = $user->isKasir() ? route('web.pos.index') : route('web.dashboard');

            return redirect()->to($fallback)->with('error', 'Anda tidak memiliki akses ke outlet tersebut.');
        }

        $selectedOutletId = ($user && $user->isKasir())
            ? $user->outlet_id
            : ($requestedOutletId ?? $user->outlet_id ?? null);

        $outlets = ($user && $user->isKasir())
            ? Outlet::where('id', $user->outlet_id)->get()
            : Outlet::where('aktif', true)->orderBy('nama')->get();

        $shifts = ($user && $user->isKasir())
            ? Shift::with('outlet')->where('outlet_id', $user->outlet_id)->orderBy('jam_mulai')->get()
            : Shift::with('outlet')->orderBy('outlet_id')->orderBy('jam_mulai')->get();

        $tanggal = (string) $request->query('tanggal', TanggalBisnis::tanggal());
        $selectedShiftId = $request->query('shift_id', null);

        return view('keuangan.kas-shift', compact('outlets', 'shifts', 'tanggal', 'selectedOutletId', 'selectedShiftId'));
    }

    /**
     * Sumber data sesi laci kas — server-side.
     *
     * Kolom `selisih` (fisik − sistem) adalah angka yang paling penting di
     * halaman ini, jadi ia dihitung di SQL — bukan di PHP setelah baris
     * dipaginasi, yang akan membuat kartu ringkasan tidak cocok dengan
     * penjumlahan seluruh tabel.
     */
    public function data(Request $request)
    {
        return ServerTable::respond($request, function () use ($request) {
            $q = DB::table('v_kas_shift as v')
                ->select([
                    'v.id', 'v.outlet_id', 'v.outlet as outlet_nama', 'v.tanggal',
                    'v.shift as shift_nama', 'v.kasir as kasir_nama',
                    'v.modal_awal', 'v.penjualan_tunai', 'v.penjualan_non_tunai',
                    'v.total_penjualan', 'v.jumlah_transaksi',
                    'v.kas_seharusnya', 'v.kas_fisik', 'v.selisih', 'v.catatan',
                ]);

            $user = auth()->user();
            if ($user && $user->isKasir()) {
                $q->where('v.outlet_id', (int) $user->outlet_id);
            } elseif ($request->filled('outlet_id')) {
                $q->where('v.outlet_id', (int) $request->input('outlet_id'));
            }
            if ($request->filled('tanggal')) {
                $q->whereDate('v.tanggal', $request->input('tanggal'));
            }
            if ($request->filled('dari')) {
                $q->whereDate('v.tanggal', '>=', $request->input('dari'));
            }
            if ($request->filled('sampai')) {
                $q->whereDate('v.tanggal', '<=', $request->input('sampai'));
            }
            if ($request->filled('cari')) {
                $cari = $request->input('cari');
                $q->where(function ($sub) use ($cari) {
                    $sub->where('v.outlet', 'like', "%{$cari}%")
                        ->orWhere('v.kasir', 'like', "%{$cari}%")
                        ->orWhere('v.catatan', 'like', "%{$cari}%");
                });
            }

            return ServerTable::query(
                $request,
                $q,
                searchColumns: ['v.outlet', 'v.shift', 'v.kasir', 'v.catatan'],
                orderColumns: [
                    0 => 'v.tanggal',
                    2 => 'v.modal_awal',
                    4 => 'v.selisih',
                ],
                countersResolver: function (Builder $query) {
                    $a = ServerTable::agregat(clone $query, '
                            COUNT(*) AS sesi,
                            COALESCE(SUM(v.modal_awal), 0) AS modal,
                            COALESCE(SUM(v.penjualan_tunai), 0) AS tunai,
                            COALESCE(SUM(v.penjualan_non_tunai), 0) AS non_tunai,
                            COALESCE(SUM(v.total_penjualan), 0) AS total_penjualan,
                            COALESCE(SUM(v.kas_seharusnya), 0) AS seharusnya,
                            COALESCE(SUM(ABS(COALESCE(v.selisih, 0))), 0) AS jumlah_selisih,
                            SUM(CASE WHEN COALESCE(v.selisih, 0) <> 0 THEN 1 ELSE 0 END) AS sesi_selisih,
                            SUM(CASE WHEN v.kas_fisik IS NULL THEN 1 ELSE 0 END) AS belum_tutup
                        ');

                    return [
                        'sesi' => (int) $a->sesi,
                        'modal' => (float) $a->modal,
                        'tunai' => (float) $a->tunai,
                        'non_tunai' => (float) $a->non_tunai,
                        'total_penjualan' => (float) $a->total_penjualan,
                        'seharusnya' => (float) $a->seharusnya,
                        'jumlah_selisih' => (float) $a->jumlah_selisih,
                        'sesi_selisih' => (int) $a->sesi_selisih,
                        'belum_tutup' => (int) $a->belum_tutup,
                    ];
                },
                keyColumn: 'v.id',
                mapRow: fn ($rows) => $rows->map(fn ($r) => [
                    'tanggal' => '<span class="pos-cell-title nowrap">'.e(Angka::tanggal($r->tanggal)).'</span>'
                        .'<div class="pos-cell-sub">'.e($r->shift_nama ?: 'Tanpa shift').'</div>',
                    'outlet' => '<span class="pos-cell-title nowrap">'.e($r->outlet_nama ?: '-').'</span>'
                        .'<div class="pos-cell-sub">'.e($r->kasir_nama ?: '-').'</div>',
                    'modal' => '<span class="pos-cell-money">'.e(Angka::rupiah($r->modal_awal)).'</span>',
                    'tunai' => '<span class="pos-cell-money">'.e(Angka::rupiah($r->penjualan_tunai)).'</span>'
                        .((float) $r->penjualan_non_tunai > 0 ? '<div class="pos-cell-sub">Non-tunai: '.e(Angka::rupiah($r->penjualan_non_tunai)).'</div>' : ''),
                    'seharusnya' => '<span class="pos-cell-money">'.e(Angka::rupiah($r->kas_seharusnya)).'</span>',
                    'fisik' => $r->kas_fisik === null
                        ? '<span class="text-[var(--fg-subtle)]">Belum dihitung</span>'
                        : '<span class="pos-cell-money">'.e(Angka::rupiah($r->kas_fisik)).'</span>',
                    'selisih' => '<span class="pos-cell-money '.((float) $r->selisih > 0 ? 'text-[var(--positive-700)]' : ((float) $r->selisih < 0 ? 'text-[var(--negative-700)]' : '')).'">'
                        .e(Angka::rupiahTanda($r->selisih)).'</span>',
                    'status' => '<span class="pos-badge pos-badge-'.($r->kas_fisik === null ? 'caution' : (((float) $r->selisih) == 0.0 ? 'positive' : 'negative')).'">'
                        .'<i class="pos-badge-dot" aria-hidden="true"></i>'
                        .($r->kas_fisik === null ? 'Belum ditutup' : (((float) $r->selisih) == 0.0 ? 'Cocok' : 'Selisih')).'</span>',
                    'aksi' => $r->kas_fisik === null
                        ? '<button type="button" class="pos-btn pos-btn-primary pos-btn-sm" data-tutup-kas=\''
                            .json_encode([
                                'id' => (int) $r->id,
                                'seharusnya' => (float) $r->kas_seharusnya,
                                'modal' => (float) $r->modal_awal,
                                'tunai' => (float) $r->penjualan_tunai,
                                'tanggal' => (string) $r->tanggal,
                            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP).'\' title="Tutup dan hitung uang fisik">'
                            .'<i class="fa-solid fa-lock" aria-hidden="true"></i> Tutup</button>'
                        : '<span class="text-xs text-[var(--fg-subtle)]">Sudah ditutup</span>',
                ])->all(),
            );
        });
    }

    public function store(Request $request)
    {
        if ($request->has('modal_awal')) {
            $request->merge(['modal_awal' => $this->cleanNumber($request->modal_awal)]);
        }

        $validated = $request->validate([
            'outlet_id' => 'required|exists:outlet,id',
            'tanggal' => 'required|date',
            'shift_id' => 'required|exists:shift,id',
            'modal_awal' => 'required|numeric|min:0',
            'catatan' => 'nullable|string|max:255',
        ]);

        // Default outlet dari user jika tidak dipilih (karena pre-fill dari selector)
        $validated['outlet_id'] = $validated['outlet_id'] ?: ($request->user()->outlet_id ?? null);
        if (! $validated['outlet_id']) {
            return back()->with('error', 'Outlet harus dipilih atau anda harus memiliki outlet setempat.')->withInput();
        }

        if (! $request->user()->canAccessOutlet((int) $validated['outlet_id'])) {
            abort(403, 'Anda tidak memiliki akses mencatat kas shift untuk outlet lain.');
        }

        // Shift yang dipakai harus shift outlet ini, dan laci outlet+tanggal+shift
        // itu hanya boleh punya satu catatan (sesuai UNIQUE uq_kas_shift).
        // Tanpa dua cek ini, kesalahan ketik berakhir sebagai halaman error 500.
        if (! Shift::where('id', $validated['shift_id'])->where('outlet_id', $validated['outlet_id'])->exists()) {
            return back()->with('error', 'Shift itu tidak terdaftar pada outlet yang dipilih.')->withInput();
        }

        $sudahAda = KasShift::where('outlet_id', $validated['outlet_id'])
            ->where('tanggal', $validated['tanggal'])
            ->where('shift_id', $validated['shift_id'])
            ->exists();

        if ($sudahAda) {
            return back()->with('error', 'Kas laci untuk outlet, tanggal, dan shift itu sudah pernah dibuka. Ubah catatan yang sudah ada.')
                ->withInput();
        }

        $validated['kasir_id'] = auth()->id();

        KasShift::create($validated);

        return redirect()->route('web.kas-shift.index', [
            'outlet_id' => $validated['outlet_id'],
            'tanggal' => $validated['tanggal'],
        ])->with('sukses', 'Kas awal laci shift berhasil dicatat.');
    }

    public function tutup(Request $request, $id)
    {
        $kasShift = KasShift::findOrFail($id);

        if (! $request->user()->canAccessOutlet($kasShift->outlet_id)) {
            abort(403, 'Anda tidak memiliki akses menutup kas shift outlet lain.');
        }

        if ($kasShift->kas_fisik !== null) {
            return back()->with('error', 'Kas shift ini sudah ditutup sebelumnya.');
        }

        if ($request->has('kas_fisik')) {
            $request->merge(['kas_fisik' => $this->cleanNumber($request->kas_fisik)]);
        }

        $validated = $request->validate([
            'kas_fisik' => 'required|numeric|min:0',
            'catatan' => 'nullable|string|max:255',
        ]);

        // `catatan` opsional: kalau kasir mengosongkan kolomnya, kuncinya tidak
        // ada di hasil validate() dan pembacaan langsung akan memunculkan
        // peringatan "Undefined array key".
        $catatanBaru = $validated['catatan'] ?? null;

        $catatanGabungan = $catatanBaru
            ? ($kasShift->catatan ? ($kasShift->catatan.' | '.$catatanBaru) : $catatanBaru)
            : $kasShift->catatan;
        if ($catatanGabungan && mb_strlen($catatanGabungan) > 250) {
            $catatanGabungan = mb_substr($catatanGabungan, -250);
        }

        $kasShift->update([
            'kas_fisik' => $validated['kas_fisik'],
            'catatan' => $catatanGabungan,
        ]);

        return back()->with('sukses', 'Perhitungan fisik kas laci akhir shift berhasil dicatat.');
    }

    public function update(Request $request, $id)
    {
        $kasShift = KasShift::findOrFail($id);

        if ($request->has('modal_awal') && $request->modal_awal !== null && $request->modal_awal !== '') {
            $request->merge(['modal_awal' => $this->cleanNumber($request->modal_awal)]);
        }
        if ($request->has('kas_fisik') && $request->kas_fisik !== null && $request->kas_fisik !== '') {
            $request->merge(['kas_fisik' => $this->cleanNumber($request->kas_fisik)]);
        }

        $validated = $request->validate([
            'modal_awal' => 'nullable|numeric|min:0',
            'kas_fisik' => 'nullable|numeric|min:0',
            'catatan' => 'nullable|string|max:255',
        ]);

        if ($request->has('modal_awal') && $validated['modal_awal'] !== null) {
            $kasShift->modal_awal = $validated['modal_awal'];
        }

        if ($request->has('kas_fisik')) {
            $kasShift->kas_fisik = $validated['kas_fisik'];
        }

        if ($request->has('catatan')) {
            $kasShift->catatan = $validated['catatan'];
        }

        $kasShift->save();

        return back()->with('sukses', 'Data rekonsiliasi kas shift berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $kasShift = KasShift::findOrFail($id);
        $kasShift->delete();

        return back()->with('sukses', 'Data kas shift berhasil dihapus.');
    }
}
