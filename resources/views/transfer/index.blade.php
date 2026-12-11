@extends('layouts.admin')

@section('title', 'Transfer Stok')
@section('page_title', 'Transfer Stok')

@section('content')

<x-pos.page
    title="Transfer Stok"
    subtitle="Memindahkan bahan antar outlet. Stok keluar dari asal dan masuk ke tujuan dicatat sebagai mutasi, bukan pembelian palsu — jadi HPP dan laba rugi per outlet tetap benar."
    icon="fa-solid fa-right-left">
    <x-slot:actions>
        <a href="{{ route('web.transfer.create') }}" class="pos-btn pos-btn-primary">
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Buat Transfer
        </a>
    </x-slot:actions>
</x-pos.page>

<div class="pos-kpis">
    <x-pos.kpi label="Total Transfer" icon="fa-solid fa-list-check"
               counter="total" format="count" live hint="Pada filter ini" />

    <x-pos.kpi label="Menunggu Diproses" icon="fa-solid fa-hourglass-half" tone="caution"
               counter="draft" format="count" live hint="Stok belum bergerak" />

    <x-pos.kpi label="Sudah Diproses" icon="fa-solid fa-circle-check" tone="positive"
               counter="diproses" format="count" live hint="Stok sudah berpindah" />

    <x-pos.kpi label="Dibatalkan" icon="fa-solid fa-ban" tone="negative"
               counter="dibatalkan" format="count" live hint="Tidak jadi dikirim" />
</div>

<x-pos.filters>
    <x-pos.rangetanggal />

    <x-pos.select name="outlet_id" label="Outlet" id="transfer-outlet"
                  :options="$outlets->mapWithKeys(fn ($o) => [$o->id => $o->nama])->all()"
                  placeholder="Semua outlet" width="w-[14rem]" />

    <x-pos.select name="status" label="Status" id="transfer-status"
                  :options="['draft' => 'Menunggu Diproses', 'diproses' => 'Sudah Diproses', 'dibatalkan' => 'Dibatalkan']"
                  placeholder="Semua status" width="w-[14rem]" />
</x-pos.filters>

<x-pos.table
    id="transfer"
    :url="route('web.transfer.data')"
    search-param="q"
    search-placeholder="Cari kode transfer atau catatan…"
    :page-length="25"
    :filters="['dari' => '#tgl-dari', 'sampai' => '#tgl-sampai', 'outlet_id' => '#transfer-outlet', 'status' => '#transfer-status']"
    :columns="[
        ['data' => 'kode', 'title' => 'Kode', 'sortable' => true, 'mobile' => 'title'],
        ['data' => 'tanggal', 'title' => 'Tanggal', 'sortable' => true, 'mobile' => 'sub'],
        ['data' => 'asal', 'title' => 'Dari Outlet', 'sortable' => true],
        ['data' => 'tujuan', 'title' => 'Ke Outlet', 'sortable' => true],
        ['data' => 'status', 'title' => 'Status', 'align' => 'center', 'mobile' => 'status'],
        ['data' => 'catatan', 'title' => 'Catatan'],
        ['data' => 'aksi', 'title' => '', 'sortable' => false, 'align' => 'right'],
    ]" />

@endsection
