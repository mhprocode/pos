@extends('layouts.admin')

@section('title', 'Absensi')
@section('page_title', 'Absensi Karyawan')

@section('content')

<x-pos.page
    title="Absensi Karyawan"
    :subtitle="'Kehadiran pada ' . \App\Support\Angka::tanggalPanjang($tanggal) . '. Selisih antara jam kerja dan durasi shift biasanya berarti lupa clock out atau lembur yang tidak dicatat.'"
    icon="fa-solid fa-user-check">
    <x-slot:actions>
        @if(auth()->user()->bolehLihat('web.karyawan.index'))
            <a href="{{ route('web.karyawan.index') }}" class="pos-btn pos-btn-secondary">
                <i class="fa-solid fa-users" aria-hidden="true"></i> Data Karyawan
            </a>
        @endif
        @if(auth()->user()->boleh('web.karyawan.jadwal.store'))
            <button type="button" class="pos-btn pos-btn-secondary" data-modal-open="modalJadwal">
                <i class="fa-solid fa-calendar-week" aria-hidden="true"></i> Jadwal Shift
            </button>
        @endif
        @if(auth()->user()->boleh('web.karyawan.absensi.manual'))
            <button type="button" class="pos-btn pos-btn-primary" data-modal-open="modalAbsenManual">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Catat Manual
            </button>
        @endif
    </x-slot:actions>
</x-pos.page>

<div class="pos-kpis">
    <x-pos.kpi label="Total Tercatat" icon="fa-solid fa-list-check"
               counter="total" format="count" live hint="Pada tanggal ini" />

    <x-pos.kpi label="Hadir" icon="fa-solid fa-circle-check" tone="positive"
               counter="hadir" format="count" live hint="Status hadir" />

    <x-pos.kpi label="Izin" icon="fa-solid fa-user-clock" tone="info"
               counter="izin" format="count" live hint="Izin tercatat" />

    <x-pos.kpi label="Alpha" icon="fa-solid fa-user-xmark" tone="negative"
               counter="alpha" format="count" live hint="Tanpa keterangan" />

    <x-pos.kpi label="Belum Clock Out" icon="fa-solid fa-triangle-exclamation" tone="caution"
               counter="belum_pulang" format="count" live hint="Shift belum ditutup" />

    <x-pos.kpi label="Total Jam Kerja" icon="fa-solid fa-clock" tone="positive"
               counter="jam_kerja" format="angka" live hint="Akumulasi hari ini" />
</div>

<x-pos.filters>
    <x-pos.date name="tanggal" label="Tanggal" :value="$tanggal" id="absen-tanggal"
                width="w-[11rem]" />

    <x-pos.select name="status" label="Status" id="absen-status"
                  :options="['hadir' => 'Hadir', 'izin' => 'Izin', 'sakit' => 'Sakit', 'alpha' => 'Alpha', 'libur' => 'Libur']"
                  placeholder="Semua status" width="w-[11rem]" />
</x-pos.filters>

<x-pos.table
    id="absensi"
    :url="route('web.karyawan.absensi.data')"
    :search-param="null"
    :page-length="25"
    :filters="['tanggal' => '#absen-tanggal', 'status' => '#absen-status']"
    :columns="[
        ['data' => 'nama', 'title' => 'Karyawan', 'sortable' => true, 'mobile' => 'title'],
        ['data' => 'shift', 'title' => 'Shift', 'class' => 'nowrap'],
        ['data' => 'clock_in', 'title' => 'Masuk', 'sortable' => true, 'align' => 'right', 'class' => 'nowrap'],
        ['data' => 'clock_out', 'title' => 'Pulang', 'align' => 'right', 'class' => 'nowrap'],
        ['data' => 'durasi', 'title' => 'Durasi', 'sortable' => true, 'align' => 'right', 'mobile' => 'amount'],
        ['data' => 'status', 'title' => 'Status', 'align' => 'center', 'mobile' => 'status'],
    ]" />

{{-- ================= MODAL: CATAT ABSENSI MANUAL ================= --}}
<x-pos.modal id="modalAbsenManual" title="Catat Absensi Manual"
             subtitle="Untuk kasus saat scanner atau aplikasi di kasir gagal. Wajib disertai alasan agar bisa diaudit."
             :action="route('web.karyawan.absensi.manual')" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="am-karyawan">Karyawan <span class="req">*</span></label>
                <select id="am-karyawan" name="karyawan_id" class="pos-select" data-tom-select required>
                    <option value="">Pilih karyawan</option>
                    @foreach($karyawanList as $k)
                        <option value="{{ $k->id }}">{{ $k->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="am-shift">Shift <span class="req">*</span></label>
                <select id="am-shift" name="shift_id" class="pos-select" data-tom-select required>
                    <option value="">Pilih shift</option>
                    @foreach($shifts as $sh)
                        <option value="{{ $sh->id }}">{{ $sh->nama }} ({{ $sh->jam_mulai }} - {{ $sh->jam_selesai }})</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="am-tanggal">Tanggal <span class="req">*</span></label>
                <input type="text" id="am-tanggal" name="tanggal" class="pos-input" data-datepicker
                       value="{{ $tanggal }}" required>
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="am-masuk">Jam Masuk</label>
                <input type="time" id="am-masuk" name="clock_in" class="pos-input">
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="am-pulang">Jam Pulang</label>
                <input type="time" id="am-pulang" name="clock_out" class="pos-input">
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="am-status">Status <span class="req">*</span></label>
                <select id="am-status" name="status" class="pos-select" data-tom-select required>
                    <option value="hadir">Hadir</option>
                    <option value="izin">Izin</option>
                    <option value="sakit">Sakit</option>
                    <option value="alpha">Alpha</option>
                </select>
            </div>
            <div class="pos-field pos-col-8">
                <label class="pos-label" for="am-catatan">Alasan / Catatan <span class="req">*</span></label>
                <input type="text" id="am-catatan" name="catatan" class="pos-input" required maxlength="255"
                       placeholder="Contoh: HP rusak, forgot clock in">
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Absensi</button>
    </x-slot:footer>
</x-pos.modal>

{{-- ================= MODAL: JADWAL SHIFT ================= --}}
<x-pos.modal id="modalJadwal" title="Jadwal Shift Karyawan"
             subtitle="Jadwal ini yang dipakai untuk menentukan siapa expected hadir pada tanggal tertentu."
             :action="route('web.karyawan.jadwal.store')" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="jd-karyawan">Karyawan <span class="req">*</span></label>
                <select id="jd-karyawan" name="karyawan_id" class="pos-select" data-tom-select required>
                    <option value="">Pilih karyawan</option>
                    @foreach($karyawanList as $k)
                        <option value="{{ $k->id }}">{{ $k->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="jd-shift">Shift <span class="req">*</span></label>
                <select id="jd-shift" name="shift_id" class="pos-select" data-tom-select required>
                    <option value="">Pilih shift</option>
                    @foreach($shifts as $sh)
                        <option value="{{ $sh->id }}">{{ $sh->nama }} ({{ $sh->jam_mulai }} - {{ $sh->jam_selesai }})</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="jd-tanggal">Tanggal <span class="req">*</span></label>
                <input type="text" id="jd-tanggal" name="tanggal" class="pos-input" data-datepicker
                       value="{{ $tanggal }}" required>
            </div>
        </div>

        @if($jadwalList->isNotEmpty())
            <div class="pos-divider"></div>
            <p class="mb-2 text-xs font-extrabold uppercase tracking-wider text-[var(--fg-subtle)]">
                Jadwal Terdaftar ({{ $jadwalList->count() }})
            </p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-48 overflow-y-auto p-2 rounded-lg bg-[var(--pos-muted)] border border-[var(--pos-border)]">
                @foreach($jadwalList as $jd)
                    <div class="flex items-center justify-between p-2 rounded bg-[var(--surface)] border border-[var(--pos-border-subtle)] text-xs">
                        <span class="font-bold text-[var(--fg)]">{{ $jd->karyawan->nama ?? '-' }}</span>
                        <span class="pos-badge pos-badge-primary">{{ $jd->shift->nama ?? '-' }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Jadwal</button>
    </x-slot:footer>
</x-pos.modal>

@endsection