<?php

namespace App\Http\Middleware;

use App\Support\KunciOutlet;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerbang PIN untuk setiap operasi tulis; pembacaan laporan tetap bebas.
 *
 * Outlet target dicari berurutan: body request, baris yang direferensikan
 * parameter rute, lalu outlet yang sedang dikunci pengguna. Kalau tidak ada
 * yang cocok hasilnya null dan permintaan diblokir — membiarkan permintaan
 * lewat dengan outlet tebakan justru penyebab data masuk outlet yang salah.
 */
class ButuhKunciOutlet
{
    /**
     * Prefix rute -> [tabel, primary key, kolom outlet].
     *
     * Produk dan bahan sengaja tidak ada: keduanya global (harga per outlet
     * hidup di tabel terpisah), jadi tidak ada outlet yang "memilikinya".
     *
     * @var array<string,array{0:string,1:string,2:string}>
     */
    private const SUMBER_ROUTE = [
        'pembelian' => ['pembelian', 'id', 'outlet_id'],
        'penjualan' => ['pesanan', 'id', 'outlet_id'],
        'karyawan' => ['karyawan', 'id', 'outlet_id'],
        'biaya' => ['biaya_operasional', 'id', 'outlet_id'],
        'kas-shift' => ['kas_shift', 'id', 'outlet_id'],
        'stok-shift' => ['stok_shift', 'id', 'outlet_id'],
        'transfer' => ['transfer_stok', 'id', 'outlet_asal_id'],
    ];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $pengguna = $request->user();

        if (! $pengguna) {
            return $next($request);
        }

        if ($request->route()?->getName() !== null
            && str_starts_with((string) $request->route()->getName(), 'web.kunci.')) {
            return $next($request);
        }

        if ($request->route()?->getName() === 'web.pengaturan.pin'
            || $request->route()?->getName() === 'web.logout') {
            return $next($request);
        }

        // Khusus peran kasir: wajib membuka kunci outlet terlebih dahulu
        // sebelum mengakses halaman operasional maupun melakukan mutasi.
        if ($pengguna->isKasir()) {
            $outletKasir = $pengguna->outlet_id ? (int) $pengguna->outlet_id : null;
            $sudahBuka = $outletKasir !== null
                ? KunciOutlet::aktifUntuk($pengguna, $outletKasir)
                : KunciOutlet::outletAktif($pengguna) !== null;

            if (! $sudahBuka) {
                return $this->arahkanKeKunci($request, $outletKasir);
            }
        }

        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }

        $outletId = $this->outletTarget($request);

        // Rute atau entitas master data global (seperti promo, member, supplier)
        // tidak terikat ke outlet fisik mana pun. Jika tidak ada outlet_id yang
        // ditargetkan dan prefix rute bukan transaksi outlet, izinkan operasi tulis/hapus.
        $prefix = trim((string) $request->path(), '/');
        $prefix = explode('/', $prefix)[0] === 'api' ? (explode('/', $prefix)[1] ?? '') : explode('/', $prefix)[0];
        if ($outletId === null && ! isset(self::SUMBER_ROUTE[$prefix])) {
            return $next($request);
        }

        if (KunciOutlet::aktifUntuk($pengguna, $outletId)) {
            return $next($request);
        }

        return $this->arahkanKeKunci($request, $outletId);
    }

    /** Outlet yang sedang ditulis pada permintaan ini, atau null. */
    private function outletTarget(Request $request): ?int
    {
        foreach (['outlet_id', 'outlet_asal_id'] as $kunci) {
            if ($request->filled($kunci) && ctype_digit((string) $request->input($kunci))) {
                return (int) $request->input($kunci);
            }
        }

        if (($dariRute = $this->dariRute($request)) !== null) {
            return $dariRute;
        }

        return KunciOutlet::outletAktif($request->user())?->id;
    }

    /** Melihatkan outlet dari baris yang direferensikan parameter rute. */
    private function dariRute(Request $request): ?int
    {
        $prefix = trim((string) $request->path(), '/');
        $prefix = explode('/', $prefix)[0] === 'api' ? '' : explode('/', $prefix)[0];

        if (! isset(self::SUMBER_ROUTE[$prefix])) {
            return null;
        }

        $id = $request->route('id');

        if ($id === null || ! ctype_digit((string) $id)) {
            return null;
        }

        [$tabel, $kunciTabel, $kolomOutlet] = self::SUMBER_ROUTE[$prefix];

        $nilai = DB::table($tabel)->where($kunciTabel, (int) $id)->value($kolomOutlet);

        return $nilai === null ? null : (int) $nilai;
    }

    /** Kembalikan pengguna ke layar buka kunci, ingat tujuan aslinya. */
    private function arahkanKeKunci(Request $request, ?int $outletId): Response
    {
        $referer = $request->headers->get('referer');
        $baseUrl = url('/');

        // Karena middleware ini mencegat operasi tulis (POST/PUT/PATCH/DELETE),
        // redirect browser setelah membuka kunci tidak boleh dikirim ke endpoint mutasi itu
        // (browser akan melakukan GET yang menghasilkan 405 MethodNotAllowed).
        // Untuk GET, pakai URL tujuan langsung; untuk mutasi, utamakan halaman asal (referer).
        if ($request->isMethod('get') && ! str_contains($request->fullUrl(), 'kunci-outlet')) {
            $tujuan = $request->fullUrl();
        } elseif ($referer && str_starts_with($referer, $baseUrl) && ! str_contains($referer, 'kunci-outlet')) {
            $tujuan = $referer;
        } else {
            $prefix = trim((string) $request->path(), '/');
            $segment = explode('/', $prefix)[0] ?? '';
            $routeIndex = "web.{$segment}.index";
            if ($segment !== '' && \Illuminate\Support\Facades\Route::has($routeIndex)) {
                $tujuan = route($routeIndex);
            } else {
                $tujuan = $request->user()?->isKasir() ? route('web.pos.index') : route('web.dashboard');
            }
        }

        if ($request->user()?->isKasir() && (str_contains($tujuan, '/dashboard') || ! $tujuan)) {
            $tujuan = route('web.pos.index');
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'pesan' => 'Buka kunci outlet dengan PIN sebelum mengisi data.',
                'kunci_url' => route('web.kunci.form', array_filter([
                    'outlet_id' => $outletId,
                    'redirect' => $tujuan,
                ])),
            ], 423);
        }

        return redirect()->route('web.kunci.form', array_filter([
            'outlet_id' => $outletId,
            'redirect' => $tujuan,
        ]))->with('error', 'Masukkan PIN outlet dulu sebelum mengisi data.');
    }
}
