<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Member;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MemberController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $query = Member::where('aktif', true);
        if ($q !== '') {
            $query->where(fn ($w) => $w->where('nama', 'like', "%{$q}%")->orWhere('no_telepon', 'like', "%{$q}%"));
        }

        return response()->json([
            'member' => $query->orderBy('nama')->limit(20)->get(['id', 'nama', 'no_telepon', 'poin']),
        ]);
    }

    public function promo(Request $request): JsonResponse
    {
        $kode = strtoupper(trim((string) $request->query('kode', '')));
        $promo = \App\Models\Promo::where('kode', $kode)->first();
        if (! $promo || ! $promo->berlakuPada()) {
            return response()->json(['pesan' => 'Promo tidak valid.'], 404);
        }

        return response()->json(['promo' => $promo]);
    }
}
