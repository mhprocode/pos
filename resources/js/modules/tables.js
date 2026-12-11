import { initServerTable, rupiah } from './datatables-server.js';

/*
 * Boot tabel server-side.
 *
 * Setiap <x-pos.table> menaruh satu blok <script type="application/json"
 * data-dt-spec> tepat di bawah tabelnya. Modul ini memindai blok itu dan
 * menjalankan initServerTable untuk masing-masing. Karena spec-nya di-inline,
 * tidak ada peta id -> URL yang harus suing antara controller dan view — view
 * sendiri yang menjadi sumber kebenaran.
 */

const formatNilai = (format, raw) => {
    switch (format) {
        case 'rupiah':
            return rupiah(raw);
        case 'tanda':
            return Number(raw) < 0 ? `-${rupiah(Math.abs(Number(raw)))}` : rupiah(raw);
        case 'ringkas': {
            const n = Number(raw) || 0;
            const tanda = n < 0 ? '-' : '';
            const a = Math.abs(n);
            if (a >= 1e9) return `${tanda}Rp ${(a / 1e9).toLocaleString('id-ID', { maximumFractionDigits: 1 })} M`;
            if (a >= 1e6) return `${tanda}Rp ${(a / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 })} jt`;
            if (a >= 1e3) return `${tanda}Rp ${Math.round(a / 1e3).toLocaleString('id-ID')} rb`;
            return `${tanda}Rp ${Math.round(a).toLocaleString('id-ID')}`;
        }
        case 'angka':
        case 'count':
            return Number(raw || 0).toLocaleString('id-ID');
        default:
            return raw;
    }
};

/**
 * Tulis angka dari payload `counters` ke kartu KPI.
 *
 * Dua hal yang dijaga di sini:
 *  - kartu yang `aria-busy`NYATA dilepas begitu angkanya datang, supaya tidak
 *    ada konter yang menggantung sebagai placeholder selamanya;
 *  - nilai 0 tetap ditulis. Absennya angka ≠ nol, dan "Rp 0" pada kartu
 *    omset jauh lebih jujur daripada kartu kosong.
 */
export function paintKpis(counters = {}, root = document) {
    root.querySelectorAll('[data-kpi]').forEach((node) => {
        const key = node.dataset.kpi;
        if (!(key in counters)) return;
        node.textContent = formatNilai(node.dataset.kpiFormat, counters[key]);
        node.closest('[aria-busy="true"]')?.removeAttribute('aria-busy');
        rapatkanNilai(node);
    });
}

/**
 * Perkecil angka KPI yang tidak muat, alih-alih memotongnya.
 *
 * Ellipsis di angka uang adalah informasi yang hilang: "Rp 400.0…" bisa
 * berarti 400 ribu atau 400 juta. Lebih baik perkecil font-nya sampai utuh
 * terbaca — kalau tetap tidak muat di ukuran terkecil, barulah ellipsis
 * dipakai.
 */
function rapatkanNilai(node) {
    node.classList.remove('is-tight', 'is-tighter');
    // Ukur dengan konten tersembunyi dulu supaya scrollWidth berarti
    // lebar teks yang sebenarnya.
    const probe = node.scrollWidth;
    const tersedia = node.clientWidth;
    if (!tersedia || probe <= tersedia) return;

    node.classList.add('is-tight');
    if (node.scrollWidth <= node.clientWidth) return;

    node.classList.add('is-tighter');
}

const angkaJumlah = (n) => Number(n).toLocaleString('id-ID');

/**
 * Hitung ulang lencana jumlah di atas tabel.
 *
 * Yang dipakai adalah `recordsFiltered`, bukan `recordsDisplay`: yang ingin
 * dijawab user adalah "berapa data yang cocok dengan filter saya", bukan
 * "berapa yang kebetulan muat di halaman ini".
 */
function paintPaginasi(api, id) {
    const geser = document.getElementById(`${id}-geser`);
    if (!geser) return;

    const info = api.page.info();
    const cocok = info.recordsFiltered ?? info.recordsDisplay ?? 0;
    geser.textContent = cocok
        ? `${angkaJumlah(info.start + 1)}–${angkaJumlah(info.end)} dari ${angkaJumlah(cocok)} data`
        : 'Tidak ada data yang cocok dengan filter';
}

/**
 * Pasang pencarian server: mengetik memicu reload lewat debounce yang sudah
 * ditangani initServerTable (400ms), jadi di sini cukup menyalakan ketikan
 * agar event-nya tercatat.
 */
function bootSatu(spec) {
    const el = document.getElementById(spec.id);
    if (!el) return;

    const kosongkan = document.getElementById(`${spec.id}-reset`);

    const table = initServerTable(el, {
        url: spec.url,
        columns: spec.columns,
        order: spec.order,
        pageLength: spec.pageLength,
        filters: spec.filters,
        resetBtn: kosongkan || undefined,
        onCounters(counters) {
            paintKpis(counters, document);
        },
    });

    if (!table) return;

    // Kosongkan kotak cari saat tombol Reset ditekan (initServerTable sudah
    // membersihkan semua select, tapi kotak cari bukan select).
    kosongkan?.addEventListener('click', () => {
        const cari = document.getElementById(`${spec.id}-cari`);
        if (cari) cari.value = '';
    });

    // Lencana jumlah harus ikut berubah saat tabel digambar ulang, bukan hanya
    // saat counters tiba — recordsFiltered berubah saat halaman atau urutan
    // berubah sementara counters tetap sama.
    table.on('draw', () => paintPaginasi(table, spec.id));
}

export function initServerTables() {
    // Nilai KPI yang dirender server juga bisa kepanjangan, jadi ikut
    // dirapatkan di sini — bukan cuma yang datang lewat paintKpis().
    document.querySelectorAll('.pos-kpi-value').forEach(rapatkanNilai);

    const specs = [...document.querySelectorAll('script[data-dt-spec]')];
    specs.forEach((node) => {
        let spec;
        try {
            spec = JSON.parse(node.textContent);
        } catch (err) {
            console.error('[table] spec JSON rusak', err);
            return;
        }
        try {
            bootSatu(spec);
        } catch (err) {
            console.error('[table] gagal menyalakan', spec.id, err);
        }
    });
}

if (typeof window !== 'undefined') {
    window.initServerTables = initServerTables;
    window.paintKpis = paintKpis;
}