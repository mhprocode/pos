@extends('layouts.admin')

@section('title', 'Dashboard')
@section('page_title', 'Dashboard')

@section('content')

<x-pos.page
    title="Dashboard"
    :subtitle="'Ringkasan ' . \App\Support\Angka::tanggalPanjang($todayBusinessDate) . ' — siklus harian bisnis dihitung dari pukul 04:00, jadi penjualan jam 00:30–03:59 masih masuk ke hari sebelumnya.'"
    icon="fa-solid fa-gauge-high">
    <x-slot:actions>
        <a href="{{ route('web.pos.index') }}" class="pos-btn pos-btn-primary">
            <i class="fa-solid fa-cash-register" aria-hidden="true"></i> Buka Kasir
        </a>
        <a href="{{ route('web.laporan.index') }}" class="pos-btn pos-btn-secondary">
            <i class="fa-solid fa-chart-column" aria-hidden="true"></i> Laporan Lengkap
        </a>
    </x-slot:actions>
</x-pos.page>

{{--
    Urutan kartu sengaja: omset -> laba -> biaya -> selectors.
    Satu-satunya pertanyaan owner setiap pagi adalah "berapa yang masuk,
    berapa yang tersisa". Biaya operasional ditampilkan sebagai pengurang
    yang terlihat, bukan disembunyikan di laporan terpisah.
--}}
<div class="pos-kpis">
    <x-pos.kpi label="Omset Hari Ini" icon="fa-solid fa-coins" tone="positive"
               :value="\App\Support\Angka::rupiah($totalOmsetToday)"
               :hint="$totalOmsetYesterday > 0
                    ? (\App\Support\Angka::angkaTanda($growthOmset, 1) . '% vs kemarin')
                    : 'Tidak ada pembanding kemarin'" />

    <x-pos.kpi label="Transaksi" icon="fa-solid fa-file-invoice-dollar" tone="info"
               :value="\App\Support\Angka::angka($totalTrxToday)"
               hint="Rata-rata {{ \App\Support\Angka::rupiah($avgTrxToday) }}" />

    <x-pos.kpi label="Laba Kotor" icon="fa-solid fa-sack-dollar"
               :tone="$labaKotorToday >= 0 ? 'positive' : 'negative'"
               :value="\App\Support\Angka::rupiahTanda($labaKotorToday)"
               hint="Omset dikurangi HPP" />

    <x-pos.kpi label="Biaya Operasional" icon="fa-solid fa-receipt" tone="caution"
               :value="\App\Support\Angka::rupiah($biayaToday)"
               hint="Biaya hari ini" />

    <x-pos.kpi label="Laba Bersih" icon="fa-solid fa-scale-balanced"
               :tone="$labaBersihToday >= 0 ? 'positive' : 'negative'"
               :value="\App\Support\Angka::rupiahTanda($labaBersihToday)"
               hint="Laba kotor dikurangi biaya" />

    <x-pos.kpi label="Karyawan Hadir" icon="fa-solid fa-user-check"
               :tone="$totalHadirToday >= $totalTerjadwalToday && $totalTerjadwalToday > 0 ? 'positive' : 'caution'"
               :value="$totalHadirToday . ' / ' . $totalTerjadwalToday"
               hint="Hadir dibanding terjadwal" />
</div>

<div class="grid gap-4 lg:grid-cols-3">
    {{-- ================= TREN OMZET 7 HARI ================= --}}
    <section class="pos-card lg:col-span-2">
        <div class="pos-card-head">
            <div>
                <h2 class="pos-card-title">Tren Omset 7 Hari Terakhir</h2>
                <p class="pos-card-sub">Penjualan lunas per hari bisnis</p>
            </div>
        </div>
        <div class="pos-card-body">
            @php $puncak = max(1, (float) $chartDataRaw->max('total_omset')); @endphp
            @forelse($chartDataRaw as $hari)
                @php
                    $tinggi = max(2, (int) round(((float) $hari->total_omset / $puncak) * 100));
                    $isHariIni = $hari->tanggal === $todayBusinessDate;
                @endphp
                <div class="mb-2">
                    <div class="mb-1 flex items-baseline justify-between text-xs">
                        <span class="font-semibold text-[var(--fg-muted)]">
                            {{ \App\Support\Angka::tanggal($hari->tanggal) }}
                            @if($isHariIni)
                                <span class="pos-badge pos-badge-primary ml-1">Hari ini</span>
                            @endif
                        </span>
                        <span class="font-bold num text-[var(--fg)]">
                            {{ \App\Support\Angka::rupiah($hari->total_omset) }}
                            <span class="font-medium text-[var(--fg-subtle)]">· {{ \App\Support\Angka::angka($hari->total_trx) }} trx</span>
                        </span>
                    </div>
                    <div class="h-2 w-full overflow-hidden rounded-full bg-[var(--pos-muted)]" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $tinggi }}" aria-label="Omset {{ \App\Support\Angka::tanggal($hari->tanggal) }}">
                        <div class="h-full rounded-full {{ $isHariIni ? 'bg-[var(--primary)]' : 'bg-[var(--border-strong)]' }}"
                             style="width: {{ $tinggi }}%"></div>
                    </div>
                </div>
            @empty
                <div class="pos-empty">
                    <div class="pos-empty-icon"><i class="fa-solid fa-chart-simple" aria-hidden="true"></i></div>
                    <p class="pos-empty-title">Belum ada penjualan</p>
                    <p class="pos-empty-hint">Tren muncul setelah ada struk lunas.</p>
                </div>
            @endforelse
        </div>
    </section>

    {{-- ================= METODE PEMBAYARAN ================= --}}
    <section class="pos-card">
        <div class="pos-card-head">
            <div>
                <h2 class="pos-card-title">Metode Pembayaran</h2>
                <p class="pos-card-sub">Komposisi hari ini</p>
            </div>
        </div>
        <div class="pos-card-body">
            @php $totalMetode = max(1, (float) $omsetPerMetode->sum('total')); @endphp
            <div class="pos-summary">
                @forelse($omsetPerMetode as $m)
                    @php $pct = ((float) $m->total / $totalMetode) * 100; @endphp
                    <div class="pos-summary-row">
                        <span class="pos-summary-label">{{ $m->metode_bayar ?: 'Non-Tunai' }}</span>
                        <span class="pos-summary-value">
                            {{ \App\Support\Angka::rupiah($m->total) }}
                            <span class="text-xs font-semibold text-[var(--fg-subtle)]">({{ \App\Support\Angka::angka($pct, 0) }}%)</span>
                        </span>
                    </div>
                @empty
                    <p class="text-sm text-[var(--fg-subtle)]">Belum ada pembayaran tercatat.</p>
                @endforelse
            </div>

            <div class="pos-divider"></div>
            <div class="pos-summary">
                <div class="pos-summary-row">
                    <span class="pos-summary-label"><i class="fa-solid fa-money-bill-wave mr-1" aria-hidden="true"></i> Tunai</span>
                    <span class="pos-summary-value">{{ \App\Support\Angka::rupiah($totalTunaiToday) }}</span>
                </div>
                <div class="pos-summary-row">
                    <span class="pos-summary-label"><i class="fa-solid fa-credit-card mr-1" aria-hidden="true"></i> Non-tunai</span>
                    <span class="pos-summary-value">{{ \App\Support\Angka::rupiah($totalNonTunaiToday) }}</span>
                </div>
            </div>
        </div>
    </section>
</div>

<div class="mt-4 grid gap-4 lg:grid-cols-3">
    {{-- ================= PERLU PERHATIAN ================= --}}
    <section class="pos-card">
        <div class="pos-card-head">
            <div>
                <h2 class="pos-card-title">Perlu Perhatian</h2>
                <p class="pos-card-sub">Hal yang butuh tindakan supervisor</p>
            </div>
        </div>
        <div class="pos-card-body space-y-4">
            @if($stokKritis->isNotEmpty())
                <div>
                    <div class="mb-2 flex items-center justify-between">
                        <span class="text-xs font-extrabold uppercase tracking-wider text-[var(--fg-subtle)]">Stok Menipis</span>
                        <a href="{{ route('web.bahan.index', ['status' => 'kurang']) }}"
                           class="text-xs font-bold text-[var(--primary)] hover:underline">
                            {{ $totalBahanMenipis }} bahan
                        </a>
                    </div>
                    @foreach($stokKritis as $s)
                        <div class="flex items-center justify-between border-b border-[var(--pos-border-subtle)] py-1.5 last:border-0">
                            <span class="truncate text-[13px] font-semibold text-[var(--fg)]">
                                {{-- Nama outlet ikut ditampilkan kalau sedang melihat
                                     lebih dari satu outlet. Tanpa ini, bahan yang sama
                                     di dua outlet tampil dua baris IDENTIK ("Sambosa0,00
                                     pcs" dua kali) dan kasir tidak bisa tahu yang
                                     mana outlet mana. --}}
                                @if(!$selectedOutletId)
                                    <span class="font-normal text-[var(--fg-subtle)]">{{ $s->outlet }} &middot; </span>
                                @endif
                                {{ $s->nama_bahan }}
                            </span>
                            <span class="pos-badge pos-badge-{{ $s->status_stok === 'habis' ? 'negative' : 'caution' }} ml-2 shrink-0">
                                {{ \App\Support\Angka::jumlah($s->jumlah_satuan_stok, $s->satuan_stok) }}
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif

            @if($kasSelisihList->isNotEmpty())
                <div>
                    <p class="mb-2 text-xs font-extrabold uppercase tracking-wider text-[var(--fg-subtle)]">Selisih Kas Laci</p>
                    @foreach($kasSelisihList as $ks)
                        <div class="flex items-center justify-between border-b border-[var(--pos-border-subtle)] py-1.5 last:border-0">
                            <span class="truncate text-[13px] font-semibold text-[var(--fg)]">
                                {{ \App\Support\Angka::tanggal($ks->tanggal) }} · {{ $ks->shift }}
                            </span>
                            <span class="pos-badge pos-badge-negative ml-2 shrink-0">
                                {{ \App\Support\Angka::rupiahTanda($ks->selisih) }}
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif

            @if($belumClockIn->isNotEmpty())
                <div>
                    <p class="mb-2 text-xs font-extrabold uppercase tracking-wider text-[var(--fg-subtle)]">Belum Clock-in</p>
                    @foreach($belumClockIn as $j)
                        <div class="flex items-center justify-between border-b border-[var(--pos-border-subtle)] py-1.5 last:border-0">
                            <span class="truncate text-[13px] font-semibold text-[var(--fg)]">
                                {{ $j->karyawan->nama ?? '-' }}
                                <span class="font-normal text-[var(--fg-subtle)]">· {{ $j->shift->nama ?? '' }}</span>
                            </span>
                            <span class="pos-badge pos-badge-caution ml-2 shrink-0">Terjadwal</span>
                        </div>
                    @endforeach
                </div>
            @endif

            @if($stokKritis->isEmpty() && $kasSelisihList->isEmpty() && $belumClockIn->isEmpty())
                <div class="pos-empty !py-6">
                    <div class="pos-empty-icon" style="background:var(--positive-50);color:var(--positive-700)">
                        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                    </div>
                    <p class="pos-empty-title">Semua beres</p>
                    <p class="pos-empty-hint">Tidak ada stok menipis, selisih kas, atau karyawan yang belum absen.</p>
                </div>
            @endif
        </div>
    </section>

    {{-- ================= PRODUK TERLARIS ================= --}}
    <section class="pos-card">
        <div class="pos-card-head">
            <div>
                <h2 class="pos-card-title">Produk Terlaris</h2>
                <p class="pos-card-sub">5 teratas bulan {{ \Illuminate\Support\Carbon::now()->locale('id')->translatedFormat('F Y') }}</p>
            </div>
        </div>
        <div class="pos-card-body">
            <div class="pos-summary">
                @forelse($topProducts as $p)
                    <div class="pos-summary-row">
                        <span class="pos-summary-label truncate">{{ $p->nama_produk }}</span>
                        <span class="pos-summary-value">
                            {{ \App\Support\Angka::angka($p->terjual) }}×
                            <span class="text-xs font-semibold text-[var(--fg-subtle)]">
                                {{ \App\Support\Angka::rupiah($p->total_omset) }}
                            </span>
                        </span>
                    </div>
                @empty
                    <p class="text-sm text-[var(--fg-subtle)]">Belum ada penjualan bulan ini.</p>
                @endforelse
            </div>
        </div>
    </section>

    {{-- ================= TRANSAKSI TERBARU ================= --}}
    <section class="pos-card">
        <div class="pos-card-head">
            <div>
                <h2 class="pos-card-title">Transaksi Terbaru</h2>
                <p class="pos-card-sub">6 struk terakhir</p>
            </div>
            <a href="{{ route('web.penjualan.index') }}" class="pos-btn pos-btn-ghost pos-btn-sm ml-auto">Lihat semua</a>
        </div>
        <div class="pos-card-body">
            <div class="pos-summary">
                @forelse($latestOrders as $o)
                    <div class="flex items-center justify-between gap-2 border-b border-[var(--pos-border-subtle)] py-2 last:border-0">
                        <div class="min-w-0">
                            <a href="{{ route('web.penjualan.show', $o->id) }}"
                               class="pos-cell-code truncate block hover:underline">{{ $o->no_struk }}</a>
                            <span class="pos-cell-sub">
                                {{ \App\Support\Angka::jam($o->waktu) }} ·
                                {{ $o->outlet->nama ?? '-' }}
                            </span>
                        </div>
                        <div class="shrink-0 text-right">
                            <span class="pos-cell-money block">{{ \App\Support\Angka::rupiah($o->total) }}</span>
                            <span class="pos-badge pos-badge-{{ \App\Support\Angka::nadaPesanan($o->status) }}">
                                {{ \App\Support\Angka::statusPesanan($o->status) }}
                            </span>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-[var(--fg-subtle)]">Belum ada transaksi.</p>
                @endforelse
            </div>
        </div>
    </section>
</div>

@endsection