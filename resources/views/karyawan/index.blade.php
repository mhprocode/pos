@extends('layouts.admin')

@section('title', 'Karyawan')
@section('page_title', 'Karyawan')

@section('content')

<x-pos.page
    title="Karyawan"
    subtitle="Data tenaga kerja, jabatan, dan tipe gaji. Angka kehadiran di sebelah kanan adalah rekap bulan berjalan."
    icon="fa-solid fa-users">
    <x-slot:actions>
        <a href="{{ route('web.karyawan.absensi') }}" class="pos-btn pos-btn-secondary">
            <i class="fa-solid fa-user-check" aria-hidden="true"></i> Absensi
        </a>
        <a href="{{ route('web.karyawan.penggajian') }}" class="pos-btn pos-btn-secondary">
            <i class="fa-solid fa-money-check-dollar" aria-hidden="true"></i> Penggajian
        </a>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-open="modalCatatBonus">
            <i class="fa-solid fa-gift" aria-hidden="true"></i> Catat Bonus
        </button>
        <button type="button" class="pos-btn pos-btn-primary" data-modal-open="modalKaryawan">
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Karyawan
        </button>
    </x-slot:actions>
</x-pos.page>

<div class="pos-kpis">
    <x-pos.kpi label="Total Karyawan" icon="fa-solid fa-users"
               counter="total" format="count" live hint="Aktif dan nonaktif" />

    <x-pos.kpi label="Karyawan Aktif" icon="fa-solid fa-circle-check" tone="positive"
               counter="aktif" format="count" live hint="Masih bekerja" />

    <x-pos.kpi label="Beban Gaji / Bulan" icon="fa-solid fa-money-bill-wave" tone="info"
               counter="gaji_bulanan" format="rupiah" live hint="Gaji pokok aktif" />

    <x-pos.kpi label="Hari Kehadiran" icon="fa-solid fa-calendar-check"
               counter="hadir" format="count" live hint="Akumulasi bulan ini" />

    <x-pos.kpi label="Hari Alpha" icon="fa-solid fa-user-xmark" tone="negative"
               counter="alpha" format="count" live hint="Tanpa keterangan" />
</div>

<x-pos.filters>
    <x-pos.select name="status" label="Status" id="karyawan-status"
                  :options="['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif']"
                  placeholder="Semua status" width="w-[11rem]" />

    <x-pos.select name="jabatan" label="Jabatan" id="karyawan-jabatan"
                  :options="['Kasir' => 'Kasir', 'Crew' => 'Crew', 'Supervisor' => 'Supervisor']"
                  placeholder="Semua jabatan" width="w-[12rem]" />
</x-pos.filters>

<x-pos.table
    id="karyawan"
    :url="route('web.karyawan.data')"
    search-param="q"
    search-placeholder="Cari nama, NIP, atau jabatan…"
    :page-length="25"
    :order="[[0, 'asc']]"
    :filters="['status' => '#karyawan-status', 'jabatan' => '#karyawan-jabatan']"
    :columns="[
        ['data' => 'nama', 'title' => 'Nama', 'sortable' => true, 'mobile' => 'title'],
        ['data' => 'outlet', 'title' => 'Outlet', 'sortable' => true, 'mobile' => 'sub'],
        ['data' => 'jabatan', 'title' => 'Jabatan', 'sortable' => true],
        ['data' => 'gaji', 'title' => 'Gaji Pokok', 'sortable' => true, 'align' => 'right'],
        ['data' => 'hadir', 'title' => 'Kehadiran Bulan Ini', 'align' => 'right'],
        ['data' => 'status', 'title' => 'Status', 'align' => 'center', 'mobile' => 'status'],
        ['data' => 'aksi', 'title' => '', 'sortable' => false, 'mobile' => 'action'],
    ]" />

<x-pos.modal id="modalKaryawan" title="Tambah Karyawan" size="pos-modal-lg"
             :action="route('web.karyawan.store')" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="k-nama">Nama Lengkap <span class="req">*</span></label>
                <input type="text" id="k-nama" name="nama" class="pos-input" required maxlength="100">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="k-nip">NIP</label>
                <input type="text" id="k-nip" name="nip" class="pos-input" maxlength="30">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="k-outlet">Outlet <span class="req">*</span></label>
                <select id="k-outlet" name="outlet_id" class="pos-select" data-tom-select required>
                    <option value="">Pilih outlet</option>
                    @foreach($outlets as $ot)
                        <option value="{{ $ot->id }}">{{ $ot->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="k-jabatan">Jabatan <span class="req">*</span></label>
                <input type="text" id="k-jabatan" name="jabatan" class="pos-input" value="Crew" required maxlength="50">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="k-telepon">No. Telepon</label>
                <input type="text" id="k-telepon" name="no_telepon" class="pos-input" maxlength="20">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="k-masuk">Tanggal Masuk <span class="req">*</span></label>
                <input type="text" id="k-masuk" name="tanggal_masuk" class="pos-input" data-datepicker value="{{ now()->toDateString() }}">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="k-tipe">Tipe Gaji <span class="req">*</span></label>
                <select id="k-tipe" name="tipe_gaji" class="pos-select" data-tom-select required>
                    <option value="bulanan">Bulanan</option>
                    <option value="harian">Harian</option>
                    <option value="per_jam">Per Jam</option>
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="k-gaji">Gaji Pokok <span class="req">*</span></label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" id="k-gaji" name="gaji_pokok" class="pos-input" step="0.01" min="0" required>
                </div>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="k-lembur">Tarif Lembur / Jam</label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" id="k-lembur" name="tarif_lembur_per_jam" class="pos-input" step="0.01" min="0" value="0">
                </div>
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Karyawan</button>
    </x-slot:footer>
</x-pos.modal>

<x-pos.modal id="modalEditKaryawan" title="Edit Karyawan" size="pos-modal-lg" method="PUT">
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="ke-nama">Nama Lengkap <span class="req">*</span></label>
                <input type="text" id="ke-nama" name="nama" class="pos-input" required maxlength="100">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="ke-nip">NIP</label>
                <input type="text" id="ke-nip" name="nip" class="pos-input" maxlength="30">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="ke-outlet">Outlet <span class="req">*</span></label>
                <select id="ke-outlet" name="outlet_id" class="pos-select" data-tom-select required>
                    <option value="">Pilih outlet</option>
                    @foreach($outlets as $ot)
                        <option value="{{ $ot->id }}">{{ $ot->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="ke-jabatan">Jabatan <span class="req">*</span></label>
                <input type="text" id="ke-jabatan" name="jabatan" class="pos-input" required maxlength="50">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="ke-telepon">No. Telepon</label>
                <input type="text" id="ke-telepon" name="no_telepon" class="pos-input" maxlength="20">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="ke-masuk">Tanggal Masuk <span class="req">*</span></label>
                <input type="text" id="ke-masuk" name="tanggal_masuk" class="pos-input" data-datepicker>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="ke-tipe">Tipe Gaji <span class="req">*</span></label>
                <select id="ke-tipe" name="tipe_gaji" class="pos-select" data-tom-select required>
                    <option value="bulanan">Bulanan</option>
                    <option value="harian">Harian</option>
                    <option value="per_jam">Per Jam</option>
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="ke-gaji">Gaji Pokok <span class="req">*</span></label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" id="ke-gaji" name="gaji_pokok" class="pos-input" step="0.01" min="0" required>
                </div>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="ke-lembur">Tarif Lembur / Jam</label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" id="ke-lembur" name="tarif_lembur_per_jam" class="pos-input" step="0.01" min="0">
                </div>
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Perubahan</button>
    </x-slot:footer>
</x-pos.modal>

<x-pos.modal id="modalCatatBonus" title="Catat Bonus / Reward Karyawan" size="pos-modal-md"
             :action="route('web.karyawan.bonus.store')" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="cb-karyawan">Pilih Karyawan <span class="req">*</span></label>
                <select id="cb-karyawan" name="karyawan_id" class="pos-select" data-tom-select required>
                    <option value="">Pilih karyawan</option>
                    @foreach($karyawanList as $k)
                        <option value="{{ $k->id }}">{{ $k->nama }} ({{ $k->jabatan }} - {{ $k->outlet->nama ?? 'Outlet' }})</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="cb-tgl">Tanggal Bonus <span class="req">*</span></label>
                <input type="text" id="cb-tgl" name="tanggal" class="pos-input" data-datepicker value="{{ now()->toDateString() }}" required>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="cb-nominal">Nominal Bonus (Rp) <span class="req">*</span></label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" id="cb-nominal" name="jumlah" class="pos-input" step="1000" min="1" required placeholder="0">
                </div>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="cb-ket">Alasan / Keterangan Bonus <span class="req">*</span></label>
                <input type="text" id="cb-ket" name="alasan" class="pos-input" required maxlength="255" placeholder="Contoh: Bonus target omset, reward kinerja">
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

<script type="application/json" data-row-action>
{ "modalEditKaryawan": {
    "attr": "data-edit-karyawan",
    "actionBase": "{{ url('/karyawan') }}/",
    "fields": {
        "ke-nama": "nama", "ke-nip": "nip", "ke-outlet": "outlet_id",
        "ke-jabatan": "jabatan", "ke-telepon": "no_telepon",
        "ke-masuk": "tanggal_masuk", "ke-tipe": "tipe_gaji",
        "ke-gaji": "gaji_pokok", "ke-lembur": "tarif_lembur"
    }
} }
</script>

@endsection