@extends('layouts.admin')

@section('title', 'Biaya Operasional')
@section('page_title', 'Biaya Operasional')

@section('content')

<x-pos.page
    title="Biaya Operasional"
    :subtitle="'Pengeluaran di luar purchase bahan — sewa, listrik, gas, plastik. Dihitung per bulan: ' . \Illuminate\Support\Carbon::createFromFormat('Y-m', $bulan)->locale('id')->translatedFormat('F Y') . '.'"
    icon="fa-solid fa-money-bill-wave">
    <x-slot:actions>
        <button type="button" class="pos-btn pos-btn-primary" data-modal-open="modalBiaya">
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Catat Biaya
        </button>
    </x-slot:actions>
</x-pos.page>

<div class="pos-kpis">
    <x-pos.kpi label="Total Biaya" icon="fa-solid fa-coins" tone="negative"
               counter="total" format="rupiah" live hint="Bulan ini" />

    <x-pos.kpi label="Omset Bulan Ini" icon="fa-solid fa-chart-line" tone="positive"
               counter="omset" format="rupiah" live hint="Pembanding biaya" />

    <x-pos.kpi label="Rasio Biaya : Omset" icon="fa-solid fa-percent" tone="caution"
               counter="rasio" format="angka" live hint="Semakin kecil semakin baik" />

    <x-pos.kpi label="Sisa Setelah Biaya" icon="fa-solid fa-scale-balanced" tone="info"
               counter="laba" format="rupiah" live
               hint="Omset dikurangi biaya operasional" />

    <x-pos.kpi label="Jumlah Catatan" icon="fa-solid fa-list-check"
               counter="jumlah" format="count" live hint="Baris biaya" />

    <x-pos.kpi label="Kategori Terpakai" icon="fa-solid fa-tags"
               counter="kategori" format="count" live hint="Jenis biaya aktif" />
</div>

<x-pos.filters>
    <x-pos.bulan name="bulan" :value="$bulan" label="Bulan" id="biaya-bulan" />

    <x-pos.select name="kategori" label="Kategori" id="biaya-kategori"
                  :options="collect($kategoriList)->mapWithKeys(fn ($v) => [$v => $v])->all()"
                  placeholder="Semua kategori" width="w-[14rem]" />
</x-pos.filters>

{{-- Analisis per kategori: Summit di desktop, tersusun di bawahnya di ponsel. --}}
<div class="pos-card mt-3">
    <div class="pos-card-head">
        <h2 class="pos-card-title">Analisis Pengeluaran per Kategori</h2>
        <i class="fa-solid fa-chart-pie text-[var(--primary)]" aria-hidden="true"></i>
    </div>
    <div class="pos-card-body flex flex-col gap-2.5">
        @forelse($kategoriBreakdown as $kb)
            @php $persen = $totalAnalisis > 0 ? round(($kb->total / $totalAnalisis) * 100, 1) : 0; @endphp
            <div>
                <div class="mb-1 flex items-baseline justify-between gap-2 text-xs">
                    <span class="font-bold text-[var(--fg)]">
                        {{ $kb->kategori }}
                        <span class="font-semibold text-[var(--fg-subtle)]">{{ $kb->frekuensi }}x</span>
                    </span>
                    <span class="shrink-0 font-bold num text-[var(--negative-700)]">
                        {{ \App\Support\Angka::rupiah($kb->total) }}
                        <span class="font-semibold text-[var(--fg-subtle)]">({{ \App\Support\Angka::angka($persen) }}%)</span>
                    </span>
                </div>
                <div class="h-1.5 w-full overflow-hidden rounded-full bg-[var(--pos-muted)]" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $persen }}" aria-label="{{ $kb->kategori }} {{ $persen }} persen">
                    <div class="h-full rounded-full" style="width:{{ $persen }}%; background:var(--negative-600)"></div>
                </div>
            </div>
        @empty
            <p class="py-3 text-center text-xs text-[var(--fg-subtle)]">
                Belum ada data pengeluaran bulan ini.
            </p>
        @endforelse
    </div>
</div>

<x-pos.table
    id="biaya"
    :url="route('web.biaya.data')"
    search-param="q"
    search-placeholder="Cari keterangan atau kategori…"
    :page-length="25"
    :filters="['bulan' => '#biaya-bulan', 'kategori' => '#biaya-kategori']"
    :columns="[
        ['data' => 'tanggal', 'title' => 'Tanggal', 'sortable' => true, 'mobile' => 'sub', 'class' => 'nowrap'],
        ['data' => 'kategori', 'title' => 'Kategori', 'sortable' => true, 'mobile' => 'status'],
        ['data' => 'keterangan', 'title' => 'Keterangan', 'mobile' => 'sub'],
        ['data' => 'outlet', 'title' => 'Outlet', 'class' => 'nowrap', 'mobile' => 'hide'],
        ['data' => 'jumlah', 'title' => 'Jumlah', 'sortable' => true, 'align' => 'right', 'mobile' => 'amount'],
        ['data' => 'aksi', 'title' => '', 'sortable' => false, 'mobile' => 'action'],
    ]" />

<x-pos.modal id="modalBiaya" title="Catat Biaya Operasional" size="pos-modal-lg"
             :action="route('web.biaya.store')" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="by-tanggal">Tanggal <span class="req">*</span></label>
                <input type="text" id="by-tanggal" name="tanggal" class="pos-input" data-datepicker
                       value="{{ now()->toDateString() }}" required>
            </div>
            <div class="pos-field pos-col-8">
                <label class="pos-label" for="by-kategori">Kategori <span class="req">*</span></label>
                <select id="by-kategori" name="kategori" class="pos-select" data-tom-select required>
                    <option value="">Pilih kategori</option>
                    @foreach($kategoriList as $k)
                        <option value="{{ $k }}">{{ $k }}</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="by-jumlah">Jumlah <span class="req">*</span></label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" id="by-jumlah" name="jumlah" class="pos-input" step="0.01" min="0" required>
                </div>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="by-outlet">Outlet <span class="req">*</span></label>
                <select id="by-outlet" name="outlet_id" class="pos-select" data-tom-select required>
                    <option value="">Pilih outlet</option>
                    @foreach($outlets as $ot)
                        <option value="{{ $ot->id }}">{{ $ot->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="by-keterangan">Keterangan</label>
                <input type="text" id="by-keterangan" name="keterangan" class="pos-input"
                       placeholder="Contoh: tagihan listrik bulan ini" maxlength="255">
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Biaya</button>
    </x-slot:footer>
</x-pos.modal>

<script type="application/json" data-row-action>
{ "modalBiaya": {
    "attr": "data-edit-biaya",
    "actionBase": "{{ url('/biaya') }}/",
    "httpMethod": "PUT",
    "title": "Edit Biaya Operasional",
    "submitText": "Simpan Perubahan",
    "fields": {
        "by-tanggal": "tanggal",
        "by-kategori": "kategori",
        "by-jumlah": "jumlah",
        "by-outlet": "outlet_id",
        "by-keterangan": "keterangan"
    }
} }
</script>

@endsection