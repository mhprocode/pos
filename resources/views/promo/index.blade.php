@extends('layouts.admin')

@section('title', 'Promo')
@section('page_title', 'Promo Diskon')

@section('content')

<x-pos.page title="Promo Diskon" subtitle="Kode promo yang bisa dipakai kasir di POS. Diskon promo digabung diskon manual lalu dicek plafon." icon="fa-solid fa-ticket">
    <x-slot:actions>
        <button type="button" class="pos-btn pos-btn-primary" data-modal-open="modalPromo">
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Promo
        </button>
    </x-slot:actions>
</x-pos.page>

<div class="pos-kpis">
    <x-pos.kpi label="Total Promo" icon="fa-solid fa-ticket" counter="total" format="count" live hint="Semua kode" />
    <x-pos.kpi label="Aktif" icon="fa-solid fa-circle-check" tone="positive" counter="aktif" format="count" live hint="Bisa dipakai" />
</div>

<x-pos.table id="promo" :url="route('web.promo.data')" search-placeholder="Cari kode atau nama…" :page-length="25"
    :columns="[
        ['data' => 'kode', 'title' => 'Kode', 'sortable' => true, 'mobile' => 'title'],
        ['data' => 'nama', 'title' => 'Nama'],
        ['data' => 'nilai', 'title' => 'Nilai'],
        ['data' => 'syarat', 'title' => 'Syarat'],
        ['data' => 'berlaku', 'title' => 'Berlaku'],
        ['data' => 'status', 'title' => 'Status', 'align' => 'center', 'mobile' => 'status'],
        ['data' => 'aksi', 'title' => '', 'sortable' => false, 'mobile' => 'action'],
    ]" />

<x-pos.modal id="modalPromo" title="Tambah Promo" :action="route('web.promo.store')" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="p-kode">Kode <span class="req">*</span></label>
                <input type="text" id="p-kode" name="kode" class="pos-input" required maxlength="30" placeholder="HEMAT10">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="p-nama">Nama <span class="req">*</span></label>
                <input type="text" id="p-nama" name="nama" class="pos-input" required maxlength="100">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="p-tipe">Tipe <span class="req">*</span></label>
                <select id="p-tipe" name="tipe" class="pos-select" required>
                    <option value="persen">Persen (%)</option>
                    <option value="nominal">Nominal (Rp)</option>
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="p-nilai">Nilai <span class="req">*</span></label>
                <input type="number" id="p-nilai" name="nilai" class="pos-input num" min="0" required>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="p-min">Min. Belanja (Rp)</label>
                <input type="number" id="p-min" name="min_belanja" class="pos-input num" min="0" value="0">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="p-maks">Maks. Diskon (Rp)</label>
                <input type="number" id="p-maks" name="maks_diskon" class="pos-input num" min="0" placeholder="Kosong = tanpa batas">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="p-mulai">Berlaku Mulai</label>
                <input type="date" id="p-mulai" name="berlaku_mulai" class="pos-input">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="p-sampai">Berlaku Sampai</label>
                <input type="date" id="p-sampai" name="berlaku_sampai" class="pos-input">
            </div>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Promo</button>
    </x-slot:footer>
</x-pos.modal>

<x-pos.modal id="modalEditPromo" title="Edit Promo" method="PUT" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="pe-kode">Kode <span class="req">*</span></label>
                <input type="text" id="pe-kode" name="kode" class="pos-input" required maxlength="30">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="pe-nama">Nama <span class="req">*</span></label>
                <input type="text" id="pe-nama" name="nama" class="pos-input" required maxlength="100">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="pe-tipe">Tipe <span class="req">*</span></label>
                <select id="pe-tipe" name="tipe" class="pos-select" required>
                    <option value="persen">Persen (%)</option>
                    <option value="nominal">Nominal (Rp)</option>
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="pe-nilai">Nilai <span class="req">*</span></label>
                <input type="number" id="pe-nilai" name="nilai" class="pos-input num" min="0" required>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="pe-min">Min. Belanja</label>
                <input type="number" id="pe-min" name="min_belanja" class="pos-input num" min="0">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="pe-maks">Maks. Diskon</label>
                <input type="number" id="pe-maks" name="maks_diskon" class="pos-input num" min="0">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="pe-mulai">Mulai</label>
                <input type="date" id="pe-mulai" name="berlaku_mulai" class="pos-input">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="pe-sampai">Sampai</label>
                <input type="date" id="pe-sampai" name="berlaku_sampai" class="pos-input">
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-switch" for="pe-aktif">
                    <input type="checkbox" id="pe-aktif" name="aktif" value="1" checked>
                    <span class="pos-switch-track" aria-hidden="true"></span>
                    <span class="pos-switch-label">Aktif</span>
                </label>
            </div>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Perubahan</button>
    </x-slot:footer>
</x-pos.modal>

<script type="application/json" data-row-action>
{ "modalEditPromo": {
    "attr": "data-edit-promo", "actionBase": "{{ url('/promo') }}/", "httpMethod": "PUT",
    "fields": {"pe-kode": "kode", "pe-nama": "nama", "pe-tipe": "tipe", "pe-nilai": "nilai", "pe-min": "min_belanja", "pe-maks": "maks_diskon", "pe-mulai": "berlaku_mulai", "pe-sampai": "berlaku_sampai", "pe-aktif": "aktif"}
} }
</script>

@endsection
