@extends('layouts.admin')

@section('title', 'Kasbon')
@section('page_title', 'Kasbon Karyawan')

@section('content')

<x-pos.page
    title="Kasbon Karyawan"
    subtitle="Pinjaman kas karyawan — lunasi manual, dan potong via potongan_lain di penggajian."
    icon="fa-solid fa-hand-holding-dollar">
    <x-slot:actions>
        <button type="button" class="pos-btn pos-btn-primary" data-modal-open="modalKasbon">
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Catat Kasbon
        </button>
    </x-slot:actions>
</x-pos.page>

<div class="pos-kpis">
    <x-pos.kpi label="Belum Lunas" icon="fa-solid fa-circle-exclamation" tone="caution" counter="belum" format="rupiah" live hint="Total tertunggak" />
    <x-pos.kpi label="Total Kasbon" icon="fa-solid fa-list-check" counter="semua" format="rupiah" live hint="Semua status" />
    <x-pos.kpi label="Baris" icon="fa-solid fa-receipt" counter="total" format="count" live hint="Catatan kasbon" />
</div>

<x-pos.filters>
    <x-pos.select name="status" label="Status" id="kasbon-status"
                  :options="['belum_lunas' => 'Belum lunas', 'lunas' => 'Lunas']"
                  placeholder="Semua status" width="w-[11rem]" />
</x-pos.filters>

<x-pos.table
    id="kasbon"
    :url="route('web.kasbon.data')"
    search-param="q"
    search-placeholder="Cari keterangan…"
    :page-length="25"
    :filters="['status' => '#kasbon-status']"
    :columns="[
        ['data' => 'tanggal', 'title' => 'Tanggal', 'sortable' => true],
        ['data' => 'karyawan', 'title' => 'Karyawan', 'mobile' => 'title'],
        ['data' => 'jumlah', 'title' => 'Jumlah', 'sortable' => true, 'align' => 'right', 'mobile' => 'amount'],
        ['data' => 'keterangan', 'title' => 'Keterangan'],
        ['data' => 'status', 'title' => 'Status', 'mobile' => 'status', 'align' => 'center'],
        ['data' => 'aksi', 'title' => '', 'sortable' => false, 'mobile' => 'action'],
    ]" />

<x-pos.modal id="modalKasbon" title="Catat Kasbon" :action="route('web.kasbon.store')" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="kb-karyawan">Karyawan <span class="req">*</span></label>
                <select id="kb-karyawan" name="karyawan_id" class="pos-select" data-tom-select required>
                    <option value="">Pilih karyawan</option>
                    @foreach($karyawanList as $k)
                        <option value="{{ $k->id }}">{{ $k->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="kb-tanggal">Tanggal <span class="req">*</span></label>
                <input type="date" id="kb-tanggal" name="tanggal" class="pos-input" value="{{ now()->toDateString() }}" required>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="kb-jumlah">Jumlah (Rp) <span class="req">*</span></label>
                <input type="number" id="kb-jumlah" name="jumlah" class="pos-input num" min="1" required>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="kb-ket">Keterangan</label>
                <input type="text" id="kb-ket" name="keterangan" class="pos-input" maxlength="255" placeholder="Contoh: pinjam untuk berobat">
            </div>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Kasbon</button>
    </x-slot:footer>
</x-pos.modal>

@endsection
