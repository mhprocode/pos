import { debounce, formatRupiah } from './format.js';

function toast(type, title, text) {
    window.UI?.toast?.[type]?.(title, text);
}

/**
 * Nilai filter terakhir yang dikumpulkan `collectFilters()`.
 *
 * Disimpan supaya lencana "N aktif" dan salinan ke URL menghitung angka yang
 * SAMA dengan yang benar-benar dikirim ke server — bukan daftar kedua yang
 * harus dicocokkan manual.
 *
 * @type {Record<string, string>}
 */
let filterTerkumpul = {};

/** Ambil nilai filter {param: selector} — potong 100 char, tanpa request ke server. */
export function collectFilters(filters = {}) {
    const out = {};
    for (const [param, sel] of Object.entries(filters)) {
        const el = typeof sel === 'string' ? document.querySelector(sel) : sel;
        if (!el) continue;
        out[param] = String(el.value ?? '').trim().slice(0, 100);
    }
    filterTerkumpul = out;
    return out;
}

/**
 * Ponsel: susun ulang setiap baris tabel menjadi kartu bergaya daftar
 * transaksi m-banking — bukan tabel yang dikerdilkan.
 *
 * Masalah pendekatan lama: memberi `data-label` ke tiap <td> lalu
 * menumpuknya jadi "LABEL    nilai" menghasilkan 6-7 baris teks kecil yang
 * justru lebih ramai daripada tabelnya sendiri, dan tidak memberi tahu
 * pengguna hal terpenting (siapa, dan statusnya apa).
 *
 * Pendekatan sekarang mengikuti pola daftar m-banking:
 *   [avatar]  Judul utama              status utama
 *             subjudul (prodi/jalur)   aksi
 *             ─────────────────────────────────────
 *             rincian sekunder (kolom sisanya, dipadatkan sebaris)
 *
 * Pemetaan peran kolom dibaca dari `data-mobile` pada <th>, sehingga
 * controller/markup yang menentukan mana kolom judul, mana status, mana
 * aksi — bukan ditebak oleh JS. Nilai yang tersedia:
 *   title  — judul utama kartu (biasanya nomor/nama)
 *   sub    — subjudul kecil di bawah judul
 *   status — lencana status, ditaruh kanan atas
 *   action — tombol; jadi aksi utama kartu (kanan bawah)
 *   meta   — kalau ada, sisanya digabung sebaris sebagai rincian
 *   hide   — jangan tampilkan di kartu (mis. kolom teknis)
 *
 * @param {object} api instance DataTables
 */
function buildMobileCards(api) {
    try {
        // Jangan jalankan pembuatan kartu di layar desktop (>= 768px)
        if (typeof window !== 'undefined' && window.innerWidth >= 768) {
            return;
        }

        const table = api.table().node();
        const ths = [...table.querySelectorAll('thead th')];
        const roles = ths.map((th) => (th.dataset.mobile || '').trim());

        table.querySelectorAll('tbody tr').forEach((tr) => {
            // Baris pesan (empty state / error colspan) tidak diproses.
            if (tr.querySelector('td[colspan]')) return;
            const cells = [...tr.children];
            if (!cells.length || tr.dataset.mobileBuilt === '1') return;

            const pick = (role) => {
                const i = roles.indexOf(role);
                return i === -1 ? null : cells[i];
            };
            const html = (role) => {
                const c = pick(role);
                return c ? c.innerHTML.trim() : '';
            };

            const title = html('title');
            const sub = html('sub');
            const status = html('status');
            const action = html('action');
            const amount = html('amount');

            // Kolom judul sering memuat DUA baris (mis. nama + jalur dalam dua
            // <span> bertumpuk). Baris pertama jadi judul kartu, sisanya turun
            // jadi subjudul — persis pola daftar m-banking.
            let titleMain = title;
            let titleExtra = '';
            if (!sub && title) {
                const m = title.match(/^<span[^>]*>([\s\S]*?)<\/span>\s*([\s\S]+)$/);
                if (m && m[2].includes('<span')) {
                    titleMain = `<span>${m[1]}</span>`;
                    titleExtra = m[2];
                }
            }
            const subtitle = [titleExtra, sub].filter(Boolean).join('');

            /** Ambil teks murni dari potongan HTML (untuk pemeriksaan isi). */
            const plain = (s) => {
                const d = document.createElement('div');
                d.innerHTML = s;
                return (d.textContent || '').trim();
            };

            // Rincian = semua kolom yang tidak dipakai peran di atas.
            const usedIdx = new Set(
                roles.map((r, i) => (r && r !== 'hide' ? i : -1)).filter((i) => i >= 0)
            );
            const metaIdx = roles.indexOf('meta');
            const detailIdx = cells
                .map((_, i) => i)
                .filter((i) => !usedIdx.has(i) || (metaIdx >= 0 && i === metaIdx));

            // Hanya render bila ada judul — kalau tidak, biarkan tabel apa adanya.
            if (!title) return;

            /**
             * Buang seluruh lencana status dari potongan HTML lalu lihat apakah
             * masih ada sisa teks. Lencana dibuat bertingkat (badge > titik dot
             * > span), jadi satu regex malas akan berhenti di </span> terdalam
             * dan menyisakan tag di belakangnya — karena itu pengupasan diulang
             * sampai tidak ada lagi yang berubah.
             */
            const sisaTanpaLencana = (html) => {
                let prev;
                let out = html;
                do {
                    prev = out;
                    out = out.replace(/<span[^>]*class="[^"]*pos-badge[^"]*"[^>]*>[\s\S]*?<\/span>/g, '');
                } while (out !== prev);
                return out
                    .replace(/<[^>]+>/g, '')
                    .replace(/[\s:—–-]+/g, '');
            };

            const detailItems = detailIdx
                .filter((i) => !usedIdx.has(i))
                .map((i) => {
                    const label = ths[i]?.textContent.trim() || '';
                    const raw = cells[i].innerHTML.trim();
                    // Sel kosong / hanya placeholder tidak menambah informasi.
                    if (!plain(raw).replace(/[\s—–-]+/g, '')) return '';
                    // Sel yang setelah lencana dilepas tidak menyisakan apa pun
                    // hanya mengulang status yang sudah tampil di kanan kartu.
                    if (!sisaTanpaLencana(raw)) return '';
                    return `
                        <div class="pos-mcard-meta-item">
                            <span class="pos-mcard-meta-label">${label}</span>
                            <div class="pos-mcard-meta-val">${raw}</div>
                        </div>`;
                })
                .filter(Boolean)
                .join('');

            // Avatar: inisial dari judul teks (mis. "Elenna Farelia A." -> "EA").
            const letters = (s) => s.replace(/[^a-zA-Z\u00C0-\u024F\s]/g, ' ');
            const titleText = letters(plain(titleMain));
            const words = titleText.split(/\s+/).filter((w) => /[a-zA-Z\u00C0-\u024F]/.test(w));
            const initials =
                words.length >= 2
                    ? (words[0][0] + words[words.length - 1][0]).toUpperCase()
                    : (words[0] ? words[0].slice(0, 2).toUpperCase() : '');

            tr.classList.add('pos-mcard');
            tr.innerHTML = `
<td class="pos-mcard-cell" colspan="100%">
<div class="pos-mcard-inner">
  <div class="pos-mcard-head">
    <div class="pos-mcard-avatar-wrap">
      ${initials ? `<span class="pos-mcard-avatar" aria-hidden="true">${initials}</span>` : '<span class="pos-mcard-avatar pos-mcard-avatar-neutral" aria-hidden="true"><i class="fa-solid fa-receipt"></i></span>'}
    </div>
    <div class="pos-mcard-identity">
      <div class="pos-mcard-title">${titleMain}</div>
      ${subtitle ? `<div class="pos-mcard-sub">${subtitle}</div>` : ''}
    </div>
    ${(amount || status) ? `
    <div class="pos-mcard-right">
      ${amount ? `<div class="pos-mcard-amount">${amount}</div>` : ''}
      ${status ? `<div class="pos-mcard-status">${status}</div>` : ''}
    </div>` : ''}
  </div>

  ${detailItems ? `
  <div class="pos-mcard-body">
    <div class="pos-mcard-meta-grid">${detailItems}</div>
  </div>` : ''}

  ${action ? `
  <div class="pos-mcard-footer">
    <div class="pos-mcard-action-bar">${action}</div>
  </div>` : ''}
</div>
</td>`;

            tr.dataset.mobileBuilt = '1';
        });
    } catch (err) {
        console.error('[datatable:mobile-cards]', err);
    }
}

/**
 * Aksesibilitas tabel: beri tahu pembaca layar kolom mana yang sedang jadi pengurut.
 *
 * `aria-sort` hanya boleh ada di SATU kolom (WAI-ARIA), jadi atributnya dibersihkan
 * dari SELURUH header dulu setiap tabel digambar. Tanpa pembersihan itu, kolom yang
 * pernah diurutkan akan terus mengaku sebagai pengurut meski pengurutnya sudah pindah.
 *
 * Sekalian `scope="col"` dipasang untuk header yang belum punya — markup tabel yang
 * dirakit staf lewat view sering lupa, dan tanpa scope pembaca layar harus menebak
 * apakah sebuah <th> mengetuai kolom atau baris.
 *
 * @param {object} api instance DataTables
 */
function paintAriaSort(api) {
    try {
        const table = api.table().node();
        const ths = [...table.querySelectorAll('thead th')];
        ths.forEach((th) => {
            th.removeAttribute('aria-sort');
            if (!th.hasAttribute('scope')) th.setAttribute('scope', 'col');
        });

        // Hanya pengurut PERTAMA yang dilaporkan: sisanya pengurut kunci yang
        // ditambahkan server supaya paginasi tidak goyah, bukan pilihan pengguna.
        const [urutPertama] = api.order();
        if (!urutPertama) return;
        const [kolom, arah] = urutPertama;
        const th = ths[kolom];
        if (th) th.setAttribute('aria-sort', arah === 'desc' ? 'descending' : 'ascending');
    } catch (err) {
        console.error('[datatable:aria-sort]', err);
    }
}

/**
 * Tandai kotak tabel sedang memuat supaya pembaca layar tidak membacakan
 * daftar lama sebagai daftar yang sudah selesai.
 */
function paintBusy(el, sibuk) {
    const box = el.closest('[data-table-body]') || el.parentElement;
    if (box) box.setAttribute('aria-busy', sibuk ? 'true' : 'false');
}

/**
 * Di layar lebar, kartu hasil buildMobileCards harus dikembalikan ke bentuk
 * tabel. Cukup muat ulang tabel saat melewati ambang 768px dua arah (desktop <-> mobile).
 */
function watchBreakpoint(api) {
    if (window.__dtMobileWatch) return;
    window.__dtMobileWatch = true;
    const mq = window.matchMedia('(min-width: 768px)');
    let wasDesktop = mq.matches;
    mq.addEventListener('change', (e) => {
        if (e.matches !== wasDesktop) {
            document.querySelectorAll('#dataTable, table.dataTable').forEach((t) => {
                t._dtApi?.ajax?.reload(null, false);
            });
        }
        wasDesktop = e.matches;
    });
}

/**
 * DataTables server-side generik: filter otomatis reload (debounce), counter per draw.
 * Semua pemicu filter mengalir lewat SATU pipeline debounce agar perubahan
 * beruntun (ketik cepat, ganti 2 select) menyatu jadi 1 request.
 * @param {string|Element} selector tabel
 * @param {object} opts {url, columns, order, pageLength, filters, resetBtn, onCounters, buttons}
 */
export function initServerTable(selector, opts = {}) {
    const el = typeof selector === 'string' ? document.querySelector(selector) : selector;
    if (!el || el._dtServer) return null;
    if (typeof window.DataTable !== 'function') {
        failLoud(el, 'Pustaka DataTables belum siap. Muat ulang halaman (Ctrl+Shift+R).');
        return null;
    }
    el._dtServer = true;

    let table;
    try {
        table = new window.DataTable(el, {
            serverSide: true,
            processing: true,
            // ponytail: tanpa responsive-expand; scroll horizontal milik wrapper
            // overflow-x-auto sudah cukup seperti tabel lama (tanpa kontrol +/-).
            responsive: opts.responsive ?? false,
            searching: false,
            deferRender: true,
            order: opts.order ?? [[0, 'asc']],
            pageLength: opts.pageLength ?? 10,
            lengthMenu: opts.lengthMenu ?? [
                [10, 25, 50, 100],
                ['10 baris', '25 baris', '50 baris', '100 baris']
            ],
            language: window.dtLanguageId,
            layout: {
                topStart: {
                    buttons: opts.buttons ?? [{
                        extend: 'colvis',
                        text: '<i class="fa-solid fa-sliders text-blue-600 mr-1.5" aria-hidden="true"></i><span>Atur Kolom</span>',
                        className: 'btn-colvis',
                        titleAttr: 'Atur kolom tampil'
                    }]
                },
                topEnd: 'pageLength',
                // `bottomStart: null` itu PENTING. Menyebutkan sebuah kunci layout
                // tidak mengganti default DataTables — defaultnya tetap
                // menaruh `info` di bawah, jadi lencana "Menampilkan 1-10 dari
                // N" tetap muncul dua kali: satu dari paintPaginasi di atas,
                // satu lagi dari DataTables. Untuk menghilangkannya, slotnya
                // harus di-set null secara eksplisit.
                bottomStart: null,
                bottomEnd: 'paging',
            },
            ajax: {
                url: opts.url,
                type: 'GET',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                data(d) {
                    Object.assign(d, collectFilters(opts.filters));
                },
                dataSrc(json) {
                    try {
                        opts.onCounters?.(json.counters ?? {});
                    } catch (err) {
                        console.error('[datatable:counters]', err);
                    }
                    return json.data ?? [];
                },
                error(xhr) {
                    if (xhr?.status === 422) {
                        toast('warning', 'Filter tidak valid', 'Periksa kembali isian filter, lalu coba lagi.');
                    } else if ((xhr?.status ?? 0) !== 0) {
                        toast('error', 'Gagal memuat data', 'Koneksi ke server gagal. Coba muat ulang tabel.');
                    }
                },
            },
            columns: opts.columns ?? [],
            // Baris server-side dibangun ulang tiap draw -> kartu ponsel harus
            // disusun ulang juga, kalau tidak hanya halaman pertama yang rapi.
            drawCallback() {
                buildMobileCards(this.api());
                paintAriaSort(this.api());
            },
        });
        table.on?.('processing', (e, settings, sibuk) => paintBusy(el, !!sibuk));
        paintAriaSort(table);
        watchBreakpoint(table);
    } catch (err) {
        console.error('[datatable:init]', err);
        failLoud(el, 'Tabel gagal diinisialisasi. Muat ulang halaman (Ctrl+Shift+R).');
        return null;
    }

    const reloadNow = () => {
        try {
            table.ajax.reload(null, true);
        } catch (err) {
            console.error('[datatable:reload]', err);
        }
    };
    // Ketikan: 400ms setelah berhenti mengetik. Select: 250ms gabung perubahan beruntun.
    const reloadAfterType = debounce(reloadNow, 400);
    const reloadAfterPick = debounce(reloadNow, 250);

    for (const sel of Object.values(opts.filters ?? {})) {
        const input = typeof sel === 'string' ? document.querySelector(sel) : sel;
        if (!input) continue;
        if ((input.tagName || '').toLowerCase() === 'select') {
            input.addEventListener('change', reloadAfterPick);
        } else {
            input.addEventListener('input', reloadAfterType);
            input.addEventListener('change', reloadAfterType);
        }
    }

    if (opts.resetBtn) {
        const btn = typeof opts.resetBtn === 'string' ? document.querySelector(opts.resetBtn) : opts.resetBtn;
        btn?.addEventListener('click', (e) => {
            e.preventDefault();
            // Bersihkan diam-diam (tanpa cascade change) lalu 1 reload eksplisit.
            // TomSelect.clear(true) hanya membersihkan UI — nilai <select> asli
            // WAJIB dikosongkan manual karena collectFilters membaca yang asli.
            for (const sel of Object.values(opts.filters ?? {})) {
                const input = typeof sel === 'string' ? document.querySelector(sel) : sel;
                if (!input) continue;
                input.tomselect?.clear(true);
                input.value = '';
            }
            reloadNow();
        });
    }

    el._dtApi = table;
    return table;
}

/** Ganti body tabel dengan pesan error yang JELAS (kegagalan tidak boleh sunyi). */
function failLoud(tableEl, message) {
    const tbody = tableEl.querySelector('tbody');
    if (tbody) {
        tbody.innerHTML = `<tr><td colspan="20"><div class="m-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-700" role="alert"><i class="fa-solid fa-triangle-exclamation mr-1.5" aria-hidden="true"></i>${message}</div></td></tr>`;
    }
    toast('error', 'Tabel gagal dimuat', message);
}

/** Alias formatRupiah — satu format uang di seluruh aplikasi (audit UI U-10). */
export const rupiah = (n) => formatRupiah(n);

if (typeof window !== 'undefined') {
    window.initServerTable = initServerTable;
    window.collectFilters = collectFilters;
    window.rupiah = window.rupiah || rupiah;
}
