@extends('layouts.admin')

@section('title', 'Slip Penggajian #' . $penggajian->id)
@section('page_title', 'Detail & Rekapitulasi Penggajian')

@section('content')

<x-pos.page
    :title="$penggajian->keterangan"
    :subtitle="'Periode: ' . \Carbon\Carbon::parse($penggajian->periode_mulai)->format('d/m/Y') . ' s/d ' . \Carbon\Carbon::parse($penggajian->periode_selesai)->format('d/m/Y')"
    :back="route('web.karyawan.penggajian')"
    :back-label="'Daftar Periode'"
    icon="fa-solid fa-file-invoice-dollar">
    <x-slot:actions>
        <a href="{{ route('web.karyawan.penggajian.export', $penggajian->id) }}" class="pos-btn pos-btn-secondary pos-btn-sm">
            <i class="fa-solid fa-file-csv" aria-hidden="true"></i> Ekspor CSV
        </a>

        @if($penggajian->status === 'draft')
            <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" data-modal-open="modalCatatBonus">
                <i class="fa-solid fa-gift" aria-hidden="true"></i> Catat Bonus Karyawan
            </button>
        @endif

        @if($penggajian->status === 'draft' && auth()->user()->boleh('web.karyawan.penggajian.destroy', 'DELETE'))
            <form action="{{ route('web.karyawan.penggajian.destroy', $penggajian->id) }}" method="POST" 
                  data-confirm-delete="draft penggajian ini" class="m-0">
                @csrf
                @method('DELETE')
                <button type="submit" class="pos-btn pos-btn-danger pos-btn-sm">
                    <i class="fa-regular fa-trash-can" aria-hidden="true"></i> Hapus Draft
                </button>
            </form>

            <form action="{{ route('web.karyawan.penggajian.hitung', $penggajian->id) }}" method="POST" class="m-0">
                @csrf
                <button type="submit" class="pos-btn pos-btn-secondary pos-btn-sm">
                    <i class="fa-solid fa-rotate" aria-hidden="true"></i> Hitung Ulang
                </button>
            </form>

            <form action="{{ route('web.karyawan.penggajian.finalkan', $penggajian->id) }}" method="POST" 
                  data-confirm="Apakah Anda yakin ingin memfinalkan penggajian ini? Nilai gaji tidak dapat diubah setelah final." 
                  data-confirm-title="Finalkan Penggajian Periode Ini" 
                  data-confirm-ok="Ya, Finalkan Gaji" 
                  class="m-0">
                @csrf
                <button type="submit" class="pos-btn pos-btn-primary pos-btn-sm">
                    <i class="fa-solid fa-check" aria-hidden="true"></i> Finalkan Penggajian
                </button>
            </form>
        @else
            <span class="pos-badge pos-badge-positive text-xs py-1 px-3">
                <i class="fa-solid fa-lock" aria-hidden="true"></i> Penggajian Telah Difinalkan
            </span>
        @endif
    </x-slot:actions>
</x-pos.page>

<!-- Header Info -->
<div class="pos-card mb-5">
    <div class="pos-card-body flex flex-wrap items-center justify-between gap-6">
        <div>
            <div class="flex items-center gap-2.5 mb-2">
                <h2 class="text-xl font-extrabold text-[var(--fg)] tracking-tight">
                    {{ $penggajian->keterangan }}
                </h2>
                @if($penggajian->status === 'final')
                    <span class="pos-badge pos-badge-positive">FINAL</span>
                @else
                    <span class="pos-badge pos-badge-caution">DRAFT</span>
                @endif
            </div>

            <div class="text-xs text-[var(--fg-subtle)]">
                Rentang hitung absensi: <strong class="text-[var(--fg)]">{{ \Carbon\Carbon::parse($penggajian->periode_mulai)->format('d/m/Y') }}</strong> s/d <strong class="text-[var(--fg)]">{{ \Carbon\Carbon::parse($penggajian->periode_selesai)->format('d/m/Y') }}</strong>
            </div>
        </div>

        <div class="text-right sm:border-l sm:border-[var(--pos-border)] sm:pl-6">
            <span class="text-[0.6875rem] font-bold uppercase tracking-wider text-[var(--fg-subtle)] block">Total Beban Gaji Karyawan</span>
            <div class="text-2xl font-extrabold text-emerald-600 num my-1">
                Rp {{ \App\Support\Angka::angka($slipGaji->sum('gaji_bersih')) }}
            </div>
            <span class="text-xs text-[var(--fg-subtle)]">
                Total {{ $slipGaji->count() }} orang karyawan terdaftar
            </span>
        </div>
    </div>
</div>

<!-- Rekapitulasi per Outlet (GAJ-05) -->
<div class="pos-card mb-5">
    <div class="pos-card-head">
        <div>
            <h3 class="pos-card-title">Rekapitulasi Penggajian per Outlet</h3>
            <p class="pos-card-sub">Alokasi beban gaji dan tunjangan bonus per cabang usaha</p>
        </div>
    </div>

    <div class="pos-table-wrap">
        <div class="pos-table-scroll">
            <table class="pos-table display" style="width:100%">
                <thead>
                    <tr>
                        <th scope="col">Outlet Cabang</th>
                        <th scope="col" style="text-align: center;">Jumlah Karyawan</th>
                        <th scope="col" class="num" style="text-align: right;">Total Gaji Pokok</th>
                        <th scope="col" class="num" style="text-align: right;">Total Bonus &amp; Tunjangan</th>
                        <th scope="col" class="num" style="text-align: right;">Total Potongan</th>
                        <th scope="col" class="num" style="text-align: right;">Total Gaji Bersih</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rekapOutlet as $ro)
                        <tr>
                            <td class="font-bold text-[var(--fg)]">
                                <i class="fa-solid fa-store text-[var(--primary)] mr-1.5" aria-hidden="true"></i>
                                {{ $ro->outlet }}
                            </td>
                            <td style="text-align: center;" class="num font-semibold">
                                {{ $ro->jumlah_karyawan }} orang
                            </td>
                            <td style="text-align: right;" class="num text-[var(--fg-muted)]">
                                Rp {{ \App\Support\Angka::angka($ro->gaji_pokok) }}
                            </td>
                            <td style="text-align: right;" class="num font-semibold text-emerald-600">
                                +Rp {{ \App\Support\Angka::angka($ro->bonus + $ro->tunjangan) }}
                            </td>
                            <td style="text-align: right;" class="num font-semibold text-rose-500">
                                -Rp {{ \App\Support\Angka::angka($ro->total_potongan) }}
                            </td>
                            <td style="text-align: right;" class="num font-bold text-emerald-600 text-sm">
                                Rp {{ \App\Support\Angka::angka($ro->total_gaji_bersih) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-[var(--fg-subtle)] py-6">
                                Belum ada ringkasan outlet
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@php
    $detailMap = $penggajian->details->keyBy('karyawan_id');
@endphp

<!-- Breakdown Table -->
<div class="pos-card mb-5">
    <div class="pos-card-head">
        <div>
            <h3 class="pos-card-title">Rincian Slip Gaji Karyawan</h3>
            <p class="pos-card-sub">Detail kehadiran, pendapatan, dan potongan per individu karyawan</p>
        </div>
    </div>

    <div class="pos-table-wrap">
        <div class="pos-table-scroll">
            <table class="pos-table display" style="width:100%">
                <thead>
                    <tr>
                        <th scope="col">Karyawan</th>
                        <th scope="col">Outlet</th>
                        <th scope="col" style="text-align: center;">Hadir</th>
                        <th scope="col" class="num" style="text-align: right;">Gaji Pokok</th>
                        <th scope="col" class="num" style="text-align: right;">Lembur</th>
                        <th scope="col" class="num" style="text-align: right;">Tunjangan / Bonus</th>
                        <th scope="col" class="num" style="text-align: right;">Pot. Telat/Alpha</th>
                        <th scope="col" class="num" style="text-align: right;">Pot. Kasbon</th>
                        <th scope="col" class="num" style="text-align: right;">Gaji Bersih</th>
                        <th scope="col" class="num" style="text-align: right;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($slipGaji as $s)
                        @php
                            $detailItem = $detailMap->get($s->karyawan_id);
                        @endphp
                        <tr>
                            <td>
                                <div class="font-bold text-[var(--fg)]">{{ $s->karyawan }}</div>
                                <div class="text-[0.6875rem] text-[var(--fg-subtle)]">{{ $detailItem?->karyawan?->nip ?? '-' }} &bull; {{ $s->jabatan }}</div>
                            </td>
                            <td>
                                <span class="pos-badge pos-badge-neutral">{{ $s->outlet }}</span>
                            </td>
                            <td style="text-align: center;" class="num font-semibold">
                                {{ $s->hari_hadir }} hari
                            </td>
                            <td style="text-align: right;" class="num text-[var(--fg-muted)]">
                                Rp {{ \App\Support\Angka::angka($s->gaji_pokok) }}
                            </td>
                            <td style="text-align: right;" class="num font-semibold text-emerald-600">
                                +Rp {{ \App\Support\Angka::angka($s->lembur) }}
                            </td>
                            <td style="text-align: right;" class="num font-semibold text-emerald-600">
                                +Rp {{ \App\Support\Angka::angka($s->tunjangan + $s->bonus_omset + $s->bonus_manual) }}
                            </td>
                            <td style="text-align: right;" class="num font-semibold text-rose-500">
                                -Rp {{ \App\Support\Angka::angka($s->potongan_telat + $s->potongan_alpha) }}
                            </td>
                            <td style="text-align: right;" class="num font-semibold text-rose-500">
                                -Rp {{ \App\Support\Angka::angka($s->potongan_lain ?? 0) }}
                            </td>
                            <td style="text-align: right;" class="num font-bold text-emerald-600">
                                Rp {{ \App\Support\Angka::angka($s->gaji_bersih) }}
                            </td>
                            <td style="text-align: right;" class="whitespace-nowrap">
                                @if($detailItem)
                                    @php
                                        $waSlip = 'https://wa.me/?text=' . urlencode("Slip gaji {$s->karyawan} ({$penggajian->keterangan}): bersih " . \App\Support\Angka::rupiah($s->gaji_bersih) . " (pokok " . \App\Support\Angka::rupiah($s->gaji_pokok) . ", hadir {$s->hari_hadir} hari).");
                                    @endphp
                                    <div class="inline-flex items-center gap-1.5">
                                        <a href="{{ route('web.karyawan.penggajian.slip', ['id' => $penggajian->id, 'detailId' => $detailItem->id]) }}" 
                                           target="_blank" class="pos-btn pos-btn-secondary pos-btn-sm" title="Cetak Slip Gaji">
                                            <i class="fa-solid fa-print" aria-hidden="true"></i> Slip
                                        </a>
                                        <a href="{{ $waSlip }}" target="_blank" rel="noopener noreferrer" class="pos-btn pos-btn-secondary pos-btn-sm" title="Kirim ringkas slip via WhatsApp" aria-label="Kirim slip {{ $s->karyawan }} via WhatsApp">
                                            <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                                        </a>
                                        @if($penggajian->status === 'draft')
                                            <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm"
                                                    data-edit-detail="{{ $detailItem->id }}"
                                                    data-nama="{{ $s->karyawan }}"
                                                    data-tunjangan="{{ (float) $detailItem->tunjangan }}"
                                                    data-potongan="{{ (float) $detailItem->potongan_lain }}"
                                                    data-bonus="{{ (float) $detailItem->bonus_manual }}"
                                                    data-catatan="{{ $detailItem->catatan ?? '' }}"
                                                    title="Edit Penyesuaian Tunjangan / Kasbon"
                                                    aria-label="Edit Penyesuaian {{ $s->karyawan }}">
                                                <i class="fa-solid fa-sliders" aria-hidden="true"></i>
                                            </button>
                                        @endif
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center text-[var(--fg-subtle)] py-8">
                                Belum ada perhitungan slip gaji. Silakan klik tombol "Hitung Ulang".
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Bonus & Reward Section -->
<div class="pos-card mb-5">
    <div class="pos-card-head">
        <div>
            <h3 class="pos-card-title flex items-center gap-2">
                <i class="fa-solid fa-gift text-[var(--primary)]" aria-hidden="true"></i>
                Bonus &amp; Reward Karyawan Periode Ini
            </h3>
            <p class="pos-card-sub">Daftar bonus kinerja atau reward insidental yang masuk ke perhitungan slip gaji periode ini</p>
        </div>
        @if($penggajian->status === 'draft')
            <button type="button" class="pos-btn pos-btn-primary pos-btn-sm ml-auto" data-modal-open="modalCatatBonus">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Bonus
            </button>
        @endif
    </div>

    <div class="pos-table-wrap">
        <div class="pos-table-scroll">
            <table class="pos-table display" style="width:100%">
                <thead>
                    <tr>
                        <th scope="col">Karyawan</th>
                        <th scope="col">Tanggal</th>
                        <th scope="col" class="num">Nominal Bonus</th>
                        <th scope="col">Alasan / Keterangan</th>
                        @if($penggajian->status === 'draft')
                            <th scope="col" class="num">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($bonuses as $b)
                        <tr>
                            <td>
                                <div class="pos-cell-title">{{ $b->karyawan->nama ?? '-' }}</div>
                                <div class="pos-cell-sub">{{ $b->karyawan->nip ? 'NIP: '.$b->karyawan->nip : 'ID #'.$b->karyawan_id }}</div>
                            </td>
                            <td class="text-xs text-[var(--fg-muted)]">
                                {{ \Carbon\Carbon::parse($b->tanggal)->format('d/m/Y') }}
                            </td>
                            <td class="num pos-cell-money font-bold text-emerald-600">
                                +{{ \App\Support\Angka::rupiah($b->jumlah) }}
                            </td>
                            <td class="text-xs text-[var(--fg)]">
                                {{ $b->alasan }}
                            </td>
                            @if($penggajian->status === 'draft')
                                <td class="num">
                                    <form action="{{ route('web.karyawan.bonus.destroy', $b->id) }}" method="POST" class="m-0"
                                          data-confirm-delete="bonus {{ \App\Support\Angka::rupiah($b->jumlah) }} untuk {{ $b->karyawan->nama ?? 'karyawan ini' }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="pos-btn pos-btn-danger pos-btn-sm pos-btn-icon" title="Hapus bonus">
                                            <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $penggajian->status === 'draft' ? 5 : 4 }}" class="text-center text-[var(--fg-subtle)] py-6">
                                Belum ada catatan bonus manual untuk periode ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Edit Penyesuaian Karyawan (GAJ-04) -->
<x-pos.modal id="modalEditDetail" title="Penyesuaian Manual Karyawan"
             subtitle="Atur tunjangan penyesuaian, kasbon cicilan, atau bonus manual individu"
             method="POST" validate>
    <x-slot:body>
        <div class="text-sm font-bold text-[var(--primary)] mb-3" id="labelDetailNama"></div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
            <div class="pos-field">
                <label class="pos-label" for="inputTunjangan">Tunjangan Tambahan (Rp)</label>
                <input type="number" step="any" name="tunjangan" id="inputTunjangan" class="pos-input num" min="0" value="0" inputmode="numeric">
            </div>
            <div class="pos-field">
                <label class="pos-label" for="inputBonusManual">Bonus Kinerja / Manual (Rp)</label>
                <input type="number" step="any" name="bonus_manual" id="inputBonusManual" class="pos-input num" min="0" value="0" inputmode="numeric">
            </div>
        </div>

        <div class="pos-field mb-4">
            <label class="pos-label" for="inputPotonganLain">Potongan Lain / Kasbon (Rp)</label>
            <input type="number" step="any" name="potongan_lain" id="inputPotonganLain" class="pos-input num" min="0" value="0" inputmode="numeric">
        </div>

        <div class="pos-field mb-2">
            <label class="pos-label" for="inputCatatan">Catatan Penyesuaian</label>
            <input type="text" name="catatan" id="inputCatatan" class="pos-input" placeholder="Contoh: Potongan kasbon cicilan ke-1" maxlength="255">
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Penyesuaian</button>
    </x-slot:footer>
</x-pos.modal>

<!-- Modal: Catat Bonus Karyawan -->
<x-pos.modal id="modalCatatBonus" title="Catat Bonus / Reward Karyawan" size="pos-modal-md"
             subtitle="Bonus manual ini akan otomatis diakumulasikan ke perhitungan slip gaji karyawan."
             :action="route('web.karyawan.bonus.store')" validate>
    <x-slot:body>
        <input type="hidden" name="penggajian_id" value="{{ $penggajian->id }}">
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="cb-karyawan">Pilih Karyawan <span class="req">*</span></label>
                <select name="karyawan_id" id="cb-karyawan" class="pos-select" data-tom-select required>
                    <option value="">-- Pilih Karyawan --</option>
                    @foreach($karyawanList as $k)
                        <option value="{{ $k->id }}">{{ $k->nama }} ({{ $k->jabatan ?? 'Crew' }})</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="cb-tanggal">Tanggal Bonus <span class="req">*</span></label>
                <input type="date" name="tanggal" id="cb-tanggal" class="pos-input"
                       value="{{ now()->toDateString() }}" required>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="cb-jumlah">Nominal Bonus (Rp) <span class="req">*</span></label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" step="0.01" min="1" name="jumlah" id="cb-jumlah" class="pos-input num"
                           required placeholder="Contoh: 150000">
                </div>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="cb-alasan">Alasan / Keterangan Bonus <span class="req">*</span></label>
                <input type="text" name="alasan" id="cb-alasan" class="pos-input" required maxlength="255"
                       placeholder="Contoh: Target penjualan harian tercapai, bonus lembur khusus">
            </div>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">
            <i class="fa-solid fa-gift" aria-hidden="true"></i> Simpan Bonus
        </button>
    </x-slot:footer>
</x-pos.modal>

<script>
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-edit-detail]');
        if (!btn) return;
        const detailId = btn.getAttribute('data-edit-detail');
        document.getElementById('labelDetailNama').textContent = 'Karyawan: ' + (btn.getAttribute('data-nama') || '');
        document.querySelector('#modalEditDetail form').action = "{{ url('/penggajian/' . $penggajian->id . '/detail') }}/" + detailId;
        document.getElementById('inputTunjangan').value = btn.getAttribute('data-tunjangan') || 0;
        document.getElementById('inputPotonganLain').value = btn.getAttribute('data-potongan') || 0;
        document.getElementById('inputBonusManual').value = btn.getAttribute('data-bonus') || 0;
        document.getElementById('inputCatatan').value = btn.getAttribute('data-catatan') || '';
        openModal('modalEditDetail');
    });
</script>
@endsection
