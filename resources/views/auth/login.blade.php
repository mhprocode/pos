<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Login Portal Manajemen · Bang Amir Kebab</title>
    <link rel="icon" type="image/png" sizes="64x64" href="{{ asset('brand/favicon-64.png') }}">
    <meta name="description" content="Masuk ke portal manajemen POS Bang Amir Kebab.">
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>
<body class="pos-auth-page">
    <div class="pos-auth-card">
        <div class="pos-auth-header">
            <div class="pos-auth-logo">
                <img src="{{ asset('brand/logo.png') }}" alt="" width="52" height="52" decoding="async">
            </div>
            <h1 class="pos-auth-title">Bang Amir Kebab</h1>
            <p class="pos-auth-sub">Portal Manajemen, POS &amp; Operasional Outlet</p>
        </div>

        @if(session('sukses'))
            <div class="pos-alert pos-alert-success mb-4" role="status">
                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                <span>{{ session('sukses') }}</span>
            </div>
        @endif

        @if($errors->any())
            <div class="pos-alert pos-alert-danger mb-4" role="alert">
                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                <span>{{ $errors->first() }}</span>
            </div>
        @endif

        <form action="{{ route('web.login.post') }}" method="POST" data-validate>
            @csrf
            <div class="pos-field mb-4">
                <label class="pos-label" for="username">Username</label>
                <div class="pos-input-icon">
                    <input type="text" name="username" id="username" class="pos-input"
                           value="{{ old('username') }}" required autofocus autocomplete="username"
                           placeholder="Masukkan username">
                    <i class="fa-regular fa-user" aria-hidden="true"></i>
                </div>
            </div>

            <div class="pos-field mb-4">
                <label class="pos-label" for="password">Kata Sandi</label>
                <div class="pos-input-icon">
                    <input type="password" name="password" id="password" class="pos-input"
                           required autocomplete="current-password"
                           placeholder="Masukkan kata sandi" aria-describedby="password-hint">
                    <i class="fa-solid fa-lock" aria-hidden="true"></i>
                    <button type="button" class="pos-input-suffix" data-password-toggle="password"
                            aria-label="Tampilkan kata sandi" aria-pressed="false"
                            style="pointer-events:auto;background:none;border:0;cursor:pointer;">
                        <i class="fa-solid fa-eye" aria-hidden="true"></i>
                    </button>
                </div>
                <p class="pos-hint" id="password-hint">Gunakan akun owner / admin outlet yang terdaftar.</p>
            </div>

            <div class="flex items-center justify-between mb-5 text-xs text-[var(--fg-muted)]">
                <label for="remember-me" class="flex items-center gap-2 cursor-pointer select-none">
                    <input type="checkbox" id="remember-me" name="remember" checked style="accent-color: var(--primary);">
                    <span>Ingat saya di perangkat ini</span>
                </label>
            </div>

            <button type="submit" class="pos-btn pos-btn-primary w-full h-11 text-sm font-bold">
                <i class="fa-solid fa-arrow-right-to-bracket" aria-hidden="true"></i> Masuk ke Sistem
            </button>
        </form>

        @if(config('app.debug'))
        <div class="mt-6 pt-5" style="border-top: 1px solid var(--pos-border);">
            <div class="text-[0.6875rem] font-bold uppercase tracking-wider text-[var(--fg-subtle)] mb-2.5">
                Login Cepat Mode Demo:
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                <button type="button" class="pos-auth-pill" data-login-cepat="kasir1">
                    <span><strong>Kasir:</strong> kasir1</span>
                    <i class="fa-solid fa-bolt text-[var(--primary)]" aria-hidden="true"></i>
                </button>
                <button type="button" class="pos-auth-pill" data-login-cepat="admin">
                    <span><strong>Admin:</strong> admin</span>
                    <i class="fa-solid fa-bolt text-[var(--primary)]" aria-hidden="true"></i>
                </button>
                <button type="button" class="pos-auth-pill" data-login-cepat="owner">
                    <span><strong>Owner:</strong> owner</span>
                    <i class="fa-solid fa-bolt text-[var(--primary)]" aria-hidden="true"></i>
                </button>
            </div>
        </div>
        @endif
    </div>

    <script>
        document.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-login-cepat]');
            if (!btn) return;
            const u = document.getElementById('username');
            const p = document.getElementById('password');
            if (u && p) {
                u.value = btn.getAttribute('data-login-cepat');
                p.value = 'password123';
                p.focus();
            }
        });
    </script>
</body>
</html>
