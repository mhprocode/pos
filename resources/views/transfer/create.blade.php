@extends('layouts.admin')

@section('title', 'Buat Transfer Stok')
@section('page_title', 'Buat Transfer Stok')

@section('content')

<x-pos.page
    title="Buat Transfer Stok"
    subtitle="Transfer disimpan sebagai draf dulu — stok baru bergerak setelah kamu menekan Proses. Jadi angka salah masih bisa dibetulkan tanpa mutasi apa pun."
    back="{{ route('web.transfer.index') }}"
    backLabel="Kembali ke Daftar Transfer"
    icon="fa-solid fa-right-left" />

<form action="{{ route('web.transfer.store') }}" method="POST" id="formTransfer">
    @csrf

    <div class="pos-card">
        <div class="pos-card-head">
            <h2 class="pos-card-title">Rute &amp; Tanggal</h2>
            <i class="fa-solid fa-route text-[var(--primary)]" aria-hidden="true"></i>
        </div>
        <div class="pos-card-body">
            <div class="flex flex-wrap gap-3">
                <div class="pos-field flex-1 min-w-[14rem]">
                    <label class="pos-label" for="tr-asal">Dari Outlet</label>
                    <select id="tr-asal" name="outlet_asal_id" class="pos-input" required>
                        @foreach($outlets as $o)
                            <option value="{{ $o->id }}" @selected((int) old('outlet_asal_id', 0) === (int) $o->id)>
                                {{ $o->nama }}
                            </option>
                        @endforeach
                    </select>
                    <span class="pos-hint">Stok akan berkurang di outlet ini.</span>
                </div>

                <div class="pos-field flex-1 min-w-[14rem]">
                    <label class="pos-label" for="tr-tujuan">Ke Outlet</label>
                    <select id="tr-tujuan" name="outlet_tujuan_id" class="pos-input" required>
                        <option value="">-- Pilih outlet tujuan --</option>
                        @foreach($outlets as $o)
                            <option value="{{ $o->id }}" @selected((int) old('outlet_tujuan_id', 0) === (int) $o->id)>
                                {{ $o->nama }}
                            </option>
                        @endforeach
                    </select>
                    <span class="pos-hint">Harus berbeda dari outlet asal.</span>
                </div>

                <div class="pos-field min-w-[11rem]">
                    <label class="pos-label" for="tr-tanggal">Tanggal</label>
                    <input type="date" id="tr-tanggal" name="tanggal" class="pos-input" required
                           value="{{ old('tanggal', now()->toDateString()) }}">
                </div>
            </div>

            <div class="pos-field mt-3">
                <label class="pos-label" for="tr-catatan">Catatan</label>
                <input type="text" id="tr-catatan" name="catatan" class="pos-input"
                       placeholder="Contoh: kiriman mingguan karena outlet pusat sedang kosong"
                       value="{{ old('catatan') }}">
            </div>
        </div>
    </div>

    <div class="pos-card mt-3">
        <div class="pos-card-head">
            <div class="min-w-0">
                <h2 class="pos-card-title">Bahan yang Dipindahkan</h2>
                <p class="pos-card-sub">Jumlah diisi dalam satuan stok (kg, pcs, liter). Stok outlet asal yang tersedia ditampilkan per bahan.</p>
            </div>
            <button type="button" class="pos-btn pos-btn-secondary" onclick="tambahRow()">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Baris
            </button>
        </div>

        <div class="pos-table-wrap">
            <div class="pos-table-scroll">
                <table class="pos-table">
                    <thead>
                        <tr>
                            <th scope="col">Bahan</th>
                            <th scope="col">Jumlah</th>
                            <th scope="col">Stok Asal</th>
                            <th scope="col">Catatan Item</th>
                            <th scope="col"><span class="sr-only">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody id="tr-body"></tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="mt-4 flex flex-wrap justify-end gap-2">
        <a href="{{ route('web.transfer.index') }}" class="pos-btn pos-btn-ghost">Batal</a>
        <button type="submit" class="pos-btn pos-btn-primary">
            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan sebagai Draf
        </button>
    </div>
</form>

<script>
    // Kedua bentuk data di bawah disusun di controller. Menulisnya langsung
    // sebagai directive Blade di dalam blok ini akan ikut dikompilasi, dan
    // directive-nya menghitung tanda kurung — gagal kalau isinya bersarang.
    const bahanUmum = @json($bahanJson);

    const bahanPerOutlet = @json($stokPerOutlet);

    let row = 0;

    function optionsHtml() {
        let html = '<option value="">-- Pilih bahan --</option>';
        bahanUmum.forEach(b => {
            html += `<option value="${b.id}" data-satuan="${b.satuan}">${b.nama} (${b.satuan})</option>`;
        });
        return html;
    }

    function stokAsal(bahanId) {
        const asal = parseInt(document.getElementById('tr-asal').value, 10);
        const perOutlet = bahanPerOutlet[bahanId];
        if (!perOutlet) return null;
        const jumlah = perOutlet[asal];
        return jumlah === undefined ? 0 : jumlah;
    }

    function tambahRow() {
        const tbody = document.getElementById('tr-body');
        const tr = document.createElement('tr');
        tr.id = 'tr-row-' + row;
        tr.innerHTML = `
            <td>
                <select name="bahan_id[]" class="pos-input" required aria-label="Pilih bahan"
                        onchange="perbaruiStok(${row})">
                    ${optionsHtml()}
                </select>
            </td>
            <td>
                <div class="pos-input-group">
                    <input type="number" step="0.001" min="0.001" name="jumlah[]" class="pos-input input-jumlah"
                           required placeholder="0" aria-label="Jumlah yang dipindahkan"
                           oninput="perbaruiStok(${row})">
                    <span class="pos-input-suffix satuan-${row}">-</span>
                </div>
            </td>
            <td class="stok-${row} text-xs font-semibold" style="color:var(--fg-subtle)">-</td>
            <td>
                <input type="text" name="item_catatan[]" class="pos-input" placeholder="Opsional"
                       aria-label="Catatan bahan ini">
            </td>
            <td>
                <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" onclick="hapusRow(${row})"
                        title="Hapus baris" aria-label="Hapus baris bahan ini">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </td>
        `;
        tbody.appendChild(tr);
        row++;
    }

    function perbaruiStok(index) {
        const tr = document.getElementById('tr-row-' + index);
        if (!tr) return;

        const sel = tr.querySelector('select');
        const opt = sel.options[sel.selectedIndex];
        const selBahan = document.querySelector('.satuan-' + index);
        const selStok = document.querySelector('.stok-' + index);

        // Baris yang bahannya belum dipilih belum punya satuan maupun stok.
        if (!opt || !opt.value) {
            if (selBahan) selBahan.textContent = '-';
            if (selStok) selStok.textContent = '-';
            return;
        }

        const satuan = opt.getAttribute('data-satuan') || '-';
        if (selBahan) selBahan.textContent = satuan;

        const jumlahResep = stokAsal(opt.value);
        if (!selStok) return;

        if (jumlahResep === null) {
            selStok.textContent = '-';
            return;
        }

        const bahan = bahanUmum.find(b => String(b.id) === opt.value);
        const stokSatuanStok = bahan && bahan.konversi > 0 ? jumlahResep / bahan.konversi : jumlahResep;
        selStok.textContent = formatJumlah(stokSatuanStok, 3) + ' ' + satuan;

        // Peringatan di sini hanya membantu; sp_proses_transfer yang
        // menjadi penentu terakhir dan menolak transfer kurang stok.
        const diminta = parseFloat(tr.querySelector('.input-jumlah').value || '0');
        if (diminta > stokSatuanStok) {
            selStok.style.color = 'var(--negative-600)';
            selStok.textContent += ' — kurang!';
        } else {
            selStok.style.color = 'var(--fg-subtle)';
        }
    }

    function hapusRow(index) {
        const tr = document.getElementById('tr-row-' + index);
        if (tr) tr.remove();
        if (document.querySelectorAll('#tr-body tr').length === 0) {
            tambahRow();
        }
    }

    function formatJumlah(n, desimal) {
        return new Intl.NumberFormat('id-ID', { maximumFractionDigits: desimal }).format(n || 0);
    }

    function sinkronOutletTujuan() {
        const asalVal = document.getElementById('tr-asal').value;
        const tujuanSel = document.getElementById('tr-tujuan');
        if (!tujuanSel) return;
        Array.from(tujuanSel.options).forEach(opt => {
            if (!opt.value) return;
            const sama = opt.value === asalVal;
            opt.disabled = sama;
            if (sama && tujuanSel.value === asalVal) {
                tujuanSel.value = '';
            }
        });
    }

    // Ganti outlet asal = stok tersedia tiap bahan ikut berubah, jadi semua
    // baris dihitung ulang.
    document.getElementById('tr-asal').addEventListener('change', () => {
        sinkronOutletTujuan();
        document.querySelectorAll('#tr-body tr').forEach((tr) => {
            perbaruiStok(Number(tr.id.replace('tr-row-', '')));
        });
    });

    document.getElementById('formTransfer').addEventListener('submit', function (e) {
        const asal = document.getElementById('tr-asal').value;
        const tujuan = document.getElementById('tr-tujuan').value;
        const toast = (judul, pesan) => {
            if (window.UI?.toast?.warning) window.UI.toast.warning(judul, pesan);
            else if (window.createToast) window.createToast('warning', judul, pesan);
        };
        if (!tujuan) {
            e.preventDefault();
            toast('Outlet tujuan belum dipilih', 'Silakan pilih outlet tujuan transfer.');
            return;
        }
        if (asal === tujuan) {
            e.preventDefault();
            toast('Outlet tidak valid', 'Outlet asal dan outlet tujuan tidak boleh sama.');
            return;
        }

        const rows = document.querySelectorAll('#tr-body tr');
        let barisValid = 0;
        rows.forEach(tr => {
            const sel = tr.querySelector('select[name="bahan_id[]"]');
            const qty = tr.querySelector('input[name="jumlah[]"]');
            if (sel && sel.value && qty && parseFloat(qty.value) > 0) {
                barisValid++;
            }
        });

        if (barisValid === 0) {
            e.preventDefault();
            toast('Bahan belum lengkap', 'Silakan pilih minimal satu bahan dengan jumlah transfer yang valid.');
            return;
        }
    });

    sinkronOutletTujuan();

    // Satu baris kosong supaya halaman tidak pernah terlihat seperti form
    // yang belum diisi.
    tambahRow();
</script>

@endsection
