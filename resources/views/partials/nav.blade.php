@php
    /**
     * Navigasi aplikasi. Satu daftar di sini, dipakai sidebar desktop DAN
     * drawer ponsel supaya keduanya tidak pernah berbeda isi.
     */
    $menu = [
        ['group' => 'Kasir', 'items' => [
            ['route' => 'web.pos.index', 'label' => 'Kasir POS', 'icon' => 'fa-solid fa-cash-register', 'hero' => true],
            ['route' => 'web.penjualan.index', 'label' => 'Transaksi', 'icon' => 'fa-solid fa-receipt', 'match' => 'web.penjualan.*'],
        ]],
        ['group' => 'Master Data', 'items' => [
            ['route' => 'web.produk.index', 'label' => 'Menu & Resep', 'icon' => 'fa-solid fa-burger', 'match' => 'web.produk.*'],
            ['route' => 'web.bahan.index', 'label' => 'Bahan & Stok', 'icon' => 'fa-solid fa-boxes-stacked', 'match' => 'web.bahan.*'],
            ['route' => 'web.pembelian.index', 'label' => 'Pembelian', 'icon' => 'fa-solid fa-truck-ramp-box', 'match' => 'web.pembelian.*'],
            ['route' => 'web.supplier.index', 'label' => 'Supplier', 'icon' => 'fa-solid fa-truck-field', 'match' => 'web.supplier.*'],
            ['route' => 'web.promo.index', 'label' => 'Promo', 'icon' => 'fa-solid fa-ticket', 'match' => 'web.promo.*'],
            ['route' => 'web.member.index', 'label' => 'Member', 'icon' => 'fa-solid fa-id-card', 'match' => 'web.member.*'],
            ['route' => 'web.transfer.index', 'label' => 'Transfer Stok', 'icon' => 'fa-solid fa-right-left', 'match' => 'web.transfer.*'],
        ]],
        ['group' => 'Operasional', 'items' => [
            ['route' => 'web.stok-shift.index', 'label' => 'Stok Shift', 'icon' => 'fa-solid fa-clipboard-list', 'match' => 'web.stok-shift.*'],
            ['route' => 'web.kas-shift.index', 'label' => 'Kas Laci Shift', 'icon' => 'fa-solid fa-vault', 'match' => 'web.kas-shift.*'],
            ['route' => 'web.karyawan.absensi', 'label' => 'Absensi', 'icon' => 'fa-solid fa-user-check', 'match' => 'web.karyawan.absensi*'],
        ]],
        ['group' => 'SDM & Keuangan', 'items' => [
            ['route' => 'web.karyawan.index', 'label' => 'Karyawan', 'icon' => 'fa-solid fa-users', 'match' => 'web.karyawan.index'],
            ['route' => 'web.karyawan.penggajian', 'label' => 'Penggajian', 'icon' => 'fa-solid fa-money-check-dollar', 'match' => 'web.karyawan.penggajian*'],
            ['route' => 'web.kasbon.index', 'label' => 'Kasbon', 'icon' => 'fa-solid fa-hand-holding-dollar', 'match' => 'web.kasbon.*'],
            ['route' => 'web.biaya.index', 'label' => 'Biaya Operasional', 'icon' => 'fa-solid fa-receipt', 'match' => 'web.biaya.*'],
            ['route' => 'web.laporan.index', 'label' => 'Laporan', 'icon' => 'fa-solid fa-chart-column', 'match' => 'web.laporan.*'],
        ]],
        ['group' => 'Sistem', 'items' => [
            ['route' => 'web.pengaturan.index', 'label' => 'Pengaturan', 'icon' => 'fa-solid fa-gear', 'match' => 'web.pengaturan.*'],
            ['route' => 'web.log.index', 'label' => 'Jejak Audit', 'icon' => 'fa-solid fa-clipboard-list', 'match' => 'web.log.*'],
        ]],
    ];

    $user = auth()->user();
    $namaUser = $user->karyawan->nama ?? $user->username;
    $inisial = strtoupper(mb_substr($namaUser, 0, 1));
    $peran = ucfirst($user->peran);

    /*
     * Owner dan admin diberi akses ke SEMUA outlet (lihat
     * Pengguna::canAccessOutlet). Menampilkan nama outlet milik mereka di
     * sini akan menyesatkan: terbaca seolah-olah mereka terkunci ke satu
     * outlet, padahal bisa melihat omset dan stok outlet mana pun. Outlet
     * milik hanya ditampilkan untuk peran yang benar-benar dibatasi.
     */
    $outletUser = $user->isOwner() || $user->isAdmin() ? null : ($user->outlet->nama ?? null);

    // Outlet yang sedang terkunci. Tidak ada = semua operasi tulis akan
    // diminta PIN, jadi statusnya perlu terlihat sebelum orang menekan
    // Simpan, bukan setelah ditolak.
    $outletTerkunci = \App\Support\KunciOutlet::outletAktif($user);
    $kunciSisa = \App\Support\KunciOutlet::sisaMenit($user);
    $kasirTerkunci = $user->isKasir()
        && ! ($user->outlet_id
            ? \App\Support\KunciOutlet::aktifUntuk($user, (int) $user->outlet_id)
            : $outletTerkunci !== null);

    // Menu ikut disembunyikan dari peran yang tidak boleh pindah ke sana
    // (App\Support\Izin). Penolakan yang sesungguhnya tetap di
    // App\Http\Middleware\CheckIzin — di sini supaya tidak ada tautan yang
    // pasti ditolak.
    $menu = array_values(array_filter(array_map(function ($section) use ($user) {
        $section['items'] = array_values(array_filter(
            $section['items'],
            fn ($item) => $user->bolehLihat($item['route'])
        ));

        return $section;
    }, $menu), fn ($section) => $section['items'] !== []));
@endphp

<aside class="pos-sidebar" id="pos-sidebar">
    <a href="{{ $kasirTerkunci ? route('web.kunci.form') : ($user->isKasir() ? route('web.pos.index') : route('web.dashboard')) }}" class="pos-brand">
        <span class="pos-brand-mark"><img src="{{ asset('brand/logo.png') }}" alt="" width="34" height="34" decoding="async"></span>
        <span class="pos-brand-text">
            <span class="pos-brand-title">Bang Amir Kebab</span>
            <span class="pos-brand-sub">POS &amp; Inventory</span>
        </span>
    </a>

    <button type="button" class="pos-sidebar-collapse" data-sidebar-collapse
            aria-expanded="true" aria-label="Ciutkan atau lebarkan menu">
        <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
    </button>

    <nav class="pos-nav" aria-label="Menu utama">
        @if($user->bolehLihat('web.dashboard'))
            <div class="pos-nav-group">Ringkasan</div>
            <a href="{{ route('web.dashboard') }}"
               class="pos-nav-link {{ request()->routeIs('web.dashboard') ? 'is-active' : '' }}">
                <i class="fa-solid fa-gauge-high" aria-hidden="true"></i><span>Dashboard</span>
            </a>
        @endif

        {{-- Status kunci outlet: selalu terlihat, karena tanpa ini orang baru
             tahu outletnya terkunci ketika Simpan sudah ditolak. --}}
        @if($outletTerkunci)
            <a href="{{ route('web.kunci.form') }}" class="pos-nav-link pos-nav-lock"
               title="Outlet {{ $outletTerkunci->nama }} terkunci, sisa {{ $kunciSisa }} menit">
                <i class="fa-solid fa-lock-open" aria-hidden="true"></i>
                <span>{{ $outletTerkunci->nama }} · {{ $kunciSisa }}m</span>
            </a>
        @else
            <a href="{{ route('web.kunci.form') }}" class="pos-nav-link pos-nav-lock is-locked"
               title="Belum ada outlet terkunci — operasi tulis akan meminta PIN">
                <i class="fa-solid fa-lock" aria-hidden="true"></i>
                <span>Outlet terkunci</span>
            </a>
        @endif

        @foreach ($menu as $section)
            <div class="pos-nav-group">{{ $section['group'] }}</div>
            @foreach ($section['items'] as $item)
                @if($kasirTerkunci)
                    <span class="pos-nav-link is-disabled" aria-disabled="true" title="Buka kunci outlet dengan PIN terlebih dahulu">
                        <i class="{{ $item['icon'] }}" aria-hidden="true"></i><span>{{ $item['label'] }}</span>
                    </span>
                @else
                    @php $aktif = request()->routeIs($item['match'] ?? $item['route']); @endphp
                    <a href="{{ route($item['route']) }}"
                       class="pos-nav-link @if($aktif) is-active @endif @if($item['hero'] ?? false) is-hero @endif"
                       @if($aktif) aria-current="page" @endif>
                        <i class="{{ $item['icon'] }}" aria-hidden="true"></i><span>{{ $item['label'] }}</span>
                    </a>
                @endif
            @endforeach
        @endforeach
    </nav>

    <div class="pos-user">
        <span class="pos-user-avatar">{{ $inisial }}</span>
        <span class="pos-user-text">
            <span class="pos-user-name">{{ $namaUser }}</span>
            <span class="pos-user-role">{{ $peran }}{{ $outletUser ? ' · ' . $outletUser : ' · Semua Outlet' }}</span>
        </span>
        <form method="POST" action="{{ route('web.logout') }}" class="m-0">
            @csrf
            <button type="submit" class="pos-user-action" title="Keluar" aria-label="Keluar dari akun">
                <i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i>
            </button>
        </form>
    </div>
</aside>

<div class="pos-backdrop" id="pos-sidebar-backdrop" aria-hidden="true"></div>