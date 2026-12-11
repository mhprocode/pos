/*
 * Kunci kirim-ganda global (audit UI U-23). Dipakai kedua bundel; vanilla.
 *
 * Setiap <form method="post"> yang benar-benar terkirim (event submit tidak
 * dibatalkan) mengunci tombol kirimnya: disabled + aria-busy + spinner, sehingga
 * klik kedua atau Enter berulang tidak menerbitkan tagihan/posting ganda.
 *
 *   data-no-lock          pada <form>: keluar dari mekanisme ini (form yang
 *                         dikirim lewat fetch dan mengurus tombolnya sendiri).
 *   data-busy-text="..."  pada tombol: teks selama memproses (default "Memproses…").
 *
 * Kunci dilepas saat halaman kembali dari bfcache (tombol Back), supaya form
 * tidak tertinggal dalam keadaan mati.
 */
const SPINNER = '<i class="fa-solid fa-circle-notch fa-spin text-xs" aria-hidden="true"></i>';

/** Tandai/lepaskan tombol sebagai sedang memproses. Juga untuk aksi fetch. */
export function busy(btn, on = true, teks = null) {
    if (!btn) return;
    if (on) {
        if (btn.getAttribute('aria-busy') === 'true') return;
        btn.dataset.idleHtml = btn.innerHTML;
        btn.dataset.idleDisabled = btn.disabled ? '1' : '0';
        btn.setAttribute('aria-busy', 'true');
        btn.disabled = true;
        const label = teks || btn.dataset.busyText || 'Memproses…';
        btn.innerHTML = `${SPINNER}<span>${label.replace(/[<>&]/g, '')}</span>`;
    } else {
        if (btn.getAttribute('aria-busy') !== 'true') return;
        btn.removeAttribute('aria-busy');
        if (btn.dataset.idleHtml !== undefined) btn.innerHTML = btn.dataset.idleHtml;
        btn.disabled = btn.dataset.idleDisabled === '1';
        delete btn.dataset.idleHtml;
        delete btn.dataset.idleDisabled;
    }
}

/** Kunci seluruh tombol kirim sebuah form (termasuk yang di luar form via atribut form=). */
export function lockForm(form) {
    if (!form || form.dataset.locked === '1') return;
    form.dataset.locked = '1';
    form.setAttribute('aria-busy', 'true');
    const tombol = [...form.querySelectorAll('button[type="submit"], input[type="submit"], button:not([type])')];
    if (form.id) {
        tombol.push(...document.querySelectorAll(`button[type="submit"][form="${CSS.escape(form.id)}"]`));
    }
    // Ditunda satu tick: tombol yang dinonaktifkan SEBELUM data form dirakit
    // akan hilang dari data yang dikirim (name/value tombol pengirim).
    setTimeout(() => tombol.forEach((b) => busy(b, true)), 0);
}

function unlockForm(form) {
    if (!form) return;
    delete form.dataset.locked;
    delete form.dataset.confirmed;
    form.removeAttribute('aria-busy');
    form.querySelectorAll('[aria-busy="true"]').forEach((b) => busy(b, false));
    if (form.id) {
        document.querySelectorAll(`[form="${CSS.escape(form.id)}"][aria-busy="true"]`).forEach((b) => busy(b, false));
    }
}

export function initSubmitLock() {
    if (document.__submitLockBound) return;
    document.__submitLockBound = true;

    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (e.defaultPrevented) return;
        if (form.hasAttribute('data-no-lock')) return;
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
        // Form yang membuka tab baru (cetak/unduh) tidak meninggalkan halaman ini.
        if ((form.getAttribute('target') || '') === '_blank') return;
        lockForm(form);
    });

    window.addEventListener('pageshow', (e) => {
        if (!e.persisted) return;
        document.querySelectorAll('form[data-locked], form[data-confirmed]').forEach(unlockForm);
    });
}

if (typeof window !== 'undefined') {
    window.lockForm = lockForm;
}
