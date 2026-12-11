<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Absensi;
use App\Models\Shift;
use App\Services\DatabaseProcedureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AbsensiController extends Controller
{
    /**
     * GET /api/v1/absensi/hari-ini
     */
    public function hariIni(Request $request): JsonResponse
    {
        $user = $request->user();
        $karyawanId = $user->karyawan_id;

        if (!$karyawanId) {
            return response()->json([
                'pesan' => 'Pengguna tidak terhubung dengan data karyawan.',
            ], 422);
        }

        // Tanggal bisnis = waktu - 4 jam
        $tanggalBisnis = DB::scalar('SELECT DATE(DATE_SUB(NOW(), INTERVAL 4 HOUR))');

        $absensi = Absensi::with('shift')
            ->where('karyawan_id', $karyawanId)
            ->where('tanggal', $tanggalBisnis)
            ->latest('id')
            ->first();

        // 3 riwayat absen terakhir (PRD 11.1)
        $riwayatSingkat = Absensi::with('shift')
            ->where('karyawan_id', $karyawanId)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(3)
            ->get();

        return response()->json([
            'tanggal_bisnis' => $tanggalBisnis,
            'absensi_hari_ini' => $absensi,
            'riwayat_singkat' => $riwayatSingkat,
        ], 200);
    }

    /**
     * POST /api/v1/absensi/clock-in
     * Sesuai PRD Bagian 15.4
     */
    public function clockIn(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'shift_id' => 'required|integer|exists:shift,id',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        $user = $request->user();
        $karyawanId = $user->karyawan_id;
        $outletId = $user->outlet_id;

        if (!$karyawanId || !$outletId) {
            return response()->json([
                'pesan' => 'Pengguna kasir harus memiliki karyawan_id dan outlet_id.',
            ], 422);
        }

        // Lokasi wajib: koordinat harus dikirim DAN berada di dalam radius
        // outlet (bila outlet punya koordinat). Nomor HP yang menolak izin
        // GPS tidak lagi bisa absen — dulu mode legacy meloloskannya, tapi
        // itu membuat geofence bisa dilewati sekali tap "tolak".
        $outlet = \App\Models\Outlet::find($outletId);
        $lokasi = $this->telusuriLokasi($validated, $outlet, 'masuk');
        if ($lokasi instanceof JsonResponse) {
            return $lokasi;
        }
        [$lat, $lon, $jarak] = $lokasi;

        // Panggil SP sp_clock_in
        DatabaseProcedureService::statement('CALL sp_clock_in(?, ?, ?, ?)', [
            $karyawanId,
            $outletId,
            $validated['shift_id'],
            $user->id,
        ]);

        // Ambil data absensi yang baru dibuat
        $tanggalBisnis = DB::scalar('SELECT DATE(DATE_SUB(NOW(), INTERVAL 4 HOUR))');
        $absensi = Absensi::where('karyawan_id', $karyawanId)
            ->where('tanggal', $tanggalBisnis)
            ->where('shift_id', $validated['shift_id'])
            ->first();

        // Bukti audit: koordinat + jarak disimpan permanen di baris absensi.
        if ($absensi) {
            DB::table('absensi')->where('id', $absensi->id)->update([
                'latitude_masuk' => $lat,
                'longitude_masuk' => $lon,
                'jarak_masuk_m' => $jarak,
            ]);
        }

        return response()->json([
            'status' => $absensi->status,
            'jam_masuk' => $absensi->clock_in?->toIso8601String(),
            'menit_telat' => (int) $absensi->menit_telat,
            'pesan' => $absensi->menit_telat > 0
                ? "Masuk {$absensi->clock_in?->format('H:i')}, telat {$absensi->menit_telat} menit"
                : "Masuk {$absensi->clock_in?->format('H:i')}, tepat waktu",
        ], 200);
    }

    /**
     * POST /api/v1/absensi/clock-out
     * Sesuai PRD Bagian 15.4
     */
    public function clockOut(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'shift_id' => 'required|integer|exists:shift,id',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        $user = $request->user();
        $karyawanId = $user->karyawan_id;

        if (!$karyawanId) {
            return response()->json([
                'pesan' => 'Pengguna kasir harus memiliki data karyawan.',
            ], 422);
        }

        // Clock-out dicek radius juga: kasir harus masih berada di outlet
        // saat menutup shift — tanpa ini, jam pulang bisa "ditekan" dari
        // rumah sementara lembur tetap tercatat.
        $outlet = \App\Models\Outlet::find($user->outlet_id);
        $lokasi = $this->telusuriLokasi($validated, $outlet, 'keluar');
        if ($lokasi instanceof JsonResponse) {
            return $lokasi;
        }
        [$lat, $lon, $jarak] = $lokasi;

        // Panggil SP sp_clock_out
        DatabaseProcedureService::statement('CALL sp_clock_out(?, ?)', [
            $karyawanId,
            $validated['shift_id'],
        ]);

        $tanggalBisnis = DB::scalar('SELECT DATE(DATE_SUB(NOW(), INTERVAL 4 HOUR))');
        $absensi = Absensi::where('karyawan_id', $karyawanId)
            ->where('shift_id', $validated['shift_id'])
            ->whereNotNull('clock_out')
            ->latest('clock_out')
            ->first();

        if ($absensi) {
            DB::table('absensi')->where('id', $absensi->id)->update([
                'latitude_keluar' => $lat,
                'longitude_keluar' => $lon,
                'jarak_keluar_m' => $jarak,
            ]);
        }

        return response()->json([
            'jam_pulang' => $absensi?->clock_out?->toIso8601String(),
            'menit_pulang_cepat' => (int) ($absensi?->menit_pulang_cepat ?? 0),
            'menit_lembur' => (int) ($absensi?->menit_lembur ?? 0),
            'pesan' => 'Clock-out berhasil dicatat.',
        ], 200);
    }

    /**
     * Penegakan lokasi absen. Kembalikan [latitude, longitude, jarak] saat
     * lolos, atau JsonResponse 422 saat ditolak — pemanggil tinggal cek tipe.
     *
     * Aturan: koordinat WAJIB ada (GPS mati/izin ditolak = tolak dengan
     * bahasa yang bisa dimengerti kasir). Radius hanya bisa ditagih bila
     * outlet punya koordinat acuan; outlet tanpa koordinat tetap dicatat
     * lokasinya tanpa dihukum, supaya owner yang belum mengisi peta tidak
     * membuat semua kasirnya tidak bisa absen.
     *
     * @param  array{latitude?:float|null,longitude?:float|null}  $validated
     */
    private function telusuriLokasi(array $validated, ?\App\Models\Outlet $outlet, string $aktivitas): array|JsonResponse
    {
        $lat = $validated['latitude'] ?? null;
        $lon = $validated['longitude'] ?? null;

        if ($lat === null || $lon === null) {
            return response()->json([
                'pesan' => 'Aktifkan layanan lokasi (GPS) lalu izinkan aplikasi mengambil lokasi — absen '.$aktivitas.' wajib melacak lokasi.',
            ], 422);
        }

        $jarak = null;
        if ($outlet && $outlet->latitude !== null && $outlet->longitude !== null) {
            $jarak = $this->jarakMeter(
                (float) $lat,
                (float) $lon,
                (float) $outlet->latitude,
                (float) $outlet->longitude,
            );
            $radius = (int) ($outlet->radius_meter ?? 100);
            if ($jarak > $radius) {
                return response()->json([
                    'pesan' => 'Anda berada ' . (int) round($jarak) . ' m dari outlet (batas ' . $radius . ' m). Mendekatlah ke outlet untuk absen.',
                    'jarak_meter' => round($jarak, 1),
                    'radius_meter' => $radius,
                ], 422);
            }
            $jarak = round($jarak, 1);
        }

        return [(float) $lat, (float) $lon, $jarak];
    }

    /** Jarak haversine dalam meter antara dua titik koordinat. */
    private function jarakMeter(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }
}
