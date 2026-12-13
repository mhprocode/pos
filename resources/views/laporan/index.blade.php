@extends('layouts.admin')

@section('title', 'Laporan & Analisis')
@section('page_title', 'Laporan')

@section('content')

<x-pos.page
    title="Laporan Keuangan & Kinerja Bisnis"
    subtitle="Analisis laba kotor, beban operasional, omzet periodik, dan audit kas laci shift konsolidasian."
    icon="fa-solid fa-chart-column">
    <x-slot:actions>
        <button type="button" class="pos-btn pos-btn-primary" onclick="window.print()">
            <i class="fa-solid fa-print" aria-hidden="true"></i> Cetak Laporan
        </button>
    </x-slot:actions>
</x-pos.page>

{{-- Toolbar Kontrol Filter Outlet & Ekspor Cepat 1-Klik --}}
<div class="pos-card mb-4 !p-3.5">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <!-- Filter Outlet -->
        <form action="{{ route('web.laporan.index') }}" method="GET" class="m-0 w-full lg:w-72">
            <label class="pos-label text-xs mb-1 font-bold text-[var(--fg)]" for="laporanOutletSelect">
                <i class="fa-solid fa-store mr-1 text-[var(--primary)]" aria-hidden="true"></i> Filter Outlet
            </label>
            <select name="outlet_id" id="laporanOutletSelect" class="pos-select text-xs w-full"
                    aria-label="Pilih Outlet Laporan" onchange="this.form.submit()">
                <option value="">Semua Outlet (Konsolidasian)</option>
                @foreach($outlets as $ot)
                    <option value="{{ $ot->id }}" @selected((string)$selectedOutletId === (string)$ot->id)>
                        {{ $ot->nama ?? $ot->nama_outlet }}
                    </option>
                @endforeach
            </select>
        </form>

        <!-- Tombol Unduh Cepat Langsung (1-Klik) -->
        <div class="w-full lg:w-auto">
            <span class="pos-label text-xs mb-1.5 font-bold text-[var(--fg)] block">
                <i class="fa-solid fa-cloud-arrow-down mr-1 text-[var(--primary)]" aria-hidden="true"></i> Unduh File Langsung (1-Klik)
            </span>
            <div class="flex flex-wrap items-center gap-1.5">
                <a href="{{ route('web.laporan.excel', ['type' => 'laba_rugi', 'outlet_id' => $selectedOutletId]) }}"
                   class="pos-btn pos-btn-secondary pos-btn-sm !py-1.5 font-bold" title="Unduh Excel Laba Rugi">
                    <i class="fa-solid fa-file-excel text-emerald-600" aria-hidden="true"></i>
                    <span>Excel Laba Rugi</span>
                </a>
                <a href="{{ route('web.laporan.export', ['type' => 'laba_rugi', 'outlet_id' => $selectedOutletId]) }}"
                   class="pos-btn pos-btn-secondary pos-btn-sm !py-1.5" title="Unduh CSV Laba Rugi">
                    <i class="fa-solid fa-file-csv text-blue-600" aria-hidden="true"></i>
                    <span>CSV Laba Rugi</span>
                </a>
                <a href="{{ route('web.laporan.export', ['type' => 'kas_shift', 'outlet_id' => $selectedOutletId]) }}"
                   class="pos-btn pos-btn-secondary pos-btn-sm !py-1.5" title="Unduh CSV Kas Shift">
                    <i class="fa-solid fa-file-csv text-amber-600" aria-hidden="true"></i>
                    <span>Kas Shift</span>
                </a>
                <a href="{{ route('web.laporan.export', ['type' => 'harian', 'outlet_id' => $selectedOutletId]) }}"
                   class="pos-btn pos-btn-secondary pos-btn-sm !py-1.5" title="Unduh CSV Omset Harian">
                    <i class="fa-solid fa-file-csv text-indigo-600" aria-hidden="true"></i>
                    <span>Harian</span>
                </a>
                <a href="{{ route('web.laporan.export', ['type' => 'omset', 'outlet_id' => $selectedOutletId]) }}"
                   class="pos-btn pos-btn-secondary pos-btn-sm !py-1.5" title="Unduh CSV Omset Bulanan">
                    <i class="fa-solid fa-file-csv text-purple-600" aria-hidden="true"></i>
                    <span>Bulanan</span>
                </a>
            </div>
        </div>
    </div>
</div>

@php
    $totalLabaKotor = (float) ($ringkasanFinansial['total_laba_kotor'] ?? 0);
    $totalLabaBersih = (float) ($ringkasanFinansial['total_laba_bersih'] ?? 0);
    $marginKotor = (float) ($ringkasanFinansial['margin_kotor_persen'] ?? 0);
    $marginBersih = (float) ($ringkasanFinansial['margin_bersih_persen'] ?? 0);
@endphp

<!-- Ringkasan Eksekutif Finansial (KPI Dashboard Keuangan) -->
<div class="pos-kpis mb-5">
    <x-pos.kpi label="Total Pendapatan Bersih"
                format="rupiah"
                :value="$ringkasanFinansial['total_pendapatan'] ?? 0"
                icon="fa-solid fa-arrow-trend-up"
                tone="positive"
                hint="Akumulasi periode terpilih" />

    <x-pos.kpi label="Total HPP (Bahan Baku)"
                format="rupiah"
                :value="$ringkasanFinansial['total_hpp'] ?? 0"
                icon="fa-solid fa-boxes-stacked"
                tone="caution"
                :hint="($kesehatanHpp['bahan_tanpa_harga'] ?? 0) > 0
                    ? 'Belum lengkap: ' . $kesehatanHpp['bahan_tanpa_harga'] . ' bahan masih Rp 0'
                    : 'Biaya bahan baku riil terpakai'" />

    <x-pos.kpi label="Laba Kotor (Gross)"
                format="tanda"
                :value="$totalLabaKotor"
                icon="fa-solid fa-scale-balanced"
                :tone="$totalLabaKotor >= 0 ? 'positive' : 'negative'"
                :hint="'Setelah potongan platform & HPP · Gross Margin: ' . $marginKotor . '%'" />

    <x-pos.kpi label="Biaya & Beban Gaji"
                format="rupiah"
                :value="($ringkasanFinansial['total_biaya'] ?? 0) + ($ringkasanFinansial['total_gaji'] ?? 0)"
                icon="fa-solid fa-receipt"
                tone="negative"
                :hint="'OpEx ' . \App\Support\Angka::rupiah($ringkasanFinansial['total_biaya'] ?? 0)
                    . ' · Gaji ' . \App\Support\Angka::rupiah($ringkasanFinansial['total_gaji'] ?? 0)" />

    <x-pos.kpi label="Laba Bersih (Net Profit)"
                format="tanda"
                :value="$totalLabaBersih"
                icon="fa-solid fa-sack-dollar"
                :tone="$totalLabaBersih >= 0 ? 'positive' : 'negative'"
                :hint="'Net Margin: ' . $marginBersih . '%'
                    . ($totalLabaBersih < 0 ? ' · bulan ini rugi, cek HPP di bawah' : '')" />
</div>

@if(($kesehatanHpp['bahan_tanpa_harga'] ?? 0) > 0 || ($kesehatanHpp['produk_hpp_bermasalah'] ?? collect())->isNotEmpty())
    <div class="pos-card mb-5 border-l-4 border-l-[var(--caution-600)] !p-4 bg-amber-50/40">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 pb-3 border-b border-[var(--pos-border-subtle)]">
            <div class="flex items-start gap-3">
                <span class="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 grid place-items-center shrink-0 text-base">
                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                </span>
                <div>
                    <h3 class="text-sm font-bold text-[var(--fg)] leading-tight">Perhatian: Akurasi Laba Memerlukan Kalibrasi HPP</h3>
                    <p class="text-xs text-[var(--fg-muted)] mt-0.5">
                        Terdapat bahan baku tanpa harga atau HPP produk yang melebihi harga jual, sehingga kalkulasi laba riil belum 100% akurat.
                    </p>
                </div>
            </div>
            <a href="{{ route('web.bahan.index') }}" class="pos-btn pos-btn-secondary pos-btn-sm shrink-0 justify-center">
                <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Perbaiki Data Bahan
            </a>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-3">
            @if(($kesehatanHpp['bahan_tanpa_harga'] ?? 0) > 0)
                <div class="p-3 bg-[var(--surface)] rounded-xl border border-[var(--pos-border)] flex items-start gap-3">
                    <div class="w-8 h-8 rounded-lg bg-rose-50 text-rose-600 grid place-items-center shrink-0 text-sm font-black">
                        {{ \App\Support\Angka::angka($kesehatanHpp['bahan_tanpa_harga']) }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-bold text-[var(--fg)]">Bahan Baku Masih Rp 0</p>
                        <p class="text-[11px] text-[var(--fg-subtle)] mt-0.5 leading-relaxed">
                            Bahan yang dipakai resep belum memiliki harga beli terakhir, sehingga HPP terhitung Rp 0.
                        </p>
                        <a href="{{ route('web.bahan.index') }}" class="inline-flex items-center gap-1 text-[11px] font-bold text-[var(--primary)] hover:underline mt-1.5">
                            <span>Isi harga beli bahan</span>
                            <i class="fa-solid fa-arrow-right text-[10px]" aria-hidden="true"></i>
                        </a>
                    </div>
                </div>
            @endif

            @if(($kesehatanHpp['produk_hpp_bermasalah'] ?? collect())->isNotEmpty())
                <div class="p-3 bg-[var(--surface)] rounded-xl border border-[var(--pos-border)] flex items-start gap-3">
                    <div class="w-8 h-8 rounded-lg bg-amber-50 text-amber-700 grid place-items-center shrink-0 text-sm font-black">
                        {{ \App\Support\Angka::angka($kesehatanHpp['produk_hpp_bermasalah']->count()) }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-bold text-[var(--fg)]">HPP Produk Melebihi Harga Jual</p>
                        <p class="text-[11px] text-[var(--fg-subtle)] mt-0.5 leading-relaxed">
                            Biasanya terjadi jika harga beli dimasukkan dalam satuan kemasan (dus/pack), bukan satuan porsi stok:
                        </p>
                        <div class="flex flex-col gap-1.5 mt-2">
                            @foreach($kesehatanHpp['produk_hpp_bermasalah']->take(3) as $ph)
                                <div class="flex flex-wrap items-center justify-between gap-1 p-2 bg-[var(--pos-muted)] rounded-lg text-xs">
                                    <span class="font-bold text-[var(--fg)]">{{ $ph->nama }}</span>
                                    <div class="flex items-center gap-1.5 font-bold">
                                        <span class="text-rose-600">HPP {{ \App\Support\Angka::rupiah($ph->hpp) }}</span>
                                        <span class="text-[var(--fg-subtle)] font-normal">&gt;</span>
                                        <span class="text-[var(--fg-muted)]">Jual {{ \App\Support\Angka::rupiah($ph->harga_jual) }}</span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endif

<!-- Laba Rugi Bulanan -->
<section class="pos-card mb-5">
    <div class="pos-card-head">
        <div>
            <h2 class="pos-card-title">Laporan Laba / Rugi Bulanan</h2>
            <p class="pos-card-sub">
                Pendapatan bersih, HPP riil, laba kotor, biaya operasional, beban gaji, dan laba bersih.
                Pembelian bahan <strong>tidak</strong> dihitung sebagai biaya — pembelian menambah persediaan, dan yang menjadi beban adalah bahan yang terpakai (tercermin di HPP).
            </p>
        </div>
    </div>

    <div class="pos-table-wrap">
        <div class="pos-table-scroll">
            <table class="pos-table display" style="width:100%">
                <thead>
                    <tr>
                        <th scope="col">Bulan</th>
                        <th scope="col" class="num" style="text-align: right;">Pendapatan Bersih</th>
                        <th scope="col" class="num" style="text-align: right;">Potongan Platform</th>
                        <th scope="col" class="num" style="text-align: right;">HPP (Bahan Terpakai)</th>
                        <th scope="col" class="num" style="text-align: right;">Laba Kotor</th>
                        <th scope="col" style="text-align: center;">Gross Margin %</th>
                        <th scope="col" class="num" style="text-align: right;">Biaya Ops</th>
                        <th scope="col" class="num" style="text-align: right;">Beban Gaji</th>
                        <th scope="col" class="num" style="text-align: right;">Laba Bersih</th>
                        <th scope="col" style="text-align: center;">Net Margin %</th>
                        <th scope="col" class="num" style="text-align: right;" title="Nilai pembelian bahan yang diterima bulan ini — menambah stok, bukan biaya">
                            Pembelian Stok
                        </th>
                        <th scope="col" class="num" style="text-align: right;" title="Nilai stok yang masih ada di akhir bulan">
                            Persediaan Akhir
                        </th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($labaRugi as $lr)
                        @php
                            $pendapatan = (float)$lr->pendapatan;
                            $potongan = (float)($lr->potongan_platform ?? 0);
                            $hpp = (float)$lr->hpp;
                            $labaKotor = $pendapatan - $potongan - $hpp;
                            $grossMargin = $pendapatan > 0 ? round(($labaKotor / $pendapatan) * 100, 1) : 0;
                            $laba = (float)$lr->laba_bersih;
                            $netMargin = $pendapatan > 0 ? round(($laba / $pendapatan) * 100, 1) : 0;
                        @endphp
                        <tr>
                            <td class="font-bold text-[var(--fg)]">
                                {{ \Carbon\Carbon::createFromFormat('Y-m', $lr->bulan)->translatedFormat('F Y') }}
                            </td>
                            <td style="text-align: right;">
                                <x-pos.money :nilai="$pendapatan" tone="positif" tebal />
                            </td>
                            <td style="text-align: right;">
                                @if($potongan > 0)
                                    <x-pos.money :nilai="-$potongan" tone="redup" />
                                @else
                                    <span class="pos-money is-redup">&mdash;</span>
                                @endif
                            </td>
                            <td style="text-align: right;">
                                <x-pos.money :nilai="-$hpp" tone="redup" />
                            </td>
                            <td style="text-align: right;">
                                <x-pos.money :nilai="$labaKotor" :tone="$labaKotor >= 0 ? 'netral' : 'negatif'" tebal />
                            </td>
                            <td style="text-align: center;">
                                <span class="pos-badge {{ $labaKotor >= 0 ? 'pos-badge-neutral' : 'pos-badge-negative' }}">{{ $grossMargin }}%</span>
                            </td>
                            <td style="text-align: right;">
                                <x-pos.money :nilai="-(float)$lr->biaya_operasional" tone="redup" />
                            </td>
                            <td style="text-align: right;">
                                <x-pos.money :nilai="-(float)$lr->gaji" tone="redup" />
                            </td>
                            <td style="text-align: right;" class="text-sm font-extrabold">
                                <x-pos.money :nilai="$laba" :tone="$laba >= 0 ? 'positif' : 'negatif'" tebal />
                            </td>
                            <td style="text-align: center;">
                                <span class="pos-badge {{ $laba >= 0 ? 'pos-badge-positive' : 'pos-badge-negative' }}">{{ $netMargin }}%</span>
                            </td>
                            <td style="text-align: right;">
                                @if((float) $lr->pembelian_barang > 0)
                                    <x-pos.money :nilai="(float) $lr->pembelian_barang" tone="netral" />
                                @else
                                    <span class="pos-money is-redup">&mdash;</span>
                                @endif
                            </td>
                            <td style="text-align: right;">
                                <x-pos.money :nilai="(float) $lr->persediaan_akhir" tone="netral" />
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="12" class="text-center text-[var(--fg-subtle)] py-8">
                                Belum ada rekapitulasi laba rugi bulanan
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>

<!-- Penyeimbang Persediaan Bahan -->
<section class="pos-card mb-5">
    <div class="pos-card-head flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="pos-card-title">Penyeimbang Persediaan Bahan</h2>
            <p class="pos-card-sub">
                Stok awal + pembelian &minus; persediaan akhir = pemakaian bahan.
                Angka pemakaian inilah yang seharusnya sejalan dengan HPP di tabel atas.
            </p>
        </div>
        <div class="pos-kpi w-full sm:w-auto min-w-0 sm:min-w-[210px]">
            <div class="pos-kpi-icon"><i class="fa-solid fa-warehouse" aria-hidden="true"></i></div>
            <div class="pos-kpi-body">
                <span class="pos-kpi-label">Nilai Persediaan Sekarang</span>
                <div class="pos-kpi-value text-base">{{ \App\Support\Angka::rupiah($nilaiPersediaanKini) }}</div>
                <div class="pos-kpi-hint">Harga beli terakhir &times; stok berjalan</div>
            </div>
        </div>
    </div>

    <div class="pos-table-wrap">
        <div class="pos-table-scroll">
            <table class="pos-table display" style="width:100%">
                <thead>
                    <tr>
                        <th scope="col">Bulan</th>
                        <th scope="col" class="num" style="text-align: right;">Stok Awal</th>
                        <th scope="col" class="num" style="text-align: right;">+ Pembelian</th>
                        <th scope="col" class="num" style="text-align: right;">&minus; Persediaan Akhir</th>
                        <th scope="col" class="num" style="text-align: right;">= Pemakaian Bahan</th>
                        <th scope="col" class="num" style="text-align: right;">HPP Tercatat</th>
                        <th scope="col" class="num" style="text-align: right;">Selisih</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse(array_reverse($barisPersediaan) as $bp)
                        @php
                            $hppBulan = (float) ($bp['hpp'] ?? 0);
                            $selisih = $bp['pemakaian'] === null ? null : $bp['pemakaian'] - $hppBulan;
                        @endphp
                        <tr>
                            <td class="font-bold text-[var(--fg)]">
                                {{ \Carbon\Carbon::createFromFormat('Y-m', $bp['bulan'])->translatedFormat('F Y') }}
                            </td>
                            <td style="text-align: right;">
                                @if($bp['awal'] === null)
                                    <span class="pos-money is-redup" title="Tidak ada data bulan sebelumnya pada rentang ini">&mdash;</span>
                                @else
                                    <x-pos.money :nilai="$bp['awal']" tone="redup" />
                                @endif
                            </td>
                            <td style="text-align: right;">
                                <x-pos.money :nilai="$bp['pembelian']" tone="netral" />
                            </td>
                            <td style="text-align: right;">
                                <x-pos.money :nilai="-$bp['akhir']" tone="redup" />
                            </td>
                            <td style="text-align: right;">
                                @if($bp['pemakaian'] === null)
                                    <span class="pos-money is-redup">&mdash;</span>
                                @else
                                    <x-pos.money :nilai="$bp['pemakaian']" tebal />
                                @endif
                            </td>
                            <td style="text-align: right;">
                                <x-pos.money :nilai="$hppBulan" tone="redup" />
                            </td>
                            <td style="text-align: right;">
                                @if($selisih === null)
                                    <span class="pos-money is-redup">&mdash;</span>
                                @else
                                    <x-pos.money :nilai="$selisih" :tone="abs($selisih) < 1000 ? 'redup' : ($selisih < 0 ? 'negatif' : 'positif')" />
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-[var(--fg-subtle)] py-8">
                                Belum ada pergerakan stok yang bisa direkonsiliasi
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>

<!-- Grid 2 Kolom: Omzet Bulanan & Per Shift -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-5">
    <section class="pos-card">
        <div class="pos-card-head">
            <div>
                <h2 class="pos-card-title">Rekapitulasi Omzet Bulanan</h2>
                <p class="pos-card-sub">Volume transaksi dan potongan diskon</p>
            </div>
        </div>

        <div class="pos-table-wrap">
            <div class="pos-table-scroll">
                <table class="pos-table display" style="width:100%">
                    <thead>
                        <tr>
                            <th scope="col">Bulan</th>
                            <th scope="col" style="text-align: center;">Transaksi</th>
                            <th scope="col" class="num" style="text-align: right;">Total Diskon</th>
                            <th scope="col" class="num" style="text-align: right;">Total Omzet</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($omsetBulanan as $ob)
                            <tr>
                                <td class="font-semibold text-[var(--fg)]">
                                    {{ \Carbon\Carbon::createFromFormat('Y-m', $ob->bulan)->translatedFormat('F Y') }}
                                </td>
                                <td style="text-align: center;" class="num font-semibold">
                                    {{ \App\Support\Angka::angka($ob->jumlah_transaksi) }}
                                </td>
                                <td style="text-align: right;" class="num text-rose-500 font-medium">
                                    Rp {{ \App\Support\Angka::angka($ob->diskon) }}
                                </td>
                                <td style="text-align: right;" class="num font-bold text-[var(--fg)]">
                                    Rp {{ \App\Support\Angka::angka($ob->omset) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-[var(--fg-subtle)] py-6">
                                    Belum ada data omzet bulanan
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <section class="pos-card">
        <div class="pos-card-head">
            <div>
                <h2 class="pos-card-title">Omzet Per Shift (7 Hari Terakhir)</h2>
                <p class="pos-card-sub">Perbandingan shift operasional outlet</p>
            </div>
        </div>

        <div class="pos-table-wrap">
            <div class="pos-table-scroll">
                <table class="pos-table display" style="width:100%">
                    <thead>
                        <tr>
                            <th scope="col">Tanggal</th>
                            <th scope="col">Shift</th>
                            <th scope="col" style="text-align: center;">Transaksi</th>
                            <th scope="col" class="num" style="text-align: right;">Omzet</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($omsetShift as $os)
                            <tr>
                                <td class="text-xs text-[var(--fg)] font-medium">
                                    {{ \Carbon\Carbon::parse($os->tanggal)->format('d/m/Y') }}
                                </td>
                                <td>
                                    <span class="pos-badge pos-badge-neutral">{{ $os->shift }}</span>
                                </td>
                                <td style="text-align: center;" class="num font-semibold">
                                    {{ \App\Support\Angka::angka($os->jumlah_transaksi) }}
                                </td>
                                <td style="text-align: right;" class="num font-bold text-[var(--primary)]">
                                    Rp {{ \App\Support\Angka::angka($os->omset) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-[var(--fg-subtle)] py-6">
                                    Belum ada data penjualan shift
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>

<!-- Grid 2 Kolom: Metode Pembayaran & Menu Terlaris -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-5">
    <section class="pos-card">
        <div class="pos-card-head">
            <div>
                @php
                    $judulPeriodeMetode = $filterMetode['aktif']
                        ? '(' . ($filterMetode['mulai']
                                ? \Carbon\Carbon::parse($filterMetode['mulai'])->format('d/m/Y') : 'awal')
                            . ' – ' . ($filterMetode['akhir']
                                ? \Carbon\Carbon::parse($filterMetode['akhir'])->format('d/m/Y') : 'kini') . ')'
                        : '(30 Hari)';
                @endphp
                <h2 class="pos-card-title">Omset per Metode Pembayaran {{ $judulPeriodeMetode }}</h2>
                <p class="pos-card-sub">Volume dan penerimaan kas per kanal transaksi</p>
            </div>
            <form action="{{ route('web.laporan.index') }}" method="GET" class="m-0 flex flex-wrap items-end gap-1.5">
                <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                <div>
                    <label class="pos-label text-[10px] mb-0.5 block" for="metodeMulai">Dari</label>
                    <input type="date" id="metodeMulai" name="tanggal_mulai" class="pos-input text-xs !py-1.5"
                           value="{{ $filterMetode['mulai'] }}" max="{{ $filterMetode['akhir'] ?? now()->toDateString() }}">
                </div>
                <div>
                    <label class="pos-label text-[10px] mb-0.5 block" for="metodeAkhir">Sampai</label>
                    <input type="date" id="metodeAkhir" name="tanggal_akhir" class="pos-input text-xs !py-1.5"
                           value="{{ $filterMetode['akhir'] }}" min="{{ $filterMetode['mulai'] }}">
                </div>
                <button type="submit" class="pos-btn pos-btn-primary pos-btn-sm !py-1.5" title="Terapkan rentang tanggal">
                    <i class="fa-solid fa-filter" aria-hidden="true"></i>
                    <span>Terapkan</span>
                </button>
                @if($filterMetode['aktif'])
                    <a href="{{ route('web.laporan.index', array_filter(['outlet_id' => $selectedOutletId])) }}"
                       class="pos-btn pos-btn-secondary pos-btn-sm !py-1.5" title="Kembali ke 30 hari terakhir">
                        <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                        <span>Reset</span>
                    </a>
                @endif
            </form>
            <a href="{{ route('web.laporan.excel', array_filter([
                    'type' => 'metode_pembayaran',
                    'outlet_id' => $selectedOutletId,
                    'tanggal_mulai' => $filterMetode['mulai'],
                    'tanggal_akhir' => $filterMetode['akhir'],
                ])) }}"
               class="pos-btn pos-btn-secondary pos-btn-sm !py-1.5 shrink-0" title="Unduh Excel omset per metode pembayaran (periode yang sedang tampil)">
                <i class="fa-solid fa-file-excel text-emerald-600" aria-hidden="true"></i>
                <span>Excel</span>
            </a>
        </div>

        <div class="pos-table-wrap">
            <div class="pos-table-scroll">
                <table class="pos-table display" style="width:100%">
                    <thead>
                        <tr>
                            <th scope="col">Metode Bayar</th>
                            <th scope="col" style="text-align: center;">Transaksi</th>
                            <th scope="col" class="num" style="text-align: right;">Total Penerimaan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($omsetMetode as $om)
                            <tr>
                                <td class="font-bold text-[var(--fg)] uppercase text-xs">
                                    <i class="fa-regular fa-credit-card mr-1 text-[var(--primary)]" aria-hidden="true"></i>
                                    {{ $om->metode_bayar }}
                                </td>
                                <td style="text-align: center;" class="num font-semibold">
                                    {{ \App\Support\Angka::angka($om->trx) }}x
                                </td>
                                <td style="text-align: right;" class="num font-bold text-emerald-600">
                                    Rp {{ \App\Support\Angka::angka($om->total) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="text-center text-[var(--fg-subtle)] py-6">
                                    Belum ada data pembayaran
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <section class="pos-card">
        <div class="pos-card-head">
            <div>
                <h2 class="pos-card-title">10 Menu Terlaris &amp; Kontribusi Laba</h2>
                <p class="pos-card-sub">Produk dengan volume penjualan dan margin tertinggi</p>
            </div>
        </div>

        <div class="pos-table-wrap">
            <div class="pos-table-scroll">
                <table class="pos-table display" style="width:100%">
                    <thead>
                        <tr>
                            <th scope="col">Nama Menu</th>
                            <th scope="col" style="text-align: center;">Terjual</th>
                            <th scope="col" class="num" style="text-align: right;">Total Omset</th>
                            <th scope="col" class="num" style="text-align: right;">Laba Kotor</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($produkTerlaris as $pt)
                            <tr>
                                <td class="font-bold text-[var(--fg)]">
                                    {{ $pt->nama_produk }}
                                </td>
                                <td style="text-align: center;" class="num font-bold text-[var(--primary)]">
                                    {{ \App\Support\Angka::angka($pt->terjual) }} porsi
                                </td>
                                <td style="text-align: right;" class="num text-[var(--fg-muted)]">
                                    Rp {{ \App\Support\Angka::angka($pt->total_omset) }}
                                </td>
                                <td style="text-align: right;" class="num font-bold text-emerald-600">
                                    Rp {{ \App\Support\Angka::angka($pt->total_laba) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-[var(--fg-subtle)] py-6">
                                    Belum ada penjualan menu
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>

<!-- Grid 2 Kolom: Omset Harian & Mingguan -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-5">
    <section class="pos-card">
        <div class="pos-card-head flex items-center justify-between">
            <div>
                <h2 class="pos-card-title">Omset Harian (14 Hari Terakhir)</h2>
                <p class="pos-card-sub">Berdasarkan tanggal bisnis operasional outlet</p>
            </div>
            <a href="{{ route('web.laporan.export', ['type' => 'harian', 'outlet_id' => $selectedOutletId]) }}"
               class="pos-btn pos-btn-secondary pos-btn-sm" title="Ekspor CSV Omset Harian">
                <i class="fa-solid fa-download" aria-hidden="true"></i> CSV
            </a>
        </div>

        <div class="pos-table-wrap">
            <div class="pos-table-scroll">
                <table class="pos-table display" style="width:100%">
                    <thead>
                        <tr>
                            <th scope="col">Tanggal Bisnis</th>
                            <th scope="col" style="text-align: center;">Transaksi</th>
                            <th scope="col" class="num" style="text-align: right;">Rata-rata</th>
                            <th scope="col" class="num" style="text-align: right;">Total Omset</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($omsetHarian as $oh)
                            <tr>
                                <td class="font-semibold text-[var(--fg)]">
                                    {{ \Carbon\Carbon::parse($oh->tanggal)->translatedFormat('d M Y') }}
                                </td>
                                <td style="text-align: center;" class="num font-semibold">
                                    {{ \App\Support\Angka::angka($oh->jumlah_transaksi) }}
                                </td>
                                <td style="text-align: right;" class="num text-[var(--fg-muted)]">
                                    Rp {{ \App\Support\Angka::angka($oh->rata_rata_transaksi) }}
                                </td>
                                <td style="text-align: right;" class="num font-bold text-[var(--primary)]">
                                    Rp {{ \App\Support\Angka::angka($oh->omset) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-[var(--fg-subtle)] py-6">
                                    Belum ada data omset harian
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <section class="pos-card">
        <div class="pos-card-head">
            <div>
                <h2 class="pos-card-title">Omset Mingguan (8 Minggu Terakhir)</h2>
                <p class="pos-card-sub">Akumulasi pendapatan mingguan per cabang usaha</p>
            </div>
        </div>

        <div class="pos-table-wrap">
            <div class="pos-table-scroll">
                <table class="pos-table display" style="width:100%">
                    <thead>
                        <tr>
                            <th scope="col">Awal Minggu</th>
                            <th scope="col" style="text-align: center;">Transaksi</th>
                            <th scope="col" class="num" style="text-align: right;">Diskon</th>
                            <th scope="col" class="num" style="text-align: right;">Total Omset</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($omsetMingguan as $omg)
                            <tr>
                                <td class="font-semibold text-[var(--fg)]">
                                    {{ \Carbon\Carbon::parse($omg->awal_minggu)->translatedFormat('d M Y') }}
                                </td>
                                <td style="text-align: center;" class="num font-semibold">
                                    {{ \App\Support\Angka::angka($omg->jumlah_transaksi) }}
                                </td>
                                <td style="text-align: right;" class="num text-rose-500 font-medium">
                                    Rp {{ \App\Support\Angka::angka($omg->diskon) }}
                                </td>
                                <td style="text-align: right;" class="num font-bold text-emerald-600">
                                    Rp {{ \App\Support\Angka::angka($omg->omset) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-[var(--fg-subtle)] py-6">
                                    Belum ada data omset mingguan
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>

<!-- Rekonsiliasi Kas Laci Shift (Cash Drawer Audit v_kas_shift) -->
<section class="pos-card mb-5">
    <div class="pos-card-head flex items-center justify-between">
        <div>
            <h2 class="pos-card-title">Audit Rekonsiliasi Kas Laci Shift (POS Cash Drawer)</h2>
            <p class="pos-card-sub">Verifikasi kepatuhan setoran tunai kasir vs kalkulasi sistem, deteksi selisih lebih/kurang</p>
        </div>
        <a href="{{ route('web.laporan.export', ['type' => 'kas_shift', 'outlet_id' => $selectedOutletId]) }}"
           class="pos-btn pos-btn-secondary pos-btn-sm" title="Ekspor CSV Rekonsiliasi Kas">
            <i class="fa-solid fa-download" aria-hidden="true"></i> Ekspor CSV
        </a>
    </div>

    <div class="pos-table-wrap">
        <div class="pos-table-scroll">
            <table class="pos-table display" style="width:100%">
                <thead>
                    <tr>
                        <th scope="col">Tanggal &amp; Waktu</th>
                        <th scope="col">Outlet</th>
                        <th scope="col">Shift</th>
                        <th scope="col">Kasir</th>
                        <th scope="col" class="num" style="text-align: right;">Modal Awal</th>
                        <th scope="col" class="num" style="text-align: right;">Tunai Masuk</th>
                        <th scope="col" class="num" style="text-align: right;">Kas Ekspektasi</th>
                        <th scope="col" class="num" style="text-align: right;">Kas Fisik Aktual</th>
                        <th scope="col" class="num" style="text-align: right;">Selisih</th>
                        <th scope="col" style="text-align: center;">Status Audit</th>
                        <th scope="col">Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($kasShiftLaporan as $ks)
                        @php
                            $selisih = (float)($ks->selisih ?? 0);
                            $isClosed = !is_null($ks->kas_fisik);
                        @endphp
                        <tr>
                            <td class="font-semibold text-[var(--fg)] whitespace-nowrap">
                                {{ \Carbon\Carbon::parse($ks->tanggal)->format('d/m/Y') }}
                                <div class="text-[0.6875rem] text-[var(--fg-subtle)] font-normal">
                                    {{ $ks->dibuat_pada ? \Carbon\Carbon::parse($ks->dibuat_pada)->format('H:i') : '' }} WIB
                                </div>
                            </td>
                            <td>
                                <span class="pos-badge pos-badge-neutral">{{ $ks->outlet }}</span>
                            </td>
                            <td>
                                <strong>{{ $ks->shift }}</strong>
                            </td>
                            <td class="text-[var(--fg-muted)]">
                                <i class="fa-solid fa-user-tag text-xs mr-1 text-[var(--fg-subtle)]" aria-hidden="true"></i>
                                {{ $ks->kasir }}
                            </td>
                            <td style="text-align: right;" class="num text-[var(--fg-muted)]">
                                Rp {{ \App\Support\Angka::angka($ks->modal_awal) }}
                            </td>
                            <td style="text-align: right;" class="num font-semibold text-emerald-600">
                                +Rp {{ \App\Support\Angka::angka($ks->penjualan_tunai) }}
                            </td>
                            <td style="text-align: right;" class="num font-bold text-[var(--fg)]">
                                Rp {{ \App\Support\Angka::angka($ks->kas_seharusnya) }}
                            </td>
                            <td style="text-align: right;" class="num font-bold {{ $isClosed ? 'text-[var(--primary)]' : 'text-[var(--fg-subtle)]' }}">
                                {{ $isClosed ? 'Rp ' . \App\Support\Angka::angka($ks->kas_fisik) : 'Belum Input' }}
                            </td>
                            <td style="text-align: right;" class="num font-bold {{ !$isClosed ? 'text-[var(--fg-subtle)]' : ($selisih == 0 ? 'text-emerald-600' : ($selisih > 0 ? 'text-blue-600' : 'text-rose-600')) }}">
                                @if($isClosed)
                                    {{ $selisih > 0 ? '+' : '' }}Rp {{ \App\Support\Angka::angka($selisih) }}
                                @else
                                    &mdash;
                                @endif
                            </td>
                            <td style="text-align: center;">
                                @if(!$isClosed)
                                    <span class="pos-badge pos-badge-caution">SHIFT AKTIF</span>
                                @elseif($selisih == 0)
                                    <span class="pos-badge pos-badge-positive"><i class="fa-solid fa-check" aria-hidden="true"></i> SEIMBANG</span>
                                @elseif($selisih > 0)
                                    <span class="pos-badge pos-badge-primary"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i> LEBIH</span>
                                @else
                                    <span class="pos-badge pos-badge-negative"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> KURANG</span>
                                @endif
                            </td>
                            <td class="text-xs text-[var(--fg-subtle)] max-w-[180px] truncate" title="{{ $ks->catatan ?? '-' }}">
                                {{ $ks->catatan ?? '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="text-center text-[var(--fg-subtle)] py-8">
                                Belum ada rekapitulasi audit kas laci shift
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>

@endsection
