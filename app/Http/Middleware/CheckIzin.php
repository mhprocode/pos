<?php

namespace App\Http\Middleware;

use App\Support\Izin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menegakkan matriks izin di sisi server, untuk setiap rute web di grup
 * `role:owner,admin` sehingga rute baru ikut diperiksa otomatis.
 * Menyembunyikan tombol di layar bukan lingerungan.
 */
class CheckIzin
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $namaRoute = is_object($route) && method_exists($route, 'getName') ? $route->getName() : null;

        $user = $request->user();

        if (! Izin::boleh($namaRoute, $request->method(), $user?->peran)) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'pesan' => 'Peran Anda tidak punya izin untuk tindakan ini.',
                ], 403);
            }

            // 403, bukan 404: penyamaran hanya menambah kebingungan saat
            // pengguna bertanya ke pemilik toko kenapa tidak bisa masuk.
            abort(403, 'Peran Anda tidak punya izin untuk halaman ini.');
        }

        return $next($request);
    }
}
