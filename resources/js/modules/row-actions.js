/*
 * Aksi baris generik.
 *
 * Beberapa tabel (menu, bahan, karyawan, …) punya tombol di baris yang membuka
 * modal terisi. Semuanya bekerja dengan pola yang sama: tombol membawa payload
 * JSON di atribut data, dan pemetaan "field mana di modal diisi dari key mana"
 * ditulis server sebagai <script type="application/json" data-row-action>.
 *
 * Menuliskan pemetaan per halaman sebagai JSON (alih-alih menulis ulang
 * handler JavaScript per halaman) berarti menambah halaman baru cukup menambah
 * satu blok script — tidak ada modul JS baru yang harus dirawat.
 *
 * Bentuk JSON:
 *   {
 *     "modalEditProduk": {
 *       "attr": "data-edit-produk",        // atribut pada tombol baris
 *       "actionBase": "/produk/",         // opsional: form action = base + id
 *       "httpMethod": "PUT",              // opsional: spoofing method saat edit
 *       "title": "Edit Menu",             // opsional: ganti judul modal
 *       "submitText": "Simpan Perubahan", // opsional: ganti label tombol simpan
 *       "fields": { "pe-nama": "nama", "pe-harga": "harga_jual",
 *                   "pe-kategori": "kategori_id" }
 *     }
 *   }
 *
 * Nilai `fields` dibaca sebagai key payload bila ada; kalau tidak ada, teksnya
 * dipakai apa adanya (berguna untuk nilai tetap).
 */

function isi(id, nilai) {
    const el = document.getElementById(id);
    if (!el) return;
    if (el.type === 'checkbox') {
        el.checked = nilai === true || nilai === 1 || nilai === '1';
    } else {
        el.value = nilai ?? '';
    }
    // Panggil sync() supaya widget TomSelect ikut pindah, bukan cuma <select>
    // aslinya — kalau tidak, TomSelect masih menampilkan nilai lama.
    el.tomselect?.sync();
}

function petaAksi() {
    const peta = {};
    document.querySelectorAll('script[data-row-action]').forEach((node) => {
        try {
            Object.assign(peta, JSON.parse(node.textContent));
        } catch (err) {
            console.error('[row-action] JSON rusak', err);
        }
    });
    return peta;
}

export function initRowActions() {
    const peta = petaAksi();
    if (Object.keys(peta).length === 0) return;

    // Simpan nilai asli tiap modal yang ikut dirakit ulang, supaya "Tambah"
    // dan "Edit" bisa memakai form yang sama tanpa saling menimpa.
    const asli = new Map();
    for (const modalId of Object.keys(peta)) {
        const modal = document.getElementById(modalId);
        if (!modal) continue;
        const spoof = modal.querySelector('input[name="_method"]');
        const judul = modal.querySelector(`#${CSS.escape(modalId)}-judul`);
        const kirim = modal.querySelector('button[type="submit"]');
        asli.set(modalId, {
            method: spoof?.value ?? null,
            title: judul?.textContent ?? null,
            submit: kirim?.textContent ?? null,
            // action WAJIB ikut disimpan: kalau tidak, sesudah satu kali Edit
            // tombol "Tambah" akan mengirim POST ke /biaya/102 dan dapat 405.
            action: modal.querySelector('form')?.getAttribute('action') ?? null,
        });
    }

    function kembalikan(modalId) {
        const modal = document.getElementById(modalId);
        const a = asli.get(modalId);
        if (!modal || !a) return;
        if (a.method !== null) {
            const spoof = modal.querySelector('input[name="_method"]');
            if (spoof) spoof.value = a.method;
        }
        if (a.title !== null) {
            const judul = modal.querySelector(`#${CSS.escape(modalId)}-judul`);
            if (judul) judul.textContent = a.title;
        }
        if (a.submit !== null) {
            const kirim = modal.querySelector('button[type="submit"]');
            if (kirim) kirim.textContent = a.submit;
        }
        if (a.action !== null) {
            const form = modal.querySelector('form');
            if (form) form.setAttribute('action', a.action);
        }
    }

    // Diklik lewat tombol biasa (mis. "Catat Biaya") -> kembalikan dulu.
    document.body.addEventListener('click', (e) => {
        const buka = e.target.closest('[data-modal-open]');
        if (buka) kembalikan(buka.getAttribute('data-modal-open'));
    });

    document.body.addEventListener('click', (e) => {
        for (const [modalId, cfg] of Object.entries(peta)) {
            const pemicu = e.target.closest(`[${cfg.attr}]`);
            if (!pemicu) continue;

            const modal = document.getElementById(modalId);
            if (!modal) continue;

            let data = {};
            try {
                data = JSON.parse(pemicu.getAttribute(cfg.attr)) ?? {};
            } catch (err) {
                console.error('[row-action] payload baris rusak', err);
            }

            if (cfg.actionBase) {
                const form = modal.querySelector('form');
                if (form) form.action = cfg.actionBase + (data.id ?? '') + (cfg.actionSuffix ?? '');
            }

            // Modal yang sama dipakai untuk "Tambah" dan "Edit". Tanpa tiga
            // baris ini, klik Edit akan mengirim POST ke /biaya/{id} — route
            // yang tidak ada, jadi kasir dapat 405 Method Not Allowed.
            if (cfg.httpMethod) {
                // Modal default-nya method POST, jadi field _method belum ada
                // (x-pos.modal hanya merendernya untuk method PUT/PATCH/DELETE).
                // Kita buatkan di sini agar satu form bisa melayani tambah dan
                // edit tanpa duplikasi markup.
                let spoof = modal.querySelector('input[name="_method"]');
                if (!spoof) {
                    const form = modal.querySelector('form');
                    if (form) {
                        spoof = document.createElement('input');
                        spoof.type = 'hidden';
                        spoof.name = '_method';
                        form.appendChild(spoof);
                        asli.get(modalId) && (asli.get(modalId).method = 'POST');
                    }
                }
                if (spoof) spoof.value = String(cfg.httpMethod).toUpperCase();
            }
            if (cfg.title) {
                const judul = modal.querySelector(`#${CSS.escape(modalId)}-judul`);
                if (judul) judul.textContent = cfg.title;
            }
            if (cfg.submitText) {
                const kirim = modal.querySelector('button[type="submit"]');
                if (kirim) kirim.textContent = cfg.submitText;
            }

            for (const [target, sumber] of Object.entries(cfg.fields ?? {})) {
                isi(target, Object.hasOwn(data, sumber) ? data[sumber] : sumber);
            }

            // Payload diteruskan ke pendengar lain (mis. pratinjau selisih
            // stok) lewat event, supaya handler generik tidak perlu tahu
            // apa pun yang spesifik per halaman.
            pemicu.dispatchEvent(
                new CustomEvent('row-action', { bubbles: true, detail: { modalId, data, cfg } })
            );

            window.openModal(modalId);
            return;
        }
    });
}

if (typeof window !== 'undefined') {
    window.initRowActions = initRowActions;
}