@extends('layouts.admin')

@php
    $ubah = isset($pembelian);
    $itemAwal = $ubah
        ? $pembelian->items->map(fn ($i) => [
            'bahan_id' => (int) $i->bahan_id,
            'jumlah' => (float) $i->jumlah,
            'harga_satuan' => (float) $i->harga_satuan,
        ])->values()
        : collect();
@endphp

@section('title', $ubah ? 'Ubah Draft Pengadaan' : 'Buat Pengadaan Bahan')
@section('page_title', $ubah ? 'Ubah Draft Pengadaan / Pembelian' : 'Form Pengadaan / Pembelian Bahan')

@section('content')

<x-pos.page
    :title="$ubah ? 'Ubah Draft Pengadaan' : 'Form Pengadaan / Pembelian Bahan'"
    :subtitle="$ubah ? 'Koreksi rincian faktur atau daftar bahan pada draft pengadaan #' . str_pad($pembelian->id, 5, '0', STR_PAD_LEFT) : 'Catat pembelian bahan baku dari supplier. Stok baru bertambah setelah barang diterima.'"
    :back="$ubah ? route('web.pembelian.show', $pembelian->id) : route('web.pembelian.index')"
    :back-label="'Daftar Pembelian'"
    icon="fa-solid fa-truck-ramp-box" />

<form action="{{ $ubah ? route('web.pembelian.update', $pembelian->id) : route('web.pembelian.store') }}" method="POST" id="formPembelian">
    @csrf
    @if ($ubah)
        @method('PUT')
    @endif

    <!-- Header Form -->
    <div class="pos-card mb-5">
        <div class="pos-card-head">
            <div>
                <h2 class="pos-card-title">Informasi Faktur &amp; Pengiriman</h2>
                <p class="pos-card-sub">Data penerima, tanggal nota, dan identitas vendor supplier</p>
            </div>
        </div>

        <div class="pos-card-body">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                <div class="pos-field">
                    <label class="pos-label font-bold text-xs" for="pembelian-outlet">
                        <i class="fa-solid fa-store mr-1 text-[var(--primary)]" aria-hidden="true"></i> Outlet Penerima <span class="text-rose-500">*</span>
                    </label>
                    <select name="outlet_id" id="pembelian-outlet" class="pos-select" required>
                        @foreach($outlets as $ot)
                            <option value="{{ $ot->id }}" @selected($ubah && (int) $pembelian->outlet_id === (int) $ot->id)>
                                {{ $ot->nama ?? $ot->nama_outlet }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="pos-field">
                    <label class="pos-label font-bold text-xs" for="pembelian-tanggal">
                        <i class="fa-regular fa-calendar mr-1 text-[var(--primary)]" aria-hidden="true"></i> Tanggal Pembelian <span class="text-rose-500">*</span>
                    </label>
                    <input type="date" name="tanggal" id="pembelian-tanggal" class="pos-input" required
                           value="{{ old('tanggal', $ubah ? $pembelian->tanggal->toDateString() : date('Y-m-d')) }}">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                <div class="pos-field">
                    <label class="pos-label font-bold text-xs" for="pembelian-supplier">
                        <i class="fa-solid fa-truck-field mr-1 text-[var(--primary)]" aria-hidden="true"></i> Supplier Terdaftar
                    </label>
                    <select name="supplier_id" id="pembelian-supplier" class="pos-select" data-tom-select>
                        <option value="">— Tanpa supplier / lain-lain —</option>
                        @foreach(($suppliers ?? collect()) as $sup)
                            <option value="{{ $sup->id }}" @selected($ubah && (int) ($pembelian->supplier_id ?? 0) === (int) $sup->id)>
                                {{ $sup->nama }}
                            </option>
                        @endforeach
                    </select>
                    <span class="pos-hint">Pilih dari master supplier yang ada.</span>
                </div>

                <div class="pos-field">
                    <label class="pos-label font-bold text-xs" for="pembelian-supplier-nama">
                        <i class="fa-solid fa-user-plus mr-1 text-[var(--primary)]" aria-hidden="true"></i> Nama Supplier Baru (opsional)
                    </label>
                    <input type="text" name="nama_supplier" id="pembelian-supplier-nama" class="pos-input"
                           placeholder="Isi bila supplier belum ada di daftar"
                           value="{{ old('nama_supplier', $ubah ? ($pembelian->supplier_id ? '' : $pembelian->nama_supplier) : '') }}">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="pos-field">
                    <label class="pos-label font-bold text-xs" for="pembelian-faktur">
                        <i class="fa-solid fa-file-invoice mr-1 text-[var(--primary)]" aria-hidden="true"></i> Nomor Faktur / Nota Supplier
                    </label>
                    <input type="text" name="no_faktur" id="pembelian-faktur" class="pos-input"
                           placeholder="Nomor nota dari penjual"
                           value="{{ old('no_faktur', $ubah ? $pembelian->no_faktur : '') }}">
                </div>

                <div class="pos-field">
                    <label class="pos-label font-bold text-xs" for="pembelian-catatan">
                        <i class="fa-regular fa-note-sticky mr-1 text-[var(--primary)]" aria-hidden="true"></i> Catatan Tambahan
                    </label>
                    <input type="text" name="catatan" id="pembelian-catatan" class="pos-input"
                           placeholder="Keterangan pengiriman, tempo bayar, dll."
                           value="{{ old('catatan', $ubah ? $pembelian->catatan : '') }}">
                </div>
            </div>
        </div>
    </div>

    <!-- Items Table -->
    <div class="pos-card mb-5">
        <div class="pos-card-head flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="pos-card-title">Daftar Bahan Yang Dibeli</h2>
                <p class="pos-card-sub">Input jumlah dalam Satuan Stok (kg, botol, pcs, dus)</p>
            </div>
            <button type="button" class="pos-btn pos-btn-primary pos-btn-sm w-full sm:w-auto justify-center" onclick="addItemRow()">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Baris Bahan
            </button>
        </div>

        <div class="pos-table-wrap">
            <div class="pos-table-scroll">
                <table class="pos-table display" id="itemsTable" style="width:100%">
                    <thead>
                        <tr>
                            <th scope="col" style="width: 38%;">Bahan Baku</th>
                            <th scope="col" style="width: 22%;">Jumlah (Satuan Stok)</th>
                            <th scope="col" class="num" style="width: 20%; text-align: right;">Harga Satuan (Rp)</th>
                            <th scope="col" class="num" style="width: 15%; text-align: right;">Subtotal</th>
                            <th scope="col" style="width: 5%; text-align: center;"><span class="sr-only">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody id="itemsBody">
                        <!-- Dynamic rows inserted here -->
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3" class="text-right font-bold text-[var(--fg)] text-sm" style="text-align: right;">
                                Total Keseluruhan Pengadaan:
                            </td>
                            <td class="text-right font-extrabold text-[var(--primary)] text-base num" id="grandTotalLabel" style="text-align: right;">
                                Rp 0
                            </td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <div class="flex flex-col-reverse sm:flex-row sm:items-center justify-end gap-3 mt-4">
        <a href="{{ $ubah ? route('web.pembelian.show', $pembelian->id) : route('web.pembelian.index') }}"
           class="pos-btn pos-btn-secondary w-full sm:w-auto justify-center">
            Batal
        </a>
        <button type="submit" class="pos-btn pos-btn-primary w-full sm:w-auto justify-center !py-2.5 font-bold">
            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
            {{ $ubah ? 'Simpan Perubahan Draft' : 'Simpan Draft Pembelian' }}
        </button>
    </div>
</form>

<script>
    const bahanOptions = [
        @foreach($bahanList as $b)
            { id: {{ $b->id_bahan }}, nama: "{{ addslashes($b->nama_bahan) }}", satuan: "{{ $b->satuan_stok }}", hargaTerakhir: {{ (float)$b->harga_beli_terakhir }} },
        @endforeach
    ];

    const itemAwal = @json($itemAwal);
    let rowCount = 0;

    function addItemRow(bahanId = null, jumlah = null, harga = null) {
        const tbody = document.getElementById('itemsBody');
        const tr = document.createElement('tr');
        tr.id = 'row_' + rowCount;
        const index = rowCount;

        let optionsHtml = '<option value="">-- Pilih Bahan Baku --</option>';
        bahanOptions.forEach(b => {
            optionsHtml += `<option value="${b.id}" data-satuan="${b.satuan}" data-harga="${b.hargaTerakhir}">${b.nama} (${b.satuan})</option>`;
        });

        tr.innerHTML = `
            <td class="pos-item-col-bahan">
                <label class="pos-label text-xs sm:hidden mb-1 font-bold">Bahan Baku</label>
                <select name="items[${rowCount}][bahan_id]" class="pos-select select-bahan w-full" required
                        aria-label="Pilih Bahan Baku" onchange="onBahanChange(${rowCount})">
                    ${optionsHtml}
                </select>
            </td>
            <td class="pos-item-col-qty">
                <label class="pos-label text-xs sm:hidden mb-1 font-bold">Jumlah (Satuan Stok)</label>
                <div style="position: relative;">
                    <input type="number" step="0.001" name="items[${rowCount}][jumlah]" class="pos-input input-qty w-full" 
                           placeholder="0" required min="0.001" aria-label="Jumlah Bahan"
                           oninput="calculateRow(${rowCount})" style="padding-right: 3.5rem;">
                    <span id="satuan_${rowCount}" class="num text-xs font-semibold text-[var(--fg-subtle)]"
                          style="position: absolute; right: 0.75rem; top: 50%; transform: translateY(-50%);">-</span>
                </div>
            </td>
            <td class="pos-item-col-harga">
                <label class="pos-label text-xs sm:hidden mb-1 font-bold">Harga Beli Satuan (Rp)</label>
                <input type="number" name="items[${rowCount}][harga_satuan]" class="pos-input input-harga num w-full" 
                       placeholder="0" required min="0" aria-label="Harga Beli Satuan"
                       style="text-align: right;" oninput="calculateRow(${rowCount})">
            </td>
            <td class="pos-item-col-subtotal" style="text-align: right;">
                <div class="flex items-center justify-between sm:justify-end gap-2">
                    <span class="text-xs font-bold text-[var(--fg-muted)] sm:hidden">Subtotal:</span>
                    <span class="font-extrabold text-[var(--primary)] sm:text-[var(--fg)] text-sm num" id="subtotal_${rowCount}">Rp 0</span>
                </div>
            </td>
            <td class="pos-item-col-aksi" style="text-align: center;">
                <button type="button" class="pos-btn pos-btn-ghost pos-btn-icon text-rose-500 hover:text-rose-700"
                        onclick="removeRow(${rowCount})" title="Hapus Baris" aria-label="Hapus baris bahan">
                    <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                </button>
            </td>
        `;

        tbody.appendChild(tr);

        if (bahanId !== null) {
            tr.querySelector('.select-bahan').value = String(bahanId);
            onBahanChange(index);
            if (jumlah !== null) tr.querySelector('.input-qty').value = jumlah;
            if (harga !== null) tr.querySelector('.input-harga').value = harga;
            calculateRow(index);
        }

        rowCount++;
    }

    function onBahanChange(index) {
        const row = document.getElementById('row_' + index);
        const sel = row.querySelector('.select-bahan');
        const opt = sel.options[sel.selectedIndex];
        if (!opt || !opt.value) return;

        const satuan = opt.getAttribute('data-satuan') || '-';
        const harga = opt.getAttribute('data-harga') || 0;

        document.getElementById('satuan_' + index).textContent = satuan;
        const hargaInput = row.querySelector('.input-harga');
        if (!hargaInput.value || parseFloat(hargaInput.value) === 0) {
            hargaInput.value = Math.round(parseFloat(harga));
        }

        calculateRow(index);
    }

    function calculateRow(index) {
        const row = document.getElementById('row_' + index);
        if (!row) return;

        const qty = parseFloat(row.querySelector('.input-qty').value) || 0;
        const harga = parseFloat(row.querySelector('.input-harga').value) || 0;
        const subtotal = Math.round(qty * harga);

        document.getElementById('subtotal_' + index).textContent = 'Rp ' + subtotal.toLocaleString('id-ID');
        calculateGrandTotal();
    }

    function calculateGrandTotal() {
        let total = 0;
        document.querySelectorAll('#itemsBody tr').forEach(row => {
            const qty = parseFloat(row.querySelector('.input-qty')?.value) || 0;
            const harga = parseFloat(row.querySelector('.input-harga')?.value) || 0;
            total += (qty * harga);
        });

        document.getElementById('grandTotalLabel').textContent = 'Rp ' + Math.round(total).toLocaleString('id-ID');
    }

    function removeRow(index) {
        const row = document.getElementById('row_' + index);
        if (row) {
            row.remove();
            calculateGrandTotal();
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        if (itemAwal.length) {
            itemAwal.forEach(item => addItemRow(item.bahan_id, item.jumlah, item.harga_satuan));
        } else {
            addItemRow();
        }
        calculateGrandTotal();
    });
</script>
@endsection
