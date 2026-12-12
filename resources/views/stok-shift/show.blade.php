@extends('layouts.admin')

@section('title', 'Form Stok Shift #' . $stokShift->id)
@section('page_title', 'Form Kontrol Stok Shift')

@section('content')

<x-pos.page
    :title="'Shift ' . ($stokShift->shift->nama ?? '-') . ' · ' . ($stokShift->outlet->nama ?? $stokShift->outlet->nama_outlet ?? '-')"
    :subtitle="'Lembar kontrol dan verifikasi opname stok bahan baku harian kasir'"
    :back="route('web.stok-shift.index')"
    :back-label="'Daftar Shift'"
    icon="fa-solid fa-clipboard-list">
    <x-slot:actions>
        <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" onclick="window.print()" title="Cetak Lembar Kontrol Stok">
            <i class="fa-solid fa-print" aria-hidden="true"></i> Cetak Lembar
        </button>

        <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" onclick="openModal('modalEditShiftInfo')" title="Ubah Petugas PIC / Catatan">
            <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Edit Info Shift
        </button>

        @if($stokShift->status === 'berjalan')
            <form action="{{ route('web.stok-shift.destroy', $stokShift->id) }}" method="POST" 
                  data-confirm-delete="form stok shift #SS-{{ str_pad($stokShift->id, 5, '0', STR_PAD_LEFT) }}" class="m-0">
                @csrf
                @method('DELETE')
                <button type="submit" class="pos-btn pos-btn-danger pos-btn-sm" title="Batalkan &amp; Hapus Shift Berjalan">
                    <i class="fa-regular fa-trash-can" aria-hidden="true"></i> Hapus Shift
                </button>
            </form>

            <form action="{{ route('web.stok-shift.tutup', $stokShift->id) }}" method="POST" 
                  data-confirm="Apakah Anda yakin ingin menutup shift ini? Stok bahan akan disinkronkan sesuai hasil hitung fisik." 
                  data-confirm-title="Tutup Shift &amp; Finalkan Stok" 
                  data-confirm-ok="Ya, Tutup Shift" 
                  class="m-0">
                @csrf
                <button type="submit" class="pos-btn pos-btn-primary pos-btn-sm">
                    <i class="fa-solid fa-lock" aria-hidden="true"></i> Tutup Shift &amp; Finalkan
                </button>
            </form>
        @else
            <span class="pos-badge pos-badge-positive text-xs py-1 px-3">
                <i class="fa-solid fa-circle-check" aria-hidden="true"></i> Shift Selesai &amp; Ditutup
            </span>
        @endif
    </x-slot:actions>
</x-pos.page>

<!-- Shift Info Header Card -->
<div class="pos-card mb-5">
    <div class="pos-card-body">
        <div class="flex items-center gap-2.5 mb-3">
            <h2 class="text-xl font-extrabold text-[var(--fg)] tracking-tight">
                #SS-{{ str_pad($stokShift->id, 5, '0', STR_PAD_LEFT) }} &bull; {{ $stokShift->shift->nama ?? '-' }}
            </h2>
            @if($stokShift->status === 'berjalan')
                <span class="pos-badge pos-badge-caution">BERJALAN</span>
            @else
                <span class="pos-badge pos-badge-positive">SELESAI</span>
            @endif
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mt-3">
            <div>
                <span class="text-[0.6875rem] font-bold uppercase tracking-wider text-[var(--fg-subtle)] block">Tanggal Bisnis</span>
                <span class="font-semibold text-sm text-[var(--fg)]">{{ \Carbon\Carbon::parse($stokShift->tanggal)->translatedFormat('l, d F Y') }}</span>
            </div>
            <div>
                <span class="text-[0.6875rem] font-bold uppercase tracking-wider text-[var(--fg-subtle)] block">Petugas PIC</span>
                <span class="font-semibold text-sm text-[var(--fg)]">{{ $stokShift->pic->nama ?? 'Kasir Outlet' }}</span>
            </div>
            <div>
                <span class="text-[0.6875rem] font-bold uppercase tracking-wider text-[var(--fg-subtle)] block">Dibuka Pada</span>
                <span class="font-semibold text-sm text-[var(--fg)]">{{ \Carbon\Carbon::parse($stokShift->dibuka_pada)->format('H:i:s') }} WIB</span>
            </div>
            <div>
                <span class="text-[0.6875rem] font-bold uppercase tracking-wider text-[var(--fg-subtle)] block">Ditutup Pada</span>
                <span class="font-semibold text-sm text-[var(--fg)]">{{ $stokShift->ditutup_pada ? \Carbon\Carbon::parse($stokShift->ditutup_pada)->format('H:i:s') . ' WIB' : '—' }}</span>
            </div>
        </div>

        @if($stokShift->catatan)
            <div class="mt-4 p-3 bg-[var(--pos-muted)] rounded-[var(--pos-radius-sm)] border border-[var(--pos-border)] text-xs text-[var(--fg-muted)]">
                <i class="fa-solid fa-note-sticky text-[var(--primary)] mr-1.5" aria-hidden="true"></i>
                <strong class="text-[var(--fg)]">Catatan Shift:</strong> {{ $stokShift->catatan }}
            </div>
        @endif
    </div>
</div>

<!-- Stock Sheet Form -->
<form action="{{ route('web.stok-shift.simpan-fisik', $stokShift->id) }}" method="POST">
    @csrf
    <div class="pos-card mb-5">
        <div class="pos-card-head flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="pos-card-title">Lembar Cek Stok Fisik</h3>
                <p class="pos-card-sub">Semua kuantitas disajikan dalam Satuan Stok untuk verifikasi fisik di outlet</p>
            </div>
            @if($stokShift->status === 'berjalan')
                <button type="submit" class="pos-btn pos-btn-primary pos-btn-sm">
                    <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan Hitungan Fisik
                </button>
            @endif
        </div>

        <div class="pos-table-wrap">
            <div class="pos-table-scroll">
                <table class="pos-table display" style="width:100%">
                    <thead>
                        <tr>
                            <th scope="col">Item Bahan</th>
                            <th scope="col">Satuan</th>
                            <th scope="col" class="num" style="text-align: right;">Awal</th>
                            <th scope="col" class="num" style="text-align: right;">Masuk</th>
                            <th scope="col" class="num" style="text-align: right;">Keluar</th>
                            <th scope="col" class="num" style="text-align: right;">Sisa Sistem</th>
                            <th scope="col" class="num" style="text-align: right; width: 180px;">Sisa Fisik Real</th>
                            <th scope="col" class="num" style="text-align: right;">Selisih</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($formItems as $item)
                            @php
                                $selisih = $item->selisih;
                                $hasSelisih = ($selisih !== null && abs($selisih) > 0.0001);
                            @endphp
                            <tr>
                                <td>
                                    <div class="font-bold text-[var(--fg)]">{{ $item->item }}</div>
                                </td>
                                <td>
                                    <span class="pos-badge pos-badge-neutral">{{ $item->satuan_stok }}</span>
                                </td>
                                <td style="text-align: right;" class="num text-[var(--fg-muted)]">
                                    {{ \App\Support\Angka::qty($item->awal) }}
                                </td>
                                <td style="text-align: right;" class="num font-semibold text-emerald-600">
                                    +{{ \App\Support\Angka::qty($item->masuk) }}
                                </td>
                                <td style="text-align: right;" class="num font-semibold text-rose-500">
                                    -{{ \App\Support\Angka::qty($item->keluar) }}
                                </td>
                                <td style="text-align: right;" class="num font-bold text-[var(--fg)]">
                                    {{ \App\Support\Angka::qty($item->sisa_sistem) }}
                                </td>
                                <td style="text-align: right;">
                                    @if($stokShift->status === 'berjalan')
                                        <div style="position: relative; display: inline-block; width: 140px;">
                                            <input type="number" step="0.001" name="fisik[{{ $item->bahan_id }}]" 
                                                   id="fisik_{{ $item->bahan_id }}"
                                                   data-sistem="{{ (float)$item->sisa_sistem }}"
                                                   value="{{ $item->sisa_fisik !== null ? rtrim(rtrim(number_format((float)$item->sisa_fisik, 3, '.', ''), '0'), '.') : '' }}" 
                                                   class="pos-input input-fisik-row num text-right" 
                                                   style="padding-right: 36px;" placeholder="0" min="0"
                                                   aria-label="Sisa Fisik {{ $item->item }}"
                                                   oninput="hitungSelisihLive({{ $item->bahan_id }}, {{ (float)$item->sisa_sistem }})">
                                            <span class="text-[0.6875rem] font-semibold text-[var(--fg-subtle)]"
                                                  style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%);">
                                                {{ $item->satuan_stok }}
                                            </span>
                                        </div>
                                    @else
                                        <span class="num font-bold text-[var(--fg)]">
                                            {{ $item->sisa_fisik !== null ? \App\Support\Angka::qty($item->sisa_fisik) . ' ' . $item->satuan_stok : '—' }}
                                        </span>
                                    @endif
                                </td>
                                <td style="text-align: right;" id="selisih_box_{{ $item->bahan_id }}">
                                    @if($selisih === null)
                                        <span class="text-[var(--fg-subtle)]">&mdash;</span>
                                    @elseif(abs($selisih) < 0.0001)
                                        <span class="pos-badge pos-badge-positive">PAS (0)</span>
                                    @elseif($selisih < 0)
                                        <span class="pos-badge pos-badge-negative">-{{ \App\Support\Angka::qty(abs($selisih)) }} (Kurang)</span>
                                    @else
                                        <span class="pos-badge pos-badge-caution">+{{ \App\Support\Angka::qty($selisih) }} (Lebih)</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if($stokShift->status === 'berjalan')
            <div class="pos-card-foot flex justify-end gap-3">
                <button type="submit" class="pos-btn pos-btn-primary">
                    <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan Hasil Hitung Fisik
                </button>
            </div>
        @endif
    </div>
</form>

<!-- Modal Edit Info Shift -->
<x-pos.modal id="modalEditShiftInfo" title="Edit Info Petugas PIC &amp; Catatan Shift"
             :action="route('web.stok-shift.update', $stokShift->id)" method="PUT">
    <x-slot:body>
        <div class="pos-field mb-4">
            <label class="pos-label" for="edit-pic-karyawan">Petugas PIC / Kasir Bertugas</label>
            <select name="pic_karyawan_id" id="edit-pic-karyawan" class="pos-select">
                <option value="">-- Tanpa PIC Spesifik --</option>
                @foreach($karyawanList as $k)
                    <option value="{{ $k->id }}" @selected((string)$stokShift->pic_karyawan_id === (string)$k->id)>
                        {{ $k->nama }}{{ $k->nip ? ' (' . $k->nip . ')' : '' }}{{ $k->jabatan ? ' - ' . ucfirst($k->jabatan) : '' }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="pos-field">
            <label class="pos-label" for="edit-catatan-shift">Catatan Operasional Shift</label>
            <textarea name="catatan" id="edit-catatan-shift" class="pos-input" rows="3"
                      placeholder="Tuliskan catatan kejadian penting atau kendala stok selama shift berjalan...">{{ $stokShift->catatan }}</textarea>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Info Shift</button>
    </x-slot:footer>
</x-pos.modal>

<script>
    function hitungSelisihLive(bahanId, sisaSistem) {
        const input = document.getElementById('fisik_' + bahanId);
        const selisihBox = document.getElementById('selisih_box_' + bahanId);
        if (!input || !selisihBox) return;

        if (input.value === '' || isNaN(input.value)) {
            selisihBox.innerHTML = '<span class="text-[var(--fg-subtle)]">&mdash;</span>';
            return;
        }

        const fisik = parseFloat(input.value);
        const selisih = Math.round((fisik - sisaSistem) * 1000) / 1000;
        const fmt = (v) => Number(Math.abs(v).toFixed(3)).toLocaleString('id-ID', { maximumFractionDigits: 3 });

        if (Math.abs(selisih) < 0.0001) {
            selisihBox.innerHTML = '<span class="pos-badge pos-badge-positive">PAS (0)</span>';
        } else if (selisih < 0) {
            selisihBox.innerHTML = '<span class="pos-badge pos-badge-negative">-' + fmt(selisih) + ' (Kurang)</span>';
        } else {
            selisihBox.innerHTML = '<span class="pos-badge pos-badge-caution">+' + fmt(selisih) + ' (Lebih)</span>';
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        const inputs = Array.from(document.querySelectorAll('.input-fisik-row'));
        inputs.forEach((input, index) => {
            input.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    if (index + 1 < inputs.length) {
                        inputs[index + 1].focus();
                        inputs[index + 1].select();
                    } else {
                        const submitBtn = document.querySelector('button[type="submit"]');
                        if (submitBtn) submitBtn.focus();
                    }
                }
            });
        });
    });
</script>
@endsection
