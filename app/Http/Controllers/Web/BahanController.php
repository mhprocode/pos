<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Bahan;
use App\Models\Outlet;
use App\Models\StokBahan;
use App\Services\DatabaseProcedureService;
use App\Support\Angka;
use App\Support\JejakAudit;
use App\Support\ServerTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BahanController extends Controller
{
    protected DatabaseProcedureService $dbProc;

    public function __construct(DatabaseProcedureService $dbProc)
    {
        $this->dbProc = $dbProc;
    }

    /**
     * Ubah angka dari satuan resep ke satuan stok untuk ditampilkan.
     *
     * Kolom stok_bahan disimpan dalam satuan resep (v_stok_bahan membandingkannya
     * dengan `jumlah`), sementara orang selalu membaca dan mengetik dalam satuan
     * stok. Konversi di satu tempat supaya tidak ada layar yang menampilkan gram
     * di sebelah kg.
     */
    private function keSatuanStok(float|int|string|null $nilai, float|int|string|null $konversi): float
    {
        return round((float) ($nilai ?? 0) / max(0.0001, (float) ($konversi ?? 1)), 4);
    }

    /** Outlet yang boleh dibuka pengguna ini. Kasir terkunci ke outletnya. */
    private function outletTerpilih(Request $request): int
    {
        $user = auth()->user();
        $outlets = Outlet::where('aktif', true)->orderBy('nama')->get();

        if (! $user->isOwner() && ! $user->isAdmin() && $user->outlet_id) {
            return (int) $user->outlet_id;
        }

        $req = (int) $request->query('outlet_id', 0);
        if ($req > 0 && $outlets->contains('id', $req)) {
            return $req;
        }

        return (int) ($outlets->first()->id ?? 0);
    }

    public function index(Request $request)
    {
        $outlets = Outlet::where('aktif', true)->orderBy('nama')->get();
        $selectedOutletId = $this->outletTerpilih($request);

        return view('bahan.index', compact('outlets', 'selectedOutletId'));
    }

    /**
     * Sumber data tabel stok — server-side.
     *
     * `v_stok_bahan` dihitung ulang setiap kali outlet berubah, jadi memuat
     * semuanya ke memori untuk setiap halaman filter akan berat. Paginator
     * menghentikan query lebih awal; ServerTable memaksa LIMIT di SQL.
     */
    public function data(Request $request)
    {
        $outlets = Outlet::where('aktif', true)->orderBy('nama')->pluck('nama', 'id');

        return ServerTable::respond($request, function () use ($request) {
            $outletId = $this->outletTerpilih($request);

            $q = DB::table('v_stok_bahan as vs')
                ->join('bahan as b', 'b.id_bahan', '=', 'vs.bahan_id')
                ->leftJoin('stok_bahan as sb', function ($join) use ($outletId) {
                    $join->on('sb.bahan_id', '=', 'vs.bahan_id')
                        ->where('sb.outlet_id', '=', $outletId);
                })
                ->select([
                    'vs.bahan_id', 'vs.nama_bahan', 'vs.jenis', 'vs.jumlah_satuan_stok',
                    'vs.jumlah_satuan_resep', 'vs.satuan_stok', 'vs.satuan_resep',
                    'vs.stok_minimum', 'vs.status_stok',
                    'b.kode', 'b.konversi', 'b.harga_beli_terakhir', 'b.aktif',
                    'b.stok_minimum_bawaan',
                    // true HANYA kalau angkanya benar-benar berbeda dari bawaan bahan.
                    // Memakai "IS NOT NULL" saja akan menandai semua baris sebagai
                    // "Khusus outlet" — termasuk yang nilainya kebetulan sama dengan
                    // bawaan, sehingga badge-nya berbohong dan staf berhenti
                    // mempercayainya.
                    DB::raw('(sb.stok_minimum IS NOT NULL AND sb.stok_minimum <> b.stok_minimum_bawaan) as minimum_khusus'),
                ])
                ->where('vs.outlet_id', $outletId);

            if ($request->filled('status') && in_array($request->input('status'), ['aman', 'kurang', 'habis'], true)) {
                $q->where('vs.status_stok', $request->input('status'));
            }
            if ($request->filled('jenis') && in_array($request->input('jenis'), ['bahan', 'kemasan'], true)) {
                $q->where('b.jenis', $request->input('jenis'));
            }

            return ServerTable::query(
                $request,
                $q,
                searchColumns: ['vs.nama_bahan', 'b.kode'],
                orderColumns: [
                    0 => 'b.kode',
                    1 => 'vs.nama_bahan',
                    4 => 'b.harga_beli_terakhir',
                    6 => 'vs.jumlah_satuan_stok',
                ],
                countersResolver: function (Builder $query) {
                    $a = ServerTable::agregat(clone $query, "
                            COUNT(*) AS total,
                            SUM(CASE WHEN vs.status_stok = 'habis' THEN 1 ELSE 0 END) AS habis,
                            SUM(CASE WHEN vs.status_stok = 'kurang' THEN 1 ELSE 0 END) AS kurang,
                            SUM(CASE WHEN vs.status_stok = 'aman' THEN 1 ELSE 0 END) AS aman,
                            COALESCE(SUM(b.harga_beli_terakhir * vs.jumlah_satuan_stok), 0) AS nilai_stok,
                            COALESCE(SUM(CASE
                                WHEN vs.stok_minimum > vs.jumlah_satuan_resep
                                THEN b.harga_beli_terakhir * ((vs.stok_minimum - vs.jumlah_satuan_resep) / GREATEST(b.konversi, 0.0001))
                                ELSE 0
                            END), 0) AS nilai_kekurangan
                        ");

                    return [
                        'total' => (int) $a->total,
                        'aman' => (int) $a->aman,
                        'kurang' => (int) $a->kurang,
                        'habis' => (int) $a->habis,
                        'nilai_stok' => (float) $a->nilai_stok,
                        'nilai_kekurangan' => (float) $a->nilai_kekurangan,
                    ];
                },
                keyColumn: 'b.id_bahan',
                mapRow: fn ($rows) => $rows->map(fn ($r) => [
                    'kode' => '<span class="pos-cell-code">'.e($r->kode).'</span>',
                    'nama' => '<span class="pos-cell-title">'.e($r->nama_bahan).'</span>'
                        .'<div class="pos-cell-sub">1 '.e($r->satuan_stok).' = '
                        .e(Angka::angka($r->konversi)).' '.e($r->satuan_resep).'</div>',
                    'satuan' => '<span class="pos-badge pos-badge-neutral">'.e($r->satuan_stok).'</span>',
                    'harga' => '<span class="pos-cell-money">'.e(Angka::rupiah($r->harga_beli_terakhir)).'</span>',
                    // Ditampilkan dalam SATUAN STOK (kg/pcs), sama dengan kolom
                    // "Stok Saat Ini" di sebelahnya — sehingga pemilik toko bisa
                    // membandingkan minimum dan stok tanpa menghitung konversi.
                    'minimum' => '<span class="nowrap">'.e(Angka::jumlah($this->keSatuanStok($r->stok_minimum, $r->konversi), $r->satuan_stok)).'</span>'
                        // Ditandai jelas supaya staf tahu angka ini milik outlet ini,
                        // bukan bawaan global yang berlaku di semua outlet.
                        .($r->minimum_khusus
                            ? '<div class="pos-cell-sub"><span class="pos-badge pos-badge-info">Khusus outlet</span></div>'
                            : '<div class="pos-cell-sub">bawaan bahan</div>'),
                    'stok' => '<span class="pos-cell-money">'.e(Angka::jumlah($r->jumlah_satuan_stok, $r->satuan_stok)).'</span>',
                    'status' => '<span class="pos-badge pos-badge-'.match ($r->status_stok) {
                        'aman' => 'positive',
                        'kurang' => 'caution',
                        default => 'negative',
                    }.'"><i class="pos-badge-dot" aria-hidden="true"></i>'
                        .e(ucfirst($r->status_stok)).'</span>',
                    'aksi' => '<div class="pos-row-actions">'
                        .'<button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" data-edit-bahan=\''.json_encode([
                            'id' => (int) $r->bahan_id,
                            'kode' => $r->kode,
                            'nama' => $r->nama_bahan,
                            'jenis' => $r->jenis,
                            'satuan_stok' => $r->satuan_stok,
                            'satuan_resep' => $r->satuan_resep,
                            'konversi' => (float) $r->konversi,
                            'stok_minimum' => $this->keSatuanStok($r->stok_minimum, $r->konversi),
                            'minimum_khusus' => (bool) $r->minimum_khusus,
                            'minimum_bawaan' => $this->keSatuanStok($r->stok_minimum_bawaan, $r->konversi),
                            'harga_beli' => (float) $r->harga_beli_terakhir,
                            'stok' => (float) $r->jumlah_satuan_stok,
                            'satuan' => $r->satuan_stok,
                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP).'\' title="Edit bahan">'
                        .'<i class="fa-solid fa-pen" aria-hidden="true"></i><span>Edit</span></button>'
                        .'<button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" data-minimum-bahan=\''.json_encode([
                            'id' => (int) $r->bahan_id,
                            'nama' => $r->nama_bahan,
                            'satuan' => $r->satuan_stok,
                            'minimum' => $this->keSatuanStok($r->stok_minimum, $r->konversi),
                            'minimum_khusus' => (bool) $r->minimum_khusus,
                            'minimum_bawaan' => $this->keSatuanStok($r->stok_minimum_bawaan, $r->konversi),
                            'stok' => (float) $r->jumlah_satuan_stok,
                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP).'\' title="Atur stok minimum di outlet ini">'
                        .'<i class="fa-solid fa-gauge-simple-high" aria-hidden="true"></i><span>Min</span></button>'
                        .'<button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" data-koreksi-bahan=\''.json_encode([
                            'id' => (int) $r->bahan_id,
                            'nama' => $r->nama_bahan,
                            'satuan' => $r->satuan_stok,
                            'stok' => (float) $r->jumlah_satuan_stok,
                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP).'\' title="Koreksi stok fisik">'
                        .'<i class="fa-solid fa-ruler-horizontal" aria-hidden="true"></i><span>Koreksi</span></button>'
                        .'<button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" data-rusak-bahan=\''.json_encode([
                            'id' => (int) $r->bahan_id,
                            'nama' => $r->nama_bahan,
                            'satuan' => $r->satuan_stok,
                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP).'\' title="Catat bahan rusak">'
                        .'<i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span>Rusak</span></button>'
                        .'<form method="POST" action="'.route('web.bahan.destroy', $r->bahan_id).'" class="m-0" data-confirm-delete="bahan &quot;'.e($r->nama_bahan).'&quot;">'
                        .csrf_field().method_field('DELETE')
                        .'<button type="submit" class="pos-btn pos-btn-danger pos-btn-sm" title="Hapus bahan" aria-label="Hapus bahan '.e($r->nama_bahan).'">'
                        .'<i class="fa-regular fa-trash-can" aria-hidden="true"></i><span>Hapus</span></button>'
                        .'</form>'
                        .'</div>',
                ])->all(),
            );
        });
    }

    public function store(Request $request)
    {
        if ($request->has('konversi')) {
            $request->merge(['konversi' => $this->cleanDecimal($request->konversi)]);
        }
        if ($request->has('stok_minimum_bawaan')) {
            $request->merge(['stok_minimum_bawaan' => $this->cleanDecimal($request->stok_minimum_bawaan)]);
        }
        if ($request->has('harga_beli_terakhir')) {
            $request->merge(['harga_beli_terakhir' => $this->cleanNumber($request->harga_beli_terakhir)]);
        }

        $validated = $request->validate([
            'kode' => 'required|string|max:20|unique:bahan,kode',
            'nama_bahan' => 'required|string|max:100|unique:bahan,nama_bahan',
            'jenis' => 'required|in:bahan,kemasan',
            'satuan_stok' => 'required|string|max:20',
            'satuan_resep' => 'required|string|max:20',
            'konversi' => 'required|numeric|min:0.001',
            'stok_minimum_bawaan' => 'required|numeric|min:0',
            'harga_beli_terakhir' => 'required|numeric|min:0',
        ]);

        $validated['tingkat'] = 'mentah';
        $validated['aktif'] = true;
        $validated['stok_minimum_bawaan'] = round((float) $validated['stok_minimum_bawaan'] * max(0.0001, (float) $validated['konversi']), 3);

        DB::transaction(function () use ($validated) {
            $bahan = Bahan::create($validated);

            // Inisialisasi stok 0 untuk semua outlet
            $outlets = Outlet::where('aktif', true)->get();
            foreach ($outlets as $ot) {
                StokBahan::firstOrCreate(
                    ['outlet_id' => $ot->id, 'bahan_id' => $bahan->id_bahan],
                    ['jumlah' => 0, 'stok_minimum' => $bahan->stok_minimum_bawaan]
                );
            }
        });

        return redirect()->route('web.bahan.index')->with('sukses', 'Bahan baku baru berhasil ditambahkan.');
    }

    public function koreksiStok(Request $request)
    {
        if ($request->has('stok_fisik')) {
            $request->merge(['stok_fisik' => $this->cleanDecimal($request->stok_fisik)]);
        }

        $validated = $request->validate([
            'outlet_id' => 'required|exists:outlet,id',
            'bahan_id' => 'required|exists:bahan,id_bahan',
            'stok_fisik' => 'required|numeric|min:0',
            'alasan' => 'required|string|max:255',
        ]);

        $user = auth()->user();
        $bahan = Bahan::findOrFail($validated['bahan_id']);

        // Ambil stok saat ini dalam satuan resep
        $stokRecord = StokBahan::where('outlet_id', $validated['outlet_id'])
            ->where('bahan_id', $validated['bahan_id'])
            ->first();

        $stokSekarangResep = $stokRecord ? (float) $stokRecord->jumlah : 0;
        $targetFisikResep = $validated['stok_fisik'] * $bahan->konversi;
        $deltaResep = $targetFisikResep - $stokSekarangResep;

        if (abs($deltaResep) < 0.0001) {
            return back()->with('sukses', 'Stok fisik sama dengan stok sistem, tidak ada perubahan dicatat.');
        }

        try {
            DB::statement("CALL sp_catat_mutasi_stok(?, ?, 'koreksi', ?, 'manual', NULL, ?, ?)", [
                $validated['outlet_id'],
                $validated['bahan_id'],
                $deltaResep,
                $user->id,
                $validated['alasan']." (Koreksi fisik ke {$validated['stok_fisik']} {$bahan->satuan_stok})",
            ]);

            // Koreksi stok mengubah angka tanpa ada struk pembelanjaan. Jejak
            // audit adalah satu-satunya tempat yang menjawab "kenapa stok
            // bahan ini berubah tanpa ada pembelian".
            JejakAudit::catat(
                'stok.koreksi',
                'stok_bahan',
                $validated['bahan_id'].'/'.$validated['outlet_id'],
                sprintf(
                    '%s: %s -> %s (%s)',
                    $bahan->nama_bahan,
                    Angka::jumlah($stokSekarangResep, $bahan->satuan_resep),
                    Angka::jumlah($targetFisikResep, $bahan->satuan_resep),
                    $validated['alasan']
                ),
                ['jumlah' => $stokSekarangResep],
                ['jumlah' => $targetFisikResep]
            );

            return back()->with('sukses', 'Stok fisik berhasil disesuaikan.');
        } catch (\Exception $e) {
            Log::error('Koreksi Stok Exception: '.$e->getMessage());

            return back()->with('error', $this->dbProc->mapErrorMessage($e));
        }
    }

    public function catatRusak(Request $request)
    {
        if ($request->has('jumlah')) {
            $request->merge(['jumlah' => $this->cleanDecimal($request->jumlah)]);
        }

        $validated = $request->validate([
            'outlet_id' => 'required|exists:outlet,id',
            'bahan_id' => 'required|exists:bahan,id_bahan',
            'jumlah' => 'required|numeric|min:0.001',
            'alasan' => 'required|string|max:255',
        ]);

        $user = auth()->user();
        $bahan = Bahan::findOrFail($validated['bahan_id']);
        $jumlahResep = $validated['jumlah'] * $bahan->konversi;

        try {
            DB::statement("CALL sp_catat_mutasi_stok(?, ?, 'rusak', ?, 'manual', NULL, ?, ?)", [
                $validated['outlet_id'],
                $validated['bahan_id'],
                -$jumlahResep,
                $user->id,
                $validated['alasan']." (Bahan rusak: {$validated['jumlah']} {$bahan->satuan_stok})",
            ]);

            JejakAudit::catat(
                'stok.rusak',
                'stok_bahan',
                $validated['bahan_id'].'/'.$validated['outlet_id'],
                sprintf(
                    '%s: %s %s dibuang (%s)',
                    $bahan->nama_bahan,
                    rtrim(rtrim(number_format((float) $validated['jumlah'], 3, ',', '.'), '0'), ','),
                    $bahan->satuan_stok,
                    $validated['alasan']
                ),
                [],
                ['jumlah' => -$jumlahResep]
            );

            return back()->with('sukses', 'Pencatatan bahan rusak/terbuang berhasil disimpan.');
        } catch (\Exception $e) {
            return back()->with('error', $this->dbProc->mapErrorMessage($e));
        }
    }

    public function update(Request $request, $id)
    {
        $bahan = Bahan::findOrFail($id);

        if ($request->has('konversi')) {
            $request->merge(['konversi' => $this->cleanDecimal($request->konversi)]);
        }
        if ($request->has('stok_minimum_bawaan')) {
            $request->merge(['stok_minimum_bawaan' => $this->cleanDecimal($request->stok_minimum_bawaan)]);
        }
        if ($request->has('harga_beli_terakhir')) {
            $request->merge(['harga_beli_terakhir' => $this->cleanNumber($request->harga_beli_terakhir)]);
        }

        $validated = $request->validate([
            'kode' => 'nullable|string|max:20|unique:bahan,kode,'.$bahan->id_bahan.',id_bahan',
            'nama_bahan' => 'required|string|max:100|unique:bahan,nama_bahan,'.$bahan->id_bahan.',id_bahan',
            'jenis' => 'required|in:bahan,kemasan',
            'satuan_stok' => 'required|string|max:20',
            'satuan_resep' => 'required|string|max:20',
            'konversi' => 'required|numeric|min:0.001',
            'stok_minimum_bawaan' => 'required|numeric|min:0',
            'harga_beli_terakhir' => 'required|numeric|min:0',
            'aktif' => 'nullable',
        ]);

        if (empty($validated['kode'])) {
            unset($validated['kode']);
        }

        $validated['aktif'] = $request->has('aktif') ? ($request->aktif == '1' || $request->aktif === true || $request->aktif === 'on') : $bahan->aktif;
        $validated['stok_minimum_bawaan'] = round((float) $validated['stok_minimum_bawaan'] * max(0.0001, (float) $validated['konversi']), 3);

        $bahan->update($validated);

        return redirect()->route('web.bahan.index')->with('sukses', 'Data bahan baku berhasil diperbarui.');
    }

    /**
     * Atur stok minimum KHUSUS satu outlet.
     *
     * `stok_minimum_bawaan` di master bahan adalah default semua outlet.
     * Outlet yang lebih ramai butuh batas aman lebih tinggi, dan itu tidak
     * bisa diwakili satu angka global — kolom `stok_bahan.stok_minimum` sudah
     * ada sejak awal dan dibaca v_stok_bahan, tapi belum pernah ada yang
     * menulisnya dari aplikasi.
     *
     * Isi 0 (atau kosongkan) berarti kembali memakai bawaan bahan.
     */
    public function stokMinimum(Request $request)
    {
        if ($request->has('stok_minimum')) {
            $request->merge(['stok_minimum' => $this->cleanDecimal($request->stok_minimum)]);
        }

        $validated = $request->validate([
            'outlet_id' => 'required|exists:outlet,id',
            'bahan_id' => 'required|exists:bahan,id_bahan',
            'stok_minimum' => 'required|numeric|min:0',
        ]);

        $user = auth()->user();

        // Kasir terkunci ke outletnya sendiri; owner/admin boleh pilih outlet.
        if (! $user->isOwner() && ! $user->isAdmin() && $user->outlet_id
            && (int) $user->outlet_id !== (int) $validated['outlet_id']) {
            abort(403, 'Anda hanya bisa mengatur stok minimum outlet Anda sendiri.');
        }

        $bahan = Bahan::findOrFail($validated['bahan_id']);
        $nilai = (float) $validated['stok_minimum'];

        /*
         * SATUAN. Dua satuan hidup berdampingan di tabel bahan: satuan_stok
         * (kg, pcs, dus — yang dipakai orang saat belanja) dan satuan_resep
         * (gram, ml — yang dipakai resep). Kolom stok_bahan.stok_minimum
         * dibandingkan v_stok_bahan terhadap stok_bahan.jumlah, dan `jumlah`
         * disimpan dalam SATUAN RESEP.
         *
         * Jadi angka 20 harus dikonversi dulu. Tanpa ini staf mengetik "20 kg",
         * tersimpan 20 gram, dan bahan yang sebenarnya kurang tidak pernah
         * ditandai menipis — peringatan diam-diam tidak bekerja.
         */
        $konversi = max(0.0001, (float) $bahan->konversi);
        $dalamResep = $nilai * $konversi;

        // 0 berarti "pakai bawaan bahan" — simpan NULL supaya v_stok_bahan
        // otomatis jatuh ke stok_minimum_bawaan lewat COALESCE.
        $tersimpan = $nilai > 0 ? $dalamResep : null;

        // Tabel ber-key gabungan (outlet_id, bahan_id).
        //
        // JANGAN pakai ->save() di sini. Primary key model hanya satu kolom,
        // sehingga Eloquent menyusun UPDATE dari bahan_id SAJA dan angka
        // minimum ikut tersalin ke seluruh outlet — sudah terjadi saat tes
        // (semua outlet dapat 999). Karena itu setiap penulisan menyebut
        // kedua kolom secara eksplisit, dan kolom `jumlah` tidak pernah ikut
        // ditulis supaya stok riil tidak bisa terhapus tanpa jejak.
        $baris = StokBahan::where('outlet_id', $validated['outlet_id'])
            ->where('bahan_id', $validated['bahan_id'])
            ->first();

        if ($baris === null) {
            StokBahan::create([
                'outlet_id' => $validated['outlet_id'],
                'bahan_id' => $validated['bahan_id'],
                'jumlah' => 0,
                'stok_minimum' => $tersimpan,
            ]);
        } else {
            StokBahan::where('outlet_id', $validated['outlet_id'])
                ->where('bahan_id', $validated['bahan_id'])
                ->update(['stok_minimum' => $tersimpan]);
        }

        $pesan = $tersimpan === null
            ? "Stok minimum {$bahan->nama_bahan} kembali mengikuti bawaan "
                .Angka::jumlah($this->keSatuanStok($bahan->stok_minimum_bawaan, $bahan->konversi), $bahan->satuan_stok).'.'
            : "Stok minimum {$bahan->nama_bahan} di outlet ini disetel "
                .Angka::jumlah($nilai, $bahan->satuan_stok).'.';

        return back()->with('sukses', $pesan);
    }

    public function mutasi(Request $request)
    {
        $outlets = Outlet::where('aktif', true)->orderBy('nama')->get();

        return view('bahan.mutasi', compact('outlets'));
    }

    /** Sumber data riwayat mutasi stok — server-side. */
    public function dataMutasi(Request $request)
    {
        return ServerTable::respond($request, function () use ($request) {
            $outletId = $this->outletTerpilih($request);

            $q = DB::table('mutasi_stok as m')
                ->join('bahan as b', 'b.id_bahan', '=', 'm.bahan_id')
                ->select([
                    'm.id', 'm.waktu', 'm.jenis', 'm.jumlah', 'm.saldo_setelah',
                    'm.referensi_tipe', 'm.catatan', 'm.bahan_id',
                    'b.kode', 'b.nama_bahan', 'b.satuan_resep',
                ]);

            // Outlet "semua" untuk riwayat mutasi: mutasi adalah jejak audit,
            // jadi harus bisa dibaca lintas outlet oleh owner.
            if ($outletId > 0 && ! $request->boolean('semua')) {
                $q->where('m.outlet_id', $outletId);
            }
            $jenisMutasi = $request->input('jenis_mutasi');
            $enumJenis = ['awal', 'pembelian', 'penjualan', 'batal_jual', 'rusak', 'selisih', 'koreksi', 'transfer_keluar', 'transfer_masuk'];
            if ($request->filled('jenis_mutasi')) {
                if ($jenisMutasi === 'masuk') {
                    $q->where('m.jumlah', '>', 0);
                } elseif ($jenisMutasi === 'keluar') {
                    $q->where('m.jumlah', '<', 0);
                } elseif (in_array($jenisMutasi, $enumJenis, true)) {
                    $q->where('m.jenis', $jenisMutasi);
                }
            }
            if ($request->filled('dari')) {
                $q->whereDate('m.waktu', '>=', $request->input('dari'));
            }
            if ($request->filled('sampai')) {
                $q->whereDate('m.waktu', '<=', $request->input('sampai'));
            }

            return ServerTable::query(
                $request,
                $q,
                searchColumns: ['b.nama_bahan', 'b.kode', 'm.catatan'],
                orderColumns: [
                    0 => 'm.waktu',
                    1 => 'b.nama_bahan',
                    3 => 'm.jumlah',
                ],
                countersResolver: fn (Builder $query) => (function () use ($query) {
                    $a = ServerTable::agregat(clone $query, '
                            COUNT(*) AS jumlah_mutasi,
                            COALESCE(SUM(CASE WHEN m.jumlah > 0 THEN m.jumlah ELSE 0 END), 0) AS masuk,
                            COALESCE(SUM(CASE WHEN m.jumlah < 0 THEN -m.jumlah ELSE 0 END), 0) AS keluar
                        ');

                    return [
                        'jumlah_mutasi' => (int) $a->jumlah_mutasi,
                        'masuk' => (float) $a->masuk,
                        'keluar' => (float) $a->keluar,
                        'selisih' => (float) $a->masuk - (float) $a->keluar,
                    ];
                })(),
                keyColumn: 'm.id',
                mapRow: fn ($rows) => $rows->map(fn ($r) => [
                    'waktu' => '<span class="pos-cell-title nowrap">'.e(Angka::tanggal($r->waktu)).'</span>'
                        .'<div class="pos-cell-sub">'.e(Angka::jam($r->waktu)).'</div>',
                    'bahan' => '<span class="pos-cell-title">'.e($r->nama_bahan).'</span>'
                        .'<div class="pos-cell-sub">'.e($r->kode).'</div>',
                    'jenis' => '<span class="pos-badge pos-badge-'.(($r->jumlah ?? 0) > 0 ? 'positive' : 'negative').'">'
                        .e(ucfirst((string) $r->jenis)).'</span>',
                    'jumlah' => '<span class="pos-cell-money">'
                        .e(Angka::jumlah((float) $r->jumlah, null, 2)).'</span>',
                    'saldo' => '<span class="pos-cell-money">'.e(Angka::jumlah((float) $r->saldo_setelah, null, 2)).'</span>',
                    'catatan' => '<span class="text-xs">'.e($r->catatan ?: '-').'</span>',
                ])->all(),
            );
        });
    }

    public function destroy($id)
    {
        $bahan = Bahan::findOrFail($id);

        // Semua tabel yang menunjuk bahan ini diperiksa, bukan hanya tiga yang
        // paling sering. Bahan yang masih dipakai di resep, mutasi stok,
        // pembelian, opsi varian, stok shift, atau permintaan "tanpa bahan"
        // ditolak agar histori laporan dan HPP tetap akurat.
        $isUsedInResep = DB::table('resep_produk')->where('bahan_id', $id)->exists();
        $hasMutasi = DB::table('mutasi_stok')->where('bahan_id', $id)->exists();
        $hasPembelian = DB::table('pembelian_item')->where('bahan_id', $id)->exists();
        $dipakaiOpsi = DB::table('opsi_bahan')->where('bahan_id', $id)->exists();
        $punyaBarisStokShift = DB::table('stok_shift_detail')->where('bahan_id', $id)->exists();
        $dimintaTanpa = DB::table('pesanan_item_tanpa')->where('bahan_id', $id)->exists();

        if ($isUsedInResep || $hasMutasi || $hasPembelian || $dipakaiOpsi || $punyaBarisStokShift || $dimintaTanpa) {
            return redirect()->route('web.bahan.index')
                ->with('error', "Bahan \"{$bahan->nama_bahan}\" tidak bisa dihapus karena masih terpasang di resep/varian atau memiliki riwayat stok/transaksi, supaya histori laporan dan HPP tetap akurat.");
        }

        DB::transaction(function () use ($bahan, $id) {
            StokBahan::where('bahan_id', $id)->delete();
            $bahan->delete();
        });

        return redirect()->route('web.bahan.index')->with('sukses', 'Bahan baku berhasil dihapus permanen.');
    }
}
