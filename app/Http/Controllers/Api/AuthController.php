<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pengguna;
use App\Models\Shift;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * POST /api/v1/auth/login
     * Sesuai PRD Bagian 15.1
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
            'nama_perangkat' => 'nullable|string',
        ]);

        $pengguna = Pengguna::with(['karyawan', 'outlet'])
            ->where('username', $validated['username'])
            ->first();

        if (!$pengguna || !Hash::check($validated['password'], $pengguna->password_hash)) {
            return response()->json([
                'pesan' => 'Username atau password salah',
                'kode' => 'kredensial_salah',
            ], 422);
        }

        if (!$pengguna->aktif) {
            return response()->json([
                'pesan' => 'Akun pengguna telah dinonaktifkan. Hubungi admin.',
                'kode' => 'pengguna_nonaktif',
            ], 403);
        }

        $pengguna->update([
            'login_terakhir' => now(),
        ]);

        $namaPerangkat = $validated['nama_perangkat'] ?? 'Android Device';
        $token = $pengguna->createToken($namaPerangkat)->plainTextToken;

        return response()->json([
            'token' => $token,
            'pengguna' => [
                'id' => $pengguna->id,
                'username' => $pengguna->username,
                'nama' => $pengguna->karyawan?->nama ?? $pengguna->username,
                'peran' => $pengguna->peran,
                'outlet_id' => $pengguna->outlet_id,
                'karyawan_id' => $pengguna->karyawan_id,
                'wajib_ganti_password' => $pengguna->wajib_ganti_password,
                'outlet' => $pengguna->outlet ? [
                    'id' => $pengguna->outlet->id,
                    'kode' => $pengguna->outlet->kode,
                    'nama' => $pengguna->outlet->nama,
                    'alamat' => $pengguna->outlet->alamat,
                    'no_telepon' => $pengguna->outlet->no_telepon,
                    'footer_struk' => $pengguna->outlet->footer_struk,
                    'latitude' => $pengguna->outlet->latitude,
                    'longitude' => $pengguna->outlet->longitude,
                    'radius_meter' => $pengguna->outlet->radius_meter,
                ] : null,
            ],
        ], 200);
    }

    /**
     * POST /api/v1/auth/logout
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'pesan' => 'Berhasil keluar',
        ], 200);
    }

    /**
     * GET /api/v1/me
     * Profil, outlet, dan shift hari ini (PRD 9.2)
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->load(['karyawan', 'outlet']);

        $outletId = $user->outlet_id;
        $shifts = $outletId ? Shift::where('outlet_id', $outletId)->where('aktif', true)->get() : [];

        $todayBusinessDate = \Illuminate\Support\Facades\DB::selectOne("SELECT DATE(SUBTIME(NOW(), '04:00:00')) AS tgl")->tgl;
        $shiftHariIni = null;
        if ($user->karyawan_id) {
            $jadwal = \App\Models\JadwalKaryawan::with('shift')
                ->where('karyawan_id', $user->karyawan_id)
                ->where('tanggal', $todayBusinessDate)
                ->first();
            $shiftHariIni = $jadwal?->shift;
        }

        return response()->json([
            'pengguna' => [
                'id' => $user->id,
                'username' => $user->username,
                'nama' => $user->karyawan?->nama ?? $user->username,
                'peran' => $user->peran,
                'outlet_id' => $user->outlet_id,
                'karyawan_id' => $user->karyawan_id,
                'outlet' => $user->outlet,
            ],
            'shift_hari_ini' => $shiftHariIni,
            'shifts' => $shifts,
        ], 200);
    }
}
