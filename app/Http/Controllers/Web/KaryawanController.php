<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Absensi;
use App\Models\Bonus;
use App\Models\JadwalKaryawan;
use App\Models\Karyawan;
use App\Models\Outlet;
use App\Models\Penggajian;
use App\Models\PenggajianDetail;
use App\Models\Shift;
use App\Services\DatabaseProcedureService;
use App\Support\Angka;
use App\Support\JejakAudit;
use App\Support\ServerTable;
use App\Support\TanggalBisnis;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class KaryawanController extends Controller
{
    protected DatabaseProcedureService $dbProc;

    public function __construct(DatabaseProcedureService $dbProc)
    {
        $this->dbProc = $dbProc;
    }

    public function index(Request $request)
    {
        $outlets = Outlet::where('aktif', true)->orderBy('nama')->get();
        $karyawanList = Karyawan::where('status', 'aktif')->orderBy('nama')->get();

        return view('karyawan.index', compact('outlets', 'karyawanList'));
    }

    /** Sumber data tabel karyawan — server-side. */
    public function data(Request $request)
    {
        return ServerTable::respond($request, function () use ($request) {
            $bulan = now()->format('Y-m');

            $q = DB::table('karyawan as k')
                ->leftJoin('outlet as o', 'o.id', '=', 'k.outlet_id')
                ->leftJoin('v_rekap_absensi_bulanan as r', function ($j) use ($bulan) {
                    $j->on('r.karyawan_id', '=', 'k.id')->where('r.bulan', '=', $bulan);
                })
                ->select([
                    'k.id', 'k.nip', 'k.nama', 'k.jabatan', 'k.status', 'k.tipe_gaji',
                    'k.gaji_pokok', 'k.tarif_lembur_per_jam', 'k.tanggal_masuk',
                    'k.no_telepon', 'k.outlet_id', 'o.nama as outlet_nama',
                    'r.hari_hadir', 'r.alpha', 'r.kali_telat', 'r.total_menit_lembur',
                ]);

            if ($request->filled('outlet_id')) {
                $q->where('k.outlet_id', (int) $request->input('outlet_id'));
            }
            if ($request->filled('status') && in_array($request->input('status'), ['aktif', 'nonaktif'], true)) {
                $q->where('k.status', $request->input('status'));
            }
            if ($request->filled('jabatan')) {
                $q->where('k.jabatan', (string) $request->input('jabatan'));
            }

            return ServerTable::query(
                $request,
                $q,
                searchColumns: ['k.nama', 'k.nip', 'k.jabatan', 'o.nama'],
                orderColumns: [
                    0 => 'k.nama',
                    1 => 'o.nama',
                    2 => 'k.jabatan',
                    3 => 'k.gaji_pokok',
                ],
                countersResolver: function (Builder $query) use ($bulan) {
                    $a = ServerTable::agregat(clone $query, "
                            COUNT(*) AS total,
                            SUM(CASE WHEN k.status = 'aktif' THEN 1 ELSE 0 END) AS aktif,
                            COALESCE(SUM(k.gaji_pokok), 0) AS gaji_bulanan,
                            COALESCE(SUM(r.alpha), 0) AS alpha,
                            COALESCE(SUM(r.hari_hadir), 0) AS hadir
                        ");

                    return [
                        'total' => (int) $a->total,
                        'aktif' => (int) $a->aktif,
                        'gaji_bulanan' => (float) $a->gaji_bulanan,
                        'alpha' => (int) $a->alpha,
                        'hadir' => (int) $a->hadir,
                        'bulan' => $bulan,
                    ];
                },
                keyColumn: 'k.id',
                mapRow: fn ($rows) => $rows->map(fn ($r) => [
                    'nama' => '<span class="pos-cell-title">'.e($r->nama).'</span>'
                        .'<div class="pos-cell-sub">'.e($r->nip ?: 'Tanpa NIP').'</div>',
                    'outlet' => '<span class="nowrap">'.e($r->outlet_nama ?: '-').'</span>',
                    'jabatan' => '<span class="pos-badge pos-badge-neutral">'.e($r->jabatan).'</span>',
                    'gaji' => '<span class="pos-cell-money">'.e(Angka::rupiah($r->gaji_pokok)).'</span>'
                        .'<div class="pos-cell-sub">'.e(ucfirst(str_replace('_', ' ', (string) $r->tipe_gaji))).'</div>',
                    'hadir' => '<span class="pos-cell-money">'.e(Angka::angka($r->hari_hadir ?? 0)).' hari</span>'
                        .'<div class="pos-cell-sub'.(($r->alpha ?? 0) > 0 ? ' text-[var(--negative-700)]' : '').'">'
                        .e(Angka::angka($r->alpha ?? 0)).' alpha</div>',
                    'status' => '<span class="pos-badge pos-badge-'.($r->status === 'aktif' ? 'positive' : 'neutral').'">'
                        .'<i class="pos-badge-dot" aria-hidden="true"></i>'.e(ucfirst($r->status)).'</span>',
                    'aksi' => '<div class="pos-row-actions">'
                        .'<button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" data-edit-karyawan=\''
                        .json_encode([
                            'id' => (int) $r->id,
                            'nip' => $r->nip,
                            'nama' => $r->nama,
                            'outlet_id' => $r->outlet_id,
                            'jabatan' => $r->jabatan,
                            'no_telepon' => $r->no_telepon,
                            'tanggal_masuk' => $r->tanggal_masuk ? Carbon::parse($r->tanggal_masuk)->format('Y-m-d') : '',
                            'tipe_gaji' => $r->tipe_gaji,
                            'gaji_pokok' => (float) $r->gaji_pokok,
                            'tarif_lembur' => (float) $r->tarif_lembur_per_jam,
                            'status' => $r->status,
                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP).'\' title="Edit karyawan">'
                        .'<i class="fa-solid fa-pen" aria-hidden="true"></i></button>'
                        .'</div>',
                ])->all(),
            );
        });
    }

    /** Sumber data absensi harian — server-side. */
    public function dataAbsensi(Request $request)
    {
        return ServerTable::respond($request, function () use ($request) {
            $tanggal = (string) $request->input('tanggal', TanggalBisnis::tanggal());

            $q = DB::table('absensi as a')
                ->join('karyawan as k', 'k.id', '=', 'a.karyawan_id')
                ->leftJoin('outlet as o', 'o.id', '=', 'a.outlet_id')
                ->leftJoin('shift as s', 's.id', '=', 'a.shift_id')
                ->select([
                    'a.id', 'a.tanggal', 'a.clock_in', 'a.clock_out', 'a.durasi_menit',
                    'a.menit_telat', 'a.menit_lembur', 'a.status', 'a.catatan',
                    'k.nama as karyawan_nama', 'o.nama as outlet_nama', 's.nama as shift_nama',
                ])
                ->whereDate('a.tanggal', $tanggal);

            $user = auth()->user();
            if ($user && $user->isKasir()) {
                $q->where('a.outlet_id', (int) $user->outlet_id);
            } elseif ($request->filled('outlet_id')) {
                $q->where('a.outlet_id', (int) $request->input('outlet_id'));
            }
            if ($request->filled('status') && in_array($request->input('status'), ['hadir', 'telat', 'izin', 'sakit', 'cuti', 'alpha', 'libur'], true)) {
                $q->where('a.status', $request->input('status'));
            }

            return ServerTable::query(
                $request,
                $q,
                searchColumns: ['k.nama', 'o.nama', 'a.catatan'],
                orderColumns: [
                    0 => 'k.nama',
                    1 => 'a.clock_in',
                    2 => 'a.durasi_menit',
                ],
                countersResolver: function (Builder $query) {
                    $a = ServerTable::agregat(clone $query, "
                            COUNT(*) AS total,
                            SUM(CASE WHEN a.status IN ('hadir', 'telat') THEN 1 ELSE 0 END) AS hadir,
                            SUM(CASE WHEN a.status = 'izin' THEN 1 ELSE 0 END) AS izin,
                            SUM(CASE WHEN a.status = 'sakit' THEN 1 ELSE 0 END) AS sakit,
                            SUM(CASE WHEN a.status = 'alpha' THEN 1 ELSE 0 END) AS alpha,
                            SUM(CASE WHEN a.status IN ('hadir', 'telat') AND a.clock_out IS NULL THEN 1 ELSE 0 END) AS belum_pulang,
                            COALESCE(SUM(CASE WHEN a.status IN ('hadir', 'telat') THEN a.durasi_menit ELSE 0 END), 0) AS menit_kerja
                        ");

                    return [
                        'total' => (int) $a->total,
                        'hadir' => (int) $a->hadir,
                        'izin' => (int) $a->izin,
                        'sakit' => (int) $a->sakit,
                        'alpha' => (int) $a->alpha,
                        'belum_pulang' => (int) $a->belum_pulang,
                        'jam_kerja' => round((float) $a->menit_kerja / 60, 1),
                    ];
                },
                keyColumn: 'a.id',
                mapRow: fn ($rows) => $rows->map(fn ($r) => [
                    'nama' => '<span class="pos-cell-title">'.e($r->karyawan_nama).'</span>'
                        .'<div class="pos-cell-sub">'.e($r->outlet_nama ?: '-').'</div>',
                    'shift' => '<span class="nowrap">'.e($r->shift_nama ?: '-').'</span>',
                    'clock_in' => $r->clock_in ? '<span class="pos-cell-money">'.e(Angka::jam($r->clock_in)).'</span>' : '-',
                    'clock_out' => $r->clock_out ? '<span class="pos-cell-money">'.e(Angka::jam($r->clock_out)).'</span>' : '<span class="text-[var(--fg-subtle)]">Belum pulang</span>',
                    'durasi' => '<span class="pos-cell-money">'.e(number_format(((float) $r->durasi_menit) / 60, 1, ',', '.')).' jam</span>'
                        .(($r->menit_telat ?? 0) > 0 ? '<div class="pos-cell-sub text-[var(--caution-800)]">Terlambat '.e(Angka::angka($r->menit_telat)).' mnt</div>' : ''),
                    'status' => '<span class="pos-badge pos-badge-'.match ($r->status) {
                        'hadir' => 'positive',
                        'izin' => 'info',
                        'sakit' => 'caution',
                        'alpha' => 'negative',
                        default => 'neutral',
                    }.'"><i class="pos-badge-dot" aria-hidden="true"></i>'.e(ucfirst((string) $r->status)).'</span>',
                ])->all(),
            );
        });
    }

    public function store(Request $request)
    {
        if ($request->has('gaji_pokok')) {
            $request->merge(['gaji_pokok' => $this->cleanNumber($request->gaji_pokok)]);
        }
        if ($request->filled('tarif_lembur_per_jam')) {
            $request->merge(['tarif_lembur_per_jam' => $this->cleanNumber($request->tarif_lembur_per_jam)]);
        }

        $validated = $request->validate([
            'nip' => 'required|string|max:30|unique:karyawan,nip',
            'outlet_id' => 'required|exists:outlet,id',
            'nama' => 'required|string|max:100',
            'jabatan' => 'required|string|max:50',
            'no_telepon' => 'nullable|string|max:20',
            'tanggal_masuk' => 'required|date',
            // per_jam juga sah: enum di tabel karyawan dan sp_hitung_penggajian
            // sudah mendukungnya, tapi validasi lama menolaknya sehingga gaji
            // per jam tidak pernah bisa disimpan.
            'tipe_gaji' => 'required|in:bulanan,harian,per_jam',
            'gaji_pokok' => 'required|numeric|min:0',
            'tarif_lembur_per_jam' => 'nullable|numeric|min:0',
            'bank' => 'nullable|string|max:50',
            'no_rekening' => 'nullable|string|max:50',
        ]);

        $validated['status'] = 'aktif';
        $validated['tarif_lembur_per_jam'] = $validated['tarif_lembur_per_jam'] ?? 0;

        Karyawan::create($validated);

        return redirect()->route('web.karyawan.index')->with('sukses', 'Data karyawan berhasil ditambahkan.');
    }

    public function show(Request $request, $id)
    {
        $karyawan = Karyawan::with('outlet')->find($id);

        if ($request->wantsJson() || $request->ajax()) {
            if (! $karyawan) {
                return response()->json(['pesan' => 'Karyawan tidak ditemukan.'], 404);
            }

            return response()->json($karyawan);
        }

        return redirect()->route('web.karyawan.index');
    }

    public function update(Request $request, $id)
    {
        $karyawan = Karyawan::findOrFail($id);

        if ($request->has('gaji_pokok')) {
            $request->merge(['gaji_pokok' => $this->cleanNumber($request->gaji_pokok)]);
        }
        if ($request->has('tarif_lembur_per_jam') && $request->tarif_lembur_per_jam !== null && $request->tarif_lembur_per_jam !== '') {
            $request->merge(['tarif_lembur_per_jam' => $this->cleanNumber($request->tarif_lembur_per_jam)]);
        }

        if (empty($request->outlet_id)) {
            $request->merge(['outlet_id' => $karyawan->outlet_id]);
        }
        if (empty($request->nip)) {
            $request->merge(['nip' => $karyawan->nip]);
        }

        $validated = $request->validate([
            'outlet_id' => 'required|exists:outlet,id',
            'nip' => 'nullable|string|max:30|unique:karyawan,nip,'.$karyawan->id.',id',
            'nama' => 'required|string|max:100',
            'jabatan' => 'required|string|max:50',
            'no_telepon' => 'nullable|string|max:20',
            'tipe_gaji' => 'required|in:bulanan,harian,per_jam',
            'gaji_pokok' => 'required|numeric|min:0',
            'tarif_lembur_per_jam' => 'nullable|numeric|min:0',
            'status' => 'required|in:aktif,nonaktif',
            'bank' => 'nullable|string|max:50',
            'no_rekening' => 'nullable|string|max:50',
        ]);

        $validated['tarif_lembur_per_jam'] = $validated['tarif_lembur_per_jam'] ?? 0;

        $karyawan->update($validated);

        return redirect()->route('web.karyawan.index')->with('sukses', 'Data karyawan berhasil diperbarui.');
    }

    public function absensi(Request $request)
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
            ? Shift::where('outlet_id', $user->outlet_id)->orderBy('jam_mulai')->get()
            : Shift::all();

        $karyawanList = ($user && $user->isKasir())
            ? Karyawan::where('outlet_id', $user->outlet_id)->where('status', 'aktif')->orderBy('nama')->get()
            : Karyawan::where('status', 'aktif')->orderBy('nama')->get();

        $tanggal = (string) $request->query('tanggal', TanggalBisnis::tanggal());

        // Jadwal hari ini (ABS-02) tetap dimuat penuh: ukurannya kecil
        // (jumlah karyawan per hari) dan dipakai sebagai daftar master,
        // bukan tabel yang perlu server-side.
        $jadwalQuery = JadwalKaryawan::with(['karyawan', 'outlet', 'shift'])
            ->whereDate('tanggal', $tanggal);
        if ($selectedOutletId) {
            $jadwalQuery->where('outlet_id', $selectedOutletId);
        }
        $jadwalList = $jadwalQuery->get();

        return view('karyawan.absensi', compact('outlets', 'shifts', 'karyawanList', 'tanggal', 'jadwalList', 'selectedOutletId'));
    }

    public function storeJadwal(Request $request)
    {
        // Outlet diambil dari karyawan, bukan dikirim form. Form jadwal tidak
        // pernah punya input outlet_id — memintanya membuat penyimpanan jadwal
        // selalu ditolak, dan tabel jadwal_karyawan tetap kosong selamanya.
        $validated = $request->validate([
            'karyawan_id' => 'required|exists:karyawan,id',
            'shift_id' => 'required|exists:shift,id',
            'tanggal' => 'required|date',
        ]);

        $karyawan = Karyawan::findOrFail($validated['karyawan_id']);

        JadwalKaryawan::updateOrCreate(
            [
                'karyawan_id' => $validated['karyawan_id'],
                'tanggal' => $validated['tanggal'],
            ],
            [
                'outlet_id' => $karyawan->outlet_id,
                'shift_id' => $validated['shift_id'],
            ]
        );

        return back()->with('sukses', 'Jadwal shift karyawan berhasil disimpan.');
    }

    /**
     * Ubah jadwal shift seorang karyawan.
     *
     * Sebelumnya tidak ada: salah pilih shift berarti jadwal lama dihapus
     * lalu dibuat ulang, dan id-nya berubah — riwayat absensi yang merujuk
     * jadwal itu ikut hilang.
     */
    public function updateJadwal(Request $request, $id)
    {
        $jadwal = JadwalKaryawan::findOrFail($id);

        $validated = $request->validate([
            'shift_id' => 'required|exists:shift,id',
            'tanggal' => 'required|date',
            'outlet_id' => 'required|exists:outlet,id',
        ]);

        // Bentrok harus dicek PERSIS seperti UNIQUE (karyawan_id, tanggal,
        // shift_id) di database. Satu karyawan boleh punya dua shift di hari
        // yang sama (pagi + malam) — itu wajar untuk warung yang buka 2 sift.
        $bentrok = JadwalKaryawan::where('karyawan_id', $jadwal->karyawan_id)
            ->where('tanggal', $validated['tanggal'])
            ->where('shift_id', $validated['shift_id'])
            ->where('id', '!=', $jadwal->id)
            ->exists();
        if ($bentrok) {
            return back()->with('error', 'Jadwal untuk karyawan, tanggal, dan shift ini sudah ada. Ubah yang sudah ada, jangan buat ganda.')->withInput();
        }

        $jadwal->update($validated);

        return back()->with('sukses', 'Jadwal shift berhasil diperbarui.');
    }

    public function destroyJadwal($id)
    {
        JadwalKaryawan::where('id', $id)->delete();

        return back()->with('sukses', 'Jadwal shift berhasil dihapus.');
    }

    public function tandaiAlpha(Request $request)
    {
        $tanggal = $request->input('tanggal', TanggalBisnis::tanggal());

        try {
            DB::statement('CALL sp_tandai_alpha(?)', [$tanggal]);

            return back()->with('sukses', "Pemeriksaan absensi selesai. Karyawan yang terjadwal namun tidak hadir pada tanggal $tanggal telah ditandai Alpha.");
        } catch (\Exception $e) {
            return back()->with('error', $this->dbProc->mapErrorMessage($e));
        }
    }

    public function storeAbsensiManual(Request $request)
    {
        $validated = $request->validate([
            'karyawan_id' => 'required|exists:karyawan,id',
            'tanggal' => 'required|date',
            'shift_id' => 'required|exists:shift,id',
            'clock_in' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'clock_out' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'status' => 'required|in:hadir,telat,izin,sakit,cuti,alpha,libur',
            'catatan' => 'required|string|max:255',
        ]);

        $user = auth()->user();
        $kar = Karyawan::findOrFail($validated['karyawan_id']);

        $jamIn = ! empty($validated['clock_in']) ? ($validated['tanggal'].' '.$validated['clock_in'].(strlen($validated['clock_in']) == 5 ? ':00' : '')) : null;
        $jamOut = ! empty($validated['clock_out']) ? ($validated['tanggal'].' '.$validated['clock_out'].(strlen($validated['clock_out']) == 5 ? ':00' : '')) : null;
        $durasiMenit = 0;

        if ($jamIn && $jamOut) {
            $dtIn = Carbon::parse($jamIn);
            $dtOut = Carbon::parse($jamOut);
            if ($dtOut->lt($dtIn)) {
                $dtOut->addDay();
                $jamOut = $dtOut->format('Y-m-d H:i:s');
            }
            $durasiMenit = (int) $dtIn->diffInMinutes($dtOut);
        }

        Absensi::updateOrCreate(
            [
                'karyawan_id' => $validated['karyawan_id'],
                'tanggal' => $validated['tanggal'],
                'shift_id' => $validated['shift_id'],
            ],
            [
                'outlet_id' => $kar->outlet_id,
                'clock_in' => $jamIn,
                'clock_out' => $jamOut,
                'durasi_menit' => $durasiMenit,
                'status' => $validated['status'],
                'catatan' => $validated['catatan'].' (Input Manual Admin)',
                'diinput_oleh' => $user->id,
            ]
        );

        return back()->with('sukses', 'Data absensi manual berhasil disimpan.');
    }

    public function penggajian(Request $request)
    {
        $penggajian = Penggajian::with('details.karyawan')
            ->orderByDesc('periode_mulai')
            ->paginate(10);

        return view('karyawan.penggajian', compact('penggajian'));
    }

    public function buatPenggajian(Request $request)
    {
        $validated = $request->validate([
            'periode_mulai' => 'required|date',
            'periode_selesai' => 'required|date|after_or_equal:periode_mulai',
            'keterangan' => 'nullable|string|max:255',
        ]);

        $sudahAda = Penggajian::where('periode_mulai', $validated['periode_mulai'])
            ->where('periode_selesai', $validated['periode_selesai'])
            ->exists();
        if ($sudahAda) {
            return back()->withInput()->with('error', 'Penggajian untuk rentang periode tersebut sudah dibuat.');
        }

        $user = auth()->user();

        $gaji = Penggajian::create([
            'periode_mulai' => $validated['periode_mulai'],
            'periode_selesai' => $validated['periode_selesai'],
            'keterangan' => $validated['keterangan'] ?? ('Gaji '.date('F Y', strtotime($validated['periode_mulai']))),
            'status' => 'draft',
            'dibuat_oleh' => $user->id,
        ]);

        try {
            DB::statement('CALL sp_hitung_penggajian(?)', [$gaji->id]);

            return redirect()->route('web.karyawan.penggajian.show', $gaji->id)
                ->with('sukses', 'Draft penggajian berhasil dibuat dan dikalkulasi.');
        } catch (\Exception $e) {
            return back()->with('error', $this->dbProc->mapErrorMessage($e));
        }
    }

    public function showPenggajian($id)
    {
        $penggajian = Penggajian::with(['details.karyawan', 'details.outlet'])->findOrFail($id);

        $slipGaji = DB::table('v_slip_gaji')
            ->where('penggajian_id', $id)
            ->get();

        $rekapOutlet = DB::table('v_rekap_gaji_outlet')
            ->where('penggajian_id', $id)
            ->get();

        $bonuses = Bonus::with('karyawan')
            ->where(function ($q) use ($penggajian) {
                $q->where('penggajian_id', $penggajian->id)
                    ->orWhere(function ($sub) use ($penggajian) {
                        $sub->whereNull('penggajian_id')
                            ->whereBetween('tanggal', [$penggajian->periode_mulai, $penggajian->periode_selesai]);
                    });
            })
            ->get();

        $karyawanList = Karyawan::where('status', 'aktif')->orderBy('nama')->get();

        return view('karyawan.penggajian-show', compact('penggajian', 'slipGaji', 'rekapOutlet', 'bonuses', 'karyawanList'));
    }

    public function updateDetailPenggajian(Request $request, $id, $detailId)
    {
        $penggajian = Penggajian::findOrFail($id);
        if ($penggajian->status !== 'draft') {
            return back()->with('error', 'Hanya penggajian status draft yang dapat disesuaikan.');
        }

        if ($request->has('tunjangan')) {
            $request->merge(['tunjangan' => $this->cleanNumber($request->tunjangan)]);
        }
        if ($request->has('potongan_lain')) {
            $request->merge(['potongan_lain' => $this->cleanNumber($request->potongan_lain)]);
        }
        if ($request->has('bonus_manual')) {
            $request->merge(['bonus_manual' => $this->cleanNumber($request->bonus_manual)]);
        }

        $validated = $request->validate([
            'tunjangan' => 'nullable|numeric|min:0',
            'potongan_lain' => 'nullable|numeric|min:0',
            'bonus_manual' => 'nullable|numeric|min:0',
            'catatan' => 'nullable|string|max:255',
        ]);

        $sebelum = PenggajianDetail::where('penggajian_id', $id)
            ->where('id', $detailId)
            ->first(['id', 'tunjangan', 'potongan_lain', 'bonus_manual', 'catatan']);

        PenggajianDetail::where('penggajian_id', $id)
            ->where('id', $detailId)
            ->update([
                'tunjangan' => $validated['tunjangan'] ?? 0,
                'potongan_lain' => $validated['potongan_lain'] ?? 0,
                'bonus_manual' => $validated['bonus_manual'] ?? 0,
                'catatan' => $validated['catatan'] ?? null,
            ]);

        // Nominal gaji adalah angka yang paling mudah diubah tanpa jejak.
        // Simpan nilai lama dan baru supaya selisihnya bisa ditelusuri, bukan
        // sekadar "ada yang diubah".
        // Simpan nilai lama dan baru supaya selisihnya bisa ditelusuri, bukan
        // sekadar "ada yang diubah".
        JejakAudit::catat(
            'penggajian.penyesuaian',
            'penggajian_detail',
            $detailId,
            'Penyesuaian tunjangan/potongan/bonus slip gaji',
            $sebelum ? (array) $sebelum : [],
            [
                'tunjangan' => $validated['tunjangan'] ?? 0,
                'potongan_lain' => $validated['potongan_lain'] ?? 0,
                'bonus_manual' => $validated['bonus_manual'] ?? 0,
                'catatan' => $validated['catatan'] ?? null,
            ],
            ['tunjangan', 'potongan_lain', 'bonus_manual', 'catatan']
        );

        return back()->with('sukses', 'Penyesuaian tunjangan & potongan karyawan berhasil disimpan.');
    }

    public function cetakSlipGaji($id, $detailId)
    {
        $penggajian = Penggajian::findOrFail($id);
        $detail = PenggajianDetail::with(['karyawan', 'outlet'])->findOrFail($detailId);

        return view('karyawan.slip-gaji-print', compact('penggajian', 'detail'));
    }

    public function exportCsvPenggajian($id)
    {
        $penggajian = Penggajian::findOrFail($id);
        $slipGaji = DB::table('v_slip_gaji')->where('penggajian_id', $id)->get();

        $filename = 'rekap_gaji_periode_'.$penggajian->periode_mulai->format('Y_m_d').'.csv';

        $headers = [
            'Content-type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=$filename",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($slipGaji, $penggajian) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['LAPORAN GAJI KARYAWAN - BANG AMIR KEBAB']);
            fputcsv($handle, ['Periode', $penggajian->periode_mulai->format('d/m/Y').' - '.$penggajian->periode_selesai->format('d/m/Y')]);
            fputcsv($handle, ['Status', strtoupper($penggajian->status)]);
            fputcsv($handle, []);
            fputcsv($handle, ['NIP', 'Nama Karyawan', 'Jabatan', 'Outlet', 'Hadir (Hari)', 'Gaji Pokok', 'Lembur', 'Tunjangan', 'Bonus', 'Pot. Telat', 'Pot. Alpha', 'Pot. Lain', 'Gaji Bersih']);

            foreach ($slipGaji as $s) {
                fputcsv($handle, [
                    $s->nip,
                    $s->karyawan,
                    $s->jabatan,
                    $s->outlet,
                    $s->hari_hadir,
                    $s->gaji_pokok,
                    $s->lembur,
                    $s->tunjangan,
                    $s->bonus,
                    $s->potongan_telat,
                    $s->potongan_alpha,
                    $s->potongan_lain ?? 0,
                    $s->gaji_bersih,
                ]);
            }
            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function hitungUlangPenggajian($id)
    {
        $penggajian = Penggajian::findOrFail($id);
        if ($penggajian->status !== 'draft') {
            return back()->with('error', 'Hanya penggajian berstatus draft yang bisa dihitung ulang.');
        }

        try {
            DB::statement('CALL sp_hitung_penggajian(?)', [$id]);

            return back()->with('sukses', 'Perhitungan penggajian berhasil diperbarui.');
        } catch (\Exception $e) {
            return back()->with('error', $this->dbProc->mapErrorMessage($e));
        }
    }

    public function finalkanPenggajian($id)
    {
        $penggajian = Penggajian::findOrFail($id);
        if ($penggajian->status !== 'draft') {
            return back()->with('error', 'Penggajian sudah final.');
        }

        try {
            DB::statement('CALL sp_finalkan_penggajian(?)', [$id]);

            // Finalisasi tidak bisa dibatalkan, jadi siapa yang menekan
            // tombolnya harus tercatat.
            JejakAudit::catat(
                'penggajian.finalisasi',
                'penggajian',
                $id,
                'Periode penggajian '.$penggajian->periode_mulai->format('d/m/Y').' - '
                    .$penggajian->periode_selesai->format('d/m/Y').' difinalkan',
                ['status' => 'draft'],
                ['status' => 'final']
            );

            return back()->with('sukses', 'Penggajian berhasil difinalkan!');
        } catch (\Exception $e) {
            return back()->with('error', $this->dbProc->mapErrorMessage($e));
        }
    }

    public function destroyPenggajian($id)
    {
        $penggajian = Penggajian::findOrFail($id);
        if ($penggajian->status !== 'draft') {
            return back()->with('error', 'Hanya periode penggajian berstatus DRAFT yang dapat dihapus.');
        }

        try {
            DB::transaction(function () use ($penggajian, $id) {
                DB::table('penggajian_detail')->where('penggajian_id', $id)->delete();
                $penggajian->delete();
            });

            return redirect()->route('web.karyawan.penggajian')->with('sukses', 'Draft periode penggajian berhasil dihapus.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus draft penggajian: '.$e->getMessage());
        }
    }

    public function destroy($id)
    {
        $karyawan = Karyawan::findOrFail($id);

        $hasAbsensi = DB::table('absensi')->where('karyawan_id', $id)->exists();
        $hasGaji = DB::table('penggajian_detail')->where('karyawan_id', $id)->exists();
        $hasUser = DB::table('pengguna')->where('karyawan_id', $id)->exists();

        if ($hasAbsensi || $hasGaji || $hasUser) {
            $karyawan->update(['status' => 'nonaktif']);

            return redirect()->route('web.karyawan.index')
                ->with('sukses', 'Karyawan memiliki riwayat absensi, penggajian, atau akun pengguna. Status berhasil diubah menjadi Nonaktif.');
        }

        DB::transaction(function () use ($karyawan, $id) {
            JadwalKaryawan::where('karyawan_id', $id)->delete();
            $karyawan->delete();
        });

        return redirect()->route('web.karyawan.index')->with('sukses', 'Data karyawan berhasil dihapus permanen.');
    }

    public function storeBonus(Request $request)
    {
        if ($request->has('jumlah')) {
            $request->merge(['jumlah' => $this->cleanNumber($request->input('jumlah'))]);
        }

        $validated = $request->validate([
            'karyawan_id' => 'required|exists:karyawan,id',
            'tanggal' => 'required|date',
            'jumlah' => 'required|numeric|min:1',
            'alasan' => 'required|string|max:255',
            'penggajian_id' => 'nullable|exists:penggajian,id',
        ]);

        $validated['dibuat_oleh'] = auth()->id();

        $bonus = Bonus::create($validated);

        JejakAudit::catat(
            'karyawan.bonus',
            'bonus',
            $bonus->id,
            'Catat bonus untuk karyawan ID '.$bonus->karyawan_id.': Rp '.number_format($bonus->jumlah, 0, ',', '.'),
            [],
            $bonus->toArray()
        );

        // Jika dicatat dari dalam draft penggajian, jalankan hitung ulang otomatis
        if (! empty($validated['penggajian_id'])) {
            try {
                DB::statement('CALL sp_hitung_penggajian(?)', [$validated['penggajian_id']]);
            } catch (\Exception $e) {
                // Abaikan jika ada peringatan non-kritis
            }
        }

        return back()->with('sukses', 'Bonus karyawan berhasil dicatat.');
    }

    public function destroyBonus($id)
    {
        $bonus = Bonus::findOrFail($id);

        if ($bonus->penggajian && $bonus->penggajian->status === 'final') {
            return back()->with('error', 'Bonus tidak dapat dihapus karena periode penggajian sudah difinalkan.');
        }

        $penggajianId = $bonus->penggajian_id;
        $bonus->delete();

        if ($penggajianId) {
            try {
                DB::statement('CALL sp_hitung_penggajian(?)', [$penggajianId]);
            } catch (\Exception $e) {
                // Abaikan jika ada peringatan non-kritis
            }
        }

        return back()->with('sukses', 'Bonus berhasil dihapus.');
    }
}
