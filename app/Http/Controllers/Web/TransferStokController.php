<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Bahan;
use App\Models\Outlet;
use App\Models\TransferStok;
use App\Services\DatabaseProcedureService;
use App\Support\Angka;
use App\Support\JejakAudit;
use App\Support\ServerTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transfer bahan antar outlet.
 *
 * Semua perpindahan stok dijalankan oleh `sp_proses_transfer`, yang memakai
 * `sp_catat_mutasi_stok` dua kali per item — keluar dari asal, masuk ke
 * tujuan. Dengan begitu saldo, `mutasi_stok`, dan `saldo_setelah` mengikuti
 * jalur yang sama dengan pembelian, penjualan, dan koreksi. Kalau log mutasi
 * ini punya jalur terpisah, cepat atau lambat salah satu akan melenceng.
 */
class TransferStokController extends Controller
{
    protected DatabaseProcedureService $dbProc;

    public function __construct(DatabaseProcedureService $dbProc)
    {
        $this->dbProc = $dbProc;
    }

    public function index(Request $request)
    {
        $outlets = Outlet::where('aktif', true)->orderBy('nama')->get();

        return view('transfer.index', compact('outlets'));
    }

    public function data(Request $request)
    {
        return ServerTable::respond($request, function () use ($request) {
            $q = DB::table('transfer_stok as t')
                ->leftJoin('outlet as a', 'a.id', '=', 't.outlet_asal_id')
                ->leftJoin('outlet as b', 'b.id', '=', 't.outlet_tujuan_id')
                ->leftJoin('pengguna as u', 'u.id', '=', 't.diminta_oleh')
                ->select([
                    't.id', 't.kode', 't.tanggal', 't.status', 't.catatan',
                    't.outlet_asal_id', 't.outlet_tujuan_id',
                    'a.nama as asal_nama', 'b.nama as tujuan_nama', 'u.username as pemohon',
                ]);

            if ($request->filled('status')) {
                $status = (string) $request->input('status');
                $q->where('t.status', in_array($status, ['draft', 'diproses', 'dibatalkan'], true)
                    ? $status
                    : 'draft');
            }
            if ($request->filled('outlet_id')) {
                $id = (int) $request->input('outlet_id');
                // Outlet bisa jadi asal ATAU tujuan — menyaring satu arah
                // saja akan menyembunyikan setengah transfer yang terkait.
                $q->where(function (Builder $sub) use ($id) {
                    $sub->where('t.outlet_asal_id', $id)->orWhere('t.outlet_tujuan_id', $id);
                });
            }
            if ($request->filled('dari')) {
                $q->whereDate('t.tanggal', '>=', (string) $request->input('dari'));
            }
            if ($request->filled('sampai')) {
                $q->whereDate('t.tanggal', '<=', (string) $request->input('sampai'));
            }

            return ServerTable::query(
                $request,
                $q,
                searchColumns: ['t.kode', 't.catatan', 'a.nama', 'b.nama'],
                orderColumns: [
                    0 => 't.tanggal',
                    1 => 't.kode',
                    2 => 't.status',
                ],
                countersResolver: function (Builder $query) {
                    $agregat = ServerTable::agregat(clone $query, '
                        COUNT(*) AS total,
                        SUM(CASE WHEN t.status = \'draft\' THEN 1 ELSE 0 END) AS draft,
                        SUM(CASE WHEN t.status = \'diproses\' THEN 1 ELSE 0 END) AS diproses,
                        SUM(CASE WHEN t.status = \'dibatalkan\' THEN 1 ELSE 0 END) AS dibatalkan
                    ');

                    $item = ServerTable::agregat(
                        DB::table('transfer_stok_item as ti')
                            ->join('transfer_stok as t', 't.id', '=', 'ti.transfer_id'),
                        'COUNT(*) AS baris'
                    );

                    return [
                        'total' => (int) $agregat->total,
                        'draft' => (int) $agregat->draft,
                        'diproses' => (int) $agregat->diproses,
                        'dibatalkan' => (int) $agregat->dibatalkan,
                        'baris' => $item->baris === null ? 0 : (int) $item->baris,
                    ];
                },
                keyColumn: 't.id',
                mapRow: fn ($rows) => $rows->map(fn ($r) => [
                    'kode' => '<a class="pos-cell-code" href="'.route('web.transfer.show', $r->id).'">'.e($r->kode).'</a>'
                        .'<div class="pos-cell-sub">'.e($r->pemohon ?: '-').'</div>',
                    'tanggal' => '<span class="nowrap">'.e(Angka::tanggal($r->tanggal)).'</span>',
                    'asal' => '<span class="nowrap">'.e($r->asal_nama ?: '-').'</span>',
                    'tujuan' => '<span class="nowrap">'.e($r->tujuan_nama ?: '-').'</span>',
                    'catatan' => '<span class="text-xs">'.e($r->catatan ?: '-').'</span>',
                    'status' => '<span class="pos-badge pos-badge-'.match ($r->status) {
                        'diproses' => 'positive',
                        'dibatalkan' => 'negative',
                        default => 'caution',
                    }.'"><i class="pos-badge-dot" aria-hidden="true"></i>'
                        .e(ucfirst($r->status)).'</span>',
                    'aksi' => '<div class="pos-row-actions">'
                        .'<a class="pos-btn pos-btn-secondary pos-btn-sm" href="'.route('web.transfer.show', $r->id).'">'
                        .'<i class="fa-solid fa-eye" aria-hidden="true"></i> Detail</a></div>',
                ])->all(),
            );
        });
    }

    public function create(Request $request)
    {
        $outlets = Outlet::where('aktif', true)->orderBy('nama')->get();

        $bahanList = DB::table('bahan as b')
            ->leftJoin('stok_bahan as sb', function ($sub) use ($request) {
                $sub->on('sb.bahan_id', '=', 'b.id_bahan')
                    ->where('sb.outlet_id', '=', (int) $request->query('outlet_id', 1));
            })
            ->select([
                'b.id_bahan', 'b.kode', 'b.nama_bahan', 'b.satuan_stok', 'b.satuan_resep', 'b.konversi',
                // Ekspresi Mentah di daftar select WAJIB dibungkus DB::raw().
                // Tanpa itu Laravel menganggap seluruh "COALESCE(sb.jumlah, 0)"
                // sebagai satu nama kolom dan menambahkannya dengan backtick,
                // sehingga MySQL melaporkan kolom yang tidak dikenal.
                DB::raw('COALESCE(sb.jumlah, 0) as stok_resep'),
            ])
            ->where('b.aktif', 1)
            ->orderBy('b.nama_bahan')
            ->get();

        /*
         * Peta stok per outlet dan daftar bahan dikirim dari sini, bukan
         * ditulis sebagai ekspresi Blade. `@json()` di dalam Blade menghitung
         * tanda kurung dan gagal saat ekspresinya memuat array bersarang.
         */
        $stokPerOutlet = [];

        foreach (DB::table('stok_bahan')->get(['outlet_id', 'bahan_id', 'jumlah']) as $baris) {
            $stokPerOutlet[$baris->bahan_id][(int) $baris->outlet_id] = (float) $baris->jumlah;
        }

        // Bentuk akhir untuk form, disusun di PHP. `@json()` di dalam Blade
        // menghitung tanda kurung bersarang dan gagal saat ekspresinya memuat
        // array di dalam array — hasilnya error kompilasi yang sama sekali
        // tidak mengarah ke view.
        $bahanJson = $bahanList->map(fn ($b) => [
            'id' => (int) $b->id_bahan,
            'nama' => $b->nama_bahan,
            'satuan' => $b->satuan_stok,
            'resep' => $b->satuan_resep,
            'konversi' => (float) $b->konversi,
        ])->values();

        return view('transfer.create', compact('outlets', 'bahanList', 'stokPerOutlet', 'bahanJson'));
    }

    public function store(Request $request)
    {
        $jumlahInput = $request->input('jumlah');
        if (is_array($jumlahInput)) {
            foreach ($jumlahInput as $i => $val) {
                if ($val !== null && $val !== '') {
                    $jumlahInput[$i] = $this->cleanDecimal($val);
                }
            }
            $request->merge(['jumlah' => $jumlahInput]);
        }

        $validated = $request->validate([
            'outlet_asal_id' => 'required|integer|exists:outlet,id',
            'outlet_tujuan_id' => 'required|integer|exists:outlet,id|different:outlet_asal_id',
            'tanggal' => 'required|date',
            'catatan' => 'nullable|string|max:255',
            'bahan_id' => 'required|array|min:1',
            'bahan_id.*' => 'required|integer|exists:bahan,id_bahan',
            'jumlah' => 'required|array|min:1',
            'jumlah.*' => 'required|numeric|min:0.001',
            'item_catatan' => 'nullable|array',
            'item_catatan.*' => 'nullable|string|max:255',
        ], [
            'outlet_tujuan_id.different' => 'Outlet tujuan harus berbeda dari outlet asal.',
            'bahan_id.required' => 'Pilih minimal satu bahan untuk dipindahkan.',
            'jumlah.*.min' => 'Jumlah transfer harus lebih dari nol.',
        ]);

        $jumlah = $request->input('jumlah', []);

        // Baris bahan yang kosong tidak boleh ikut tersimpan: `jumlah` dikirim
        // sebagai array dari form dinamis, dan satu baris kosong akan gagal
        // validasi min:0.001 tanpa pesan yang menjelaskan barangnya mana.
        $pairs = [];
        foreach ($validated['bahan_id'] as $i => $bahanId) {
            $nilai = $this->cleanDecimal($jumlah[$i] ?? 0);
            if ($nilai <= 0) {
                continue;
            }
            $pairs[] = [$bahanId, $nilai];
        }

        if ($pairs === []) {
            return back()->with('error', 'Isi minimal satu jumlah bahan yang lebih dari nol.');
        }

        $bahanMap = Bahan::whereIn('id_bahan', array_column($pairs, 0))->get()->keyBy('id_bahan');

        // Konversi satuan stok -> satuan resep terjadi di sini, satu-satunya
        // tempat input manusia bertemu angka yang disimpan database.
        $items = [];
        foreach ($pairs as $i => [$bahanId, $nilai]) {
            $bahan = $bahanMap->get($bahanId);

            if (! $bahan) {
                continue;
            }

            $items[] = [
                'bahan_id' => $bahanId,
                'jumlah' => round($nilai * (float) $bahan->konversi, 3),
                'catatan' => $request->input('item_catatan.'.$i) ?: null,
            ];
        }

        if ($items === []) {
            return back()->with('error', 'Bahan yang dipilih tidak ditemukan.');
        }

        $kode = TransferStok::kodeBerikutnya((int) $validated['outlet_asal_id'], $validated['tanggal']);

        $transfer = DB::transaction(function () use ($validated, $items, $kode) {
            $transfer = TransferStok::create([
                'kode' => $kode,
                'outlet_asal_id' => $validated['outlet_asal_id'],
                'outlet_tujuan_id' => $validated['outlet_tujuan_id'],
                'tanggal' => $validated['tanggal'],
                'status' => 'draft',
                'catatan' => $validated['catatan'] ?? null,
                'diminta_oleh' => auth()->id(),
            ]);

            foreach ($items as $item) {
                $transfer->item()->create($item);
            }

            return $transfer;
        });

        JejakAudit::catat(
            'transfer.draft',
            'transfer_stok',
            $transfer->id,
            "Transfer {$kode} dicatat: {$transfer->outletAsal->nama} -> {$transfer->outletTujuan->nama}",
            [],
            ['status' => 'draft', 'jumlah_item' => count($items)]
        );

        return redirect()->route('web.transfer.show', $transfer->id)
            ->with('sukses', "Transfer {$kode} dibuat. Periksa lalu proses untuk memindahkan stok.");
    }

    public function show($id)
    {
        $transfer = TransferStok::with([
            'outletAsal', 'outletTujuan', 'pemohon', 'pemroses', 'pembatal', 'item.bahan',
        ])->findOrFail($id);

        // Mutasi yang dihasilkan transfer ini, supaya halaman detail bisa
        // menunjukkan bukti bahwa stok benar-benar bergerak.
        $mutasi = DB::table('mutasi_stok as m')
            ->where('m.referensi_tipe', 'transfer_stok')
            ->where('m.referensi_id', $transfer->id)
            ->orderBy('m.id')
            ->get(['m.outlet_id', 'm.bahan_id', 'm.jenis', 'm.jumlah', 'm.saldo_setelah', 'm.catatan']);

        // Peta saldo + nama untuk view: hindari N+1 / pluck di Blade.
        $bahanIds = $transfer->item->pluck('bahan_id')->unique()->values()->all();
        $stokRows = $bahanIds === []
            ? collect()
            : DB::table('stok_bahan')
                ->whereIn('bahan_id', $bahanIds)
                ->whereIn('outlet_id', [$transfer->outlet_asal_id, $transfer->outlet_tujuan_id])
                ->get(['outlet_id', 'bahan_id', 'jumlah']);
        $petaStok = [];
        foreach ($stokRows as $row) {
            $petaStok[$row->bahan_id][$row->outlet_id] = $row->jumlah;
        }
        $namaOutlet = Outlet::whereIn('id', [$transfer->outlet_asal_id, $transfer->outlet_tujuan_id])
            ->pluck('nama', 'id')->all();
        $namaBahan = $transfer->item->mapWithKeys(fn ($it) => [
            $it->bahan_id => $it->bahan->nama_bahan ?? $it->bahan_id,
        ])->all();
        // Nama bahan untuk baris mutasi (mungkin bahan sudah nonaktif).
        foreach ($mutasi as $m) {
            if (! isset($namaBahan[$m->bahan_id])) {
                $namaBahan[$m->bahan_id] = $m->bahan_id;
            }
        }

        return view('transfer.show', compact('transfer', 'mutasi', 'petaStok', 'namaOutlet', 'namaBahan'));
    }

    /**
     * Jalankan perpindahan stok. Prosedur yang melakukan pekerjaan, sehingga
     * pengecekan "stok outlet asal cukup" dan "sudah pernah diproses" berada
     * di satu tempat yang sama untuk semua pemanggil.
     */
    public function proses(Request $request, $id)
    {
        $transfer = TransferStok::with('item')->findOrFail($id);

        if (! $transfer->isDraft()) {
            return back()->with('error', 'Transfer ini sudah diproses atau dibatalkan.');
        }

        try {
            DatabaseProcedureService::statement('CALL sp_proses_transfer(?, ?)', [$transfer->id, auth()->id()]);

            $transfer->refresh();

            JejakAudit::catat(
                'stok.transfer',
                'transfer_stok',
                $transfer->id,
                sprintf(
                    'Transfer %s diproses: %s -> %s (%d bahan)',
                    $transfer->kode,
                    $transfer->outletAsal->nama,
                    $transfer->outletTujuan->nama,
                    $transfer->item->count()
                ),
                ['status' => 'draft'],
                ['status' => 'diproses']
            );

            return redirect()->route('web.transfer.show', $transfer->id)
                ->with('sukses', "Transfer {$transfer->kode} berhasil diproses. Stok sudah berpindah.");
        } catch (ValidationException $e) {
            $data = $e->getResponse()?->getData(true);
            $pesan = is_array($data) && isset($data['pesan']) ? $data['pesan'] : 'Gagal memproses transfer stok.';

            return back()->with('error', $pesan);
        } catch (\Exception $e) {
            return back()->with('error', $this->dbProc->mapErrorMessage($e));
        }
    }

    public function batal(Request $request, $id)
    {
        $transfer = TransferStok::findOrFail($id);

        if ($transfer->isDraft()) {
            // Draf belum menyentuh stok, jadi membatalkannya cukup mengubah
            // status — tidak ada mutasi yang perlu dibalik.
            $transfer->update([
                'status' => 'dibatalkan',
                'dibatalkan_oleh' => auth()->id(),
                'dibatalkan_pada' => now(),
                'alasan_batal' => 'Dibatalkan sebelum diproses',
            ]);

            JejakAudit::catat(
                'stok.transfer.batal',
                'transfer_stok',
                $transfer->id,
                "Transfer {$transfer->kode} dibatalkan sebelum diproses",
                ['status' => 'draft'],
                ['status' => 'dibatalkan']
            );

            return back()->with('sukses', "Transfer {$transfer->kode} dibatalkan.");
        }

        if ($transfer->sudahDiproses()) {
            // Sudah ada mutasi keluar-masuk yang tercatat. Mengueba stock-nya
            // berarti membalik saldo, dan itu keputusan pemilik: buat transfer
            // balansing, bukan hapus jejaknya.
            return back()->with(
                'error',
                "Transfer {$transfer->kode} sudah diproses dan stok sudah berpindah. "
                .'Buat transfer baru dari outlet tujuan untuk mengembalikannya.'
            );
        }

        return back()->with('error', 'Status transfer tidak dikenal.');
    }
}
