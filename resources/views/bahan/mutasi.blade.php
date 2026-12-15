@extends('layouts.admin')

@section('title', 'Riwayat Mutasi Stok')
@section('page_title', 'Riwayat Mutasi Stok')

@section('content')

<x-pos.page
    title="Riwayat Mutasi Stok"
    subtitle="Setiap perubahan stok bahan — pembelian, penjualan, koreksi opname, atau kerusakan. Ini jejak audit yang dicari saat ada selisih."
    back="{{ route('web.bahan.index') }}"
    icon="fa-solid fa-clock-rotate-left" />

<div class="pos-kpis">
    <x-pos.kpi label="Jumlah Mutasi" icon="fa-solid fa-list-check"
               counter="jumlah_mutasi" format="count" live hint="Pada filter ini" />

    <x-pos.kpi label="Stok Masuk" icon="fa-solid fa-arrow-down" tone="positive"
               counter="masuk" format="angka" live hint="Satuan resep" />

    <x-pos.kpi label="Stok Keluar" icon="fa-solid fa-arrow-up" tone="negative"
               counter="keluar" format="angka" live hint="Satuan resep" />

    <x-pos.kpi label="Selisih Bersih" icon="fa-solid fa-scale-balanced" tone="info"
               counter="selisih" format="angka" live hint="Masuk dikurangi keluar" />
</div>

<x-pos.filters>
    <x-pos.rangetanggal />

    <x-pos.select name="jenis_mutasi" label="Jenis Mutasi" id="mutasi-jenis"
                  :options="[
                      'masuk' => 'Semua Stok Masuk',
                      'keluar' => 'Semua Stok Keluar',
                      'pembelian' => 'Pembelian',
                      'penjualan' => 'Penjualan',
                      'batal_jual' => 'Batal Jual',
                      'transfer_masuk' => 'Transfer Masuk',
                      'transfer_keluar' => 'Transfer Keluar',
                      'koreksi' => 'Koreksi Fisik',
                      'selisih' => 'Selisih Shift',
                      'rusak' => 'Rusak / Terbuang',
                      'awal' => 'Saldo Awal',
                  ]"
                  placeholder="Semua jenis" width="w-[13rem]" />
</x-pos.filters>

<x-pos.table
    id="mutasi"
    :url="route('web.bahan.mutasi.data', request()->only('outlet_id'))"
    search-placeholder="Cari nama bahan, kode, atau keterangan…"
    :page-length="25"
    :filters="['dari' => '#tgl-dari', 'sampai' => '#tgl-sampai', 'jenis_mutasi' => '#mutasi-jenis']"
    :columns="[
        ['data' => 'waktu', 'title' => 'Waktu', 'sortable' => true, 'mobile' => 'sub', 'class' => 'nowrap'],
        ['data' => 'bahan', 'title' => 'Bahan', 'sortable' => true, 'mobile' => 'title'],
        ['data' => 'jenis', 'title' => 'Jenis', 'align' => 'center', 'mobile' => 'status'],
        ['data' => 'jumlah', 'title' => 'Jumlah', 'sortable' => true, 'align' => 'right'],
        ['data' => 'saldo', 'title' => 'Saldo Setelah', 'align' => 'right'],
        ['data' => 'catatan', 'title' => 'Keterangan'],
    ]" />

@endsection