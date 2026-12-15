@extends('layouts.admin')

@section('title', 'POS Kasir')

@section('content')

<x-pos.page
    title="Kasir POS"
    subtitle="Pilih menu di kiri, atur pesanan di kanan. Tekan / untuk fokus ke pencarian."
    icon="fa-solid fa-cash-register"
    back="{{ auth()->user()->bolehLihat('web.dashboard') ? route('web.dashboard') : null }}"
    back-label="Dashboard">
    <x-slot:actions>
        @if($kasShiftAktif)
            <span class="pos-badge pos-badge-positive">
                <i class="fa-solid fa-lock-open" aria-hidden="true"></i>
                Kas Laci Buka &mdash; {{ $kasShiftAktif->shift }}
            </span>
        @else
            <a href="{{ route('web.kas-shift.index', ['outlet_id' => $selectedOutletId]) }}"
               class="pos-btn pos-btn-secondary">
                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                Kas Laci Belum Dibuka &mdash; Buka Kas
            </a>
        @endif
        <a href="{{ route('web.penjualan.index') }}" class="pos-btn pos-btn-secondary pos-btn-sm">
            <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Riwayat Struk
        </a>
    </x-slot:actions>
</x-pos.page>

@if(! ($gerbangPos['lolos'] ?? true))
<section class="max-w-2xl mx-auto my-6" aria-labelledby="gerbang-pos-judul">
    <div class="pos-card p-6 space-y-5">
        <div class="flex items-start gap-3">
            <div class="w-11 h-11 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-clipboard-check text-lg" aria-hidden="true"></i>
            </div>
            <div>
                <h2 id="gerbang-pos-judul" class="text-lg font-bold text-[var(--fg)]">
                    Lengkapi 2 Langkah Sebelum Mulai Kasir
                </h2>
                <p class="text-sm text-[var(--fg-muted)] mt-1">
                    {{ $gerbangPos['pesan'] }}
                </p>
            </div>
        </div>

        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3 p-4 rounded-xl border border-[var(--border)] bg-[var(--surface-2)]">
                <div class="flex items-center gap-3">
                    <span class="pos-badge {{ $gerbangPos['sudah_absen'] ? 'pos-badge-positive' : 'pos-badge-caution' }}">
                        <i class="fa-solid {{ $gerbangPos['sudah_absen'] ? 'fa-check' : 'fa-clock' }}" aria-hidden="true"></i>
                        {{ $gerbangPos['sudah_absen'] ? 'Sudah Absen' : 'Belum Absen' }}
                    </span>
                    <div>
                        <div class="font-semibold text-[var(--fg)]">1. Absen Masuk Hari Ini</div>
                        <div class="text-xs text-[var(--fg-muted)]">Pastikan kehadiran shift Anda sudah tercatat masuk.</div>
                    </div>
                </div>
                @if(! $gerbangPos['sudah_absen'])
                    <a href="{{ route('web.karyawan.absensi') }}" class="pos-btn pos-btn-primary pos-btn-sm">
                        <i class="fa-solid fa-fingerprint" aria-hidden="true"></i> Buka Absensi
                    </a>
                @endif
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 p-4 rounded-xl border border-[var(--border)] bg-[var(--surface-2)]">
                <div class="flex items-center gap-3">
                    <span class="pos-badge {{ $gerbangPos['sudah_buka_kas'] ? 'pos-badge-positive' : 'pos-badge-caution' }}">
                        <i class="fa-solid {{ $gerbangPos['sudah_buka_kas'] ? 'fa-check' : 'fa-cash-register' }}" aria-hidden="true"></i>
                        {{ $gerbangPos['sudah_buka_kas'] ? 'Kas Terbuka' : 'Belum Dibuka' }}
                    </span>
                    <div>
                        <div class="font-semibold text-[var(--fg)]">2. Buka Kas Shift Laci</div>
                        <div class="text-xs text-[var(--fg-muted)]">Catat modal awal laci kas outlet sebelum transaksi pertama.</div>
                    </div>
                </div>
                @if(! $gerbangPos['sudah_buka_kas'])
                    <a href="{{ route('web.kas-shift.index', ['outlet_id' => $selectedOutletId]) }}" class="pos-btn pos-btn-primary pos-btn-sm">
                        <i class="fa-solid fa-lock-open" aria-hidden="true"></i> Buka Kas Shift
                    </a>
                @endif
            </div>
        </div>

        <div class="flex justify-end pt-2">
            <a href="{{ route('web.pos.index', ['outlet_id' => $selectedOutletId]) }}" class="pos-btn pos-btn-secondary pos-btn-sm">
                <i class="fa-solid fa-rotate-right" aria-hidden="true"></i> Muat Ulang Status
            </a>
        </div>
    </div>
</section>
@else
{{--
    NAVIGASI TAB PONSEL (< 1024px)
    Di layar ponsel, kasir dapat berpindah antara Katalog Menu dan Keranjang dengan mudah.
    Di layar besar (>= 1024px), kedua panel otomatis tampil berdampingan secara utuh.
--}}
<div class="pos-mobile-tabs lg:hidden mb-3">
    <div class="grid grid-cols-2 gap-1.5 p-1 bg-[var(--pos-muted)] rounded-xl border border-[var(--pos-border)]">
        <button type="button" id="tabMobileMenu" onclick="switchMobileTab('menu')"
                class="flex items-center justify-center gap-2 py-2.5 px-3 rounded-lg text-sm font-bold transition-all bg-[var(--surface)] text-[var(--primary)] shadow-sm">
            <i class="fa-solid fa-burger" aria-hidden="true"></i>
            <span>Katalog Menu</span>
        </button>
        <button type="button" id="tabMobileCart" onclick="switchMobileTab('cart')"
                class="flex items-center justify-center gap-2 py-2.5 px-3 rounded-lg text-sm font-bold transition-all text-[var(--fg-muted)] hover:text-[var(--fg)]">
            <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i>
            <span>Pesanan</span>
            <span id="badgeMobileCartCount" class="pos-badge pos-badge-primary !px-1.5 !py-0.5 !text-[11px] hidden">0</span>
        </button>
    </div>
</div>

<div class="pos-pos-grid">

    {{-- ===================== KATALOG MENU ===================== --}}
    <section id="posSectionMenu" aria-labelledby="pos-katalog-judul" class="pos-section-menu">
        <h2 id="pos-katalog-judul" class="sr-only">Katalog menu</h2>

        <div class="pos-pos-bar">
            <form action="{{ route('web.pos.index') }}" method="GET" class="w-full sm:w-auto grid grid-cols-2 gap-2 sm:flex sm:items-end">
                <div class="w-full sm:w-auto">
                    <label class="pos-label" for="posOutletSelect">Outlet</label>
                    <select name="outlet_id" id="posOutletSelect" class="pos-select w-full sm:w-[13rem]"
                            onchange="this.form.submit()">
                        @foreach($outlets as $ot)
                            <option value="{{ $ot->id }}" {{ $selectedOutletId == $ot->id ? 'selected' : '' }}>
                                {{ $ot->nama ?? $ot->nama_outlet }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="w-full sm:w-auto">
                    <label class="pos-label" for="posShiftSelect">Shift</label>
                    <select name="shift_id" id="posShiftSelect" class="pos-select w-full sm:w-[12rem]"
                            onchange="this.form.submit()">
                        @foreach($shifts as $shf)
                            <option value="{{ $shf->id }}" {{ $selectedShiftId == $shf->id ? 'selected' : '' }}>
                                {{ $shf->nama }} ({{ substr($shf->jam_mulai, 0, 5) }}&ndash;{{ substr($shf->jam_selesai, 0, 5) }})
                            </option>
                        @endforeach
                    </select>
                </div>
            </form>

            <div class="w-full sm:w-72 sm:ml-auto">
                <label class="pos-label" for="posSearchInput">Cari menu</label>
                <div class="pos-filter-search w-full">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <input type="search" id="posSearchInput" class="pos-input w-full"
                           placeholder="Cari kebab, burger, minuman&hellip;"
                           autocomplete="off" oninput="filterSearch(this.value)">
                </div>
            </div>
        </div>

        <div class="pos-pos-kategori" role="group" aria-label="Saring menu berdasarkan kategori">
            <button type="button" class="pos-btn pos-btn-primary pos-btn-sm pos-filter-kat"
                    aria-pressed="true" onclick="filterKategori('all', this)">Semua Menu</button>
            @foreach($kategoriList as $kat)
                <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm pos-filter-kat"
                        aria-pressed="false" onclick="filterKategori('kat-{{ $kat->id }}', this)">
                    {{ $kat->nama }}
                </button>
            @endforeach
        </div>

        @php
            // Peta pilihan per produk untuk modal varian POS web.
            // Sumbernya sama dengan Android: grup_opsi (tambahan/pilih_satu)
            // + resep bahan non-wajib sebagai "tanpa ...".
            $opsiMap = [];
            foreach ($produkList as $p) {
                $grup = $p->grupOpsi->where('aktif', true)
                    ->map(fn ($g) => [
                        'id' => $g->id,
                        'nama' => $g->nama,
                        'tipe' => $g->tipe,
                        'wajib' => (bool) $g->wajib_pilih,
                        'opsi' => $g->opsi->where('aktif', true)->values()->map(fn ($o) => [
                            'id' => $o->id, 'nama' => $o->nama, 'tambah' => (float) $o->harga_tambah,
                        ])->all(),
                    ])->filter(fn ($g) => count($g['opsi']))->values()->all();
                $tanpa = $p->resep->filter(fn ($rs) => !$rs->wajib)
                    ->map(fn ($rs) => ['bahan_id' => $rs->bahan_id, 'nama' => optional($rs->bahan)->nama_bahan])
                    ->filter(fn ($t) => $t['nama'])->values()->all();
                if ($grup || $tanpa) {
                    $opsiMap[$p->id_produk] = ['grup' => $grup, 'tanpa' => $tanpa];
                }
            }
        @endphp

        <div id="posProductGrid" class="pos-pos-grid-menu">
            @forelse($produkList as $p)
                @php
                    $stokInfo = $stokProduk->get($p->id_produk);
                    $sisaPorsi = $stokInfo ? (int) $stokInfo->sisa_porsi : 0;
                    $hargaJual = $stokInfo ? (float) $stokInfo->harga_jual : (float) $p->harga_jual;
                    $hargaOnline = $stokInfo ? (float) ($stokInfo->harga_online ?: $hargaJual) : (float) ($p->harga_online ?: $hargaJual);
                    $penghambat = $penghambatProduk->get($p->id_produk);
                    $isHabis = ($p->jenis === 'racikan' && $sisaPorsi <= 0);
                @endphp
                {{--
                    Kartu produk adalah <div role="button"> supaya bisa diklik dan
                    bisa difokus keyboard. Tombol "+" di dalamnya punya handler
                    sendiri dan menghentikan event, kalau tidak satu klik jadi
                    dua penambahan.
                --}}
                <div class="pos-pos-item pos-pos-item--{{ $isHabis ? 'habis' : 'ready' }} kat-{{ $p->kategori_id }}"
                     data-nama="{{ $p->nama }}"
                     data-harga-jual="{{ $hargaJual }}"
                     data-harga-online="{{ $hargaOnline }}"
                     role="button" tabindex="0"
                     aria-label="Tambah {{ $p->nama }} ke keranjang, Rp {{ \App\Support\Angka::angka($hargaJual) }}{{ $isHabis ? ', habis' : '' }}"
                     onclick="pilihProduk({{ $p->id_produk }}, '{{ addslashes($p->nama) }}', {{ $hargaJual }}, {{ $hargaOnline }}, {{ $sisaPorsi }}, {{ $isHabis ? 'true' : 'false' }})"
                     onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}">

                    @if($p->foto)
                        <div class="pos-pos-item-gambar" aria-hidden="true">
                            <img src="{{ asset('storage/' . $p->foto) }}" alt="" loading="lazy" decoding="async">
                        </div>
                    @endif

                    <div class="flex items-start justify-between gap-2">
                        <span class="pos-badge pos-badge-primary">{{ $p->kategori->nama ?? 'Menu' }}</span>
                        @if($p->jenis === 'racikan')
                            @if($isHabis)
                                <span class="pos-badge pos-badge-negative">HABIS</span>
                            @elseif($sisaPorsi <= 5)
                                <span class="pos-badge pos-badge-caution">{{ $sisaPorsi }} Porsi</span>
                            @else
                                <span class="pos-badge pos-badge-positive">{{ $sisaPorsi }} Porsi</span>
                            @endif
                        @endif
                    </div>

                    <p class="mt-1.5 text-[0.9rem] font-bold leading-tight text-[var(--fg)]">{{ $p->nama }}</p>

                    @if(isset($opsiMap[$p->id_produk]))
                        <p class="mt-0.5 text-[0.68rem] text-[var(--fg-subtle)]">
                            <i class="fa-solid fa-sliders mr-0.5" aria-hidden="true"></i> Ada pilihan varian / tanpa bahan
                        </p>
                    @endif

                    @if($penghambat && $isHabis)
                        <p class="mt-0.5 text-[0.68rem] text-[var(--negative-700)]">Limit: {{ $penghambat }}</p>
                    @endif

                    <div class="mt-2 flex items-end justify-between gap-2">
                        <div>
                            <p class="text-[0.65rem] uppercase tracking-wide text-[var(--fg-subtle)]">Harga</p>
                            <p class="text-[1rem] font-extrabold text-[var(--primary)] num" id="harga-{{ $p->id_produk }}">
                                {{ \App\Support\Angka::rupiah($hargaJual) }}
                            </p>
                        </div>
                        <button type="button" class="pos-btn pos-btn-primary pos-btn-icon pos-btn-sm"
                                aria-label="Tambah {{ $p->nama }} ke keranjang"
                                onclick="event.stopPropagation(); pilihProduk({{ $p->id_produk }}, '{{ addslashes($p->nama) }}', {{ $hargaJual }}, {{ $hargaOnline }}, {{ $sisaPorsi }}, {{ $isHabis ? 'true' : 'false' }})">
                            <i class="fa-solid fa-plus" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
            @empty
                <div class="col-span-full py-10 text-center">
                    <div class="pos-empty-icon"><i class="fa-solid fa-inbox" aria-hidden="true"></i></div>
                    <p class="pos-empty-title">Belum ada menu aktif</p>
                    <p class="pos-empty-hint">Tambahkan menu di halaman Menu &amp; Resep terlebih dahulu.</p>
                </div>
            @endforelse
        </div>

        {{-- Ruang spacer aman di mobile agar kartu menu terbawah tidak tertutup floating bottom bar --}}
        <div class="h-28 lg:hidden pointer-events-none" aria-hidden="true"></div>
    </section>

    {{-- ===================== KERANJANG ===================== --}}
    <section id="posSectionCart" class="pos-pos-cart hidden lg:block" aria-labelledby="pos-keranjang-judul">
        <div class="pos-card">
            <div class="pos-card-head">
                <h2 id="pos-keranjang-judul" class="pos-card-title flex items-center gap-2">
                    <i class="fa-solid fa-cart-shopping text-[var(--primary)]" aria-hidden="true"></i>
                    Pesanan Pelanggan
                </h2>
                <div class="flex items-center gap-1">
                    <button type="button" onclick="switchMobileTab('menu')" class="pos-btn pos-btn-ghost pos-btn-sm lg:hidden" title="Lihat Menu">
                        <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Menu
                    </button>
                    <button type="button" class="pos-btn pos-btn-ghost pos-btn-icon pos-btn-sm"
                            onclick="clearCart()" title="Kosongkan keranjang"
                            aria-label="Kosongkan keranjang">
                        <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                    </button>
                </div>
            </div>

            <div class="pos-card-body">
                <form id="posCheckoutForm" onsubmit="submitPosOrder(event)">
                    @csrf
                    <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                    <input type="hidden" name="shift_id" value="{{ $selectedShiftId }}">

                    <fieldset class="mb-3">
                        <legend class="pos-label">Jenis Pesanan</legend>
                        <div class="grid grid-cols-3 gap-1.5">
                            <label class="pos-btn pos-btn-secondary pos-btn-sm justify-center" id="btnTypeDineIn">
                                <input type="radio" name="jenis_pesanan" value="makan_di_tempat" checked class="sr-only"
                                       onchange="updateOrderType('makan_di_tempat')">
                                <i class="fa-solid fa-utensils" aria-hidden="true"></i> Dine-in
                            </label>
                            <label class="pos-btn pos-btn-secondary pos-btn-sm justify-center" id="btnTypeTakeaway">
                                <input type="radio" name="jenis_pesanan" value="bungkus" class="sr-only"
                                       onchange="updateOrderType('bungkus')">
                                <i class="fa-solid fa-bag-shopping" aria-hidden="true"></i> Bungkus
                            </label>
                            <label class="pos-btn pos-btn-secondary pos-btn-sm justify-center" id="btnTypeOnline">
                                <input type="radio" name="jenis_pesanan" value="online" class="sr-only"
                                       onchange="updateOrderType('online')">
                                <i class="fa-solid fa-motorcycle" aria-hidden="true"></i> Online
                            </label>
                        </div>
                    </fieldset>

                    <div id="posOnlineFields" class="mb-2 grid grid-cols-1 gap-2 sm:grid-cols-2" hidden>
                        <div>
                            <label class="pos-label" for="posPlatformOnline">Platform Online</label>
                            <select name="platform_online" id="posPlatformOnline" class="pos-select">
                                <option value="">— Pilih platform —</option>
                                <option value="GoFood">GoFood</option>
                                <option value="GrabFood">GrabFood</option>
                                <option value="ShopeeFood">ShopeeFood</option>
                                <option value="Lainnya">Lainnya</option>
                            </select>
                        </div>
                        <div>
                            <label class="pos-label" for="posPotonganPlatform">Komisi Platform (Rp)</label>
                            <input type="number" name="potongan_platform" id="posPotonganPlatform" class="pos-input num"
                                   placeholder="0" min="0" value="0" inputmode="numeric">
                            <p class="pos-hint">Mengurangi laba, tidak menambah total tagihan.</p>
                        </div>
                    </div>

                    <div class="mb-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <div>
                            <label class="pos-label" for="posMemberSelect">Member (opsional)</label>
                            <select id="posMemberSelect" class="pos-select">
                                <option value="">— Walk-in —</option>
                                @foreach(($members ?? collect()) as $m)
                                    <option value="{{ $m->id }}" data-nama="{{ $m->nama }}" data-telp="{{ $m->no_telepon }}">{{ $m->nama }} · {{ $m->no_telepon }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="pos-label" for="posPromoKode">Kode Promo (opsional)</label>
                            <input type="text" id="posPromoKode" class="pos-input" placeholder="Contoh: HEMAT10" maxlength="30" autocomplete="off" style="text-transform:uppercase">
                        </div>
                        <div>
                            <label class="pos-label" for="posNamaPelanggan">Nama Pelanggan</label>
                            <input type="text" name="nama_pelanggan" id="posNamaPelanggan" class="pos-input"
                                   placeholder="Walk-in" maxlength="100" autocomplete="off">
                        </div>
                        <div>
                            <label class="pos-label" for="posTeleponPelanggan">No. HP Pelanggan</label>
                            <input type="tel" name="no_telepon_pelanggan" id="posTeleponPelanggan" class="pos-input num"
                                   placeholder="08&hellip;" maxlength="20" autocomplete="off" inputmode="tel">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="pos-label" for="posCatatanPesanan">Catatan Struk</label>
                            <input type="text" name="catatan" id="posCatatanPesanan" class="pos-input"
                                   placeholder="Tanpa sambal&hellip;" maxlength="255" autocomplete="off">
                        </div>
                    </div>

                    <div id="posCartItemsList" class="pos-pos-cart-list" aria-live="polite">
                        <div id="posEmptyCartMsg" class="py-8 text-center">
                            <div class="pos-empty-icon"><i class="fa-solid fa-basket-shopping" aria-hidden="true"></i></div>
                            <p class="pos-empty-title">Keranjang masih kosong</p>
                            <p class="pos-empty-hint">Ketuk kartu menu di atas untuk menambahkan.</p>
                        </div>
                    </div>

                    <div class="pos-pos-total mt-3">
                        <div class="flex items-center justify-between text-[0.82rem] text-[var(--fg-muted)]">
                            <span>Subtotal</span>
                            <span id="labelPosSubtotal" class="num">Rp 0</span>
                        </div>
                        <div class="mt-1 flex items-center justify-between gap-2">
                            <label class="text-[0.82rem] text-[var(--fg-muted)]" for="posDiskonInput">Diskon (Rp)</label>
                            <input type="number" name="diskon" id="posDiskonInput" value="0" min="0"
                                   class="pos-input num !w-24 !py-1 text-right"
                                   aria-describedby="posDiskonInfo" oninput="recalcTotals()">
                        </div>
                        {{-- Aturan diskon ditampilkan, bukan hanya ditegakkan di
                             server: kasir tahu batasnya sebelum menekan Bayar,
                             bukan setelah mendapat penolakan. --}}
                        <p id="posDiskonInfo" class="mt-1 text-[0.72rem] font-semibold" data-ton="netral"
                           data-batas="{{ $diskonMaks }}" data-ambang="{{ $diskonAmbang }}">
                            Batas {{ $diskonMaks }}% · alasan wajib mulai {{ $diskonAmbang }}%
                        </p>
                        <div id="posDiskonAlasanWrap" class="mt-1.5 hidden">
                            <label class="pos-label text-[0.75rem]" for="posDiskonAlasan">Alasan diskon</label>
                            <input type="text" name="diskon_alasan" id="posDiskonAlasan" class="pos-input !py-1"
                                   placeholder="Contoh: pelanggan lama, launching menu baru">
                        </div>
                        <div class="mt-2 flex items-baseline justify-between border-t border-[var(--pos-border-subtle)] pt-2">
                            <span class="text-[0.95rem] font-extrabold text-[var(--fg)]">Total Bayar</span>
                            <span id="labelPosTotal" class="text-[1.35rem] font-extrabold text-[var(--positive-700)] num">Rp 0</span>
                        </div>
                    </div>

                    <div class="pos-field mt-3">
                        <label class="pos-label" for="posMetodeBayarSelect">Metode Pembayaran</label>
                        <select name="metode_bayar_id" id="posMetodeBayarSelect" class="pos-select"
                                onchange="onMetodeBayarChange()">
                            @foreach($metodeBayarList as $mb)
                                <option value="{{ $mb->id }}" data-jenis="{{ $mb->jenis }}">
                                    {{ $mb->nama }} ({{ strtoupper($mb->jenis) }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div id="posCashSection">
                        <div class="mb-2 grid grid-cols-4 gap-1.5">
                            <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" onclick="setCashTender('pas')">Pas</button>
                            <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" onclick="setCashTender(20000)">20k</button>
                            <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" onclick="setCashTender(50000)">50k</button>
                            <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" onclick="setCashTender(100000)">100k</button>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="pos-label" for="posUangDiterima">Uang Diterima</label>
                                <input type="number" name="uang_diterima" id="posUangDiterima" class="pos-input num"
                                       placeholder="0" min="0" inputmode="numeric" oninput="recalcTotals()">
                            </div>
                            <div>
                                <label class="pos-label" for="labelPosKembalian">Kembalian</label>
                                <input type="text" id="labelPosKembalian" class="pos-input num" readonly
                                       value="Rp 0" aria-live="polite">
                            </div>
                        </div>
                    </div>

                    <button type="submit" id="btnPosBayar" class="pos-btn pos-btn-primary mt-3 w-full !py-3 !text-base" disabled>
                        <i class="fa-solid fa-circle-check" aria-hidden="true"></i> Bayar Sekarang
                    </button>
                </form>
            </div>
        </div>
    </section>
</div>

{{-- Bar Mengambang Bawah untuk Mobile / Layar Sentuh saat ada pesanan --}}
<div id="posMobileBottomBar" class="lg:hidden fixed bottom-4 inset-x-4 z-30 transition-all duration-300 translate-y-28 opacity-0 pointer-events-none">
    <button type="button" onclick="switchMobileTab('cart')"
            class="w-full flex items-center justify-between p-3.5 bg-gradient-to-r from-amber-600 to-amber-700 text-white rounded-2xl shadow-xl shadow-amber-950/30 active:scale-[0.99] transition-transform">
        <div class="flex items-center gap-2.5 text-left">
            <div class="w-9 h-9 rounded-xl bg-white/20 grid place-items-center font-black text-sm">
                <span id="floatingCartCount">0</span>
            </div>
            <div>
                <p class="text-[11px] font-semibold text-amber-100 leading-tight">Total Tagihan</p>
                <p class="text-base font-extrabold text-white leading-tight" id="floatingCartTotal">Rp 0</p>
            </div>
        </div>
        <div class="flex items-center gap-1.5 font-bold text-sm bg-white/20 py-2 px-3.5 rounded-xl">
            <span>Lihat Keranjang</span>
            <i class="fa-solid fa-arrow-right text-xs" aria-hidden="true"></i>
        </div>
    </button>
</div>

<x-pos.modal id="modalStrukSukses" title="Pembayaran Berhasil" size="pos-modal-lg">
    <x-slot:body>
        <div class="pos-pos-sukses">
            <div class="pos-pos-sukses-icon"><i class="fa-solid fa-check" aria-hidden="true"></i></div>
            <p class="text-lg font-extrabold text-[var(--fg)]" id="modalSuksesNoStruk">#—</p>
        </div>
        <div class="pos-summary mt-3">
            <div class="pos-summary-row">
                <span class="pos-summary-label">Total Tagihan</span>
                <span class="pos-summary-value" id="modalSuksesTotal">Rp 0</span>
            </div>
            <div class="pos-summary-row">
                <span class="pos-summary-label">Kembalian Tunai</span>
                <span class="pos-summary-value" id="modalSuksesKembalian">Rp 0</span>
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        {{-- Diisi setelah pembayaran sukses oleh submitPosOrder(). --}}
        <a href="#" id="modalBtnDetailStruk" data-diisi-dinamis class="pos-btn pos-btn-secondary">
            <i class="fa-solid fa-receipt" aria-hidden="true"></i> Lihat &amp; Cetak Struk
        </a>
        <button type="button" class="pos-btn pos-btn-primary"
                onclick="closeModal('modalStrukSukses'); clearCart();">
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Pesanan Baru
        </button>
    </x-slot:footer>
</x-pos.modal>

<x-pos.modal id="modalProdukOpsi" title="Pilih Varian &amp; Tambahan" size="pos-modal-sm">
    <x-slot:body>
        <div>
            <p class="text-[0.8rem] font-extrabold text-[var(--fg)] mb-2" id="opsiModalNama"></p>
            <div id="opsiModalBody" class="space-y-3 max-h-[46vh] overflow-y-auto pr-1"></div>
            <div class="flex items-center justify-between mt-3 pt-2 border-t border-[var(--pos-border-subtle)]">
                <span class="pos-label !mb-0">Jumlah</span>
                <div class="flex items-center gap-2">
                    <button type="button" class="pos-btn pos-btn-secondary !w-9 !h-9 !p-0 grid place-items-center rounded-lg text-base font-bold"
                            onclick="ubahOpsiQty(-1)">&minus;</button>
                    <span class="num w-8 text-center text-base font-extrabold" id="opsiModalQty">1</span>
                    <button type="button" class="pos-btn pos-btn-secondary !w-9 !h-9 !p-0 grid place-items-center rounded-lg text-base font-bold"
                            onclick="ubahOpsiQty(1)">+</button>
                </div>
            </div>
            <label class="pos-label mt-2" for="opsiModalCatatan">Catatan (opsional)</label>
            <input type="text" id="opsiModalCatatan" class="pos-input" maxlength="150"
                   placeholder="Contoh: sausnya pisah">
            <p class="text-[0.78rem] text-[var(--fg-muted)] mt-2">
                Tambahan: <strong class="text-[var(--primary)]" id="opsiModalExtra">Rp 0</strong> &middot;
                Subtotal: <strong class="text-[var(--primary)]" id="opsiModalSubtotal">Rp 0</strong>
            </p>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="button" class="pos-btn pos-btn-primary" onclick="terapkanOpsi()">
            <i class="fa-solid fa-basket-plus" aria-hidden="true"></i> <span id="opsiModalSubmitLabel">Tambah ke Keranjang</span>
        </button>
    </x-slot:footer>
</x-pos.modal>

<x-pos.modal id="modalItemCatatan" title="Catatan Khusus Menu" size="pos-modal-sm">
    <x-slot:body>
        <div>
            <label class="pos-label" for="inputModalItemCatatan" id="labelModalItemNama">Catatan untuk menu</label>
            <input type="text" id="inputModalItemCatatan" class="pos-input" maxlength="150"
                   placeholder="Contoh: Pedas sedang, tanpa mayones, saus pisah"
                   onkeydown="if(event.key==='Enter'){event.preventDefault();simpanItemCatatan();}">
            <p class="text-[0.75rem] text-[var(--fg-muted)] mt-1.5">
                Catatan ini akan dicetak pada tiket dapur dan struk pesanan pelanggan.
            </p>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="button" class="pos-btn pos-btn-primary" onclick="simpanItemCatatan()">
            <i class="fa-solid fa-check" aria-hidden="true"></i> Simpan Catatan
        </button>
    </x-slot:footer>
</x-pos.modal>

<script>
    /*
     * Race bawaan halaman: script inline diesksekusi SEBELUR bundle module
     * (resources/js/modules/format.js) sempat memasang window.parseNominal.
     * Top-level renderCart -> recalcTotals yang pertama kali memanggilnya
     * selalu melempar TypeError, dan sejak titik itu seluruh deklarasi di
     * bawahnya tidak pernah dijalankan. Shim ini menyalin aturan parse yang
     * PERSIS sama dengan format.js (desimal 1-2 digit = pemisah desimal,
     * sisanya ribuan; tanpa digit -> null). Saat bundle sempat terlanjur
     * dimuat, properti ini ditimpa dengan aslinya — tidak ada perubahan perilaku.
     */
    if (typeof window.parseNominal !== 'function') {
        window.parseNominal = (str) => {
            if (str === null || str === undefined) return null;
            if (typeof str === 'number') return Number.isFinite(str) ? str : null;
            let teks = String(str).trim().replace(/[^0-9.,+-]/g, '');
            if (!teks || !/\d/.test(teks)) return null;
            let tanda = '';
            const denganTanda = teks.match(/^([+-])([\s\S]*)$/);
            if (denganTanda) { tanda = denganTanda[1] === '-' ? '-' : ''; teks = denganTanda[2]; }
            const desimal = teks.match(/^([\s\S]*)[.,](\d{1,2})$/);
            if (desimal) { teks = desimal[1].replace(/[.,]/g, '') + '.' + desimal[2]; }
            else { teks = teks.replace(/[.,]/g, ''); }
            const angka = Number(tanda + teks);
            return Number.isFinite(angka) ? angka : null;
        };
    }

    const PRODUK_OPSI = @json($opsiMap);
    // DIDEEKLARASI DI ATAS: blok varian di bawah memanggilnya; kalau masih di
    // bawah pernyataan top-level yang bisa gagal, klik produk = TDZ error.
    let opsiCtx = null;

    let cart = [];
    let currentOrderType = 'makan_di_tempat';
    let activeProductPriceType = 'jual'; // 'jual' or 'online'
    let activeMobileTab = 'menu';

    function switchMobileTab(tab) {
        activeMobileTab = tab;
        const btnMenu = document.getElementById('tabMobileMenu');
        const btnCart = document.getElementById('tabMobileCart');
        const secMenu = document.getElementById('posSectionMenu');
        const secCart = document.getElementById('posSectionCart');
        const floatingBar = document.getElementById('posMobileBottomBar');

        if (tab === 'menu') {
            btnMenu?.classList.add('bg-[var(--surface)]', 'text-[var(--primary)]', 'shadow-sm');
            btnMenu?.classList.remove('text-[var(--fg-muted)]');
            btnCart?.classList.remove('bg-[var(--surface)]', 'text-[var(--primary)]', 'shadow-sm');
            btnCart?.classList.add('text-[var(--fg-muted)]');

            secMenu?.classList.remove('hidden');
            secCart?.classList.add('hidden');
            secCart?.classList.remove('block');

            // Tampilkan floating bottom bar jika ada item di keranjang
            if (cart.length > 0 && floatingBar) {
                floatingBar.classList.remove('translate-y-28', 'opacity-0', 'pointer-events-none');
                floatingBar.classList.add('translate-y-0', 'opacity-100', 'pointer-events-auto');
            }
        } else {
            btnCart?.classList.add('bg-[var(--surface)]', 'text-[var(--primary)]', 'shadow-sm');
            btnCart?.classList.remove('text-[var(--fg-muted)]');
            btnMenu?.classList.remove('bg-[var(--surface)]', 'text-[var(--primary)]', 'shadow-sm');
            btnMenu?.classList.add('text-[var(--fg-muted)]');

            secCart?.classList.remove('hidden');
            secCart?.classList.add('block');
            secMenu?.classList.add('hidden');

            // Di tab keranjang, sembunyikan floating bar agar tidak menutupi tombol bayar
            if (floatingBar) {
                floatingBar.classList.add('translate-y-28', 'opacity-0', 'pointer-events-none');
                floatingBar.classList.remove('translate-y-0', 'opacity-100', 'pointer-events-auto');
            }
        }
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    /**
     * Kunci idempotensi per transaksi.
     *
     * Satu kali tekan "Bayar" mengirim satu kunci; bila jaringan putus dan
     * kasir menekan ulang, server mengenali kunci yang sama dan mengembalikan
     * struk yang sudah ada — tidak membuat struk kedua dan tidak memotong stok
     * dua kali. Kunci baru dibuat setelah pembayaran benar-benar berhasil.
     */
    function kunciTransaksiBaru() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        // Peramban lama / halaman non-https: bentuknya tetap UUID v4 yang sah.
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
            const r = Math.random() * 16 | 0;
            const v = c === 'x' ? r : (r & 0x3 | 0x8);
            return v.toString(16);
        });
    }

    let kunciTransaksi = kunciTransaksiBaru();

    function toastPesan(jenis, judul, pesan) {
        if (window.UI && window.UI.toast && window.UI.toast[jenis]) {
            window.UI.toast[jenis](judul, pesan);
        } else {
            console.error(jenis + ': ' + judul + ' — ' + pesan);
        }
    }

    function updateOrderType(type) {
        currentOrderType = type;
        activeProductPriceType = type === 'online' ? 'online' : 'jual';
        [['btnTypeDineIn', 'makan_di_tempat'], ['btnTypeTakeaway', 'bungkus'], ['btnTypeOnline', 'online']]
            .forEach(([id, val]) => {
                const el = document.getElementById(id);
                el.classList.toggle('pos-btn-primary', val === type);
                el.classList.toggle('pos-btn-secondary', val !== type);
            });
        const onlineWrap = document.getElementById('posOnlineFields');
        if (onlineWrap) onlineWrap.hidden = type !== 'online';
        // Update harga yang ditampilkan di kartu produk yang ada di DOM
        // supaya harga di katalog mencerminkan harga untuk jenis pesanan terpilih.
        document.querySelectorAll('[id^="harga-"]').forEach((el) => {
            const produkId = Number(el.id.slice(6));
            const card = el.closest('.pos-pos-item');
            if (!card) return;
            const hargaJual = parseFloat(card.dataset.hargaJual ?? '0') || 0;
            const hargaOnline = parseFloat(card.dataset.hargaOnline ?? '0') || 0;
            const harga = type === 'online' && hargaOnline > 0 ? hargaOnline : hargaJual;
            el.textContent = rupiah(harga);
        });
        renderCart();
    }
    updateOrderType('makan_di_tempat');

    function filterKategori(katClass, btn) {
        document.querySelectorAll('.pos-filter-kat').forEach(b => {
            const aktif = b === btn;
            b.classList.toggle('pos-btn-primary', aktif);
            b.classList.toggle('pos-btn-secondary', !aktif);
            b.setAttribute('aria-pressed', String(aktif));
        });

        document.querySelectorAll('[id="posProductGrid"] > *').forEach(card => {
            const tampil = katClass === 'all' || card.classList.contains(katClass);
            card.style.display = tampil ? '' : 'none';
        });
    }

    function filterSearch(keyword) {
        const query = keyword.toLowerCase().trim();
        document.querySelectorAll('[id="posProductGrid"] > *').forEach(card => {
            if (!card.dataset.nama) return;
            const cocok = card.dataset.nama.toLowerCase().includes(query);
            card.style.display = cocok ? '' : 'none';
        });
    }

    function addToCart(produkId, nama, hargaJual, hargaOnline, sisaPorsi, isHabis) {
        if (isHabis) {
            toastPesan('warning', 'Stok habis', nama + ' sudah habis, tidak bisa ditambahkan.');
            return;
        }
        const existing = cart.find(item => item.produk_id === produkId);
        if (existing) {
            // Batasi pada sisa porsi: kasir tidak boleh menjual lebih dari stok.
            if (sisaPorsi > 0 && existing.jumlah + 1 > sisaPorsi) {
                toastPesan('warning', 'Stok terbatas', 'Hanya tersisa ' + sisaPorsi + ' porsi ' + nama + '.');
                return;
            }
            existing.jumlah += 1;
        } else {
            cart.push({
                produk_id: produkId, nama: nama,
                harga_jual: hargaJual, harga_online: hargaOnline,
                jumlah: 1, catatan: '', opsi_ids: [], tanpa_bahan_ids: [],
                opsi_tambah: 0, opsi_label: [], tanpa_label: [], sisa_porsi: sisaPorsi
            });
        }
        renderCart();
    }

    // --- Modal varian/tambahan (parity dengan Android) ---
    // (opsiCtx sudah dideklarasikan di puncak script — lihat alasan TDZ di sana.)

    function pilihProduk(id, nama, hj, ho, sisa, habis) {
        if (habis) {
            toastPesan('warning', 'Stok habis', nama + ' sudah habis, tidak bisa ditambahkan.');
            return;
        }
        const m = PRODUK_OPSI[id];
        if (!m) return addToCart(id, nama, hj, ho, sisa, habis);
        opsiCtx = {produkId: id, nama, hj, ho, sisa, editIdx: null, qty: 1, catatan: ''};
        renderOpsiModal(m, null);
        document.getElementById('opsiModalSubmitLabel').textContent = 'Tambah ke Keranjang';
        openModal('modalProdukOpsi');
    }

    function editItemOpsi(idx) {
        const item = cart[idx];
        if (!item) return;
        const m = PRODUK_OPSI[item.produk_id];
        if (!m) return editItemCatatan(idx);
        const dipakaiLain = cart.filter((it, i) => i !== idx && it.produk_id === item.produk_id)
            .reduce((s, it) => s + it.jumlah, 0);
        opsiCtx = {
            produkId: item.produk_id, nama: item.nama,
            hj: item.harga_jual, ho: item.harga_online,
            sisa: item.sisa_porsi ? Math.max(0, item.sisa_porsi - dipakaiLain) : 0,
            editIdx: idx, qty: item.jumlah, catatan: item.catatan || '',
        };
        renderOpsiModal(m, item);
        document.getElementById('opsiModalSubmitLabel').textContent = 'Simpan Perubahan';
        openModal('modalProdukOpsi');
    }

    function renderOpsiModal(m, selected) {
        const selOpsi = new Set(selected?.opsi_ids || []);
        const selTanpa = new Set(selected?.tanpa_bahan_ids || []);
        document.getElementById('opsiModalNama').textContent = opsiCtx.nama;
        document.getElementById('opsiModalQty').textContent = opsiCtx.qty;
        document.getElementById('opsiModalCatatan').value = opsiCtx.catatan;
        let html = '';
        for (const g of m.grup) {
            const hint = g.tipe === 'pilih_satu' ? (g.wajib ? 'wajib dipilih' : 'pilih salah satu') : 'boleh lebih dari satu';
            html += '<div><p class="pos-label !mb-1">' + escapeHtml(g.nama)
                 + ' <span class="text-[var(--fg-subtle)] font-normal">(' + hint + ')</span></p>';
            for (const o of g.opsi) {
                const tipe = g.tipe === 'pilih_satu' ? 'radio' : 'checkbox';
                const ck = selOpsi.has(o.id) ? 'checked' : '';
                const extra = o.tambah ? ' <span class="text-[var(--primary)] font-bold">+' + rupiah(o.tambah) + '</span>' : '';
                html += '<label class="flex items-center gap-2 py-1 text-[0.85rem] cursor-pointer">'
                     + '<input type="' + tipe + '" name="opsiG' + g.id + '" value="' + o.id + '" data-tambah="' + o.tambah + '" ' + ck
                     + ' onchange="hitungOpsiPreview()"><span>' + escapeHtml(o.nama) + '</span>' + extra + '</label>';
            }
            html += '</div>';
        }
        if (m.tanpa.length) {
            html += '<div><p class="pos-label !mb-1">Tanpa <span class="text-[var(--fg-subtle)] font-normal">(stok tidak dipotong bahan ini)</span></p>';
            for (const t of m.tanpa) {
                const ck = selTanpa.has(t.bahan_id) ? 'checked' : '';
                html += '<label class="flex items-center gap-2 py-1 text-[0.85rem] cursor-pointer">'
                     + '<input type="checkbox" name="opsiTanpa" value="' + t.bahan_id + '" data-nama="' + escapeHtml(t.nama) + '" ' + ck + '>'
                     + '<span>' + escapeHtml(t.nama) + '</span></label>';
            }
            html += '</div>';
        }
        document.getElementById('opsiModalBody').innerHTML = html;
        hitungOpsiPreview();
    }

    function ubahOpsiQty(d) {
        if (!opsiCtx) return;
        opsiCtx.qty = Math.max(1, opsiCtx.qty + d);
        document.getElementById('opsiModalQty').textContent = opsiCtx.qty;
        hitungOpsiPreview();
    }

    function bacaOpsiModal() {
        const inputs = [...document.querySelectorAll('#opsiModalBody input[name^="opsiG"]:checked')];
        return {
            opsiIds: inputs.map(i => Number(i.value)),
            extras: inputs.reduce((s, i) => s + Number(i.dataset.tambah || 0), 0),
            labels: inputs.map(i => i.closest('label').querySelector('span').textContent.trim()),
            tanpa: [...document.querySelectorAll('#opsiModalBody input[name="opsiTanpa"]:checked')].map(i => Number(i.value)),
            tanpaLabels: [...document.querySelectorAll('#opsiModalBody input[name="opsiTanpa"]:checked')].map(i => i.dataset.nama),
        };
    }

    function hitungOpsiPreview() {
        if (!opsiCtx) return;
        const b = bacaOpsiModal();
        const harga = (currentOrderType === 'online' && opsiCtx.ho) ? opsiCtx.ho : opsiCtx.hj;
        document.getElementById('opsiModalExtra').textContent = '+' + rupiah(b.extras);
        document.getElementById('opsiModalSubtotal').textContent = rupiah((harga + b.extras) * opsiCtx.qty);
    }

    function terapkanOpsi() {
        if (!opsiCtx) return closeModal('modalProdukOpsi');
        const m = PRODUK_OPSI[opsiCtx.produkId];
        const b = bacaOpsiModal();
        for (const g of m.grup) {
            if (g.wajib && !g.opsi.some(o => b.opsiIds.includes(o.id))) {
                toastPesan('warning', 'Pilih dulu', '"' + g.nama + '" wajib dipilih.');
                return;
            }
        }
        const catatan = document.getElementById('opsiModalCatatan').value.trim();
        const row = {
            produk_id: opsiCtx.produkId, nama: opsiCtx.nama,
            harga_jual: opsiCtx.hj, harga_online: opsiCtx.ho,
            jumlah: opsiCtx.qty, catatan,
            opsi_ids: b.opsiIds, tanpa_bahan_ids: b.tanpa,
            opsi_tambah: b.extras, opsi_label: b.labels, tanpa_label: b.tanpaLabels,
            sisa_porsi: opsiCtx.sisa || 0,
        };
        if (opsiCtx.editIdx !== null) {
            cart[opsiCtx.editIdx] = row;
        } else {
            if (row.sisa_porsi > 0) {
                const dipakai = cart.filter(it => it.produk_id === row.produk_id).reduce((s, it) => s + it.jumlah, 0);
                if (dipakai + row.jumlah > row.sisa_porsi) {
                    toastPesan('warning', 'Stok terbatas', 'Porsi ' + row.nama + ' tinggal ' + (row.sisa_porsi - dipakai) + '.');
                    return;
                }
            }
            const key = ids => JSON.stringify([...ids].sort((x, y) => x - y));
            const kembar = cart.find(it => it.produk_id === row.produk_id
                && key(it.opsi_ids || []) === key(row.opsi_ids)
                && key(it.tanpa_bahan_ids || []) === key(row.tanpa_bahan_ids));
            if (kembar) {
                kembar.jumlah += row.jumlah;
                if (catatan) kembar.catatan = catatan;
            } else {
                cart.push(row);
            }
        }
        closeModal('modalProdukOpsi');
        renderCart();
        opsiCtx = null;
    }

    function changeQty(index, delta) {
        if (!cart[index]) return;
        cart[index].jumlah += delta;
        if (cart[index].jumlah <= 0) cart.splice(index, 1);
        renderCart();
    }

    function removeItem(index) {
        cart.splice(index, 1);
        renderCart();
    }

    function clearCart() {
        cart = [];
        document.getElementById('posDiskonInput').value = 0;
        document.getElementById('posUangDiterima').value = '';
        const potEl = document.getElementById('posPotonganPlatform');
        if (potEl) potEl.value = 0;
        // Keranjang kosong = transaksi baru, jadi kuncinya juga baru. Kunci
        // lama hanya boleh dipakai ulang untuk mengulang kiriman yang gagal.
        kunciTransaksi = kunciTransaksiBaru();
        switchMobileTab('menu');
        renderCart();
    }

    function rupiah(n) {
        if (window.formatRupiah) return window.formatRupiah(n);
        return 'Rp ' + Number(n || 0).toLocaleString('id-ID');
    }

    function hargaItem(item) {
        return (currentOrderType === 'online' && item.harga_online) ? item.harga_online : item.harga_jual;
    }

    function escapeHtml(str) {
        if (window.escapeHtml) return window.escapeHtml(str);
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    let editingCartIndex = null;

    function editItemCatatan(idx) {
        editingCartIndex = idx;
        const item = cart[idx];
        if (!item) return;
        document.getElementById('labelModalItemNama').textContent = 'Catatan untuk: ' + item.nama;
        const inp = document.getElementById('inputModalItemCatatan');
        inp.value = item.catatan || '';
        openModal('modalItemCatatan');
        setTimeout(() => {
            inp.focus();
            inp.select();
        }, 100);
    }

    function simpanItemCatatan() {
        if (editingCartIndex !== null && cart[editingCartIndex]) {
            cart[editingCartIndex].catatan = document.getElementById('inputModalItemCatatan').value.trim();
            renderCart();
        }
        closeModal('modalItemCatatan');
    }

    function renderCart() {
        const listEl = document.getElementById('posCartItemsList');
        const kosong = cart.length === 0;

        const totalQty = cart.reduce((acc, i) => acc + (i.jumlah || 1), 0);
        const badgeCount = document.getElementById('badgeMobileCartCount');
        const floatingCount = document.getElementById('floatingCartCount');
        const floatingBar = document.getElementById('posMobileBottomBar');

        if (badgeCount) {
            badgeCount.textContent = totalQty;
            badgeCount.classList.toggle('hidden', totalQty === 0);
        }
        if (floatingCount) floatingCount.textContent = totalQty;

        if (totalQty > 0 && activeMobileTab === 'menu' && floatingBar) {
            floatingBar.classList.remove('translate-y-28', 'opacity-0', 'pointer-events-none');
            floatingBar.classList.add('translate-y-0', 'opacity-100', 'pointer-events-auto');
        } else if (floatingBar) {
            floatingBar.classList.add('translate-y-28', 'opacity-0', 'pointer-events-none');
            floatingBar.classList.remove('translate-y-0', 'opacity-100', 'pointer-events-auto');
        }

        if (kosong) {
            listEl.innerHTML = `
                <div class="py-8 text-center">
                    <div class="pos-empty-icon"><i class="fa-solid fa-basket-shopping" aria-hidden="true"></i></div>
                    <p class="pos-empty-title">Keranjang masih kosong</p>
                    <p class="pos-empty-hint">Ketuk kartu menu untuk menambahkan pesanan.</p>
                </div>`;
        } else {
            listEl.innerHTML = cart.map((item, idx) => {
                // Gunakan harga yang sesuai dengan jenis pesanan yang dipilih
                const harga = (currentOrderType === 'online' && item.harga_online)
                    ? item.harga_online : item.harga_jual;
                const unit = harga + (item.opsi_tambah || 0);
                const subtotal = unit * item.jumlah;
                const varianBits = [];
                if (item.opsi_label?.length) varianBits.push(item.opsi_label.join(', '));
                if (item.tanpa_label?.length) varianBits.push('tanpa ' + item.tanpa_label.join(', '));
                const varianHtml = varianBits.length
                    ? `<p class="truncate text-[0.7rem] text-[var(--fg-subtle)]" title="${escapeHtml(varianBits.join(' \u00b7 '))}">
                           <i class="fa-solid fa-sliders mr-1" aria-hidden="true"></i>${escapeHtml(varianBits.join(' \u00b7 '))}
                       </p>`
                    : '';
                const catatanHtml = item.catatan
                    ? `<span class="pos-badge pos-badge-caution max-w-full truncate text-[0.68rem]"><i class="fa-solid fa-pencil mr-1" aria-hidden="true"></i>${escapeHtml(item.catatan)}</span>`
                    : `<span class="text-[0.68rem] text-[var(--fg-muted)]"><i class="fa-regular fa-comment-dots mr-1" aria-hidden="true"></i>+ Catatan khusus</span>`;

                return `
                <div class="pos-pos-cart-item flex-col items-start gap-1">
                    <div class="flex items-center justify-between w-full">
                        <div class="min-w-0 flex-1">
                            ${PRODUK_OPSI[item.produk_id] ? `<button type="button" class="block w-full text-left" onclick="editItemOpsi(${idx})" aria-label="Ubah varian ${escapeHtml(item.nama)}">
                                <p class="truncate text-[0.88rem] font-bold text-[var(--fg)] underline decoration-dotted decoration-[var(--fg-subtle)] underline-offset-2">${escapeHtml(item.nama)}
                                    <i class="fa-solid fa-sliders text-[0.65rem] text-[var(--fg-subtle)] ml-1" aria-hidden="true"></i></p></button>` : `<p class="truncate text-[0.88rem] font-bold text-[var(--fg)]">${escapeHtml(item.nama)}</p>`}
                            ${varianHtml}
                            <p class="text-[0.74rem] text-[var(--fg-subtle)]">
                                ${rupiah(unit)} &times; ${item.jumlah} =
                                <strong class="text-[var(--primary)] font-extrabold">${rupiah(subtotal)}</strong>
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-1.5">
                            <button type="button" class="pos-btn pos-btn-secondary !w-8 !h-8 !p-0 grid place-items-center rounded-lg text-base font-bold active:scale-95"
                                    onclick="changeQty(${idx}, -1)"
                                    aria-label="Kurangi jumlah ${escapeHtml(item.nama)}">&minus;</button>
                            <span class="num w-6 text-center text-sm font-extrabold text-[var(--fg)]">${item.jumlah}</span>
                            <button type="button" class="pos-btn pos-btn-secondary !w-8 !h-8 !p-0 grid place-items-center rounded-lg text-base font-bold active:scale-95"
                                    onclick="changeQty(${idx}, 1)"
                                    aria-label="Tambah jumlah ${escapeHtml(item.nama)}">+</button>
                            <button type="button" class="pos-btn pos-btn-danger !w-8 !h-8 !p-0 grid place-items-center rounded-lg text-xs ml-1 active:scale-95"
                                    onclick="removeItem(${idx})"
                                    aria-label="Hapus ${escapeHtml(item.nama)} dari keranjang">
                                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                    <div class="flex items-center justify-between w-full pt-1 border-t border-[var(--pos-border-subtle)]">
                        <button type="button" class="flex items-center gap-1 text-[var(--fg-muted)] hover:text-[var(--primary)] transition-colors text-left"
                                onclick="editItemCatatan(${idx})" aria-label="Atur catatan ${escapeHtml(item.nama)}">
                            ${catatanHtml}
                        </button>
                    </div>
                </div>`;
            }).join('');
        }

        recalcTotals();
    }

    function recalcTotals() {
        const subtotal = cart.reduce((t, i) => {
            const harga = (currentOrderType === 'online' && i.harga_online)
                ? i.harga_online : i.harga_jual;
            return t + (harga + (i.opsi_tambah || 0)) * i.jumlah;
        }, 0);
        const diskon = window.parseNominal(document.getElementById('posDiskonInput').value) || 0;
        const total = Math.max(0, subtotal - diskon);

        document.getElementById('labelPosSubtotal').textContent = rupiah(subtotal);
        document.getElementById('labelPosTotal').textContent = rupiah(total);

        const floatTotal = document.getElementById('floatingCartTotal');
        if (floatTotal) floatTotal.textContent = rupiah(total);

        periksaAturanDiskon(subtotal, diskon);

        const sel = document.getElementById('posMetodeBayarSelect');
        const isTunai = (sel.options[sel.selectedIndex]?.getAttribute('data-jenis') || 'tunai') === 'tunai';
        const btnBayar = document.getElementById('btnPosBayar');
        const kembalianEl = document.getElementById('labelPosKembalian');
        const uangEl = document.getElementById('posUangDiterima');

        if (cart.length === 0) {
            btnBayar.disabled = true;
            kembalianEl.value = 'Rp 0';
            return;
        }

        if (isTunai) {
            const uang = window.parseNominal(uangEl.value) || 0;
            const kembalian = uang - total;
            kembalianEl.value = rupiah(kembalian);
            kembalianEl.classList.toggle('text-[var(--negative-700)]', kembalian < 0);
            btnBayar.disabled = uang < total;
            if (kembalian < 0) {
                btnBayar.title = 'Uang yang diterima masih kurang dari total tagihan.';
            } else {
                btnBayar.removeAttribute('title');
            }
        } else {
            uangEl.value = total;
            kembalianEl.value = 'Rp 0';
            kembalianEl.classList.remove('text-[var(--negative-700)]');
            btnBayar.disabled = false;
            btnBayar.removeAttribute('title');
        }
    }

    /**
     * Peringatan diskon di layar. Penegakannya tetap di server (App\Support\Diskon)
     * — ini supaya kasir tahu batasnya SEBELUM menekan Bayar, bukan setelah
     * pembayaran ditolak.
     */
    function periksaAturanDiskon(subtotal, diskon) {
        const info = document.getElementById('posDiskonInfo');
        const wrapAlasan = document.getElementById('posDiskonAlasanWrap');
        if (!info) return;

        // Baca batas & ambang dari atribut data (menghindari masalah template literal
        // yang tidak diproses Blade di dalam JS).
        const batas = parseFloat(info.dataset.batas) || 0;
        const ambang = parseFloat(info.dataset.ambang) || 0;

        const persen = subtotal > 0 ? (diskon / subtotal) * 100 : 0;
        let tone = 'netral';
        let teks = `Batas ${batas}% · alasan wajib mulai ${ambang}%`;

        if (diskon > subtotal && subtotal > 0) {
            teks = 'Diskon tidak boleh lebih besar dari total belanja';
            tone = 'negative';
            wrapAlasan.classList.remove('hidden');
        } else if (diskon > 0 && persen > batas) {
            wrapAlasan.classList.remove('hidden');
            teks = `Diskon ${formatPersen(persen)}% melewati batas ${batas}% — hanya owner`;
            tone = 'negative';
        } else if (diskon > 0 && persen >= ambang) {
            wrapAlasan.classList.remove('hidden');
            teks = `Diskon ${formatPersen(persen)}% — alasan wajib ditulis`;
            tone = 'caution';
        } else {
            wrapAlasan.classList.add('hidden');
            tone = diskon > 0 ? 'netral' : 'netral';
        }

        info.textContent = teks;
        info.dataset.tone = tone;
        info.style.color = tone === 'negative'
            ? 'var(--negative-600)'
            : (diskon > 0 ? 'var(--fg)' : 'var(--fg-muted)');
        info.style.fontWeight = diskon > 0 ? '700' : '600';
    }

    function formatPersen(n) {
        return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(n);
    }

    function onMetodeBayarChange() {
        const sel = document.getElementById('posMetodeBayarSelect');
        const isTunai = (sel.options[sel.selectedIndex]?.getAttribute('data-jenis') || 'tunai') === 'tunai';
        document.getElementById('posCashSection').hidden = !isTunai;
        recalcTotals();
    }

    function setCashTender(val) {
        const subtotal = cart.reduce((t, i) => {
            const harga = (currentOrderType === 'online' && i.harga_online)
                ? i.harga_online : i.harga_jual;
            return t + (harga + (i.opsi_tambah || 0)) * i.jumlah;
        }, 0);
        const diskon = window.parseNominal(document.getElementById('posDiskonInput').value) || 0;
        const total = Math.max(0, subtotal - diskon);

        if (val === 'pas') {
            document.getElementById('posUangDiterima').value = total;
        } else {
            // Uang cepet tidak boleh lebih kecil dari total — kalau iya, kasir
            // akan mengira tombol itu tidak bekerja.
            document.getElementById('posUangDiterima').value = Math.max(total, val);
        }
        recalcTotals();
    }

    async function submitPosOrder(e) {
        e.preventDefault();
        if (cart.length === 0) return;

        const btn = document.getElementById('btnPosBayar');
        const labelAsli = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> Memproses&hellip;';

        const payload = {
            _token: document.querySelector('#posCheckoutForm input[name="_token"]').value,
            outlet_id: document.querySelector('#posCheckoutForm input[name="outlet_id"]').value,
            shift_id: document.querySelector('#posCheckoutForm input[name="shift_id"]').value,
            kunci_unik: kunciTransaksi,
            jenis_pesanan: currentOrderType,
            platform_online: (document.getElementById('posPlatformOnline')?.value || '').trim() || null,
            potongan_platform: window.parseNominal(document.getElementById('posPotonganPlatform')?.value) || 0,
            member_id: (document.getElementById('posMemberSelect')?.value || '') || null,
            promo_kode: (document.getElementById('posPromoKode')?.value || '').trim().toUpperCase() || null,
            nama_pelanggan: document.getElementById('posNamaPelanggan').value,
            no_telepon_pelanggan: (document.getElementById('posTeleponPelanggan') || {}).value || null,
            catatan: document.getElementById('posCatatanPesanan').value,
            metode_bayar_id: document.getElementById('posMetodeBayarSelect').value,
            uang_diterima: window.parseNominal(document.getElementById('posUangDiterima').value) || 0,
            diskon: window.parseNominal(document.getElementById('posDiskonInput').value) || 0,
            diskon_alasan: (document.getElementById('posDiskonAlasan')?.value || '').trim() || null,
            items: cart.map(i => ({
                produk_id: i.produk_id, jumlah: i.jumlah, catatan: i.catatan,
                opsi_ids: i.opsi_ids, tanpa_bahan_ids: i.tanpa_bahan_ids
            }))
        };

        try {
            const res = await fetch("{{ route('web.pos.bayar') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': payload._token
                },
                body: JSON.stringify(payload)
            });

            const data = await res.json().catch(() => ({}));

            if (res.ok && data.sukses) {
                // Transaksi sudah sah tersimpan — kunci berikutnya harus baru.
                kunciTransaksi = kunciTransaksiBaru();
                document.getElementById('modalSuksesNoStruk').textContent = '#' + data.no_struk;
                document.getElementById('modalSuksesTotal').textContent = rupiah(data.total);
                document.getElementById('modalSuksesKembalian').textContent = rupiah(data.kembalian);
                document.getElementById('modalBtnDetailStruk').href = data.redirect;
                openModal('modalStrukSukses');
            } else {
                // alert() memblokir seluruh layar dan tidak punya tombol Tutup.
                toastPesan('error', 'Pembayaran gagal', data.pesan || data.message || 'Terjadi kesalahan sistem. Transaksi belum tersimpan.');
                btn.disabled = false;
            }
        } catch (err) {
            toastPesan('error', 'Koneksi terputus', err.message + '. Transaksi belum tersimpan.');
            btn.disabled = false;
        } finally {
            btn.innerHTML = labelAsli;
            recalcTotals();
        }
    }

    // Shortboard kasir: "/" ke pencarian, Escape mengosongkan pencarian.
    document.addEventListener('keydown', (e) => {
        const cari = document.getElementById('posSearchInput');
        if (e.key === '/' && document.activeElement !== cari) {
            e.preventDefault();
            cari.focus();
        }
        if (e.key === 'Escape' && document.activeElement === cari && cari.value) {
            cari.value = '';
            filterSearch('');
        }
    });

    document.getElementById('posMemberSelect')?.addEventListener('change', function () {
        const opt = this.options[this.selectedIndex];
        if (opt && opt.value) {
            document.getElementById('posNamaPelanggan').value = opt.getAttribute('data-nama') || '';
            document.getElementById('posTeleponPelanggan').value = opt.getAttribute('data-telp') || '';
        }
    });

    onMetodeBayarChange();
    renderCart();
</script>
@endif

@endsection