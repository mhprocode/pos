/*
 * Perilaku tambahan pada modal yang butuh sedikit logika.
 *
 * Modul ini hanya berisi hal yang benar-benar spesifik halaman: pratinjau
 * selisih saat koreksi opname, sinkronisasi outlet ke form tersembunyi,
 * berpindah kolom aturan bonus, dan jadwal jam buka 7 hari.
 * Pengisian field lainnya lewat peta JSON data-row-action (lihat row-actions.js),
 * bukan lewat handler per halaman.
 */

const num = (n, d = 2) =>
    Number(n).toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d });

/**
 * Pratinjau selisih stok fisik vs stok sistem.
 *
 * Angka selisih sengaja ditampilkan SEBELUM disimpan. Pertanyaan "selisihnya
 * plus atau minus, dan berapa?" selalu muncul saat opname — dan jawaban itu
 * baru terlihat setelah mutasi tercatat, terlambat untuk mencegahnya.
 */
export function initKoreksiPreview() {
    const input = document.getElementById('k-fisik');
    const hint = document.getElementById('k-selisih');
    const satuanEl = document.getElementById('k-satuan');
    const sistemEl = document.getElementById('k-sistem');
    if (!input || !hint) return;

    let stokSistem = 0;
    let satuan = '';

    const hitung = () => {
        const fisik = parseFloat(input.value);
        if (Number.isNaN(fisik)) {
            hint.textContent = '';
            hint.className = 'pos-hint';
            return;
        }
        const selisih = fisik - stokSistem;
        if (Math.abs(selisih) < 0.0001) {
            hint.textContent = 'Sama dengan stok sistem — tidak ada perubahan yang dicatat.';
            hint.className = 'pos-hint';
            return;
        }
        const arah = selisih > 0 ? 'bertambah' : 'berkurang';
        hint.textContent = `Stok akan ${arah} ${num(Math.abs(selisih))} ${satuan} dan tercatat sebagai mutasi.`;
        hint.className =
            'pos-hint font-semibold ' +
            (selisih > 0 ? 'text-[var(--positive-700)]' : 'text-[var(--negative-700)]');
    };

    input.addEventListener('input', hitung);

    document.body.addEventListener('row-action', (e) => {
        if (e.detail.modalId !== 'modalKoreksi') return;
        const { data } = e.detail;
        stokSistem = Number(data.stok ?? 0);
        satuan = data.satuan ?? '';

        if (satuanEl) satuanEl.textContent = satuan;
        if (sistemEl) sistemEl.value = `${num(stokSistem)} ${satuan}`;
        input.value = stokSistem;
        hitung();
    });
}

/**
 * Stok minimum per outlet.
 *
 * Satu angka minimum berlaku untuk satu outlet, jadi modalnya harus bisa
 * menjawab "kalau saya isi ini, apakah bahan ini langsung menipis?
 * Berapa bawaan bahannya?" — tanpa menutup modal dan mencari di tabel.
 * Petunjuknya berubah saat diketik, dan peringatan muncul sebelum disimpan,
 * bukan sesudah.
 */
export function initMinimumOutlet() {
    const input = document.getElementById('m-minimum');
    const hint = document.getElementById('m-hint');
    const peringatan = document.getElementById('m-peringatan');
    if (!input || !hint) return;

    let bawaan = 0;
    let stok = 0;

    const hitung = () => {
        const nilai = parseFloat(input.value);

        if (Number.isNaN(nilai)) {
            hint.innerHTML = 'Isi <strong>0</strong> untuk kembali memakai bawaan bahan.';
            if (peringatan) peringatan.hidden = true;
            return;
        }

        // 0 = pakai bawaan bahan, bukan "minimum nol" — dua hal yang berbeda.
        const efektif = nilai > 0 ? nilai : bawaan;

        hint.innerHTML =
            nilai > 0
                ? `Berlaku mulai sekarang. Bawaan bahan (${num(bawaan)}) tidak berubah, jadi outlet lain tetap memakainya.`
                : `Bahan ini akan kembali memakai bawaan <strong>${num(bawaan)}</strong> seperti outlet lain.`;

        if (peringatan) {
            const menipis = stok <= efektif;
            peringatan.hidden = !menipis;
        }
    };

    input.addEventListener('input', hitung);

    document.body.addEventListener('row-action', (e) => {
        if (e.detail.modalId !== 'modalMinimum') return;
        const { data } = e.detail;

        bawaan = Number(data.minimum_bawaan ?? 0);
        stok = Number(data.stok ?? 0);

        const stokEl = document.getElementById('m-stok');
        const bawaanEl = document.getElementById('m-bawaan');
        const satuanEl = document.getElementById('m-satuan');

        // Bahan yang sudah punya angka khusus ditampilkan angkanya; yang masih
        // bawaan dikosongkan supaya mengetik angka baru tidak menghapus nol di
        // belakangnya (0 di depan "12" jadi "012").
        input.value = data.minimum_khusus ? (data.minimum ?? '') : '';

        if (satuanEl) satuanEl.textContent = data.satuan ?? '—';
        if (stokEl) stokEl.value = `${num(stok)} ${data.satuan ?? ''}`.trim();
        if (bawaanEl) bawaanEl.value = `${num(bawaan)} ${data.satuan ?? ''}`.trim();

        hitung();
    });
}

/**
 * Outlet yang sedang dibuka ikut masuk ke form koreksi / catat rusak.
 *
 * Form memakai POST biasa (bukan fetch), jadi proses penuh akan membuang filter
 * yang sedang diketik user — memaksa mengetik ulang. Menyalin nilai outlet ke
 * hidden input menjaga filter tetap utuh.
 */
export function initOutletSync() {
    document.querySelectorAll('[data-outlet-sync]').forEach((modal) => {
        const select = document.querySelector('[data-outlet-switch] select');
        const target = modal.querySelector('input[name="outlet_id"]');
        if (!select || !target) return;

        const salin = () => {
            target.value = select.value;
        };
        salin();
        select.addEventListener('change', salin);
    });
}

/**
 * Pratinjau selisih laci kas saat menghitung uang fisik.
 *
 * Angka "seharusnya" selalu ditampilkan di atas input — kalau tidak, kasir
 * baru tahu selisihnya setelah menutup shift, dan pada titik itu uang sudah
 * tidak bisa dikembalikan ke laci.
 */
function initKasPreview() {
    const input = document.getElementById('tk-fisik');
    const hint = document.getElementById('tk-selisih');
    const harusnya = document.getElementById('tk-harusnya');
    if (!input || !hint) return;

    const rupiah = (n) =>
        'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');

    let target = 0;

    const hitung = () => {
        const fisik = parseFloat(input.value);
        if (Number.isNaN(fisik)) {
            hint.textContent = '';
            hint.className = 'pos-hint';
            return;
        }
        const selisih = fisik - target;
        if (Math.abs(selisih) < 0.5) {
            hint.textContent = 'Uang fisik cocok dengan yang seharusnya.';
            hint.className = 'pos-hint font-semibold text-[var(--positive-700)]';
            return;
        }
        const arah = selisih > 0 ? 'lebih banyak' : 'kurang';
        hint.textContent = `Uang fisik ${arah} ${rupiah(Math.abs(selisih))} dari seharusnya — isi kolom penjelasan.`;
        hint.className = 'pos-hint font-semibold text-[var(--negative-700)]';
    };

    input.addEventListener('input', hitung);

    document.body.addEventListener('row-action', (e) => {
        if (e.detail.modalId !== 'modalTutupKas') return;
        const d = e.detail.data;
        // Semua nilai dari server opsional; jika tidak ada, biarkan nilai
        // lama/placeholder. Lebih robust daripada melempar error atau
        // membuat preview kosong.
        target = Number(d.seharusnya ?? d.kas_seharusnya ?? 0);
        if (harusnya) harusnya.textContent = rupiah(target);
        const modalEl = document.getElementById('tk-modal');
        const tunaiEl = document.getElementById('tk-tunai');
        const rowModal = document.getElementById('row-modal');
        const rowTunai = document.getElementById('row-tunai');
        if (modalEl && Number.isFinite(Number(d.modal ?? d.modal_awal ?? NaN))) {
            modalEl.textContent = rupiah(Number(d.modal ?? d.modal_awal));
            if (rowModal) rowModal.style.display = '';
        }
        if (tunaiEl && Number.isFinite(Number(d.tunai ?? d.penjualan_tunai ?? NaN))) {
            tunaiEl.textContent = '+ ' + rupiah(Number(d.tunai ?? d.penjualan_tunai));
            if (rowTunai) rowTunai.style.display = '';
        }
        input.value = target;
        hitung();
    });
}

/**
 * Aturan bonus: hanya satu dari "Nominal Rp" / "Persen %" yang boleh diisi.
 *
 * Duduknya di sini, bukan sebagai onchange inline, karena select-nya milik
 * TomSelect — listener yang menempel langsung ke <select> asli tetap berfungsi
 * (forms.js meneruskan change), tapi inline handler tidak pernah ikut diaudit.
 */
export function initBonusTipe() {
    document.body.addEventListener('change', (e) => {
        const sel = e.target.closest('[data-bonus-tipe]');
        if (!sel) return;

        const modal = sel.closest('.pos-modal') || document;
        const bagian = sel.value === 'persen_omset' ? 'persen' : 'nominal';
        modal.querySelectorAll('[data-bonus-bagian]').forEach((wadah) => {
            const nyala = wadah.dataset.bonusBagian === bagian;
            wadah.hidden = !nyala;
            // Kolom yang disembunyikan harus ikut mati. Kalau tidak, nilai
            // "Nominal 500.000" dari modal Tambah ikut terkirim saat kasir
            // memilih tipe persen — dan bonusnya diam-diam jadi 500rb.
            wadah.querySelectorAll('input, select, textarea').forEach((inp) => {
                inp.disabled = !nyala;
            });
        });
    });
}

/**
 * Jadwal jam buka 7 hari per outlet (/pengaturan).
 *
 * Barisnya dibangun di JS karena jadwal diambil per outlet lewat fetch.
 * Dua hal yang dulu hilang dan sekarang dijaga:
 *
 * 1. Setiap input hasil bangun punya nama yang bisa dibaca (aria-label),
 *    bukan <input> telanjang di dalam <td>.
 * 2. Jam buka/tutup pada hari yang DITUTUP ikut di-disable, jadi tidak
 *    terkirim. Ini disengaja: field kosong membuat server memakai default
 *    10:00/22:00, sementara field yang ikut terkirim akan membekukan jam
 *    terakhir yang diketik — termasuk untuk hari libur.
 */
export function initJamOperasional() {
    const modal = document.getElementById('modalJamOperasional');
    const tbody = document.getElementById('jamOperasionalBody');
    if (!modal || !tbody) return;

    const form = modal.querySelector('form');
    const namaOutlet = document.getElementById('jamOutletNama');
    const buka = (i) => document.getElementById(`buka_hari_${i}`);
    const tutup = (i) => document.getElementById(`tutup_hari_${i}`);
    const status = (i) => document.getElementById(`status_hari_${i}`);
    const keterangan = (i) => document.getElementById(`keterangan_hari_${i}`);

    const kosong = (pesan) => {
        tbody.innerHTML =
            `<tr><td colspan="5"><div class="pos-empty"><div class="pos-empty-icon">` +
            `<i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i></div>` +
            `<p class="pos-empty-title">${pesan}</p></div></td></tr>`;
    };

    const segarkanBaris = (i) => {
        const cb = status(i);
        const b = buka(i);
        const t = tutup(i);
        if (!cb || !b || !t) return;

        const bukaHari = cb.checked;
        // disabled = jangan kirim. Kalau jam ikut dikirim untuk hari libur,
        // server akan menyimpannya dan besok hari itu "terbuka" diam-diam.
        b.disabled = !bukaHari;
        t.disabled = !bukaHari;

        const badge = document.getElementById(`label_hari_${i}`);
        if (badge) {
            badge.className = bukaHari ? 'pos-badge pos-badge-positive' : 'pos-badge pos-badge-neutral';
            badge.textContent = bukaHari ? 'Buka' : 'Tutup / Libur';
        }
        const ket = keterangan(i);
        if (ket) ket.textContent = bukaHari ? `${b.value} – ${t.value}` : 'Libur';
    };

    const bangun = (jadwal) => {
        tbody.innerHTML = '';
        jadwal.forEach((row, idx) => {
            const bukaHari = row.status === 1 || row.status === true;
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>
                    <input type="hidden" name="jadwal[${idx}][hari]" value="${row.hari}">
                    <span class="pos-cell-title">${row.hari}</span>
                </td>
                <td class="center">
                    <input type="checkbox" id="status_hari_${idx}" name="jadwal[${idx}][status]" value="1"
                           ${bukaHari ? 'checked' : ''} aria-label="Buka ${row.hari}">
                    <span id="label_hari_${idx}" class="pos-badge pos-badge-neutral"></span>
                </td>
                <td>
                    <input type="time" id="buka_hari_${idx}" name="jadwal[${idx}][waktu_buka]"
                           value="${row.waktu_buka || '10:00'}" class="pos-input"
                           aria-label="Jam buka ${row.hari}">
                </td>
                <td>
                    <input type="time" id="tutup_hari_${idx}" name="jadwal[${idx}][waktu_tutup]"
                           value="${row.waktu_tutup || '22:00'}" class="pos-input"
                           aria-label="Jam tutup ${row.hari}">
                </td>
                <td class="center pos-cell-sub" id="keterangan_hari_${idx}"></td>`;
            tbody.appendChild(tr);
            segarkanBaris(idx);
        });
    };

    const terapkan = () => {
        const b = document.getElementById('bulkJamBuka')?.value;
        const t = document.getElementById('bulkJamTutup')?.value;
        if (!b || !t) return;
        for (let i = 0; i < 7; i++) {
            if (!status(i)?.checked) continue;
            if (buka(i)) buka(i).value = b;
            if (tutup(i)) tutup(i).value = t;
            segarkanBaris(i);
        }
    };

    document.body.addEventListener('change', (e) => {
        const cb = e.target.closest('[id^="status_hari_"]');
        if (cb) segarkanBaris(Number(cb.id.replace('status_hari_', '')));
    });

    document.body.addEventListener('input', (e) => {
        if (!e.target.matches('.pos-table input[type="time"]')) return;
        segarkanBaris(Number(e.target.id.replace(/^(buka|tutup)_hari_/, '')));
    });

    document.body.addEventListener('click', (e) => {
        if (e.target.closest('[data-jam-terapkan]')) {
            terapkan();
            return;
        }
        const preset = e.target.closest('[data-jam-preset]');
        if (!preset) return;
        const [b, t] = preset.dataset.jamPreset.split('|');
        document.getElementById('bulkJamBuka').value = b;
        document.getElementById('bulkJamTutup').value = t;
        terapkan();
    });

    document.body.addEventListener('row-action', (e) => {
        if (e.detail.modalId !== 'modalJamOperasional') return;

        if (namaOutlet) namaOutlet.textContent = e.detail.data.nama || '';
        kosong('Memuat jadwal 7 hari…');

        const url = form && form.action ? form.action : null;
        if (!url) {
            kosong('Form tidak siap. Harap muat ulang halaman.');
            return;
        }

        fetch(url, { headers: { Accept: 'application/json' } })
            .then((res) => {
                if (!res.ok) throw new Error(`HTTP ${res.status}`);
                return res.json();
            })
            .then((data) => {
                if (!data.sukses) {
                    kosong('Gagal memuat jadwal outlet ini.');
                    return;
                }
                bangun(data.jadwal || []);
            })
            .catch((err) => {
                console.error('[jam-operasional]', err);
                kosong('Terjadi kesalahan saat memuat jadwal.');
            });
    });
}

/** Titik masuk tunggal: dipanggil sekali oleh admin.js. */
export function initModalFields() {
    initKoreksiPreview();
    initMinimumOutlet();
    initKasPreview();
    initOutletSync();
    initBonusTipe();
    initJamOperasional();
    initModalPreload();
}

/**
 * Preload data ke modal yang punya data-modal-preload.
 *
 * Digunakan oleh halaman yang datanya sudah ada di DOM (mis. dari query string
 * atau dari state halaman) supaya modal tidak kosong saat dibuka.
 * Sekarang: kas-shift.blade.php bisa pre-fill outlet_id, tanggal, shift_id.
 */
function initModalPreload() {
    document.querySelectorAll('[data-modal-preload]').forEach((btn) => {
        const targetId = btn.getAttribute('data-modal-open') || btn.getAttribute('data-modal-preload');
        const modal = document.getElementById(targetId);
        if (!modal) return;

        // Cari form di dalam modal
        const form = modal.querySelector('form');
        if (!form) return;

        // Pre-fill dari query string atau dari atribut data-* di tombol
        const params = new URLSearchParams(window.location.search);
        const selects = form.querySelectorAll('select[name]');
        selects.forEach((sel) => {
            const val = params.get(sel.name) || btn.dataset[`preload${sel.name.replace(/[^a-zA-Z0-9]/g, '')}`] || '';
            if (val) sel.value = val;
        });

        const inputs = form.querySelectorAll('input[name]');
        inputs.forEach((inp) => {
            if (inp.type === 'hidden') {
                const val = params.get(inp.name) || btn.dataset[`preload${inp.name.replace(/[^a-zA-Z0-9]/g, '')}`] || '';
                if (val) inp.value = val;
            }
        });
    });
}

if (typeof window !== 'undefined') {
    window.initModalFields = initModalFields;
}