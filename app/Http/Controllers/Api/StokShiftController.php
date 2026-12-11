<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Bahan;
use App\Models\Shift;
use App\Models\StokShift;
use App\Models\StokShiftDetail;
use App\Services\DatabaseProcedureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StokShiftController extends Controller
{
    /**
     * GET /api/v1/stok-shift/aktif
     * Mengambil sesi stok shift yang sedang berjalan untuk outlet kasir/karyawan.
     */
    public function aktif(Request $request): JsonResponse
    {
        $user = $request->user();
        $outletId = $user->outlet_id ?? $request->query('outlet_id');

        if (!$outletId) {
            return response()->json(['pesan' => 'Parameter outlet_id diperlukan.'], 422);
        }

        if (!$user->canAccessOutlet((int) $outletId)) {
            return response()->json(['pesan' => 'Anda tidak punya akses ke outlet ini.'], 403);
        }

        $tanggalBisnis = DB::selectOne("SELECT DATE(SUBTIME(NOW(), '04:00:00')) AS tgl")->tgl;

        // Ambil sesi berjalan terbaru hari ini atau sesi berjalan terakhir
        $stokShift = StokShift::with(['outlet', 'shift', 'pic'])
            ->where('outlet_id', $outletId)
            ->where('status', 'berjalan')
            ->latest('id')
            ->first();

        if (!$stokShift) {
            // Ambil daftar shift yang tersedia untuk dibuka
            $availableShifts = Shift::where('outlet_id', $outletId)
                ->where('aktif', true)
                ->orderBy('jam_mulai')
                ->get(['id', 'nama', 'jam_mulai', 'jam_selesai']);

            return response()->json([
                'aktif' => false,
                'pesan' => 'Belum ada sesi stok shift yang dibuka untuk outlet ini.',
                'stok_shift' => null,
                'items' => [],
                'available_shifts' => $availableShifts,
                'tanggal_bisnis' => $tanggalBisnis,
            ], 200);
        }

        // Kalkulasi mutasi terbaru terlebih dahulu
        try {
            DB::statement("CALL sp_hitung_stok_shift(?)", [$stokShift->id]);
        } catch (\Throwable $e) {
            // Lanjutkan jika procedure sudah up-to-date
        }

        // Ambil detail bahan
        $items = DB::table('stok_shift_detail as d')
            ->join('bahan as b', 'b.id_bahan', '=', 'd.bahan_id')
            ->where('d.stok_shift_id', $stokShift->id)
            ->select([
                'd.bahan_id as detail_id',
                'd.bahan_id',
                'b.nama_bahan as nama',
                'b.satuan_stok',
                'b.satuan_resep',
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

        return response()->json([
            'aktif' => true,
            'stok_shift' => [
                'id' => $stokShift->id,
                'outlet_id' => $stokShift->outlet_id,
                'outlet_nama' => $stokShift->outlet?->nama,
                'shift_id' => $stokShift->shift_id,
                'shift_nama' => $stokShift->shift?->nama,
                'tanggal' => $stokShift->tanggal,
                'dibuka_pada' => $stokShift->dibuka_pada,
                'pic_nama' => $stokShift->pic?->nama ?? $user->nama,
                'status' => $stokShift->status,
                'catatan' => $stokShift->catatan,
            ],
            'items' => $items,
            'tanggal_bisnis' => $tanggalBisnis,
        ], 200);
    }

    /**
     * POST /api/v1/stok-shift/buka
     * Membuka sesi stok shift baru.
     */
    public function buka(Request $request): JsonResponse
    {
        $user = $request->user();
        $outletId = $user->outlet_id ?? $request->input('outlet_id');

        $validated = $request->validate([
            'shift_id' => 'required|exists:shift,id',
            'outlet_id' => 'nullable|exists:outlet,id',
            'pic_karyawan_id' => 'nullable|exists:karyawan,id',
        ]);

        $targetOutletId = $outletId ?: $validated['outlet_id'];

        if (!$targetOutletId || !$user->canAccessOutlet((int) $targetOutletId)) {
            return response()->json(['pesan' => 'Akses outlet tidak valid.'], 403);
        }

        // Cek shift milik outlet
        if (!Shift::where('id', $validated['shift_id'])->where('outlet_id', $targetOutletId)->exists()) {
            return response()->json(['pesan' => 'Shift tidak terdaftar pada outlet ini.'], 422);
        }

        $tanggalBisnis = DB::selectOne("SELECT DATE(SUBTIME(NOW(), '04:00:00')) AS tgl")->tgl;
        // API: pic wajib diisi - tidak ada default dari user karena API bisa dipanggil
        // dari perangkat yang tidak tahu siapa PIC
        if (empty($validated['pic_karyawan_id'])) {
            return response()->json(['pesan' => 'PIC (karyawan penanggung jawab) wajib diisi.'], 422);
        }
        $picId = $validated['pic_karyawan_id'];

        try {
            DB::statement("CALL sp_buka_stok_shift(?, ?, ?, ?, @new_shift_id)", [
                $targetOutletId,
                $tanggalBisnis,
                $validated['shift_id'],
                $picId,
            ]);

            $newId = DB::selectOne("SELECT @new_shift_id as id")->id;

            return response()->json([
                'pesan' => 'Sesi stok shift berhasil dibuka.',
                'stok_shift_id' => (int) $newId,
            ], 201);
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, 'UQ_stok_shift') || str_contains($msg, 'Duplicate entry')) {
                return response()->json(['pesan' => 'Sesi stok shift untuk outlet dan shift ini sudah pernah dibuat hari ini.'], 422);
            }
            return response()->json(['pesan' => 'Gagal membuka stok shift: ' . $msg], 500);
        }
    }

    /**
     * POST /api/v1/stok-shift/simpan-fisik
     * Menyimpan hasil perhitungan fisik bahan dari kasir.
     */
    public function simpanFisik(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'stok_shift_id' => 'required|exists:stok_shift,id',
            'items' => 'required|array|min:1',
            'items.*.bahan_id' => 'required|exists:bahan,id_bahan',
            'items.*.sisa_fisik' => 'required|numeric|min:0',
        ]);

        $stokShift = StokShift::findOrFail($validated['stok_shift_id']);

        if (!$user->canAccessOutlet($stokShift->outlet_id)) {
            return response()->json(['pesan' => 'Anda tidak punya akses ke outlet ini.'], 403);
        }

        if ($stokShift->status !== 'berjalan') {
            return response()->json(['pesan' => 'Sesi stok shift sudah selesai, tidak bisa diubah.'], 422);
        }

        $bahanMap = Bahan::pluck('konversi', 'id_bahan');

        DB::transaction(function () use ($stokShift, $validated, $bahanMap) {
            foreach ($validated['items'] as $item) {
                $bahanId = (int) $item['bahan_id'];
                $sisaFisikStok = (float) $item['sisa_fisik'];
                $konversi = $bahanMap[$bahanId] ?? 1.0;
                $sisaFisikResep = $sisaFisikStok * $konversi;

                StokShiftDetail::where('stok_shift_id', $stokShift->id)
                    ->where('bahan_id', $bahanId)
                    ->update(['sisa_fisik' => $sisaFisikResep]);
            }
        });

        // Hitung ulang selisih stok shift
        DB::statement("CALL sp_hitung_stok_shift(?)", [$stokShift->id]);

        return response()->json([
            'pesan' => 'Hitungan stok fisik berhasil disimpan dan dihitung ulang.',
        ], 200);
    }

    /**
     * POST /api/v1/stok-shift/tutup
     * Menutup sesi stok shift dan menyamakan saldo fisik ke sistem.
     */
    public function tutup(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'stok_shift_id' => 'required|exists:stok_shift,id',
            'catatan' => 'nullable|string|max:255',
        ]);

        $stokShift = StokShift::findOrFail($validated['stok_shift_id']);

        if (!$user->canAccessOutlet($stokShift->outlet_id)) {
            return response()->json(['pesan' => 'Anda tidak punya akses ke outlet ini.'], 403);
        }

        if ($stokShift->status !== 'berjalan') {
            return response()->json(['pesan' => 'Sesi stok shift ini sudah ditutup sebelumnya.'], 422);
        }

        // Cek apakah ada sisa fisik yang belum diisi
        $belumDiisi = StokShiftDetail::where('stok_shift_id', $stokShift->id)
            ->whereNull('sisa_fisik')
            ->count();

        if ($belumDiisi > 0) {
            return response()->json([
                'pesan' => "Masih ada {$belumDiisi} bahan yang sisa fisiknya belum diisi. Lengkapi hitungan fisik terlebih dahulu.",
            ], 422);
        }

        try {
            DB::statement("CALL sp_tutup_stok_shift(?, ?)", [
                $stokShift->id,
                $user->id,
            ]);

            if (!empty($validated['catatan'])) {
                $stokShift->update(['catatan' => $validated['catatan']]);
            }

            return response()->json([
                'pesan' => 'Sesi stok shift berhasil ditutup. Mutasi penyesuaian selisih telah dicatat.',
            ], 200);
        } catch (\Throwable $e) {
            return response()->json(['pesan' => 'Gagal menutup stok shift: ' . $e->getMessage()], 500);
        }
    }
}
