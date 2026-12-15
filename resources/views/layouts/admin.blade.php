<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · POS Bang Amir Kebab</title>
    <link rel="icon" type="image/png" sizes="64x64" href="{{ asset('brand/favicon-64.png') }}">
    <meta name="description" content="Sistem POS, inventori, dan Payroll untuk outlets Bang Amir Kebab.">
    <meta name="robots" content="noindex, nofollow">
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
    @stack('styles')
</head>
@php
    $penggunaShell = auth()->user();
    $kasirTerkunci = $penggunaShell && $penggunaShell->isKasir()
        && ! \App\Support\KunciOutlet::aktifUntuk($penggunaShell, $penggunaShell->outlet_id ? (int) $penggunaShell->outlet_id : null);
@endphp
<body class="pos-shell @if($kasirTerkunci) is-kunci-kasir @endif">

    @include('partials.nav')

    <div class="pos-main">
        <header class="pos-topbar">
            @if(!$kasirTerkunci)
                <button type="button" class="pos-btn pos-btn-secondary pos-btn-icon shrink-0 lg:hidden"
                        data-sidebar-toggle aria-label="Buka menu navigasi">
                    <i class="fa-solid fa-bars" aria-hidden="true"></i>
                </button>
            @endif

            <span class="pos-topbar-title">@yield('page_title', 'Dashboard')</span>

            <span class="pos-topbar-spacer"></span>

            @isset($outlets)
                @if(count($outlets) > 1 && (auth()->user()->isOwner() || auth()->user()->isAdmin()))
                    <form method="GET" class="m-0" data-outlet-switch>
                        <label class="sr-only" for="outlet-switch">Pilih outlet</label>
                        <select id="outlet-switch" name="outlet_id" class="pos-select pos-topbar-select">
                            <option value="">Semua Outlet</option>
                            @foreach($outlets as $ot)
                                <option value="{{ $ot->id }}" @selected((string) request('outlet_id') === (string) $ot->id)>
                                    {{ $ot->nama ?? $ot->nama_outlet }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                @endif
            @endisset

            <span class="pos-topbar-clock hidden sm:inline-flex" id="jam-hari-ini" title="Tanggal hari ini" data-tanggal="{{ \App\Support\TanggalBisnis::tanggal() }}">
                <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                {{ \App\Support\Angka::tanggalPanjang(\App\Support\TanggalBisnis::sekarang()) }}
            </span>

            @if($kasirTerkunci)
                <form method="POST" action="{{ route('web.logout') }}" class="m-0">
                    @csrf
                    <button type="submit" class="pos-btn pos-btn-secondary pos-btn-sm">
                        <i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i> Keluar
                    </button>
                </form>
            @endif
        </header>

        <main class="pos-body" id="pos-konten">
            @if(session('sukses') || session('success'))
                <div class="pos-alert pos-alert-success" role="status">
                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                    <span>{{ session('sukses') ?? session('success') }}</span>
                </div>
            @endif

            @if(session('error'))
                <div class="pos-alert pos-alert-danger" role="alert">
                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                    <span>{{ session('error') }}</span>
                </div>
            @endif

            @if($errors->any())
                <div class="pos-alert pos-alert-danger" role="alert">
                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                    <div>
                        <strong>Terdapat {{ $errors->count() }} kesalahan pada isian berikut:</strong>
                        <ul>
                            @foreach($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            @yield('content')
        </main>
    </div>

    @stack('scripts')
</body>
</html>