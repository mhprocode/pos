@extends('layouts.admin')

@section('title', 'Bahan & Stok')
@section('page_title', 'Bahan & Stok')

@section('content')

<x-pos.page
    title="Bahan & Stok"
    :subtitle="'Posisi stok bahan baku di outlet ' . ($outlets->firstWhere('id', $selectedOutletId)?->nama ?? '—') . '. Harga mengikuti harga beli terakhir.'"
    icon="fa-solid fa-boxes-stacked">
    <x-slot:actions>
        <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 w-full sm:w-auto">
            <button type="button" class="pos-btn pos-btn-primary col-span-2 sm:col-span-1 justify-center order-first sm:order-last" data-modal-open="modalBahan">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Bahan
            </button>
            <a href="{{ route('web.pembelian.create', ['outlet_id' => $selectedOutletId]) }}" class="pos-btn pos-btn-secondary justify-center">
                <i class="fa-solid fa-cart-plus" aria-hidden="true"></i> Beli Bahan
            </a>
            <a href="{{ route('web.bahan.mutasi', ['outlet_id' => $selectedOutletId]) }}" class="pos-btn pos-btn-secondary justify-center">
                <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Riwayat Mutasi
            </a>
        </div>
    </x-slot:actions>
</x-pos.page>

<div class="pos-kpis">
    <x-pos.kpi label="Nilai Stok" icon="fa-solid fa-warehouse" tone="info"
               counter="nilai_stok" format="rupiah" live hint="Stok × harga beli terakhir" />

    <x-pos.kpi label="Jenis Bahan" icon="fa-solid fa-boxes-stacked"
               counter="total" format="count" live hint="Terdaftar di master" />

    <x-pos.kpi label="Stok Aman" icon="fa-solid fa-circle-check" tone="positive"
               counter="aman" format="count" live hint="Di atas stok minimum" />

    <x-pos.kpi label="Stok Menipis" icon="fa-solid fa-triangle-exclamation" tone="caution"
               counter="kurang" format="count" live hint="Perlu segera belanja" />

    <x-pos.kpi label="Stok Habis" icon="fa-solid fa-circle-xmark" tone="negative"
               counter="habis" format="count" live hint="Menu ikut terpengaruh" />
</div>

<x-pos.filters>
    <div class="grid grid-cols-2 gap-2 w-full sm:flex sm:w-auto">
        <x-pos.select name="status" label="Status Stok" id="bahan-status"
                      :options="['aman' => 'Aman', 'kurang' => 'Menipis', 'habis' => 'Habis']"
                      placeholder="Semua status" width="w-full sm:w-[11rem]" />

        <x-pos.select name="jenis" label="Jenis" id="bahan-jenis"
                      :options="['bahan' => 'Bahan Baku', 'kemasan' => 'Kemasan']"
                      placeholder="Semua jenis" width="w-full sm:w-[11rem]" />
    </div>
</x-pos.filters>

<x-pos.table
    id="bahan"
    :url="route('web.bahan.data', ['outlet_id' => $selectedOutletId])"
    search-param="q"
    search-placeholder="Cari nama bahan atau kode…"
    :page-length="25"
    :order="[[0, 'asc']]"
    :filters="['status' => '#bahan-status', 'jenis' => '#bahan-jenis']"
    :columns="[
        ['data' => 'kode', 'title' => 'Kode', 'sortable' => true, 'mobile' => 'sub', 'class' => 'nowrap'],
        ['data' => 'nama', 'title' => 'Nama Bahan', 'sortable' => true, 'mobile' => 'title'],
        ['data' => 'satuan', 'title' => 'Satuan', 'align' => 'center'],
        ['data' => 'harga', 'title' => 'Harga Beli', 'sortable' => true, 'align' => 'right'],
        ['data' => 'minimum', 'title' => 'Stok Minimum', 'align' => 'right'],
        ['data' => 'stok', 'title' => 'Stok Saat Ini', 'sortable' => true, 'align' => 'right', 'mobile' => 'amount'],
        ['data' => 'status', 'title' => 'Status', 'align' => 'center', 'mobile' => 'status'],
        ['data' => 'aksi', 'title' => '', 'sortable' => false, 'mobile' => 'action'],
    ]" />

{{-- ================= MODAL: TAMBAH BAHAN ================= --}}
<x-pos.modal id="modalBahan" title="Tambah Bahan Baku" size="pos-modal-lg"
             subtitle="Satuan stok untuk belanja; satuan resep untuk menghitung HPP."
             :action="route('web.bahan.store')" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="b-kode">Kode Bahan <span class="req">*</span></label>
                <input type="text" id="b-kode" name="kode" class="pos-input" placeholder="B25" required maxlength="20">
            </div>
            <div class="pos-field pos-col-8">
                <label class="pos-label" for="b-nama">Nama Bahan <span class="req">*</span></label>
                <input type="text" id="b-nama" name="nama_bahan" class="pos-input" placeholder="Saus Keju Lava" required maxlength="100">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="b-satuan-stok">Satuan Stok (belanja) <span class="req">*</span></label>
                <input type="text" id="b-satuan-stok" name="satuan_stok" class="pos-input" placeholder="kg, botol, dus" required maxlength="20">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="b-satuan-resep">Satuan Resep (HPP) <span class="req">*</span></label>
                <input type="text" id="b-satuan-resep" name="satuan_resep" class="pos-input" placeholder="gram, ml, pcs" required maxlength="20">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="b-konversi">Faktor Konversi <span class="req">*</span></label>
                <input type="number" id="b-konversi" name="konversi" class="pos-input" value="1" step="0.0001" min="0.0001" required>
                <span class="pos-hint">1 satuan stok = berapa satuan resep. Contoh: 1 kg = 1000 gram.</span>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="b-min">Stok Minimum Bawaan <span class="req">*</span></label>
                <input type="number" id="b-min" name="stok_minimum_bawaan" class="pos-input" value="0" step="0.01" min="0" required>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="b-jenis">Jenis <span class="req">*</span></label>
                <select id="b-jenis" name="jenis" class="pos-select" data-tom-select required>
                    <option value="bahan">Bahan Baku</option>
                    <option value="kemasan">Kemasan</option>
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="b-harga">Harga Beli Terakhir <span class="req">*</span></label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" id="b-harga" name="harga_beli_terakhir" class="pos-input" step="0.01" min="0" required>
                </div>
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Bahan</button>
    </x-slot:footer>
</x-pos.modal>

{{-- ================= MODAL: EDIT BAHAN ================= --}}
<x-pos.modal id="modalEditBahan" title="Edit Bahan Baku" size="pos-modal-lg" method="PUT">
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="e-kode">Kode Bahan</label>
                <input type="text" id="e-kode" class="pos-input" readonly>
            </div>
            <div class="pos-field pos-col-8">
                <label class="pos-label" for="e-nama">Nama Bahan <span class="req">*</span></label>
                <input type="text" id="e-nama" name="nama_bahan" class="pos-input" required maxlength="100">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="e-satuan-stok">Satuan Stok <span class="req">*</span></label>
                <input type="text" id="e-satuan-stok" name="satuan_stok" class="pos-input" required maxlength="20">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="e-satuan-resep">Satuan Resep <span class="req">*</span></label>
                <input type="text" id="e-satuan-resep" name="satuan_resep" class="pos-input" required maxlength="20">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="e-konversi">Faktor Konversi <span class="req">*</span></label>
                <input type="number" id="e-konversi" name="konversi" class="pos-input" step="0.0001" min="0.0001" required>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="e-min">Stok Minimum <span class="req">*</span></label>
                <input type="number" id="e-min" name="stok_minimum_bawaan" class="pos-input" step="0.01" min="0" required>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="e-jenis">Jenis <span class="req">*</span></label>
                <select id="e-jenis" name="jenis" class="pos-select" data-tom-select required>
                    <option value="bahan">Bahan Baku</option>
                    <option value="kemasan">Kemasan</option>
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="e-harga">Harga Beli Terakhir <span class="req">*</span></label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" id="e-harga" name="harga_beli_terakhir" class="pos-input" step="0.01" min="0" required>
                </div>
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Perubahan</button>
    </x-slot:footer>
</x-pos.modal>

{{-- ================= MODAL: KOREKSI FISIK ================= --}}
<x-pos.modal id="modalKoreksi" title="Koreksi Stok Fisik" data-outlet-sync
             subtitle="Selisih antara stok sistem dan hitungan fisik dicatat sebagai mutasi, jadi jejaknya tetap terlihat."
             :action="route('web.bahan.koreksi')" validate>
    <x-slot:body>
        <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
        <input type="hidden" name="bahan_id" id="k-id">
        <div class="pos-grid">
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="k-nama">Bahan</label>
                <input type="text" id="k-nama" class="pos-input" readonly>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="k-sistem">Stok Tercatat Sistem</label>
                <input type="text" id="k-sistem" class="pos-input" readonly>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="k-fisik">Stok Fisik Hasil Hitung <span class="req">*</span></label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix" id="k-satuan">—</span>
                    <input type="number" step="0.01" name="stok_fisik" id="k-fisik" class="pos-input" required min="0">
                </div>
                <span class="pos-hint" id="k-selisih"></span>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="k-alasan">Alasan Penyesuaian <span class="req">*</span></label>
                <input type="text" id="k-alasan" name="alasan" class="pos-input"
                       placeholder="Contoh: opname bulanan, tumpah, selisih hitung" required maxlength="255">
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Koreksi</button>
    </x-slot:footer>
</x-pos.modal>

{{-- ================= MODAL: STOK MINIMUM PER OUTLET ================= --}}
<x-pos.modal id="modalMinimum" title="Stok Minimum di Outlet Ini" size="pos-modal-lg" method="PUT"
             subtitle="Batas aman khusus outlet ini. Berbeda dari stok minimum bawaan bahan yang berlaku di semua outlet."
             :action="route('web.bahan.stok-minimum')" validate>
    <x-slot:body>
        <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
        <input type="hidden" name="bahan_id" id="m-id">
        <div class="pos-grid">
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="m-nama">Bahan</label>
                <input type="text" id="m-nama" class="pos-input" readonly>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="m-stok">Stok Saat Ini</label>
                <input type="text" id="m-stok" class="pos-input" readonly>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="m-bawaan">Bawaan Bahan (semua outlet)</label>
                <input type="text" id="m-bawaan" class="pos-input" readonly>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="m-minimum">Stok Minimum Outlet Ini <span class="req">*</span></label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix" id="m-satuan">—</span>
                    <input type="number" step="0.01" min="0" name="stok_minimum" id="m-minimum" class="pos-input" required>
                </div>
                <span class="pos-hint" id="m-hint">
                    Isi <strong>0</strong> untuk kembali memakai bawaan bahan.
                </span>
            </div>
            <div class="pos-field pos-col-12">
                <div class="pos-alert pos-alert-caution" id="m-peringatan" hidden>
                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                    <div>Stok saat ini <strong>sudah di bawah</strong> angka yang Anda isi — bahan ini akan langsung muncul sebagai <em>menipis</em> setelah disimpan.</div>
                </div>
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Stok Minimum</button>
    </x-slot:footer>
</x-pos.modal>

{{-- ================= MODAL: BAHAN RUSAK ================= --}}
<x-pos.modal id="modalRusak" title="Catat Bahan Rusak / Terbuang" data-outlet-sync
             subtitle="Pengurangan stok karena kerusakan, kedaluwarsa, atau kehilangan."
             :action="route('web.bahan.rusak')" validate>
    <x-slot:body>
        <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
        <input type="hidden" name="bahan_id" id="r-id">
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="r-nama">Bahan</label>
                <input type="text" id="r-nama" class="pos-input" readonly>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="r-jumlah">Jumlah Rusak <span class="req">*</span></label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix" id="r-satuan">—</span>
                    <input type="number" step="0.0001" name="jumlah" id="r-jumlah" class="pos-input" required min="0.0001">
                </div>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="r-alasan">Penyebab <span class="req">*</span></label>
                <input type="text" id="r-alasan" name="alasan" class="pos-input"
                       placeholder="Contoh: daging basi, tortilla berjamur, saus tumpah" required maxlength="255">
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-danger">Simpan Pengurangan</button>
    </x-slot:footer>
</x-pos.modal>

{{-- Peta aksi baris: tombol edit / koreksi / rusak di tabel mengisi modalnya. --}}
<script type="application/json" data-row-action>
{ "modalEditBahan": {
    "attr": "data-edit-bahan",
    "actionBase": "{{ url('/bahan') }}/",
    "fields": {
        "e-kode": "kode", "e-nama": "nama", "e-jenis": "jenis",
        "e-satuan-stok": "satuan_stok", "e-satuan-resep": "satuan_resep",
        "e-konversi": "konversi", "e-min": "stok_minimum", "e-harga": "harga_beli"
    }
},
  "modalKoreksi": {
    "attr": "data-koreksi-bahan",
    "fields": { "k-id": "id", "k-nama": "nama" }
},
  "modalMinimum": {
    "attr": "data-minimum-bahan",
    "fields": {
        "m-id": "id", "m-nama": "nama", "m-minimum": "minimum",
        "m-stok": "stok", "m-satuan": "satuan", "m-bawaan": "minimum_bawaan"
    }
},
  "modalRusak": {
    "attr": "data-rusak-bahan",
    "fields": { "r-id": "id", "r-nama": "nama" }
} }
</script>

@if(session('error'))
@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (window.Swal && typeof window.Swal.fire === 'function') {
            window.Swal.fire({
                icon: 'warning',
                title: 'Tidak Bisa Dihapus',
                text: @json(session('error')),
                confirmButtonText: 'Mengerti'
            });
        }
    });
</script>
@endpush
@endif

@endsection