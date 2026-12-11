/**
 * Validasi form di client (ringan) — cegah request sia-sia ke server.
 * Validasi server tetap jadi otoritas; ini hanya filter awal di browser.
 */
function slotGalat(el, buat) {
    const id = el.id || (el.name ? 'f-' + el.name.replace(/[^a-z0-9]+/gi, '-') : null);
    if (!id) return null;
    if (!el.id) el.id = id;
    let slot = document.getElementById(id + '-error');
    if (!slot && buat) {
        slot = document.createElement('p');
        slot.id = id + '-error';
        slot.className = 'mt-1 text-xs font-medium text-rose-600';
        slot.dataset.jsError = '1';
        // Letakkan setelah pembungkus isian (x-currency/x-input punya div relatif).
        const wadah = el.closest('.relative, .flex.items-stretch') || el;
        wadah.insertAdjacentElement('afterend', slot);
    }
    return slot;
}

function markInvalid(el, invalid, pesan = '') {
    el.classList.toggle('border-rose-400', invalid);
    el.classList.toggle('focus:border-rose-600', invalid);
    el.classList.toggle('focus:ring-rose-500/20', invalid);
    const slot = slotGalat(el, invalid);
    const described = new Set((el.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
    if (invalid) {
        el.setAttribute('aria-invalid', 'true');
        if (slot) {
            slot.textContent = pesan;
            slot.hidden = false;
            described.add(slot.id);
        }
    } else {
        el.removeAttribute('aria-invalid');
        if (slot && slot.dataset.jsError === '1') {
            slot.hidden = true;
            slot.textContent = '';
            described.delete(slot.id);
        }
    }
    if (described.size) el.setAttribute('aria-describedby', [...described].join(' '));
    else el.removeAttribute('aria-describedby');
    const ts = el.tomselect;
    ts?.wrapper?.classList.toggle('has-error', invalid);
}

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

function checkField(el) {
    if (el.disabled) return null;
    const label = (el.labels?.[0] || el.closest('div')?.querySelector('label'))?.textContent?.replace('*', '').replace('(wajib)', '').replace(/\s+/g, ' ').trim() || el.name || 'Isian';
    const val = String(el.value ?? '').trim();
    const type = (el.type || el.getAttribute('type') || 'text').toLowerCase();

    if (el.required && val === '') return `${label} wajib diisi.`;
    if (val === '') return null;
    if (type === 'email' && !EMAIL_RE.test(val)) return `${label} bukan email yang valid.`;
    if (type === 'number' || el.inputMode === 'numeric') {
        const num = Number(val.replace(/[^0-9\-]/g, ''));
        if (Number.isNaN(num)) return `${label} harus berupa angka.`;
        if (el.min !== '' && num < Number(el.min)) return `${label} minimal ${el.min}.`;
        if (el.max !== '' && num > Number(el.max)) return `${label} maksimal ${el.max}.`;
    }
    if (el.hasAttribute('data-max-rupiah')) {
        const maks = Number(el.getAttribute('data-max-rupiah'));
        const num = Number(val.replace(/[^0-9]/g, ''));
        if (num <= 0) return `${label} harus lebih dari 0.`;
        if (Number.isFinite(maks) && maks >= 0 && num > maks) {
            return `${label} melebihi batas ${window.formatRupiah ? window.formatRupiah(maks) : maks}.`;
        }
    }
    const minLen = el.getAttribute('minlength');
    if (minLen && val.length < Number(minLen)) return `${label} minimal ${minLen} karakter.`;
    const maxLen = el.getAttribute('maxlength');
    if (maxLen && val.length > Number(maxLen)) return `${label} maksimal ${maxLen} karakter.`;
    return null;
}

/**
 * Periksa seluruh isian sebuah form; tulis pesan di bawah tiap isian. Dipakai juga
 * oleh form yang dikirim lewat fetch (kasir) sebelum memanggil server.
 * @returns {boolean} true bila semua sah
 */
export function periksaForm(form) {
    const fields = [...form.querySelectorAll('input[name], select[name], textarea[name]')];
    let firstBad = null;
    let firstMsg = '';
    for (const el of fields) {
        const msg = checkField(el);
        markInvalid(el, msg !== null, msg || '');
        if (msg !== null && !firstBad) {
            firstBad = el;
            firstMsg = msg;
        }
    }
    if (!firstBad) return true;
    const jumlah = fields.filter((el) => el.getAttribute('aria-invalid') === 'true').length;
    if (jumlah > 1) {
        window.UI?.toast?.warning?.('Periksa kembali isian', `${jumlah} isian perlu diperbaiki. Yang pertama: ${firstMsg}`);
    }
    firstBad.focus({ preventScroll: false });
    return false;
}

export function initFormValidation(selector) {
    const form = typeof selector === 'string' ? document.querySelector(selector) : selector;
    if (!form || form._jsValidated) return;
    form._jsValidated = true;

    // PENTING — ketergantungan urutan fase event (audit UI Ronde 9 #5): penyimak
    // ini dipasang pada FORM itu sendiri (target event), sedangkan
    // confirm-delegation.js dan submit-lock.js sama-sama memasang penyimak
    // `submit` pada `document` (fase bubble). Menurut spesifikasi DOM, seluruh
    // penyimak pada fase TARGET — termasuk yang "capture" — selalu dijalankan
    // lebih dulu, sebelum event menggelembung ke leluhurnya (document). Karena
    // itu `e.stopImmediatePropagation()` di bawah berhasil menghentikan kedua
    // modul itu sebelum sempat berjalan saat validasi gagal.
    // Ini BUKAN kebetulan urutan pendaftaran/import — ini dijamin oleh DOM event
    // flow selama listener ini tetap terpasang di form (bukan di document).
    // Kalau suatu saat dipindah ke document.addEventListener(...), jaminan ini
    // hilang dan urutan relatif terhadap dua modul lain jadi bergantung pada
    // urutan pendaftaran (import order) — validasi bisa diam-diam terlewati.
    // JANGAN pindahkan ke document tanpa mekanisme koordinasi eksplisit
    // (mis. flag bersama yang diperiksa confirm-delegation.js/submit-lock.js).
    form.addEventListener('submit', (e) => {
        if (!periksaForm(form)) {
            // Pesan tampil di bawah setiap isian (slot #id-error); fokus pindah ke
            // isian pertama yang salah. Konfirmasi dan kunci kirim tidak berjalan.
            e.preventDefault();
            e.stopImmediatePropagation();
        }
    });
    form.addEventListener('input', (e) => {
        const el = e.target.closest?.('input, select, textarea');
        if (el && el.getAttribute('aria-invalid') === 'true' && checkField(el) === null) {
            markInvalid(el, false);
        }
    });
    form.addEventListener('change', (e) => {
        const el = e.target.closest?.('input, select, textarea');
        if (el && el.getAttribute('aria-invalid') === 'true' && checkField(el) === null) {
            markInvalid(el, false);
        }
    });
}

if (typeof window !== 'undefined') {
    window.initFormValidation = initFormValidation;
    window.periksaForm = periksaForm;
}
