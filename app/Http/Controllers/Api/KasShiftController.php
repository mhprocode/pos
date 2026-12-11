<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KasShift;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KasShiftController extends Controller
{
    public function status(Request $request)
    {
        $user = $request->user();
        $targetOutletId = $request->query('outlet_id') ? (int) $request->query('outlet_id') : $user->outlet_id;

        if (!$targetOutletId || !$user->canAccessOutlet($targetOutletId)) {
            return response()->json([
                'aktif' => false,
                'kas_shift' => null,
                'rekap_tunai' => null,
            ]);
        }

        $businessDate = DB::selectOne("SELECT DATE(DATE_SUB(NOW(), INTERVAL 4 HOUR)) AS tgl")->tgl ?? date('Y-m-d');

        $activeShift = KasShift::with(['shift', 'outlet'])
            ->where('outlet_id', $targetOutletId)
            ->whereNull('kas_fisik')
            ->whereIn('tanggal', [$businessDate, date('Y-m-d')])
            ->latest('id')
            ->first();

        $vKas = null;
        if ($activeShift) {
            $vKas = DB::table('v_kas_shift')->where('id', $activeShift->id)->first();
        }

        return response()->json([
            'aktif' => $activeShift !== null,
            'kas_shift' => $activeShift,
            'rekap_tunai' => $vKas,
        ]);
    }

    public function buka(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'outlet_id' => 'nullable|exists:outlet,id',
            'shift_id' => 'required|exists:shift,id',
            'modal_awal' => 'required|numeric|min:0',
            'catatan' => 'nullable|string|max:255',
        ]);

        $targetOutletId = !empty($validated['outlet_id']) ? (int) $validated['outlet_id'] : $user->outlet_id;

        if (!$targetOutletId || !$user->canAccessOutlet($targetOutletId)) {
            return response()->json(['pesan' => 'Anda tidak punya akses ke outlet ini.'], 403);
        }

        $businessDate = DB::selectOne("SELECT DATE(DATE_SUB(NOW(), INTERVAL 4 HOUR)) AS tgl")->tgl ?? date('Y-m-d');

        // Cek jika kas shift untuk outlet dan shift ini sudah ada
        $existing = KasShift::where('outlet_id', $targetOutletId)
            ->where('tanggal', $businessDate)
            ->where('shift_id', $validated['shift_id'])
            ->first();

        if ($existing) {
            return response()->json([
                'pesan' => 'Kas shift untuk shift ini sudah dibuka.',
                'kas_shift' => $existing,
            ], 422);
        }

        $kasShift = KasShift::create([
            'outlet_id' => $targetOutletId,
            'tanggal' => $businessDate,
            'shift_id' => $validated['shift_id'],
            'kasir_id' => $user->id,
            'modal_awal' => $validated['modal_awal'],
            'catatan' => $validated['catatan'] ?? null,
        ]);

        return response()->json([
            'pesan' => 'Kas modal awal laci berhasil dibuka.',
            'kas_shift' => $kasShift,
        ], 201);
    }

    public function tutup(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'kas_shift_id' => 'required|exists:kas_shift,id',
            'kas_fisik' => 'required|numeric|min:0',
            'catatan' => 'nullable|string|max:255',
        ]);

        $kasShift = KasShift::findOrFail($validated['kas_shift_id']);

        if (!$user->canAccessOutlet($kasShift->outlet_id)) {
            return response()->json(['pesan' => 'Anda tidak punya akses ke outlet ini.'], 403);
        }

        $catatanGabungan = $validated['catatan'] 
            ? ($kasShift->catatan ? ($kasShift->catatan . ' | ' . $validated['catatan']) : $validated['catatan'])
            : $kasShift->catatan;
        if ($catatanGabungan && mb_strlen($catatanGabungan) > 250) {
            $catatanGabungan = mb_substr($catatanGabungan, -250);
        }

        $kasShift->update([
            'kas_fisik' => $validated['kas_fisik'],
            'catatan' => $catatanGabungan,
        ]);

        $vKas = DB::table('v_kas_shift')->where('id', $kasShift->id)->first();

        return response()->json([
            'pesan' => 'Kas laci shift berhasil ditutup.',
            'rekap_kas' => $vKas,
        ]);
    }
}
