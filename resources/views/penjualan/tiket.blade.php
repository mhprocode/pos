@extends('layouts.admin')

@section('title', 'Tiket Dapur ' . $pesanan->no_struk)

@section('content')

@push('styles')
<style>
    /* Cetak tiket: yang keluar di kertas HANYA tiket dapurnya — bukan
       header halaman & tombol "Cetak Tiket". Pola sama dengan struk. */
    @media print {
        body * { visibility: hidden !important; }
        .pos-receipt-box, .pos-receipt-box * { visibility: visible !important; }
        .pos-receipt-box {
            position: absolute !important;
            left: 0;
            top: 0;
            background: #ffffff !important;
            box-shadow: none !important;
            border: 0 !important;
        }
        @page { margin: 4mm; }
    }
</style>
@endpush

<x-pos.page
    title="Tiket Dapur {{ $pesanan->no_struk }}"
    :subtitle="\App\Support\Angka::tanggalWaktu($pesanan->waktu) . ' · ' . \App\Support\Angka::jenisPesanan($pesanan->jenis_pesanan) . ($pesanan->platform_online ? ' · ' . $pesanan->platform_online : '')"
    :back="route('web.penjualan.show', $pesanan->id)"
    back-label="Kembali ke Struk"
    icon="fa-solid fa-kitchen-set">
    <x-slot:actions>
        <button type="button" class="pos-btn pos-btn-primary pos-btn-sm" onclick="window.print()" aria-label="Cetak tiket dapur">
            <i class="fa-solid fa-print" aria-hidden="true"></i> Cetak Tiket
        </button>
    </x-slot:actions>
</x-pos.page>

<div class="pos-receipt-box" style="max-width:560px">
    <div class="pos-receipt-header">
        <div class="pos-receipt-brand" style="font-size:1.6rem">TIKET DAPUR</div>
        <div class="pos-receipt-sub" style="font-size:1.1rem;font-weight:800">{{ $pesanan->no_struk }}</div>
        <div class="text-[0.85rem] font-bold mt-1">
            {{ \App\Support\Angka::jenisPesanan($pesanan->jenis_pesanan) }}
            @if($pesanan->platform_online) · {{ $pesanan->platform_online }} @endif
            · {{ $pesanan->nama_pelanggan ?: 'Umum' }}
        </div>
        <div class="text-[0.75rem] text-[var(--fg-subtle)]">{{ \App\Support\Angka::tanggalWaktu($pesanan->waktu) }} · Kasir {{ $pesanan->kasir?->nama ?? $pesanan->kasir?->username ?? '-' }}</div>
        @if($pesanan->catatan)
            <div class="mt-2 p-2 rounded-lg text-[0.9rem] font-bold" style="background:var(--caution-50);color:var(--caution-800)">Catatan: {{ $pesanan->catatan }}</div>
        @endif
    </div>
    <div class="pos-receipt-items" style="font-size:1rem">
        @foreach($pesanan->items as $it)
            <div class="pos-receipt-item" style="border-bottom:1px dashed var(--pos-border-strong);padding-bottom:.625rem">
                <div class="flex justify-between font-extrabold text-[1.25rem]">
                    <span>{{ \App\Support\Angka::qty($it->jumlah) }}× {{ $it->nama_produk }}</span>
                </div>
                @if($it->opsi->isNotEmpty())
                    <div class="text-[0.9rem] font-bold" style="color:#92400e">+ {{ $it->opsi->pluck('nama_opsi')->join(', ') }}</div>
                @endif
                @if($it->tanpa->isNotEmpty())
                    <div class="text-[0.9rem] font-bold text-rose-600">TANPA: {{ $it->tanpa->map(fn ($t) => $t->bahan->nama_bahan ?? $t->bahan_id)->join(', ') }}</div>
                @endif
                @if($it->catatan)
                    <div class="text-[0.9rem] italic">“{{ $it->catatan }}”</div>
                @endif
            </div>
        @endforeach
    </div>
    <div class="pos-receipt-footer">{{ $pesanan->outlet->nama ?? '' }} — masak sesuai urutan tiket ini.</div>
</div>

@endsection
