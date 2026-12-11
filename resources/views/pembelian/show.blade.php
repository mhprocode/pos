@extends('layouts.admin')

@section('title', 'Detail PO #' . str_pad($pembelian->id, 5, '0', STR_PAD_LEFT))
@section('page_title', 'Detail Pengadaan Bahan Baku')

@section('content')

<x-pos.page
    :title="'Pengadaan #PO-' . str_pad($pembelian->id, 5, '0', STR_PAD_LEFT)"
    :subtitle="'Faktur pengadaan bahan baku ke ' . ($pembelian->outlet->nama ?? $pembelian->outlet->nama_outlet ?? 'Outlet')"
    :back="route('web.pembelian.index')"
    :back-label="'Daftar Pembelian'"
    icon="fa-solid fa-truck-ramp-box">
    <x-slot:actions>
        @if($pembelian->status === 'draft')
            <a href="{{ route('web.pembelian.edit', $pembelian->id) }}" class="pos-btn pos-btn-secondary pos-btn-sm">
                <i class="fa-solid fa-pen" aria-hidden="true"></i> Ubah Draft
            </a>

            <form action="{{ route('web.pembelian.destroy', $pembelian->id) }}" method="POST" 
                  data-confirm-delete="draft pembelian ini" class="m-0">
                @csrf
                @method('DELETE')
                <button type="submit" class="pos-btn pos-btn-danger pos-btn-sm">
                    <i class="fa-regular fa-trash-can" aria-hidden="true"></i> Hapus Draft
                </button>
            </form>

            <form action="{{ route('web.pembelian.terima', $pembelian->id) }}" method="POST" 
                  data-confirm="Konfirmasi terima barang? Stok bahan akan otomatis bertambah sesuai isi nota ini." 
                  data-confirm-title="Terima Barang &amp; Masukkan Stok" 
                  data-confirm-ok="Ya, Terima Barang" 
                  class="m-0">
                @csrf
                <button type="submit" class="pos-btn pos-btn-primary pos-btn-sm">
                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i> Terima Barang &amp; Masukkan Stok
                </button>
            </form>
        @else
            <span class="pos-badge pos-badge-positive text-xs py-1 px-3">
                <i class="fa-solid fa-check-double" aria-hidden="true"></i>
                Barang Diterima: {{ \Carbon\Carbon::parse($pembelian->diterima_pada)->format('d/m/Y H:i') }}
                @if ($pembelian->diterimaOleh)
                    &middot; oleh {{ $pembelian->diterimaOleh->nama ?? $pembelian->diterimaOleh->username }}
                @endif
            </span>
        @endif
    </x-slot:actions>
</x-pos.page>

<!-- Header Card -->
<div class="pos-card mb-5">
    <div class="pos-card-body flex flex-wrap items-start justify-between gap-6">
        <div class="flex-1 min-w-[280px]">
            <div class="flex items-center gap-2.5 mb-3">
                <h2 class="text-xl font-extrabold text-[var(--fg)] tracking-tight">
                    #PO-{{ str_pad($pembelian->id, 5, '0', STR_PAD_LEFT) }}
                </h2>
                @if($pembelian->status === 'diterima')
                    <span class="pos-badge pos-badge-positive">DITERIMA</span>
                @else
                    <span class="pos-badge pos-badge-caution">DRAFT</span>
                @endif
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mt-4">
                <div>
                    <span class="text-[0.6875rem] font-bold uppercase tracking-wider text-[var(--fg-subtle)] block">Outlet Tujuan</span>
                    <span class="font-semibold text-sm text-[var(--fg)]">{{ $pembelian->outlet->nama ?? $pembelian->outlet->nama_outlet ?? '-' }}</span>
                </div>
                <div>
                    <span class="text-[0.6875rem] font-bold uppercase tracking-wider text-[var(--fg-subtle)] block">Tanggal Pembelian</span>
                    <span class="font-semibold text-sm text-[var(--fg)]">{{ \Carbon\Carbon::parse($pembelian->tanggal)->translatedFormat('d F Y') }}</span>
                </div>
                <div>
                    <span class="text-[0.6875rem] font-bold uppercase tracking-wider text-[var(--fg-subtle)] block">Supplier / Vendor</span>
                    <span class="font-semibold text-sm text-[var(--fg)]">{{ $pembelian->nama_supplier ?: '-' }}</span>
                </div>
                <div>
                    <span class="text-[0.6875rem] font-bold uppercase tracking-wider text-[var(--fg-subtle)] block">No. Faktur Vendor</span>
                    <span class="font-mono font-semibold text-sm text-[var(--primary)]">{{ $pembelian->no_faktur ?: '-' }}</span>
                </div>
            </div>

            @if($pembelian->catatan)
                <div class="mt-4 p-3 bg-[var(--pos-muted)] rounded-[var(--pos-radius-sm)] border border-[var(--pos-border)] text-xs text-[var(--fg-muted)]">
                    <strong class="text-[var(--fg)]">Catatan:</strong> {{ $pembelian->catatan }}
                </div>
            @endif
        </div>

        <div class="text-right sm:border-l sm:border-[var(--pos-border)] sm:pl-6">
            <span class="text-[0.6875rem] font-bold uppercase tracking-wider text-[var(--fg-subtle)] block">Total Pembelian</span>
            <div class="text-2xl font-extrabold text-[var(--primary)] num my-1">
                Rp {{ \App\Support\Angka::angka($pembelian->total) }}
            </div>
            <span class="text-xs text-[var(--fg-subtle)]">
                Dibuat: {{ $pembelian->dibuatOleh->nama ?? $pembelian->dibuatOleh->username ?? 'Sistem' }}
            </span>
        </div>
    </div>
</div>

<!-- Item List Table -->
<div class="pos-card">
    <div class="pos-card-head">
        <div>
            <h3 class="pos-card-title">Rincian Item Bahan Baku</h3>
            <p class="pos-card-sub">Daftar kuantitas dan harga satuan barang yang dipesan</p>
        </div>
    </div>

    <div class="pos-table-wrap">
        <div class="pos-table-scroll">
            <table class="pos-table display" style="width:100%">
                <thead>
                    <tr>
                        <th scope="col">Bahan Baku</th>
                        <th scope="col" class="num" style="text-align: right;">Jumlah Beli</th>
                        <th scope="col">Satuan Stok</th>
                        <th scope="col" class="num" style="text-align: right;">Harga Satuan</th>
                        <th scope="col" class="num" style="text-align: right;">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($pembelian->items as $item)
                        <tr>
                            <td>
                                <div class="font-bold text-[var(--fg)]">{{ $item->bahan->nama_bahan ?? '-' }}</div>
                                <div class="text-[0.6875rem] text-[var(--fg-subtle)]">
                                    Kode: {{ $item->bahan->kode ?? '-' }} &bull; Konversi: 1 {{ $item->bahan->satuan_stok }} = {{ $item->bahan->konversi }} {{ $item->bahan->satuan_resep }}
                                </div>
                            </td>
                            <td style="text-align: right;" class="num font-bold text-[var(--fg)]">
                                {{ \App\Support\Angka::angka($item->jumlah, 2) }}
                            </td>
                            <td>
                                <span class="pos-badge pos-badge-neutral">{{ $item->bahan->satuan_stok ?? '-' }}</span>
                            </td>
                            <td style="text-align: right;" class="num text-[var(--fg-muted)]">
                                Rp {{ \App\Support\Angka::angka($item->harga_satuan) }}
                            </td>
                            <td style="text-align: right;" class="num font-bold text-[var(--primary)]">
                                Rp {{ \App\Support\Angka::angka($item->subtotal) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="4" class="font-bold text-[var(--fg)]" style="text-align: right;">Total Faktur:</td>
                        <td class="num font-extrabold text-base text-[var(--primary)]" style="text-align: right;">
                            Rp {{ \App\Support\Angka::angka($pembelian->total) }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

@endsection
