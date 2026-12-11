@extends('layouts.admin')

@section('title', 'Member')
@section('page_title', 'Member Pelanggan')

@section('content')

<x-pos.page title="Member Pelanggan" subtitle="Pilih member di POS untuk isi otomatis nama & telepon + kumpulkan poin." icon="fa-solid fa-id-card">
    <x-slot:actions>
        <button type="button" class="pos-btn pos-btn-primary" data-modal-open="modalMember">
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Member
        </button>
    </x-slot:actions>
</x-pos.page>

<div class="pos-kpis">
    <x-pos.kpi label="Total Member" icon="fa-solid fa-users" counter="total" format="count" live hint="Terdaftar" />
    <x-pos.kpi label="Total Poin" icon="fa-solid fa-star" tone="info" counter="poin" format="count" live hint="Terkumpul" />
</div>

<x-pos.table id="member" :url="route('web.member.data')" search-placeholder="Cari nama atau telepon…" :page-length="25"
    :columns="[
        ['data' => 'nama', 'title' => 'Member', 'sortable' => true, 'mobile' => 'title'],
        ['data' => 'poin', 'title' => 'Poin', 'sortable' => true, 'align' => 'right', 'mobile' => 'amount'],
        ['data' => 'status', 'title' => 'Status', 'align' => 'center', 'mobile' => 'status'],
        ['data' => 'aksi', 'title' => '', 'sortable' => false, 'mobile' => 'action'],
    ]" />

<x-pos.modal id="modalMember" title="Tambah Member" :action="route('web.member.store')" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="m-nama">Nama <span class="req">*</span></label>
                <input type="text" id="m-nama" name="nama" class="pos-input" required maxlength="100">
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="m-telp">No. Telepon <span class="req">*</span></label>
                <input type="tel" id="m-telp" name="no_telepon" class="pos-input num" required maxlength="20" inputmode="tel">
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="m-alamat">Alamat</label>
                <input type="text" id="m-alamat" name="alamat" class="pos-input" maxlength="255">
            </div>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Member</button>
    </x-slot:footer>
</x-pos.modal>

<x-pos.modal id="modalEditMember" title="Edit Member" method="PUT" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="me-nama">Nama <span class="req">*</span></label>
                <input type="text" id="me-nama" name="nama" class="pos-input" required maxlength="100">
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="me-telp">No. Telepon <span class="req">*</span></label>
                <input type="tel" id="me-telp" name="no_telepon" class="pos-input num" required maxlength="20" inputmode="tel">
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="me-alamat">Alamat</label>
                <input type="text" id="me-alamat" name="alamat" class="pos-input" maxlength="255">
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-switch" for="me-aktif">
                    <input type="checkbox" id="me-aktif" name="aktif" value="1" checked>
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
{ "modalEditMember": {
    "attr": "data-edit-member", "actionBase": "{{ url('/member') }}/", "httpMethod": "PUT",
    "fields": {"me-nama": "nama", "me-telp": "no_telepon", "me-alamat": "alamat", "me-aktif": "aktif"}
} }
</script>

@endsection
