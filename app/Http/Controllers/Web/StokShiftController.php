<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Bahan;
use App\Models\Karyawan;
use App\Models\Outlet;
use App\Models\Shift;
use App\Models\StokShift;
use App\Models\StokShiftDetail;
use App\Services\DatabaseProcedureService;
use App\Support\Angka;
use App\Support\ServerTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StokShiftController extends Controller
{
    protected DatabaseProcedureService $dbProc;

    public function __construct(DatabaseProcedureService $dbProc)
    {
        $this->dbProc = $dbProc;
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $requestedOutletId = $request->query('outlet_id');
        if ($requestedOutletId && !$user->canAccessOutlet((int) $requestedOutletId)) {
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
            ? Shift::where('outlet_id', $user->outlet_id)->where('aktif', true)->orderBy('jam_mulai')->get()
            : Shift::with('outlet')->where('aktif', true)->orderBy('outlet_id')->orderBy('jam_mulai')->get();

        $jamSekarang = now('Asia/Jakarta')->format('H:i:s');
        $shiftKandidat = $selectedOutletId ? $shifts->where('outlet_id', (int) $selectedOutletId) : $shifts;
        $shiftAktifSaatIni = $shiftKandidat->first(function ($sh) use ($jamSekarang) {
            // Shift malam (mis. 16:30–00:30) melewati tengah malam.
            return $sh->jam_selesai < $sh->jam_mulai
                ? ($jamSekarang >= $sh->jam_mulai || $jamSekarang < $sh->jam_selesai)
                : ($jamSekarang >= $sh->jam_mulai && $jamSekarang < $sh->jam_selesai);
        });
        $selectedShiftId = $request->query('shift_id', $shiftAktifSaatIni?->id);
        $selectedPicId = $user?->karyawan_id;

        $karyawanList = ($user && $user->isKasir())
            ? Karyawan::where('outlet_id', $user->outlet_id)->where('status', 'aktif')->orderBy('nama')->get()
            : Karyawan::where('status', 'aktif')->orderBy('nama')->get();

        return view('stok-shift.index', compact(
            'outlets',
            'shifts',
            'karyawanList',
            'selectedOutletId',
            'selectedShiftId',
            'selectedPicId'
        ));
    }

    /** Sumber data sesi stok shift — server-side. */
    public function data(Request $request)
    {
        return ServerTable::respond($request, function () use ($request) {
            $q = DB::table('stok_shift as ss')
                ->leftJoin('outlet as o', 'o.id', '=', 'ss.outlet_id')
                ->leftJoin('shift as s', 's.id', '=', 'ss.shift_id')
                ->leftJoin('karyawan as k', 'k.id', '=', 'ss.pic_karyawan_id')
                ->select([
                    'ss.id', 'ss.tanggal', 'ss.dibuka_pada', 'ss.ditutup_pada', 'ss.status', 'ss.catatan',
                    'o.nama as outlet_nama', 's.nama as shift_nama', 'k.nama as pic_nama',
                    // Subquery skalar, bukan JOIN + GROUP BY. Query tetap datar
                    // sehingga kartu KPI bisa menjumlahkannya apa adanya, dan
                    // jumlah baris per sesi tidak tergandakan oleh join lain.
                    DB::raw('(SELECT COUNT(*) FROM stok_shift_detail x WHERE x.stok_shift_id = ss.id) as baris'),
                    DB::raw('(SELECT COUNT(*) FROM stok_shift_detail x WHERE x.stok_shift_id = ss.id
                                     AND ABS(COALESCE(x.selisih, 0)) > 0.0001) as selisih'),
                ]);

            // Filter outlet wajib - kasir hanya boleh melihat data outletnya sendiri
            $user = $request->user();
            $outletFilterId = ($user && $user->isKasir())
                ? (int) $user->outlet_id
                : ($request->filled('outlet_id') ? (int) $request->input('outlet_id') : ($user->outlet_id ?? null));
            if ($outletFilterId) {
                $q->where('ss.outlet_id', $outletFilterId);
            }
            if ($request->filled('status') && in_array($request->input('status'), ['berjalan', 'selesai'], true)) {
                $q->where('ss.status', $request->input('status'));
            }
            if ($request->filled('dari')) {
                $q->whereDate('ss.tanggal', '>=', $request->input('dari'));
            }
            if ($request->filled('sampai')) {
                $q->whereDate('ss.tanggal', '<=', $request->input('sampai'));
            }

            return ServerTable::query(
                $request,
                $q,
                searchColumns: ['o.nama', 's.nama', 'k.nama', 'ss.catatan'],
                orderColumns: [0 => 'ss.tanggal', 1 => 'o.nama'],
                countersResolver: function (Builder $query) {
                    // Subquery-nya ditulis ULANG di sini, bukan memakai alias
                    // `baris`/`selisih` dari select di atas: ServerTable::agregat()
                    // MENGGANTI daftar kolom, jadi alias yang dibuat select
                    // utama tidak ada lagi di kueri agregat.
                    $a = ServerTable::agregat(clone $query, "
                            COUNT(*) AS sesi,
                            SUM(CASE WHEN ss.status = 'berjalan' THEN 1 ELSE 0 END) AS berjalan,
                            SUM(CASE WHEN ss.status = 'selesai' THEN 1 ELSE 0 END) AS selesai,
                            SUM(CASE WHEN ss.status = 'berjalan' AND ss.ditutup_pada IS NULL
                                     AND ss.tanggal = CURDATE() THEN 1 ELSE 0 END) AS aktif_hari_ini,
                            COALESCE(SUM((SELECT COUNT(*) FROM stok_shift_detail x
                                          WHERE x.stok_shift_id = ss.id
                                            AND ABS(COALESCE(x.selisih, 0)) > 0.0001)), 0) AS selisih,
                            COALESCE(SUM((SELECT COUNT(*) FROM stok_shift_detail y
                                          WHERE y.stok_shift_id = ss.id)), 0) AS bahan
                        ");

                    return [
                        'sesi' => (int) $a->sesi,
                        'berjalan' => (int) $a->berjalan,
                        'selesai' => (int) $a->selesai,
                        'aktif_hari_ini' => (int) $a->aktif_hari_ini,
                        'selisih' => (int) $a->selisih,
                        'bahan' => (int) $a->bahan,
                    ];
                },
                keyColumn: 'ss.id',
                mapRow: fn ($rows) => $rows->map(fn ($r) => [
                    'tanggal' => '<span class="pos-cell-title nowrap">' . e(Angka::tanggal($r->tanggal)) . '</span>'
                        . '<div class="pos-cell-sub">' . e(Angka::jam($r->dibuka_pada))
                        . ($r->ditutup_pada ? ' – ' . e(Angka::jam($r->ditutup_pada)) : ' – belum') . '</div>',
                    'outlet' => '<span class="pos-cell-title nowrap">' . e($r->outlet_nama ?: '-') . '</span>'
                        . '<div class="pos-cell-sub">' . e($r->shift_nama ?: '-') . '</div>',
                    'pic' => '<span class="nowrap">' . e($r->pic_nama ?: 'Belum ditentukan') . '</span>',
                    'baris' => '<span class="pos-cell-money">' . e(Angka::angka($r->baris)) . ' bahan</span>',
                    'selisih' => '<span class="pos-badge pos-badge-' . (((int) $r->selisih) > 0 ? 'negative' : 'positive') . '">'
                        . '<i class="pos-badge-dot" aria-hidden="true"></i>' . e(Angka::angka($r->selisih)) . ' selisih</span>',
                    'status' => '<span class="pos-badge pos-badge-' . ($r->status === 'berjalan' ? 'caution' : 'positive') . '">'
                        . '<i class="pos-badge-dot" aria-hidden="true"></i>'
                        . ($r->status === 'berjalan' ? 'Berjalan' : 'Selesai') . '</span>',
                    'aksi' => '<a class="pos-btn pos-btn-secondary pos-btn-sm" href="' . route('web.stok-shift.show', $r->id) . '">'
                        . '<i class="fa-solid ' . ($r->status === 'berjalan' ? 'fa-clipboard-check' : 'fa-eye') . '" aria-hidden="true"></i> '
                        . ($r->status === 'berjalan' ? 'Isi Fisik' : 'Lihat') . '</a>',
                ])->all(),
            );
        });
    }

    public function buka(Request $request)
    {
        if (empty($request->pic_karyawan_id)) {
            $request->merge(['pic_karyawan_id' => null]);
        }

        $validated = $request->validate([
            'outlet_id' => 'required|exists:outlet,id',
            'tanggal' => 'required|date',
            'shift_id' => 'required|exists:shift,id',
            'pic_karyawan_id' => 'nullable|exists:karyawan,id',
        ]);

        $user = auth()->user();
        if ($user && ! $user->canAccessOutlet((int) $validated['outlet_id'])) {
            abort(403, 'Anda tidak memiliki akses membuka stok shift untuk outlet lain.');
        }

        // Form stok hanya masuk akal untuk shift milik outlet itu sendiri:
        // kalau tertukar, angka awal/keluar dihitung dari mutasi outlet yang
        // salah dan selisih fisiknya tidak bisa dipercaya.
        if (! Shift::where('id', $validated['shift_id'])->where('outlet_id', $validated['outlet_id'])->exists()) {
            return back()->with('error', 'Shift itu tidak terdaftar pada outlet yang dipilih.');
        }

        try {
            DB::statement("CALL sp_buka_stok_shift(?, ?, ?, ?, @new_shift_id)", [
                $validated['outlet_id'],
                $validated['tanggal'],
                $validated['shift_id'],
                $validated['pic_karyawan_id'] ?? null,
            ]);

            $newShiftId = DB::selectOne("SELECT @new_shift_id as id")->id;

            return redirect()->route('web.stok-shift.show', $newShiftId)
                ->with('sukses', 'Form stok shift berhasil dibuka!');
        } catch (\Exception $e) {
            return back()->with('error', $this->dbProc->mapErrorMessage($e));
        }
    }

    public function show($id)
    {
        $stokShift = StokShift::with(['outlet', 'shift', 'pic'])->findOrFail($id);

        if (! auth()->user()->canAccessOutlet($stokShift->outlet_id)) {
            abort(403, 'Anda tidak memiliki akses ke stok shift outlet lain.');
        }

        $karyawanList = Karyawan::where('status', 'aktif')->orderBy('nama')->get();

        // Jika shift masih berjalan, hitung akumulasi masuk & keluar terkini
        if ($stokShift->status === 'berjalan') {
            try {
                DB::statement("CALL sp_hitung_stok_shift(?)", [$stokShift->id]);
            } catch (\Exception $e) {
                // Abaikan jika ada deadlock minor
            }
        }

        // Ambil data tampilan dengan d.bahan_id eksplisit agar input form akurat
        $formItems = DB::table('stok_shift_detail as d')
            ->join('bahan as b', 'b.id_bahan', '=', 'd.bahan_id')
            ->where('d.stok_shift_id', $id)
            ->select([
                'd.stok_shift_id',
                'd.bahan_id',
                'b.urutan',
                'b.nama_bahan as item',
                'b.satuan_stok',
                'b.konversi',
                DB::raw('ROUND(d.awal / b.konversi, 3) as awal'),
                DB::raw('ROUND(d.masuk / b.konversi, 3) as masuk'),
                DB::raw('ROUND((d.keluar_terjual + d.keluar_lain) / b.konversi, 3) as keluar'),
                DB::raw('ROUND(d.sisa_seharusnya / b.konversi, 3) as sisa_sistem'),
                DB::raw('ROUND(d.sisa_fisik / b.konversi, 3) as sisa_fisik'),
                DB::raw('ROUND(d.selisih / b.konversi, 3) as selisih'),
            ])
            ->orderBy('b.urutan')
            ->get();

        return view('stok-shift.show', compact('stokShift', 'formItems', 'karyawanList'));
    }

    public function simpanFisik(Request $request, $id)
    {
        $stokShift = StokShift::findOrFail($id);

        if (! auth()->user()->canAccessOutlet($stokShift->outlet_id)) {
            abort(403, 'Anda tidak memiliki akses ke stok shift outlet lain.');
        }

        if ($stokShift->status !== 'berjalan') {
            return back()->with('error', 'Stok shift sudah selesai, tidak bisa diubah.');
        }

        if ($request->has('fisik') && is_array($request->fisik)) {
            $cleanedFisik = [];
            foreach ($request->fisik as $k => $v) {
                $cleanedFisik[$k] = ($v !== null && $v !== '') ? $this->cleanDecimal($v) : null;
            }
            $request->merge(['fisik' => $cleanedFisik]);
        }

        $validated = $request->validate([
            'fisik' => 'required|array',
            'fisik.*' => 'nullable|numeric|min:0',
        ]);

        // Simpan sisa fisik (input dalam satuan_stok, ubah ke satuan_resep = input * konversi)
        $bahanMap = Bahan::pluck('konversi', 'id_bahan');

        DB::transaction(function () use ($id, $validated, $bahanMap) {
            foreach ($validated['fisik'] as $bahanId => $qtyFisikStok) {
                if ($qtyFisikStok !== null && $qtyFisikStok !== '') {
                    $konversi = $bahanMap[$bahanId] ?? 1;
                    $sisaFisikResep = $qtyFisikStok * $konversi;

                    StokShiftDetail::where('stok_shift_id', $id)
                        ->where('bahan_id', $bahanId)
                        ->update(['sisa_fisik' => $sisaFisikResep]);
                }
            }
        });

        // Hitung ulang kalkulasi stok shift
        DB::statement("CALL sp_hitung_stok_shift(?)", [$id]);

        return back()->with('sukses', 'Hasil perhitungan fisik berhasil disimpan.');
    }

    public function tutup(Request $request, $id)
    {
        $user = auth()->user();
        $stokShift = StokShift::findOrFail($id);

        if (! $user->canAccessOutlet($stokShift->outlet_id)) {
            abort(403, 'Anda tidak memiliki akses menutup stok shift outlet lain.');
        }

        if ($stokShift->status !== 'berjalan') {
            return back()->with('error', 'Stok shift sudah pernah ditutup.');
        }

        // Pastikan sisa fisik sudah diisi
        $belumDiisi = StokShiftDetail::where('stok_shift_id', $id)
            ->whereNull('sisa_fisik')
            ->count();

        if ($belumDiisi > 0) {
            return back()->with('error', "Ada $belumDiisi bahan yang belum diinput sisa fisiknya. Mohon input sisa fisik terlebih dahulu.");
        }

        try {
            DB::statement("CALL sp_tutup_stok_shift(?, ?)", [$stokShift->id, $user->id]);

            return redirect()->route('web.stok-shift.show', $stokShift->id)
                ->with('sukses', 'Stok shift berhasil ditutup! Penyesuaian selisih stok telah dicatat ke mutasi stok.');
        } catch (\Exception $e) {
            return back()->with('error', $this->dbProc->mapErrorMessage($e));
        }
    }

    public function update(Request $request, $id)
    {
        $stokShift = StokShift::findOrFail($id);

        if (empty($request->pic_karyawan_id)) {
            $request->merge(['pic_karyawan_id' => null]);
        }

        $validated = $request->validate([
            'pic_karyawan_id' => 'nullable|exists:karyawan,id',
            'catatan' => 'nullable|string|max:255',
        ]);

        $stokShift->update($validated);

        return back()->with('sukses', 'Data shift (PIC / catatan) berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $stokShift = StokShift::findOrFail($id);

        if ($stokShift->status !== 'berjalan') {
            return back()->with('error', 'Stok shift yang sudah ditutup/selesai tidak dapat dihapus karena telah tercatat ke mutasi stok.');
        }

        DB::transaction(function () use ($stokShift, $id) {
            StokShiftDetail::where('stok_shift_id', $id)->delete();
            $stokShift->delete();
        });

        return redirect()->route('web.stok-shift.index')->with('sukses', 'Form stok shift berjalan berhasil dibatalkan dan dihapus.');
    }

    public function selisih(Request $request)
    {
        $outlets = Outlet::where('aktif', true)->orderBy('nama')->get();

        $query = DB::table('v_selisih_stok');
        if ($request->filled('outlet_id')) {
            $query->where('outlet_id', $request->outlet_id);
        }

        $selisih = $query->orderByDesc('tanggal')->paginate(25);

        return view('stok-shift.selisih', compact('selisih', 'outlets'));
    }
}
