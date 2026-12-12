@extends('layouts.admin')

@section('title', 'Stok Shift')
@section('page_title', 'Stok Shift Kasir')

@section('content')

<x-pos.page
    title="Stok Shift Kasir"
    subtitle="Sesi opname bahan: stok awal dicatat kasir saat shift dibuka, lalu diisi ulang secara fisik saat ditutup. Selisih di sini yang mengikat akun kasir."
    icon="fa-solid fa-clipboard-list">
    <x-slot:actions>
        <a href="{{ route('web.stok-shift.selisih') }}" class="pos-btn pos-btn-secondary">
            <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> Rekap Selisih
        </a>
        <button type="button" class="pos-btn pos-btn-primary" data-modal-open="modalBukaStok"
                {{ $selectedOutletId ? 'data-modal-preload' : '' }}>
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Buka Stok Shift
        </button>
    </x-slot:actions>
</x-pos.page>

<div class="pos-kpis">
    <x-pos.kpi label="Jumlah Sesi" icon="fa-solid fa-layer-group"
               counter="sesi" format="count" live hint="Pada filter ini" />

    <x-pos.kpi label="Sedang Berjalan" icon="fa-solid fa-spinner" tone="caution"
               counter="berjalan" format="count" live hint="Belum ditutup" />

    <x-pos.kpi label="Sudah Selesai" icon="fa-solid fa-circle-check" tone="positive"
               counter="selesai" format="count" live hint="Sudah dihitung fisik" />

    <x-pos.kpi label="Baris Selisih" icon="fa-solid fa-scale-balanced" tone="negative"
               counter="selisih" format="count" live hint="Bahan dengan selisih" />

    <x-pos.kpi label="Bahan Diperiksa" icon="fa-solid fa-boxes-stacked"
               counter="bahan" format="count" live hint="Total baris opname" />
</div>

<x-pos.filters>
    <x-pos.rangetanggal />

    <x-pos.select name="outlet_id" label="Outlet" id="stokshift-outlet"
                  :options="$outlets->pluck('nama', 'id')->all()"
                  value="{{ request('outlet_id', $selectedOutletId ?? '') }}"
                  placeholder="Semua outlet"
                  width="w-full sm:w-[13rem]" />

    <x-pos.select name="status" label="Status" id="stokshift-status"
                  :options="['berjalan' => 'Sedang Berjalan', 'selesai' => 'Selesai']"
                  placeholder="Semua status" width="w-full sm:w-[13rem]" />
</x-pos.filters>

<x-pos.table
    id="stokshift"
    :url="route('web.stok-shift.data')"
    search-param="q"
    search-placeholder="Cari outlet, shift, atau PIC…"
    :page-length="25"
    :filters="['dari' => '#tgl-dari', 'sampai' => '#tgl-sampai', 'outlet_id' => '#stokshift-outlet', 'status' => '#stokshift-status']"
    :columns="[
        ['data' => 'tanggal', 'title' => 'Tanggal', 'sortable' => true, 'mobile' => 'sub', 'class' => 'nowrap'],
        ['data' => 'outlet', 'title' => 'Outlet & Shift', 'sortable' => true, 'mobile' => 'title'],
        ['data' => 'pic', 'title' => 'PIC', 'class' => 'nowrap'],
        ['data' => 'baris', 'title' => 'Bahan', 'align' => 'right'],
        ['data' => 'selisih', 'title' => 'Selisih', 'align' => 'center'],
        ['data' => 'status', 'title' => 'Status', 'align' => 'center', 'mobile' => 'status'],
        ['data' => 'aksi', 'title' => '', 'sortable' => false, 'mobile' => 'action'],
    ]" />

<x-pos.modal id="modalBukaStok" title="Buka Sesi Stok Shift"
             subtitle="Sesi baru mengunci stok bahan saat ini sebagai stok awal. PIC bertanggung jawab atas opname saat sesi ditutup."
             :action="route('web.stok-shift.buka')" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="bs-outlet">Outlet <span class="req">*</span></label>
                <select id="bs-outlet" name="outlet_id" class="pos-select" data-tom-select required>
                    <option value="">Pilih outlet</option>
                    @foreach($outlets as $ot)
                        <option value="{{ $ot->id }}" @selected($ot->id == ($selectedOutletId ?? ''))>{{ $ot->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="bs-tanggal">Tanggal <span class="req">*</span></label>
                <input type="text" id="bs-tanggal" name="tanggal" class="pos-input" data-datepicker
                       value="{{ now()->toDateString() }}" required>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="bs-shift">Shift <span class="req">*</span></label>
                <select id="bs-shift" name="shift_id" class="pos-select" data-tom-select required>
                    <option value="">Pilih shift</option>
                    @foreach($shifts as $sh)
                        <option value="{{ $sh->id }}" @selected((string) $sh->id === (string) ($selectedShiftId ?? ''))>
                            {{ (!auth()->user()->isKasir() && $sh->outlet?->nama) ? $sh->outlet->nama . ' — ' : '' }}{{ $sh->nama }} ({{ substr($sh->jam_mulai, 0, 5) }} - {{ substr($sh->jam_selesai, 0, 5) }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="bs-pic">PIC <span class="req">*</span></label>
                <select id="bs-pic" name="pic_karyawan_id" class="pos-select" data-tom-select required>
                    <option value="">Pilih penanggung jawab</option>
                    @foreach($karyawanList as $k)
                        <option value="{{ $k->id }}" @selected((string) $k->id === (string) ($selectedPicId ?? ''))>{{ $k->nama }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Buka Sesi</button>
    </x-slot:footer>
</x-pos.modal>

@endsection