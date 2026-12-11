@extends('layouts.admin')

@section('title', 'Transfer ' . $transfer->kode)
@section('page_title', 'Transfer ' . $transfer->kode)

@section('content')

@php
    $nada = match ($transfer->status) {
        'diproses' => 'positive',
        'dibatalkan' => 'negative',
        default => 'caution',
    };
@endphp

<x-pos.page
    title="Transfer {{ $transfer->kode }}"
    :subtitle="$transfer->outletAsal->nama . ' → ' . $transfer->outletTujuan->nama . ' · ' . \App\Support\Angka::tanggalPanjang($transfer->tanggal)"
    back="{{ route('web.transfer.index') }}"
    backLabel="Kembali ke Daftar Transfer"
    icon="fa-solid fa-right-left">
    <x-slot:actions>
        <span class="pos-badge pos-badge-{{ $nada }} pos-badge-lg">
            <i class="pos-badge-dot" aria-hidden="true"></i> {{ ucfirst($transfer->status) }}
        </span>

        @if ($transfer->isDraft())
            <form method="POST" action="{{ route('web.transfer.batal', $transfer->id) }}" class="m-0">
                @csrf
                <button type="submit" class="pos-btn pos-btn-secondary"
                        data-confirm-delete="transfer {{ $transfer->kode }} sebelum diproses">
                    <i class="fa-solid fa-ban" aria-hidden="true"></i> Batalkan
                </button>
            </form>

            <form method="POST" action="{{ route('web.transfer.proses', $transfer->id) }}" class="m-0">
                @csrf
                <button type="submit" class="pos-btn pos-btn-primary"
                        data-confirm="Stok {{ $transfer->outletAsal->nama }} akan berkurang dan bertambah di {{ $transfer->outletTujuan->nama }}. Lanjutkan?">
                    <i class="fa-solid fa-play" aria-hidden="true"></i> Proses Transfer
                </button>
            </form>
        @endif
    </x-slot:actions>
</x-pos.page>

<div class="pos-card">
    <div class="pos-card-head">
        <h2 class="pos-card-title">Rincian Bahan</h2>
        <i class="fa-solid fa-boxes-stacked text-[var(--primary)]" aria-hidden="true"></i>
    </div>
    <div class="pos-table-wrap">
        <div class="pos-table-scroll">
            <table class="pos-table">
                <thead>
                    <tr>
                        <th scope="col">Bahan</th>
                        <th scope="col">Diminta</th>
                        <th scope="col">Saldo Asal</th>
                        <th scope="col">Saldo Tujuan</th>
                        <th scope="col">Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($transfer->item as $item)
                        @php
                            $saldoAsal = $petaStok[$item->bahan_id][$transfer->outlet_asal_id] ?? null;
                            $saldoTujuan = $petaStok[$item->bahan_id][$transfer->outlet_tujuan_id] ?? null;
                        @endphp
                        <tr>
                            <td>
                                <span class="pos-cell-title">{{ $item->bahan->nama_bahan ?? $item->bahan_id }}</span>
                                <div class="pos-cell-sub">{{ $item->bahan->satuan_stok ?? '' }}</div>
                            </td>
                            <td class="num">
                                {{ \App\Support\Angka::jumlah($item->jumlah / max((float) ($item->bahan->konversi ?: 1), 1), $item->bahan->satuan_stok ?? null, 3) }}
                            </td>
                            <td class="num">{{ \App\Support\Angka::jumlah($saldoAsal, $item->bahan->satuan_resep ?? null, 0) }}</td>
                            <td class="num">{{ \App\Support\Angka::jumlah($saldoTujuan, $item->bahan->satuan_resep ?? null, 0) }}</td>
                            <td class="text-xs">{{ $item->catatan ?: '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6 text-center text-[var(--fg-subtle)]">
                                Transfer ini tidak punya item bahan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Bukti bahwa stok benar-benar bergerak. Untuk draf, tabel ini kosong --
     dan itu memang jawabannya: belum ada mutasi. --}}
<div class="pos-card mt-3">
    <div class="pos-card-head">
        <div class="min-w-0">
            <h2 class="pos-card-title">Mutasi Stok dari Transfer Ini</h2>
            <p class="pos-card-sub">Setiap item menghasilkan dua baris: keluar dari outlet asal, masuk ke outlet tujuan.</p>
        </div>
    </div>
    <div class="pos-table-wrap">
        <div class="pos-table-scroll">
            <table class="pos-table">
                <thead>
                    <tr>
                        <th scope="col">Outlet</th>
                        <th scope="col">Bahan</th>
                        <th scope="col">Jenis</th>
                        <th scope="col" class="text-right">Jumlah</th>
                        <th scope="col" class="text-right">Saldo Setelah</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($mutasi as $m)
                        <tr>
                            <td>{{ $namaOutlet[$m->outlet_id] ?? $m->outlet_id }}</td>
                            <td>{{ $namaBahan[$m->bahan_id] ?? $m->bahan_id }}</td>
                            <td>
                                <span class="pos-badge pos-badge-{{ $m->jenis === 'transfer_masuk' ? 'positive' : 'negative' }}">
                                    {{ $m->jenis === 'transfer_masuk' ? 'Masuk' : 'Keluar' }}
                                </span>
                            </td>
                            <td class="num">{{ \App\Support\Angka::jumlah($m->jumlah, null, 3) }}</td>
                            <td class="num">{{ \App\Support\Angka::jumlah($m->saldo_setelah, null, 3) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6 text-center text-[var(--fg-subtle)]">
                                Belum ada mutasi — transfer ini belum diproses.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="pos-card mt-3">
    <div class="pos-card-head">
        <h2 class="pos-card-title text-sm">Informasi &amp; Jejak Audit</h2>
        <i class="fa-solid fa-clock-rotate-left text-[var(--fg-subtle)] text-xs" aria-hidden="true"></i>
    </div>
    <div class="pos-card-body">
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3 text-xs">
            <div class="p-2.5 rounded-lg bg-[var(--pos-muted)] border border-[var(--pos-border-subtle)]">
                <span class="block text-[11px] font-bold uppercase tracking-wider text-[var(--fg-subtle)] mb-0.5">Diminta oleh</span>
                <span class="font-semibold text-[var(--fg)]">{{ $transfer->pemohon->username ?? '-' }}</span>
            </div>
            @if ($transfer->diproses_pada)
                <div class="p-2.5 rounded-lg bg-[var(--pos-muted)] border border-[var(--pos-border-subtle)]">
                    <span class="block text-[11px] font-bold uppercase tracking-wider text-[var(--fg-subtle)] mb-0.5">Diproses</span>
                    <span class="font-semibold text-[var(--fg)]">{{ \App\Support\Angka::tanggalWaktu($transfer->diproses_pada) }}</span>
                    <span class="block text-[11px] text-[var(--fg-subtle)]">oleh {{ $transfer->pemroses->username ?? '-' }}</span>
                </div>
            @endif
            @if ($transfer->dibatalkan_pada)
                <div class="p-2.5 rounded-lg bg-[var(--pos-muted)] border border-[var(--pos-border-subtle)]">
                    <span class="block text-[11px] font-bold uppercase tracking-wider text-[var(--negative-700)] mb-0.5">Dibatalkan</span>
                    <span class="font-semibold text-[var(--fg)]">{{ \App\Support\Angka::tanggalWaktu($transfer->dibatalkan_pada) }}</span>
                    <span class="block text-[11px] text-[var(--fg-subtle)]">oleh {{ $transfer->pembatal->username ?? '-' }}</span>
                    @if ($transfer->alasan_batal)
                        <span class="block text-[11px] text-[var(--negative-700)] mt-1">"{{ $transfer->alasan_batal }}"</span>
                    @endif
                </div>
            @endif
            @if ($transfer->catatan)
                <div class="p-2.5 rounded-lg bg-[var(--pos-muted)] border border-[var(--pos-border-subtle)] sm:col-span-2">
                    <span class="block text-[11px] font-bold uppercase tracking-wider text-[var(--fg-subtle)] mb-0.5">Catatan Transfer</span>
                    <span class="font-semibold text-[var(--fg)]">{{ $transfer->catatan }}</span>
                </div>
            @endif
        </div>
    </div>
</div>

@endsection
