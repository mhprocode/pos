@extends('layouts.admin')

@section('title', 'Supplier')
@section('page_title', 'Supplier')

@section('content')

<x-pos.page
    title="Supplier"
    subtitle="Master pemasok bahan — pembelian kini memilih dari daftar ini, bukan ketik bebas."
    icon="fa-solid fa-truck-field">
    <x-slot:actions>
        <button type="button" class="pos-btn pos-btn-primary" data-modal-open="modalSupplier">
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Supplier
        </button>
    </x-slot:actions>
</x-pos.page>

<div class="pos-kpis">
    <x-pos.kpi label="Total Supplier" icon="fa-solid fa-truck-field" counter="total" format="count" live hint="Semua pemasok" />
    <x-pos.kpi label="Aktif" icon="fa-solid fa-circle-check" tone="positive" counter="aktif" format="count" live hint="Bisa dipilih" />
</div>

<x-pos.filters>
    <x-pos.select name="status" label="Status" id="supplier-status"
                  :options="['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif']"
                  placeholder="Semua status" width="w-[11rem]" />
</x-pos.filters>

<x-pos.table
    id="supplier"
    :url="route('web.supplier.data')"
    search-param="q"
    search-placeholder="Cari nama, kontak, alamat…"
    :page-length="25"
    :filters="['status' => '#supplier-status']"
    :columns="[
        ['data' => 'nama', 'title' => 'Supplier', 'sortable' => true, 'mobile' => 'title'],
        ['data' => 'kontak', 'title' => 'Kontak'],
        ['data' => 'status', 'title' => 'Status', 'align' => 'center', 'mobile' => 'status'],
        ['data' => 'aksi', 'title' => '', 'sortable' => false, 'mobile' => 'action'],
    ]" />

<x-pos.modal id="modalSupplier" title="Tambah Supplier" :action="route('web.supplier.store')" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="s-nama">Nama Supplier <span class="req">*</span></label>
                <input type="text" id="s-nama" name="nama" class="pos-input" required maxlength="100" placeholder="Contoh: PT Daging Segar">
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="s-kontak">Kontak</label>
                <input type="text" id="s-kontak" name="kontak" class="pos-input" maxlength="50" placeholder="08… / email">
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="s-alamat">Alamat</label>
                <input type="text" id="s-alamat" name="alamat" class="pos-input" maxlength="255" placeholder="Alamat gudang/toko">
            </div>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Supplier</button>
    </x-slot:footer>
</x-pos.modal>

<x-pos.modal id="modalEditSupplier" title="Edit Supplier" method="PUT" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="se-nama">Nama Supplier <span class="req">*</span></label>
                <input type="text" id="se-nama" name="nama" class="pos-input" required maxlength="100">
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="se-kontak">Kontak</label>
                <input type="text" id="se-kontak" name="kontak" class="pos-input" maxlength="50">
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="se-alamat">Alamat</label>
                <input type="text" id="se-alamat" name="alamat" class="pos-input" maxlength="255">
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-switch" for="se-aktif">
                    <input type="checkbox" id="se-aktif" name="aktif" value="1" checked>
                    <span class="pos-switch-track" aria-hidden="true"></span>
                    <span class="pos-switch-label">Aktif (bisa dipilih di pembelian)</span>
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
{ "modalEditSupplier": {
    "attr": "data-edit-supplier",
    "actionBase": "{{ url('/supplier') }}/",
    "httpMethod": "PUT",
    "fields": {"se-nama": "nama", "se-kontak": "kontak", "se-alamat": "alamat", "se-aktif": "aktif"}
} }
</script>

@endsection
