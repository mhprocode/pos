@extends('layouts.admin')

@section('title', 'Jejak Audit')
@section('page_title', 'Jejak Audit')

@section('content')

<x-pos.page
    title="Jejak Audit"
    subtitle="Siapa mengubah apa, kapan, dan dari alamat mana. Hanya owner yang bisa membuka halaman ini — isinya memuat perubahan nominal gaji dan harga beli bahan."
    icon="fa-solid fa-clipboard-list" />

<div class="pos-kpis">
    <x-pos.kpi label="Total Catatan" icon="fa-solid fa-list-check"
               counter="total" format="count" live hint="Pada filter ini" />

    <x-pos.kpi label="Pelaku" icon="fa-solid fa-user-group" tone="info"
               counter="pelaku" format="count" live hint="Pengguna berbeda" />

    <x-pos.kpi label="Jenis Aksi" icon="fa-solid fa-shuffle" tone="caution"
               counter="jenis_aksi" format="count" live hint="Macam perubahan" />

    <x-pos.kpi label="Hari Aktif" icon="fa-solid fa-calendar-day"
               counter="hari" format="count" live hint="Tanggal berbeda" />
</div>

<x-pos.filters>
    <x-pos.rangetanggal />

    <x-pos.select name="pengguna_id" label="Pelaku" id="log-pengguna"
                  :options="$penggunaList->mapWithKeys(fn ($p) => [$p->id => $p->username.' · '.ucfirst($p->peran)])->all()"
                  placeholder="Semua pengguna" width="w-[15rem]" />

    <x-pos.select name="aksi" label="Jenis Aksi" id="log-aksi"
                  :options="$aksiList->mapWithKeys(fn ($a) => [$a => \App\Http\Controllers\Web\LogAktivitasController::labelAksi($a)])->all()"
                  placeholder="Semua aksi" width="w-[16rem]" />
</x-pos.filters>

{{-- Server-side: log tumbuh terus, jadi jangan paginate di PHP. --}}
<x-pos.table
    id="log-audit"
    :url="route('web.log.data')"
    search-param="q"
    search-placeholder="Cari keterangan, nama tabel, atau pelaku…"
    :page-length="50"
    :filters="['dari' => '#tgl-dari', 'sampai' => '#tgl-sampai', 'pengguna_id' => '#log-pengguna', 'aksi' => '#log-aksi']"
    :columns="[
        ['data' => 'waktu', 'title' => 'Waktu', 'sortable' => true, 'mobile' => 'sub', 'class' => 'nowrap'],
        ['data' => 'pelaku', 'title' => 'Pelaku', 'sortable' => true, 'mobile' => 'title'],
        ['data' => 'aksi', 'title' => 'Aksi', 'sortable' => true, 'mobile' => 'status'],
        ['data' => 'target', 'title' => 'Tabel &amp; Ref', 'sortable' => true],
        ['data' => 'keterangan', 'title' => 'Keterangan'],
    ]" />

@endsection
