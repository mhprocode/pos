<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Absensi;
use App\Models\AturanBonus;
use App\Models\Bahan;
use App\Models\BiayaOperasional;
use App\Models\GaleriLanding;
use App\Models\JadwalKaryawan;
use App\Models\Karyawan;
use App\Models\KasShift;
use App\Models\MetodeBayar;
use App\Models\Outlet;
use App\Models\OutletTime;
use App\Models\Pembelian;
use App\Models\Pengaturan;
use App\Models\PenggajianDetail;
use App\Models\Pengguna;
use App\Models\Pesanan;
use App\Models\Produk;
use App\Models\ProdukOutlet;
use App\Models\Shift;
use App\Models\StokBahan;
use App\Models\StokShift;
use App\Support\FotoProduk;
use App\Support\JejakAudit;
use App\Support\KunciOutlet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PengaturanController extends Controller
{
    private function ensureOutletTimesExist(Outlet $outlet): void
    {
        $days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        $existing = OutletTime::where('id_outlet', $outlet->id)->pluck('hari')->toArray();
        foreach ($days as $day) {
            if (! in_array($day, $existing)) {
                $waktuBuka = ($day === 'Jumat') ? '13:00:00' : '10:00:00';
                $waktuTutup = in_array($day, ['Jumat', 'Sabtu', 'Minggu']) ? '23:00:00' : '22:00:00';
                OutletTime::create([
                    'id_outlet' => $outlet->id,
                    'hari' => $day,
                    'waktu_buka' => $waktuBuka,
                    'waktu_tutup' => $waktuTutup,
                    'status' => true,
                ]);
            }
        }
    }

    public function index()
    {
        $outlets = Outlet::with('outletTimes')->get();
        foreach ($outlets as $ot) {
            if ($ot->outletTimes->count() < 7) {
                $this->ensureOutletTimesExist($ot);
            }
        }
        $outlets->load('outletTimes');

        $metodeList = MetodeBayar::all();
        $shifts = Shift::with('outlet')->get();
        $penggunaList = Pengguna::with(['karyawan', 'outlet'])->orderBy('id')->get();
        $karyawanList = Karyawan::where('status', 'aktif')->orderBy('nama')->get();
        $aturanBonusList = AturanBonus::with('outlet')->get();
        $galeriList = GaleriLanding::orderBy('urutan')->orderBy('id')->get();

        $settings = Pengaturan::pluck('nilai', 'kunci');

        return view('pengaturan.index', compact('outlets', 'metodeList', 'shifts', 'penggunaList', 'karyawanList', 'settings', 'aturanBonusList', 'galeriList'));
    }

    public function storeOutlet(Request $request)
    {
        if ($request->filled('latitude')) {
            $request->merge(['latitude' => $this->cleanDecimal($request->latitude)]);
        }
        if ($request->filled('longitude')) {
            $request->merge(['longitude' => $this->cleanDecimal($request->longitude)]);
        }

        $validated = $request->validate([
            'kode' => 'required|string|max:20|unique:outlet,kode',
            'nama' => 'required|string|max:100',
            'alamat' => 'nullable|string|max:255',
            'no_telepon' => 'nullable|string|max:20',
            'footer_struk' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'radius_meter' => 'nullable|integer|min:10',
            'pajak_persen' => 'nullable|numeric|min:0|max:100',
            'jam_buka_standar' => 'nullable|string',
            'jam_tutup_standar' => 'nullable|string',
        ]);

        $validated['aktif'] = true;
        $validated['radius_meter'] = $validated['radius_meter'] ?? 100;
        $jamBuka = ! empty($validated['jam_buka_standar']) ? $validated['jam_buka_standar'] : '10:00:00';
        $jamTutup = ! empty($validated['jam_tutup_standar']) ? $validated['jam_tutup_standar'] : '22:00:00';

        DB::transaction(function () use ($validated, $jamBuka, $jamTutup) {
            $outlet = Outlet::create([
                'kode' => $validated['kode'],
                'nama' => $validated['nama'],
                'alamat' => $validated['alamat'] ?? null,
                'no_telepon' => $validated['no_telepon'] ?? null,
                'footer_struk' => $validated['footer_struk'] ?? null,
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'radius_meter' => $validated['radius_meter'] ?? 100,
                'pajak_persen' => $validated['pajak_persen'] ?? null,
                'aktif' => true,
            ]);

            // Inisialisasi 7 Hari Jam Buka Operasional (outlet_time)
            $days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
            foreach ($days as $day) {
                OutletTime::create([
                    'id_outlet' => $outlet->id,
                    'hari' => $day,
                    'waktu_buka' => $jamBuka,
                    'waktu_tutup' => $jamTutup,
                    'status' => true,
                ]);
            }

            // Inisialisasi Shift standar untuk outlet baru (Shift 1 & Shift 2)
            Shift::create([
                'outlet_id' => $outlet->id,
                'nama' => 'Shift 1 (Pagi)',
                'jam_mulai' => '09:00:00',
                'jam_selesai' => '16:00:00',
                'toleransi_telat_menit' => 15,
                'aktif' => true,
            ]);

            Shift::create([
                'outlet_id' => $outlet->id,
                'nama' => 'Shift 2 (Malam)',
                'jam_mulai' => '16:00:00',
                'jam_selesai' => '23:00:00',
                'toleransi_telat_menit' => 15,
                'aktif' => true,
            ]);

            // Inisialisasi produk_outlet untuk semua produk aktif
            $produkList = Produk::where('aktif', true)->get();
            foreach ($produkList as $p) {
                ProdukOutlet::create([
                    'outlet_id' => $outlet->id,
                    'produk_id' => $p->id_produk,
                    'harga_jual' => $p->harga_jual,
                    'harga_online' => $p->harga_online,
                    'tersedia' => true,
                    'habis_manual' => false,
                ]);
            }

            // Inisialisasi stok_bahan untuk semua bahan baku
            $bahanList = Bahan::where('aktif', true)->get();
            foreach ($bahanList as $b) {
                StokBahan::firstOrCreate(
                    ['outlet_id' => $outlet->id, 'bahan_id' => $b->id_bahan],
                    ['jumlah' => 0, 'stok_minimum' => $b->stok_minimum_bawaan]
                );
            }
        });

        return back()->with('sukses', 'Outlet cabang baru berhasil ditambahkan beserta jam operasional 7 hari, shift kerja, dan inisialisasi menu produk.');
    }

    public function updateOutlet(Request $request, $id)
    {
        $outlet = Outlet::findOrFail($id);

        if ($request->filled('latitude')) {
            $request->merge(['latitude' => $this->cleanDecimal($request->latitude)]);
        }
        if ($request->filled('longitude')) {
            $request->merge(['longitude' => $this->cleanDecimal($request->longitude)]);
        }

        $validated = $request->validate([
            'nama' => 'required|string|max:100',
            'alamat' => 'nullable|string|max:255',
            'no_telepon' => 'nullable|string|max:20',
            'footer_struk' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'radius_meter' => 'nullable|integer|min:10',
            'pajak_persen' => 'nullable|numeric|min:0|max:100',
            'aktif' => 'nullable',
        ]);

        $validated['aktif'] = $request->has('aktif') && ($request->aktif == '1' || $request->aktif === true || $request->aktif === 'on');
        $validated['radius_meter'] = $validated['radius_meter'] ?? 100;

        $outlet->update($validated);

        return back()->with('sukses', 'Profil, status operasional, dan koordinat outlet '.$outlet->nama.' berhasil diperbarui.');
    }

    public function toggleOutlet($id)
    {
        $outlet = Outlet::findOrFail($id);
        $outlet->aktif = ! $outlet->aktif;
        $outlet->save();

        $statusText = $outlet->aktif ? 'diaktifkan & dibuka kembali' : 'ditutup / dinonaktifkan sementara';

        return back()->with('sukses', "Status cabang outlet {$outlet->nama} berhasil {$statusText}.");
    }

    public function getJamOperasional($id)
    {
        $outlet = Outlet::with('outletTimes')->findOrFail($id);
        $this->ensureOutletTimesExist($outlet);
        $outlet->load('outletTimes');

        return response()->json([
            'sukses' => true,
            'outlet' => [
                'id' => $outlet->id,
                'nama' => $outlet->nama,
                'kode' => $outlet->kode,
                'aktif' => $outlet->aktif,
            ],
            'jadwal' => $outlet->jadwal_terurut->map(function ($t) {
                return [
                    'id_outlet_time' => $t->id_outlet_time,
                    'hari' => $t->hari,
                    'waktu_buka' => substr($t->waktu_buka, 0, 5),
                    'waktu_tutup' => substr($t->waktu_tutup, 0, 5),
                    'status' => (bool) $t->status,
                ];
            }),
        ]);
    }

    public function updateJamOperasional(Request $request, $id)
    {
        $outlet = Outlet::findOrFail($id);

        $validated = $request->validate([
            'jadwal' => 'required|array',
            'jadwal.*.hari' => 'required|in:Senin,Selasa,Rabu,Kamis,Jumat,Sabtu,Minggu',
            'jadwal.*.waktu_buka' => 'nullable|string',
            'jadwal.*.waktu_tutup' => 'nullable|string',
            'jadwal.*.status' => 'nullable',
        ]);

        DB::transaction(function () use ($outlet, $validated) {
            foreach ($validated['jadwal'] as $row) {
                $isBuka = ! empty($row['status']) && ($row['status'] == '1' || $row['status'] === true || $row['status'] === 'on');
                OutletTime::updateOrCreate(
                    [
                        'id_outlet' => $outlet->id,
                        'hari' => $row['hari'],
                    ],
                    [
                        'waktu_buka' => ! empty($row['waktu_buka']) ? $row['waktu_buka'] : '10:00:00',
                        'waktu_tutup' => ! empty($row['waktu_tutup']) ? $row['waktu_tutup'] : '22:00:00',
                        'status' => $isBuka,
                    ]
                );
            }
        });

        if ($request->wantsJson()) {
            return response()->json(['sukses' => true, 'pesan' => 'Jadwal jam buka & operasional 7 hari berhasil disimpan.']);
        }

        return back()->with('sukses', "Jadwal jam buka & operasional 7 hari outlet {$outlet->nama} berhasil disimpan.");
    }

    public function destroyOutlet($id)
    {
        $outlet = Outlet::findOrFail($id);

        // Semua tabel yang menunjuk outlet diperiksa, bukan hanya pesanan.
        // Pembelian, kas laci, form stok, absensi, dan biaya operasional juga
        // memakai foreign key tanpa cascade — tanpa pemeriksaan ini, menghapus
        // outlet yang pernah dipakai berhenti sebagai halaman error SQL.
        $punyaRiwayat = Pesanan::where('outlet_id', $id)->exists()
            || Pembelian::where('outlet_id', $id)->exists()
            || KasShift::where('outlet_id', $id)->exists()
            || StokShift::where('outlet_id', $id)->exists()
            || Absensi::where('outlet_id', $id)->exists()
            || BiayaOperasional::where('outlet_id', $id)->exists()
            || JadwalKaryawan::where('outlet_id', $id)->exists()
            || Karyawan::where('outlet_id', $id)->exists()
            || Pengguna::where('outlet_id', $id)->exists()
            || PenggajianDetail::where('outlet_id', $id)->exists();

        if ($punyaRiwayat) {
            $outlet->update(['aktif' => false]);

            return back()->with('sukses', 'Outlet memiliki riwayat transaksi atau data operasional. Status outlet telah dinonaktifkan, bukan dihapus.');
        }

        DB::transaction(function () use ($outlet, $id) {
            Shift::where('outlet_id', $id)->delete();
            OutletTime::where('id_outlet', $id)->delete();
            ProdukOutlet::where('outlet_id', $id)->delete();
            StokBahan::where('outlet_id', $id)->delete();
            $outlet->delete();
        });

        return back()->with('sukses', 'Outlet berhasil dihapus permanen.');
    }

    /**
     * Aturan jam shift, dipakai store & update supaya tidak pernah berbeda.
     *
     * Kolomnya bertipe TIME, tapi validasi lama hanya `required|string`:
     * nilai seperti "pagi" atau "25:00" lolos validasi lalu gagal di level DB.
     * Sekarang formatnya ditegakkan di sini, lengkap dengan pesan bahasa Indonesia.
     */
    private function validasiShift(Request $request, bool $wajibOutlet): array
    {
        // date_format menerima beberapa format sekaligus (dipisah koma), jadi
        // "09:00" dari <input type=time> maupun "09:00:00" dari seed sama-sama sah.
        $aturan = [
            'nama' => $wajibOutlet
                ? ['required', 'string', 'max:50']
                : ['nullable', 'string', 'max:50'],
            'jam_mulai' => ['required', 'date_format:H:i,H:i:s'],
            'jam_selesai' => ['required', 'date_format:H:i,H:i:s'],
            'toleransi_telat_menit' => [$wajibOutlet ? 'required' : 'nullable', 'integer', 'min:0', 'max:600'],
        ];

        if ($wajibOutlet) {
            $aturan['outlet_id'] = ['required', 'exists:outlet,id'];
        } else {
            $aturan['aktif'] = ['nullable'];
        }

        return $request->validate($aturan, [
            'jam_mulai.date_format' => 'Jam mulai harus dalam format HH:MM (contoh 09:00).',
            'jam_selesai.date_format' => 'Jam selesai harus dalam format HH:MM (contoh 17:00).',
            'toleransi_telat_menit.required' => 'Toleransi telat wajib diisi (boleh 0).',
            'toleransi_telat_menit.max' => 'Toleransi telat maksimal 600 menit (10 jam).',
        ]);
    }

    public function storeShift(Request $request)
    {
        $validated = $this->validasiShift($request, true);

        $validated['aktif'] = true;

        Shift::create($validated);

        return back()->with('sukses', 'Shift kerja baru berhasil ditambahkan.');
    }

    public function updateShift(Request $request, $id)
    {
        $shift = Shift::findOrFail($id);

        $validated = $this->validasiShift($request, false);

        if (empty($validated['nama'])) {
            unset($validated['nama']);
        }

        $validated['toleransi_telat_menit'] = $validated['toleransi_telat_menit'] ?? 0;

        if ($request->has('aktif')) {
            $validated['aktif'] = ($request->aktif == '1' || $request->aktif === true || $request->aktif === 'on');
        }

        $shift->update($validated);

        return back()->with('sukses', 'Pengaturan nama shift, jam kerja, dan toleransi telat berhasil disimpan.');
    }

    public function toggleShift($id)
    {
        $shift = Shift::findOrFail($id);
        $shift->aktif = ! $shift->aktif;
        $shift->save();

        $statusText = $shift->aktif ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('sukses', "Shift {$shift->nama} berhasil {$statusText}.");
    }

    public function destroyShift($id)
    {
        $shift = Shift::findOrFail($id);

        $hasAbsensi = Absensi::where('shift_id', $id)->exists();
        $hasJadwal = JadwalKaryawan::where('shift_id', $id)->exists();
        $hasKas = KasShift::where('shift_id', $id)->exists();
        // Penjualan dan form stok shift juga menunjuk shift ini. Keduanya
        // dihitung di laporan omzet per shift — menghapusnya akan membuat
        // rujukan itu yatim, jadi shift-nya cukup dinonaktifkan.
        $hasPesanan = Pesanan::where('shift_id', $id)->exists();
        $hasStokShift = StokShift::where('shift_id', $id)->exists();

        if ($hasAbsensi || $hasJadwal || $hasKas || $hasPesanan || $hasStokShift) {
            $shift->update(['aktif' => false]);

            return back()->with('sukses', 'Shift memiliki riwayat absensi, jadwal, penjualan, atau form stok. Shift telah dinonaktifkan.');
        }

        $shift->delete();

        return back()->with('sukses', 'Shift kerja berhasil dihapus.');
    }

    public function storeAturanBonus(Request $request)
    {
        if ($request->has('omset_min')) {
            $request->merge(['omset_min' => $this->cleanNumber($request->omset_min)]);
        }
        if ($request->filled('nominal')) {
            $request->merge(['nominal' => $this->cleanNumber($request->nominal)]);
        }
        if ($request->filled('persen')) {
            $request->merge(['persen' => $this->cleanDecimal($request->persen)]);
        }
        if (empty($request->outlet_id)) {
            $request->merge(['outlet_id' => null]);
        }

        $validated = $request->validate([
            'nama' => 'required|string|max:100',
            'outlet_id' => 'nullable|exists:outlet,id',
            'tipe' => 'required|in:persen_omset,target_omset',
            'omset_min' => 'required|numeric|min:0',
            'persen' => 'nullable|numeric|min:0|max:100',
            'nominal' => 'nullable|numeric|min:0',
            'pembagian' => 'required|in:rata,sesuai_hari_hadir,per_orang',
            'min_hari_hadir' => 'nullable|integer|min:0',
            'berlaku_mulai' => 'nullable|date',
        ]);

        $validated['outlet_id'] = ! empty($validated['outlet_id']) ? $validated['outlet_id'] : null;
        $validated['persen'] = $validated['persen'] ?? 0;
        $validated['nominal'] = $validated['nominal'] ?? 0;
        $validated['min_hari_hadir'] = $validated['min_hari_hadir'] ?? 0;
        $validated['berlaku_mulai'] = $validated['berlaku_mulai'] ?? date('Y-m-d');
        $validated['aktif'] = true;

        AturanBonus::create($validated);

        return back()->with('sukses', 'Aturan bonus omset berhasil ditambahkan.');
    }

    public function updateAturanBonus(Request $request, $id)
    {
        $aturan = AturanBonus::findOrFail($id);

        if ($request->has('omset_min')) {
            $request->merge(['omset_min' => $this->cleanNumber($request->omset_min)]);
        }
        if ($request->filled('nominal')) {
            $request->merge(['nominal' => $this->cleanNumber($request->nominal)]);
        }
        if ($request->filled('persen')) {
            $request->merge(['persen' => $this->cleanDecimal($request->persen)]);
        }
        if (empty($request->outlet_id)) {
            $request->merge(['outlet_id' => null]);
        }

        $validated = $request->validate([
            'nama' => 'required|string|max:100',
            'outlet_id' => 'nullable|exists:outlet,id',
            'tipe' => 'required|in:persen_omset,target_omset',
            'omset_min' => 'required|numeric|min:0',
            'persen' => 'nullable|numeric|min:0|max:100',
            'nominal' => 'nullable|numeric|min:0',
            'pembagian' => 'required|in:rata,sesuai_hari_hadir,per_orang',
            'min_hari_hadir' => 'nullable|integer|min:0',
            'berlaku_mulai' => 'nullable|date',
        ]);

        $validated['outlet_id'] = ! empty($validated['outlet_id']) ? $validated['outlet_id'] : null;
        $validated['persen'] = $validated['persen'] ?? 0;
        $validated['nominal'] = $validated['nominal'] ?? 0;
        $validated['min_hari_hadir'] = $validated['min_hari_hadir'] ?? 0;
        $validated['berlaku_mulai'] = $validated['berlaku_mulai'] ?? ($aturan->berlaku_mulai ? $aturan->berlaku_mulai->format('Y-m-d') : date('Y-m-d'));

        $aturan->update($validated);

        return back()->with('sukses', 'Aturan bonus omset berhasil diperbarui.');
    }

    public function destroyAturanBonus($id)
    {
        AturanBonus::where('id', $id)->delete();

        return back()->with('sukses', 'Aturan bonus berhasil dihapus.');
    }

    public function updatePengaturan(Request $request)
    {
        if ($request->has('pajak_persen')) {
            $request->merge(['pajak_persen' => $this->cleanDecimal($request->pajak_persen)]);
        }
        if ($request->has('potongan_telat_per_menit')) {
            $request->merge(['potongan_telat_per_menit' => $this->cleanNumber($request->potongan_telat_per_menit)]);
        }
        if ($request->has('hari_kerja_per_bulan')) {
            $request->merge(['hari_kerja_per_bulan' => $this->cleanNumber($request->hari_kerja_per_bulan)]);
        }
        foreach (['diskon_maks_persen', 'diskon_wajib_alasan_persen'] as $kunci) {
            if ($request->has($kunci)) {
                $request->merge([$kunci => $this->cleanDecimal($request->input($kunci))]);
            }
        }

        $validated = $request->validate([
            'pajak_persen' => 'required|numeric|min:0|max:100',
            'potongan_telat_per_menit' => 'required|numeric|min:0',
            'hari_kerja_per_bulan' => 'required|integer|min:1|max:31',
            // Plafon diskon harus di atas ambang "wajib alasan", kalau tidak
            // ada rentang diskon yang berarti wajib menulis alasan.
            'diskon_maks_persen' => 'required|numeric|min:0|max:100',
            'diskon_wajib_alasan_persen' => 'required|numeric|min:0|max:100',
        ]);

        if ((float) $validated['diskon_wajib_alasan_persen'] > (float) $validated['diskon_maks_persen']) {
            return back()->with('error', 'Ambang alasan diskon tidak boleh lebih besar dari batas maksimal diskon.');
        }

        $sebelum = Pengaturan::whereIn('kunci', array_keys($validated))
            ->pluck('nilai', 'kunci')->all();

        foreach ($validated as $key => $val) {
            Pengaturan::updateOrCreate(
                ['kunci' => $key],
                ['nilai' => (string) $val]
            );
        }

        // Pengaturan sistem berubah -> seluruh perhitungan gaji, pajak, dan
        // diskon ikut berubah. Tanpa jejak, tidak ada yang bisa menjelaskan
        // kenapa slip gaji bulan ini berbeda dari bulan lalu.
        $berubah = array_filter(
            array_keys($validated),
            fn ($k) => (string) ($sebelum[$k] ?? null) !== (string) $validated[$k]
        );

        if ($berubah !== []) {
            JejakAudit::catat(
                'pengaturan.sistem',
                'pengaturan',
                null,
                'Perubahan pengaturan sistem: '.implode(', ', $berubah),
                array_intersect_key($sebelum, array_flip($berubah)),
                array_intersect_key($validated, array_flip($berubah))
            );
        }

        return back()->with('sukses', 'Pengaturan sistem berhasil diperbarui.');
    }

    /**
     * Tetapkan atau hapus PIN outlet.
     *
     * PIN disimpan sebagai hash. owner tidak pernah bisa membaca PIN yang
     * sudah ditetapkan kembali — hanya menggantinya, dan itu memang
     * perbedaan yang penting: kalau PIN bisa dibaca balik, ia bukan lagi
     * rahasia.
     */
    public function updatePinOutlet(Request $request, $id)
    {
        $outlet = Outlet::findOrFail($id);

        $validated = $request->validate([
            'pin' => 'nullable|string|min:4|max:32|not_regex:/[^0-9]/',
            'hapus_pin' => 'nullable|boolean',
        ], [
            'pin.min' => 'PIN minimal 4 angka.',
            'pin.not_regex' => 'PIN hanya boleh berisi angka.',
        ]);

        if ($request->boolean('hapus_pin')) {
            $sebelum = $outlet->punyaPin();
            $outlet->update([
                'pin_outlet' => null,
                'pin_ditetapkan_pada' => null,
                'pin_diubah_oleh' => null,
            ]);

            // Menaikkan atau mencabut PIN membuat semua kunci yang masih hidup
            // tidak berlaku lagi.
            KunciOutlet::tutup($request->user());

            JejakAudit::catat(
                'outlet.pin-dicabut',
                'outlet',
                $outlet->id,
                "PIN outlet {$outlet->nama} dicabut".($sebelum ? '' : ' (padanya memang belum ada)'),
                ['punya_pin' => $sebelum],
                ['punya_pin' => false]
            );

            return back()->with(
                'sukses',
                "PIN outlet {$outlet->nama} dicabut. Outlet itu sekarang tidak bisa dibuka sampai PIN baru ditetapkan."
            );
        }

        if (empty($validated['pin'])) {
            return back()->with('error', 'Isi PIN baru, atau centang hapus PIN.');
        }

        $sebelum = $outlet->punyaPin();

        $outlet->update([
            'pin_outlet' => Hash::make((string) $validated['pin']),
            'pin_ditetapkan_pada' => now(),
            'pin_diubah_oleh' => auth()->id(),
        ]);

        // PIN berubah = semua kunci hidup langsung tidak berlaku. Kalau tidak,
        // PIN lama masih bisa dipakai sampai masa berlakunya habis.
        KunciOutlet::tutup($request->user());

        JejakAudit::catat(
            $sebelum ? 'outlet.pin-diubah' : 'outlet.pin-ditetapkan',
            'outlet',
            $outlet->id,
            ($sebelum ? 'PIN diganti' : 'PIN ditetapkan')." untuk outlet {$outlet->nama}",
            ['punya_pin' => $sebelum],
            ['punya_pin' => true]
        );

        return back()->with('sukses', "PIN outlet {$outlet->nama} berhasil disimpan.");
    }

    public function storeMetodeBayar(Request $request)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:40|unique:metode_bayar,nama',
            'jenis' => 'required|in:tunai,non_tunai',
        ]);

        $validated['aktif'] = true;

        MetodeBayar::create($validated);

        return back()->with('sukses', 'Metode pembayaran baru berhasil ditambahkan.');
    }

    public function updateMetodeBayar(Request $request, $id)
    {
        $metode = MetodeBayar::findOrFail($id);

        $validated = $request->validate([
            'nama' => 'required|string|max:40|unique:metode_bayar,nama,'.$metode->id,
            'jenis' => 'required|in:tunai,non_tunai',
        ]);

        $metode->update($validated);

        return back()->with('sukses', 'Metode pembayaran berhasil diperbarui.');
    }

    public function toggleMetodeBayar($id)
    {
        $metode = MetodeBayar::findOrFail($id);
        $metode->aktif = ! $metode->aktif;
        $metode->save();

        return back()->with('sukses', 'Status metode pembayaran berhasil diubah.');
    }

    public function destroyMetodeBayar($id)
    {
        $metode = MetodeBayar::findOrFail($id);

        $hasOrders = Pesanan::where('metode_bayar_id', $id)->exists();
        if ($hasOrders) {
            $metode->aktif = false;
            $metode->save();

            return back()->with('sukses', 'Metode pembayaran memiliki riwayat transaksi. Status metode telah dinonaktifkan.');
        }

        $metode->delete();

        return back()->with('sukses', 'Metode pembayaran berhasil dihapus permanen.');
    }

    public function storePengguna(Request $request)
    {
        if (empty($request->outlet_id)) {
            $request->merge(['outlet_id' => null]);
        }
        if (empty($request->karyawan_id)) {
            $request->merge(['karyawan_id' => null]);
        }

        $validated = $request->validate([
            'username' => 'required|string|max:50|unique:pengguna,username',
            'password' => 'required|string|min:6',
            'peran' => 'required|in:owner,admin,kasir',
            'outlet_id' => 'nullable|exists:outlet,id',
            'karyawan_id' => 'nullable|exists:karyawan,id',
        ]);

        Pengguna::create([
            'username' => $validated['username'],
            'password_hash' => Hash::make($validated['password']),
            'peran' => $validated['peran'],
            'outlet_id' => ! empty($validated['outlet_id']) ? $validated['outlet_id'] : null,
            'karyawan_id' => ! empty($validated['karyawan_id']) ? $validated['karyawan_id'] : null,
            'aktif' => true,
            'wajib_ganti_password' => false,
        ]);

        return back()->with('sukses', 'Akun pengguna berhasil dibuat.');
    }

    public function updatePasswordPengguna(Request $request, $id)
    {
        $pengguna = Pengguna::findOrFail($id);

        $validated = $request->validate([
            'password' => 'required|string|min:6',
        ]);

        $pengguna->password_hash = Hash::make($validated['password']);
        $pengguna->save();

        return back()->with('sukses', 'Kata sandi pengguna berhasil direset.');
    }

    public function togglePengguna($id)
    {
        $pengguna = Pengguna::findOrFail($id);
        if ($pengguna->isOwner()) {
            return back()->with('error', 'Akun owner utama tidak dapat dinonaktifkan.');
        }

        $pengguna->aktif = ! $pengguna->aktif;
        $pengguna->save();

        return back()->with('sukses', 'Status akun pengguna berhasil diubah.');
    }

    /**
     * Ubah akun pengguna (nama, peran, outlet, karyawan).
     *
     * Sebelumnya tidak ada: mengubah kasir jadi admin hanya bisa lewat
     * HAPUS + BUAT, yang memutus id_pengguna dan semua riwayatnya. Password
     * SENGAJA tidak disentuh di sini — itu punya jalurnya sendiri
     * (updatePasswordPengguna) supaya form edit tidak bisa menimpa kata
     * sandi tanpa disadari.
     */
    public function updatePengguna(Request $request, $id)
    {
        $pengguna = Pengguna::findOrFail($id);

        $validated = $request->validate([
            'username' => 'required|string|max:50|unique:pengguna,username,'.$pengguna->id,
            'peran' => 'required|in:owner,admin,kasir',
            'outlet_id' => 'nullable|exists:outlet,id',
            'karyawan_id' => 'nullable|exists:karyawan,id',
        ]);

        // Jangan sampai owner utama kehilangan peran owner — itu bisa
        // mengunci semua orang dari halaman pengaturan.
        if ($pengguna->isOwner() && $validated['peran'] !== 'owner') {
            return back()->with('error', 'Peran owner utama tidak dapat diubah. Promote akun lain menjadi owner bila memang perlu.')->withInput();
        }

        // Terakhirnya owner? Jangan sampai tidak ada satu pun yang tersisa.
        if ($validated['peran'] === 'owner' && $pengguna->peran !== 'owner') {
            $ownerLain = Pengguna::where('peran', 'owner')->where('aktif', true)->exists();
            if ($ownerLain) {
                return back()->with('error', 'Sudah ada owner aktif lain. Hanya satu akun owner yang boleh aktif agar tidak bentrok saat menutup kas.')->withInput();
            }
        }

        // Database punya CHECK (peran <> 'kasir' OR outlet_id IS NOT NULL).
        // Tanpa guard ini, menurunkan admin jadi kasir sambil mengosongkan
        // outlet akan memicu error SQLSTATE -> 500, bukan pesan yang bisa dibaca.
        if ($validated['peran'] === 'kasir' && empty($validated['outlet_id'])) {
            return back()->with('error', 'Akun kasir wajib punya outlet — kasir hanya boleh membuka dan menutup kas di outletnya sendiri.')->withInput();
        }

        $pengguna->update([
            'username' => $validated['username'],
            'peran' => $validated['peran'],
            'outlet_id' => ! empty($validated['outlet_id']) ? $validated['outlet_id'] : null,
            'karyawan_id' => ! empty($validated['karyawan_id']) ? $validated['karyawan_id'] : null,
        ]);

        return back()->with('sukses', 'Akun pengguna berhasil diperbarui.');
    }

    public function destroyPengguna($id)
    {
        $pengguna = Pengguna::findOrFail($id);
        if ($pengguna->isOwner()) {
            return back()->with('error', 'Akun owner utama tidak dapat dihapus.');
        }

        // Cek jika pengguna memiliki riwayat transaksi atau audit shift/mutasi
        $hasOrders = DB::table('pesanan')->where('kasir_id', $id)->exists();
        $hasKasShift = DB::table('kas_shift')->where('kasir_id', $id)->exists();
        $hasMutasi = DB::table('mutasi_stok')->where('pengguna_id', $id)->exists();
        $hasPembelian = DB::table('pembelian')->where('dibuat_oleh', $id)->exists();

        if ($hasOrders || $hasKasShift || $hasMutasi || $hasPembelian) {
            $pengguna->aktif = false;
            $pengguna->save();

            return back()->with('sukses', 'Pengguna memiliki riwayat transaksi/aktivitas sistem. Akun berhasil dinonaktifkan.');
        }

        $pengguna->delete();

        return back()->with('sukses', 'Akun pengguna berhasil dihapus permanen.');
    }

    public function storeGaleri(Request $request)
    {
        $validated = $request->validate([
            'judul' => 'required|string|max:100',
            'kategori' => 'required|string|max:60',
            'foto' => 'required|image|mimes:jpg,jpeg,png,webp|max:4096',
            'urutan' => 'nullable|integer|min:0|max:9999',
            'crop' => 'nullable|boolean',
        ]);

        $urutan = (int) ($validated['urutan'] ?? (GaleriLanding::max('urutan') + 1));
        $item = GaleriLanding::create([
            'judul' => $validated['judul'],
            'kategori' => $validated['kategori'],
            'foto' => 'pending',
            'crop' => $request->boolean('crop'),
            'urutan' => $urutan,
            'aktif' => true,
        ]);

        $path = FotoProduk::simpan($request->file('foto'), (int) $item->id, 'galeri');
        if ($path === null) {
            $item->delete();

            return back()->with('error', 'Berkas gambar tidak dapat dibaca atau diproses.');
        }

        $item->update(['foto' => $path]);

        JejakAudit::catat(
            'pengaturan.galeri',
            'galeri_landing',
            $item->id,
            "Menambah foto galeri landing: {$item->judul}",
            [],
            $item->toArray()
        );

        return back()->with('sukses', 'Foto galeri landing berhasil ditambahkan.');
    }

    public function updateGaleri(Request $request, int $id)
    {
        $item = GaleriLanding::findOrFail($id);

        $validated = $request->validate([
            'judul' => 'required|string|max:100',
            'kategori' => 'required|string|max:60',
            'foto' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'urutan' => 'nullable|integer|min:0|max:9999',
            'crop' => 'nullable|boolean',
            'aktif' => 'nullable|boolean',
        ]);

        $sebelum = $item->toArray();
        $pathBaru = $item->foto;

        if ($request->hasFile('foto')) {
            $simpan = FotoProduk::simpan($request->file('foto'), (int) $item->id, 'galeri');
            if ($simpan === null) {
                return back()->with('error', 'Berkas gambar baru tidak dapat diproses.');
            }
            FotoProduk::hapus($item->foto);
            $pathBaru = $simpan;
        }

        $item->update([
            'judul' => $validated['judul'],
            'kategori' => $validated['kategori'],
            'foto' => $pathBaru,
            'crop' => $request->boolean('crop'),
            'urutan' => (int) ($validated['urutan'] ?? $item->urutan),
            'aktif' => $request->has('aktif') ? $request->boolean('aktif') : $item->aktif,
        ]);

        JejakAudit::catat(
            'pengaturan.galeri',
            'galeri_landing',
            $item->id,
            "Memperbarui foto galeri landing: {$item->judul}",
            $sebelum,
            $item->toArray()
        );

        return back()->with('sukses', 'Foto galeri landing berhasil diperbarui.');
    }

    public function toggleGaleri(int $id)
    {
        $item = GaleriLanding::findOrFail($id);
        $item->update(['aktif' => ! $item->aktif]);

        JejakAudit::catat(
            'pengaturan.galeri',
            'galeri_landing',
            $item->id,
            ($item->aktif ? 'Menampilkan' : 'Menyembunyikan')." foto galeri: {$item->judul}"
        );

        return back()->with('sukses', 'Status tampil galeri berhasil diubah.');
    }

    public function destroyGaleri(int $id)
    {
        $item = GaleriLanding::findOrFail($id);
        $judul = $item->judul;
        FotoProduk::hapus($item->foto);
        $item->delete();

        JejakAudit::catat(
            'pengaturan.galeri',
            'galeri_landing',
            $id,
            "Menghapus foto galeri landing: {$judul}"
        );

        return back()->with('sukses', 'Foto galeri landing berhasil dihapus.');
    }
}
