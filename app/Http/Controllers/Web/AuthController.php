<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function showLoginForm()
    {
        if (Auth::check()) {
            $user = Auth::user();
            return redirect()->to($user->isKasir() ? route('web.pos.index') : route('web.dashboard'));
        }

        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $credentials['aktif'] = true;

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            $user = Auth::user();
            $user->login_terakhir = now();
            $user->save();

            $targetRoute = $user->isKasir() ? route('web.pos.index') : route('web.dashboard');

            return redirect()->intended($targetRoute)
                ->with('sukses', 'Selamat datang kembali, ' . ($user->karyawan->nama ?? $user->username) . '!');
        }

        return back()->withInput($request->only('username'))
            ->withErrors(['username' => 'Username atau kata sandi tidak valid.']);
    }

    public function logout(Request $request)
    {
        $user = Auth::user();
        if ($user) {
            \App\Support\KunciOutlet::tutup($user);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('sukses', 'Anda telah berhasil keluar.');
    }
}
