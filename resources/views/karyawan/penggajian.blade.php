@extends('layouts.admin')

@section('title', 'Daftar Periode Penggajian')
@section('page_title', 'Penggajian & Slip Gaji Karyawan')

@section('content')

<x-pos.page
    title="Penggajian &amp; Slip Gaji Karyawan"
    subtitle="Rekapitulasi beban payroll, kalkulasi absensi otomatis, dan cetak slip gaji per periode"
    :back="route('web.karyawan.index')"
    :back-label="'Daftar Karyawan'"
    icon="fa-solid fa-money-check-dollar">
    <x-slot:actions>
        @if(auth()->user()->boleh('web.karyawan.penggajian.buat'))
            <button type="button" class="pos-btn pos-btn-primary" onclick="openModal('modalBuatPenggajian')">
                <i class="fa-solid fa-calculator" aria-hidden="true"></i> Buat Periode Gaji Baru
            </button>
        @endif
    </x-slot:actions>
</x-pos.page>

<div class="pos-card">
    <div class="pos-card-head">
        <div>
            <h2 class="pos-card-title">Daftar Periode Penggajian</h2>
            <p class="pos-card-sub">Riwayat kalkulasi gaji bulanan karyawan seluruh cabang outlet</p>
        </div>
    </div>

    <div class="pos-table-wrap">
        <div class="pos-table-scroll">
            <table class="pos-table display" style="width:100%">
                <thead>
                    <tr>
                        <th scope="col">ID Periode</th>
                        <th scope="col">Keterangan</th>
                        <th scope="col">Periode Mulai</th>
                        <th scope="col">Periode Selesai</th>
                        <th scope="col" style="text-align: center;">Jumlah Karyawan</th>
                        <th scope="col" style="text-align: center;">Status</th>
                        <th scope="col" class="num" style="text-align: right;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($penggajian as $g)
                        <tr>
                            <td class="font-mono font-bold text-[var(--primary)]">
                                #GAJI-{{ str_pad($g->id, 4, '0', STR_PAD_LEFT) }}
                            </td>
                            <td class="font-bold text-[var(--fg)]">
                                {{ $g->keterangan }}
                            </td>
                            <td class="text-xs text-[var(--fg-muted)]">
                                {{ \Carbon\Carbon::parse($g->periode_mulai)->format('d/m/Y') }}
                            </td>
                            <td class="text-xs text-[var(--fg-muted)]">
                                {{ \Carbon\Carbon::parse($g->periode_selesai)->format('d/m/Y') }}
                            </td>
                            <td style="text-align: center;" class="font-semibold num">
                                {{ $g->details->count() }} orang
                            </td>
                            <td style="text-align: center;">
                                @if($g->status === 'final')
                                    <span class="pos-badge pos-badge-positive">FINAL</span>
                                @else
                                    <span class="pos-badge pos-badge-caution">DRAFT</span>
                                @endif
                            </td>
                            <td style="text-align: right;" class="whitespace-nowrap">
                                <a href="{{ route('web.karyawan.penggajian.show', $g->id) }}" class="pos-btn pos-btn-secondary pos-btn-sm">
                                    <i class="fa-solid fa-file-invoice" aria-hidden="true"></i> Detail &amp; Slip
                                </a>
                                @if($g->status === 'draft')
                                    <form action="{{ route('web.karyawan.penggajian.destroy', $g->id) }}" method="POST" 
                                          data-confirm-delete="draft penggajian periode ini" 
                                          class="inline-block m-0">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="pos-btn pos-btn-danger pos-btn-sm" title="Hapus Draft">
                                            <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-[var(--fg-subtle)] py-8">
                                Belum ada riwayat penggajian. Silakan buat periode baru.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($penggajian->hasPages())
        <div class="pos-card-foot flex justify-between items-center">
            {{ $penggajian->links() }}
        </div>
    @endif
</div>

<!-- Modal Buat Periode Gaji -->
@if(auth()->user()->boleh('web.karyawan.penggajian.buat'))
    <x-pos.modal id="modalBuatPenggajian" title="Buat Siklus Penggajian Baru"
                 subtitle="Sistem akan otomatis menghitung jam kerja, potongan telat, dan potongan alpha dari data absensi pada periode yang dipilih."
                 :action="route('web.karyawan.penggajian.buat')" method="POST">
        <x-slot:body>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                <div class="pos-field">
                    <label class="pos-label" for="gaji-periode-mulai">Tanggal Mulai</label>
                    <input type="date" name="periode_mulai" id="gaji-periode-mulai" class="pos-input" value="{{ date('Y-m-01') }}" required>
                </div>
                <div class="pos-field">
                    <label class="pos-label" for="gaji-periode-selesai">Tanggal Selesai</label>
                    <input type="date" name="periode_selesai" id="gaji-periode-selesai" class="pos-input" value="{{ date('Y-m-t') }}" required>
                </div>
            </div>

            <div class="pos-field mb-3">
                <label class="pos-label" for="gaji-keterangan">Keterangan Periode</label>
                <input type="text" name="keterangan" id="gaji-keterangan" class="pos-input" placeholder="Contoh: Gaji Periode Oktober 2026">
            </div>

            <div class="p-3 bg-[var(--pos-muted)] rounded-[var(--pos-radius-sm)] border border-[var(--pos-border)] text-xs text-[var(--fg-muted)]">
                <i class="fa-solid fa-calculator text-[var(--primary)] mr-1" aria-hidden="true"></i>
                Komponen gaji dihitung otomatis berdasarkan jadwal shift, rekap absensi harian, dan bonus omset aktif.
            </div>
        </x-slot:body>

        <x-slot:footer>
            <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
            <button type="submit" class="pos-btn pos-btn-primary">Hitung Penggajian</button>
        </x-slot:footer>
    </x-pos.modal>
@endif

@endsection
