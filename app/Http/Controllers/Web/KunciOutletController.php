<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Outlet;
use App\Models\Pengguna;
use App\Support\KunciOutlet;
use Illuminate\Http\Request;

/**
 * Layar buka kunci outlet.
 *
 * Rute di sini sengaja DIKECUALIKAN dari gerbang PIN-nya sendiri (lihat
 * App\Http\Middleware\ButuhKunciOutlet) — tidak ada gunanya meminta PIN untuk
 * membuktikan bisa memasukkan PIN.
 */
class KunciOutletController extends Controller
{
    public function form(Request $request)
    {
        $pengguna = $request->user();
        $outletQuery = Outlet::where('aktif', true)->orderBy('nama');
        if ($pengguna && $pengguna->isKasir() && $pengguna->outlet_id) {
            $outletQuery->where('id', (int) $pengguna->outlet_id);
        }
        $outlets = $outletQuery->get();

        // Outlet tanpa PIN ditampilkan tapi ditandai. Owner perlu melihat
        // mana yang belum dikunci daripada membiarkan kasir menebak.
        $sudahAdaPin = $outlets->filter(fn ($o) => $o->pin_outlet !== null && $o->pin_outlet !== '')->count();

        $aktif = KunciOutlet::outletAktif($pengguna);

        $redirect = (string) $request->query('redirect', '');
        // Khusus peran kasir, jika tidak ada redirect atau redirect menuju ke dashboard,
        // arahkan langsung ke halaman Kasir POS (web.pos.index)
        if ($pengguna && $pengguna->isKasir()) {
            if ($redirect === '' || str_contains($redirect, '/dashboard')) {
                $redirect = route('web.pos.index');
            }
        }

        $defaultOutletId = $aktif?->id ?? ($pengguna && $pengguna->isKasir() ? (int) ($pengguna->outlet_id ?? 0) : 0);

        return view('kunci.form', [
            'outlets' => $outlets,
            'sudahAdaPin' => $sudahAdaPin,
            'aktif' => $aktif,
            'dipilih' => (int) $request->query('outlet_id', $defaultOutletId),
            'redirect' => $redirect,
            'sisaDetik' => $this->sisaDetik($pengguna),
            'masaMenit' => KunciOutlet::MASA_MENIT,
        ]);
    }

    public function buka(Request $request)
    {
        $validated = $request->validate([
            'outlet_id' => 'required|integer|exists:outlet,id',
            'pin' => 'required|string|max:32',
            'redirect' => 'nullable|string|max:2048',
        ], [
            'pin.required' => 'PIN outlet wajib diisi.',
        ]);

        $pengguna = $request->user();

        if ($pengguna && $pengguna->isKasir() && ! $pengguna->canAccessOutlet((int) $validated['outlet_id'])) {
            return back()
                ->withInput($request->only('outlet_id'))
                ->with('error', 'Anda hanya dapat membuka kunci outlet penempatan Anda.');
        }

        $hasil = KunciOutlet::buka($pengguna, (int) $validated['outlet_id'], (string) $validated['pin']);

        if (! $hasil['berhasil']) {
            return back()
                ->withInput($request->only('outlet_id'))
                ->with('error', $hasil['pesan']);
        }

        $redirect = $validated['redirect'] ?? '';
        $defaultRoute = $pengguna->isKasir() ? route('web.pos.index') : route('web.dashboard');

        // Khusus peran kasir, jangan pernah diarahkan ke dashboard
        if ($pengguna->isKasir()) {
            if ($redirect === '' || str_contains($redirect, '/dashboard')) {
                $redirect = route('web.pos.index');
            }
        }

        // Hanya boleh kembali ke URL di dalam aplikasi ini. Menerima
        // redirect bebas dari form berarti membuat tautan terbuka yang
        // melempar kasir ke situs lain tepat setelah memasukkan PIN.
        if ($redirect !== '' && str_starts_with($redirect, url('/'))) {
            // Pastikan URL tujuan mendukung metode GET. Jika tujuan adalah rute mutasi
            // (misalnya PUT /karyawan/1 atau DELETE /biaya/1), normalkan ke index modulnya.
            try {
                $checkRequest = Request::create($redirect, 'GET');
                app('router')->getRoutes()->match($checkRequest);
            } catch (\Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException|\Symfony\Component\Routing\Exception\MethodNotAllowedException $e) {
                $path = trim((string) parse_url($redirect, PHP_URL_PATH), '/');
                $segment = explode('/', $path)[0] ?? '';
                $targetRoute = "web.{$segment}.index";
                $redirect = \Illuminate\Support\Facades\Route::has($targetRoute)
                    ? route($targetRoute)
                    : $defaultRoute;
            } catch (\Throwable $e) {
                $redirect = $defaultRoute;
            }

            if ($pengguna->isKasir() && (str_contains($redirect, '/dashboard') || !$redirect)) {
                $redirect = route('web.pos.index');
            }

            return redirect()->to($redirect)->with('sukses', $hasil['pesan']);
        }

        return redirect()->to($defaultRoute)->with('sukses', $hasil['pesan']);
    }

    public function tutup(Request $request)
    {
        KunciOutlet::tutup($request->user());

        return redirect()->route('web.kunci.form')
            ->with('sukses', 'Kunci outlet ditutup.');
    }

    /** Sisa waktu kunci aktif dalam detik, untuk hitung mundur di layar. */
    private function sisaDetik(Pengguna $pengguna): int
    {
        return KunciOutlet::sisaMenit($pengguna) * 60;
    }
}
