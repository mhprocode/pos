<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Absensi;
use App\Models\KasShift;
use App\Models\Outlet;
use App\Models\Pesanan;
use App\Support\GerbangPos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * GET /api/v1/dashboard/ringkasan
     * Ringkasan performa hari ini untuk aplikasi POS Android kasir & PIC.
     */
    public function ringkasan(Request $request): JsonResponse
    {
        $user = $request->user();
        $outletId = $user->outlet_id ?? $request->query('outlet_id');

        if (! $outletId) {
            return response()->json(['pesan' => 'Parameter outlet_id diperlukan.'], 422);
        }

        if (! $user->canAccessOutlet((int) $outletId)) {
            return response()->json(['pesan' => 'Anda tidak punya akses ke outlet ini.'], 403);
        }

        $outlet = Outlet::find($outletId);

        // Tanggal bisnis hari ini: DATE(SUBTIME(NOW(), '04:00:00'))
        $tanggalBisnis = DB::selectOne("SELECT DATE(SUBTIME(NOW(), '04:00:00')) AS tgl")->tgl;

        // 1. Omset & Transaksi Hari Ini
        $omsetToday = DB::table('v_omset_harian')
            ->where('tanggal', $tanggalBisnis)
            ->where('outlet_id', $outletId)
            ->first();

        $totalOmsetToday = $omsetToday ? (float) $omsetToday->omset : 0.0;
        $totalTrxToday = $omsetToday ? (int) $omsetToday->jumlah_transaksi : 0;

        // 2. Status Kas Laci (Kas Shift)
        $activeKasShift = KasShift::with(['shift'])
            ->where('outlet_id', $outletId)
            ->whereNull('kas_fisik')
            ->whereIn('tanggal', [$tanggalBisnis, date('Y-m-d')])
            ->latest('id')
            ->first();

        $kasLaciData = null;
        if ($activeKasShift) {
            $vKas = DB::table('v_kas_shift')->where('id', $activeKasShift->id)->first();
            $kasLaciData = [
                'id' => $activeKasShift->id,
                'shift_nama' => $activeKasShift->shift?->nama ?? 'Shift',
                'modal_awal' => (float) $activeKasShift->modal_awal,
                'total_tunai' => $vKas ? (float) $vKas->penjualan_tunai : 0.0,
                'saldo_saat_ini' => $vKas ? (float) ($vKas->kas_seharusnya ?? ($activeKasShift->modal_awal + $vKas->penjualan_tunai)) : (float) $activeKasShift->modal_awal,
                'status' => 'terbuka',
            ];
        } else {
            $kasLaciData = [
                'id' => null,
                'shift_nama' => null,
                'modal_awal' => 0.0,
                'total_tunai' => 0.0,
                'saldo_saat_ini' => 0.0,
                'status' => 'tertutup',
            ];
        }

        // 3. Status Absensi Pengguna Hari Ini
        $absensiUser = null;
        if ($user->karyawan_id) {
            $absensiRecord = Absensi::with('shift')
                ->where('karyawan_id', $user->karyawan_id)
                ->where('tanggal', $tanggalBisnis)
                ->latest('id')
                ->first();

            if ($absensiRecord) {
                $absensiUser = [
                    'id' => $absensiRecord->id,
                    'status' => $absensiRecord->status,
                    'jam_masuk' => $absensiRecord->clock_in ? substr($absensiRecord->clock_in, 11, 5) : null,
                    'jam_pulang' => $absensiRecord->clock_out ? substr($absensiRecord->clock_out, 11, 5) : null,
                    'menit_telat' => (int) $absensiRecord->menit_telat,
                    'shift_nama' => $absensiRecord->shift?->nama,
                ];
            }
        }

        // 4. Jumlah Stok Bahan Menipis / Habis
        $totalBahanMenipis = DB::table('v_stok_bahan')
            ->where('outlet_id', $outletId)
            ->whereIn('status_stok', ['kurang', 'habis'])
            ->count();

        // 5. Pesanan Terakhir (5 transaksi)
        $latestOrders = Pesanan::where('outlet_id', $outletId)
            ->where('tanggal', $tanggalBisnis)
            ->orderByDesc('id')
            ->limit(5)
            ->get(['id', 'no_struk', 'waktu', 'status', 'total', 'nama_pelanggan', 'jenis_pesanan']);

        return response()->json([
            'tanggal_bisnis' => $tanggalBisnis,
            'outlet' => [
                'id' => $outlet?->id,
                'nama' => $outlet?->nama ?? 'Outlet',
            ],
            'omset_hari_ini' => $totalOmsetToday,
            'total_transaksi' => $totalTrxToday,
            'kas_laci' => $kasLaciData,
            'absensi_kasir' => $absensiUser,
            'gerbang_pos' => GerbangPos::periksa($user, (int) $outletId),
            'stok_menipis_count' => $totalBahanMenipis,
            'pesanan_terbaru' => $latestOrders,
        ], 200);
    }
}
