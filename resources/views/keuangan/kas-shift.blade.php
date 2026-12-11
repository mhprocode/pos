@extends('layouts.admin')

@section('title', 'Kas Laci Shift')
@section('page_title', 'Kas Laci Shift')

@section('content')

<x-pos.page
    title="Kas Laci Shift"
    subtitle="Uang laci kasir pada awal dan akhir shift. Selisih antara uang seharusnya dan uang fisik adalah angka yang paling perlu diawasi."
    icon="fa-solid fa-vault">
    <x-slot:actions>
        <button type="button" class="pos-btn pos-btn-primary" data-modal-open="modalBukaKas">
            <i class="fa-solid fa-lock-open" aria-hidden="true"></i> Buka Kas
        </button>
    </x-slot:actions>
</x-pos.page>

<div class="pos-kpis">
    <x-pos.kpi label="Jumlah Sesi" icon="fa-solid fa-layer-group"
               counter="sesi" format="count" live hint="Pada filter ini" />

    <x-pos.kpi label="Modal Awal" icon="fa-solid fa-coins"
               counter="modal" format="rupiah" live hint="Total uang awal" />

    <x-pos.kpi label="Penjualan Tunai" icon="fa-solid fa-money-bill-wave" tone="positive"
               counter="tunai" format="rupiah" live hint="Kas yang diterima" />

    <x-pos.kpi label="Harus Ada" icon="fa-solid fa-vault" tone="info"
               counter="seharusnya" format="rupiah" live hint="Modal + penjualan tunai" />

    <x-pos.kpi label="Selisih" icon="fa-solid fa-scale-balanced" tone="negative"
               counter="jumlah_selisih" format="rupiah" live
               hint="Total selisih absolut" />

    <x-pos.kpi label="Sesi Bermasalah" icon="fa-solid fa-triangle-exclamation" tone="caution"
               counter="sesi_selisih" format="count" live
               hint="Selisih atau belum ditutup" />
</div>

<x-pos.filters>
    <x-pos.date name="tanggal" label="Tanggal" :value="$tanggal" id="kas-tanggal"
                width="w-[11rem]"
                data-filter-target />
    <x-pos.select name="outlet_id" id="select-outlet-id" label="Outlet"
                  :options="$outlets->pluck('nama', 'id')->all()"
                  value="{{ request('outlet_id', $selectedOutletId ?? '') }}"
                  placeholder="Semua outlet"
                  width="w-full sm:w-[13rem]" />
</x-pos.filters>

<x-pos.table
    id="kasshift"
    :url="route('web.kas-shift.data')"
    search-param="cari"
    search-placeholder="Cari kasir, outlet, catatan..."
    :page-length="25"
    :filters="['tanggal' => '#kas-tanggal', 'outlet_id' => '#select-outlet-id']"
    :columns="[
        ['data' => 'tanggal', 'title' => 'Tanggal & Shift', 'sortable' => true, 'mobile' => 'title'],
        ['data' => 'outlet', 'title' => 'Outlet & Kasir', 'sortable' => true, 'mobile' => 'sub'],
        ['data' => 'modal', 'title' => 'Modal Awal', 'sortable' => true, 'align' => 'right'],
        ['data' => 'tunai', 'title' => 'Penjualan Tunai', 'align' => 'right'],
        ['data' => 'seharusnya', 'title' => 'Seharusnya', 'align' => 'right', 'mobile' => 'amount'],
        ['data' => 'fisik', 'title' => 'Uang Fisik', 'align' => 'right'],
        ['data' => 'selisih', 'title' => 'Selisih', 'sortable' => true, 'align' => 'right'],
        ['data' => 'status', 'title' => 'Status', 'align' => 'center', 'mobile' => 'status'],
        ['data' => 'aksi', 'title' => '', 'sortable' => false, 'mobile' => 'action'],
    ]" />

<x-pos.modal id="modalBukaKas" title="Buka Kas Shift"
             subtitle="Masukkan modal uang di laci sebelum penjualan dimulai."
             :action="route('web.kas-shift.store')" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="bk-outlet">Outlet <span class="req">*</span></label>
                <select id="bk-outlet" name="outlet_id" class="pos-select" data-tom-select required>
                    <option value="">Pilih outlet</option>
                    @foreach($outlets as $ot)
                        <option value="{{ $ot->id }}" {{ request('outlet_id', $selectedOutletId ?? '') == $ot->id ? 'selected' : '' }}>{{ $ot->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="bk-tanggal">Tanggal <span class="req">*</span></label>
                <input type="text" id="bk-tanggal" name="tanggal" class="pos-input" data-datepicker
                       value="{{ request('tanggal', $tanggal) }}" required>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="bk-shift">Shift <span class="req">*</span></label>
                <select id="bk-shift" name="shift_id" class="pos-select" data-tom-select required>
                    <option value="">Pilih shift</option>
                    @foreach($shifts as $sh)
                        <option value="{{ $sh->id }}" {{ request('shift_id', $selectedShiftId ?? '') == $sh->id ? 'selected' : '' }}>{{ $sh->nama }} ({{ $sh->jam_mulai }} - {{ $sh->jam_selesai }})</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="bk-modal">Modal Awal <span class="req">*</span></label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" id="bk-modal" name="modal_awal" class="pos-input" step="0.01" min="0" required>
                </div>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="bk-catatan">Catatan</label>
                <input type="text" id="bk-catatan" name="catatan" class="pos-input" maxlength="255">
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Buka Kas</button>
    </x-slot:footer>
</x-pos.modal>

<x-pos.modal id="modalTutupKas" title="Tutup Kas Shift"
             subtitle="Hitung uang fisik di laci. Selisihnya akan tercatat dan perlu penjelasan bila tidak nol.">
    <x-slot:body>
        <div class="pos-summary mb-3">
            <div class="pos-summary-row" id="row-modal" style="display: none;">
                <span class="pos-summary-label">Modal awal laci</span>
                <span class="pos-summary-value" id="tk-modal">—</span>
            </div>
            <div class="pos-summary-row" id="row-tunai" style="display: none;">
                <span class="pos-summary-label">Penjualan tunai shift</span>
                <span class="pos-summary-value text-[var(--positive-700)] font-semibold" id="tk-tunai">—</span>
            </div>
            <div class="pos-summary-row">
                <span class="pos-summary-label font-bold text-[var(--fg)]">Modal + penjualan tunai (seharusnya)</span>
                <span class="pos-summary-value font-bold text-[var(--fg)]" id="tk-harusnya">—</span>
            </div>
        </div>

        <div class="pos-grid">
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="tk-fisik">Uang Fisik di Laci <span class="req">*</span></label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" id="tk-fisik" name="kas_fisik" class="pos-input" step="0.01" min="0" required>
                </div>
                <span class="pos-hint" id="tk-selisih"></span>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="tk-catatan">Penjelasan Selisih</label>
                <input type="text" id="tk-catatan" name="catatan" class="pos-input"
                       placeholder="Wajib diisi bila ada selisih" maxlength="255">
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Tutup Kas</button>
    </x-slot:footer>
</x-pos.modal>

<script type="application/json" data-row-action>
{ "modalTutupKas": {
    "attr": "data-tutup-kas",
    "actionBase": "{{ url('/kas-shift') }}/",
    "actionSuffix": "/tutup",
    "fields": { "tk-fisik": "seharusnya" }
} }
</script>

@endsection