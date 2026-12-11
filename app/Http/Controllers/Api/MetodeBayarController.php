<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MetodeBayar;
use Illuminate\Http\JsonResponse;

class MetodeBayarController extends Controller
{
    /**
     * GET /api/v1/metode-bayar
     */
    public function index(): JsonResponse
    {
        $metode = MetodeBayar::where('aktif', true)->get(['id', 'nama', 'jenis']);

        return response()->json([
            'metode_bayar' => $metode,
        ], 200);
    }
}
