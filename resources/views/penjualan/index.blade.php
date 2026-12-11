@extends('layouts.admin')

@section('title', 'Transaksi')
@section('page_title', 'Transaksi')

@section('content')

<x-pos.page
    title="Riwayat Transaksi"
    subtitle="Setiap struk yang pernah dibuat di semua outlet. Filter di bawah berlaku untuk tabel dan kartu ringkasan sekaligus."
    icon="fa-solid fa-receipt">
    <x-slot:actions>
        @if(auth()->user()->bolehLihat('web.laporan.index'))
            <a href="{{ route('web.laporan.index') }}" class="pos-btn pos-btn-secondary">
                <i class="fa-solid fa-chart-column" aria-hidden="true"></i> Laporan
            </a>
        @endif
        <a href="{{ route('web.pos.index', request()->only('outlet_id')) }}" class="pos-btn pos-btn-primary">
            <i class="fa-solid fa-cash-register" aria-hidden="true"></i> Buka Kasir
        </a>
    </x-slot:actions>
</x-pos.page>

{{--
    Kartu konter. Semuanya ikut difilter oleh tabel yang sama: kalau filter
    tanggal diubah, angka di bawah ikut berubah — bukan menampilkan omzet
    seluruh toko di samping tabel yang hanya menampilkan sebagian.
--}}
<div class="pos-kpis">
    <x-pos.kpi label="Omset" icon="fa-solid fa-coins"
               counter="omset" format="rupiah" live
               hint="Struk lunas pada filter ini" />

    <x-pos.kpi label="Transaksi Lunas" icon="fa-solid fa-file-invoice-dollar" tone="info"
               counter="transaksi" format="count" live
               hint="Status sudah dibayar" />

    <x-pos.kpi label="Rata-rata / Transaksi" icon="fa-solid fa-calculator"
               counter="rata" format="rupiah" live
               hint="Omset dibagi struk lunas" />

    <x-pos.kpi label="Omset Hari Ini" icon="fa-solid fa-bolt" tone="positive"
               counter="omset_hari_ini" format="rupiah" live
               hint="Selalu hari ini, bukan periode" />

    <x-pos.kpi label="Dibatalkan" icon="fa-solid fa-ban" tone="negative"
               counter="batal" format="count" live
               hint="Perlu ditinjau supervisor" />
</div>

<x-pos.filters>
    <x-pos.rangetanggal />

    <x-pos.select name="status" label="Status" id="trx-status"
                  :options="[
                      'dibayar' => 'Lunas',
                      'draft' => 'Draf',
                      'batal' => 'Dibatalkan',
                  ]"
                  placeholder="Semua status" width="w-[9.5rem]" />

    <x-pos.select name="jenis" label="Jenis" id="trx-jenis"
                  :options="collect($jenisList)->mapWithKeys(fn ($v, $k) => [$k => $v])->all()"
                  placeholder="Semua jenis" width="w-[10.5rem]" />

    <x-pos.select name="metode_id" label="Metode Bayar" id="trx-metode"
                  :options="$metodeList->pluck('nama', 'id')->all()"
                  placeholder="Semua metode" width="w-[11rem]" />
</x-pos.filters>

<x-pos.table
    id="trx"
    :url="route('web.penjualan.data')"
    search-placeholder="Cari nomor struk atau nama pelanggan…"
    :page-length="25"
    :filters="[
        'dari' => '#tgl-dari',
        'sampai' => '#tgl-sampai',
        'status' => '#trx-status',
        'jenis' => '#trx-jenis',
        'metode_id' => '#trx-metode',
    ]"
    :columns="[
        ['data' => 'no_struk', 'title' => 'No. Struk', 'mobile' => 'title', 'sortable' => false],
        ['data' => 'waktu', 'title' => 'Waktu', 'sortable' => true, 'mobile' => 'sub', 'class' => 'nowrap'],
        ['data' => 'outlet', 'title' => 'Outlet', 'sortable' => true],
        ['data' => 'jenis', 'title' => 'Jenis', 'sortable' => true],
        ['data' => 'pelanggan', 'title' => 'Pelanggan', 'mobile' => 'sub'],
        ['data' => 'metode', 'title' => 'Metode', 'class' => 'nowrap'],
        ['data' => 'total', 'title' => 'Total', 'sortable' => true, 'align' => 'right', 'mobile' => 'amount'],
        ['data' => 'status', 'title' => 'Status', 'sortable' => true, 'align' => 'center', 'mobile' => 'status'],
        ['data' => 'aksi', 'title' => '', 'sortable' => false, 'mobile' => 'action'],
    ]" />

@endsection