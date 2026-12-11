@extends('layouts.admin')

@section('title', 'Pembelian')
@section('page_title', 'Pembelian Bahan')

@section('content')

<x-pos.page
    title="Pembelian Bahan"
    subtitle="Setiap pembelian bahan baku masuk. Status Draft belum menambah stok — stok baru bertambah setelah barang diterima."
    icon="fa-solid fa-truck-ramp-box">
    <x-slot:actions>
        <a href="{{ route('web.pembelian.create') }}" class="pos-btn pos-btn-primary">
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Pembelian Baru
        </a>
    </x-slot:actions>
</x-pos.page>

<div class="pos-kpis">
    <x-pos.kpi label="Jumlah Pembelian" icon="fa-solid fa-file-invoice"
               counter="jumlah" format="count" live hint="Pada filter ini" />

    <x-pos.kpi label="Total Nilai" icon="fa-solid fa-coins"
               counter="total" format="rupiah" live hint="Semua status" />

    <x-pos.kpi label="Sudah Diterima" icon="fa-solid fa-circle-check" tone="positive"
               counter="total_diterima" format="rupiah" live
               hint="Nilainya sudah masuk stok" />

    <x-pos.kpi label="Masih Draft" icon="fa-solid fa-file-pen" tone="caution"
               counter="draft" format="count" live hint="Belum menambah stok" />
</div>

<x-pos.filters>
    <x-pos.rangetanggal />

    <x-pos.select name="status" label="Status" id="beli-status"
                  :options="['draft' => 'Draft', 'diterima' => 'Diterima', 'batal' => 'Dibatalkan']"
                  placeholder="Semua status" width="w-[11rem]" />
</x-pos.filters>

<x-pos.table
    id="pembelian"
    :url="route('web.pembelian.data')"
    search-param="q"
    search-placeholder="Cari supplier, nomor faktur, atau catatan…"
    :page-length="25"
    :filters="['dari' => '#tgl-dari', 'sampai' => '#tgl-sampai', 'status' => '#beli-status']"
    :columns="[
        ['data' => 'tanggal', 'title' => 'Tanggal', 'sortable' => true, 'mobile' => 'sub', 'class' => 'nowrap'],
        ['data' => 'supplier', 'title' => 'Supplier', 'sortable' => true, 'mobile' => 'title'],
        ['data' => 'outlet', 'title' => 'Outlet', 'class' => 'nowrap'],
        ['data' => 'total', 'title' => 'Total', 'sortable' => true, 'align' => 'right', 'mobile' => 'amount'],
        ['data' => 'status', 'title' => 'Status', 'align' => 'center', 'mobile' => 'status'],
        ['data' => 'aksi', 'title' => '', 'sortable' => false, 'mobile' => 'action'],
    ]" />

@endsection