/*
 * Modal — kontrak tunggal: elemen `.pos-modal` dibuka dengan kelas `.is-open`.
 *
 * Versi lama menerima tiga bentuk sekaligus (dialog native, .modal-overlay dari
 * kebab.css, dan .modal dari stylesheet lain), sehingga satu klik bisa membuka
 * overlay yang tetap tak terlihat karena kelas yang dibuka tidak sama dengan yang
 * dicari saat menutup. Sekarang hanya ada satu bentuk: .pos-modal + .is-open.
 */

let _modalDelegationBound = false;

const FOKUS =
    'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), ' +
    'select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

const semuaTerbuka = () => [...document.querySelectorAll('.pos-modal.is-open')];

function panelDari(el) {
    if (!el) return null;
    return el.classList?.contains('pos-modal') ? el : (el.closest('.pos-modal') || el.querySelector('.pos-modal'));
}

export function openModal(id) {
    const el = typeof id === 'string' ? document.getElementById(id) : id;
    if (!el) return;

    const active = document.activeElement;
    if (active && active !== document.body && !el.contains(active)) {
        el._trigger = active;
    }

    el.classList.add('is-open');
    el.setAttribute('aria-hidden', 'false');

    // Modal pertama yang terbuka mengunci scroll. Posisi scroll disimpan supaya
    // halaman kembali persis ke titik semula setelah ditutup (scrollbar hilang
    // bikin konten bergeser kalau tidak dipegang).
    if (semuaTerbuka().length === 1) {
        el.dataset.scrollY = String(window.scrollY);
        document.body.style.position = 'fixed';
        document.body.style.top = `-${el.dataset.scrollY}px`;
        document.body.style.width = '100%';
    }
    document.body.classList.add('overflow-hidden');

    // Select di dalam modal harus sinkron: <select> asli bisa diubah lewat JS
    // (mis. opsi dibuat ulang) tanpa TomSelect ikut tahu.
    try {
        el.querySelectorAll('select').forEach((sel) => sel.tomselect?.sync());
    } catch (e) {
        console.warn('[modal] TomSelect sync gagal', e);
    }

    requestAnimationFrame(() => {
        const target = el.querySelector('[autofocus]') || el.querySelector(FOKUS);
        target?.focus?.({ preventScroll: true });
    });

    el.dispatchEvent(new CustomEvent('modal:opened', { bubbles: true, detail: { id: el.id } }));
}

export function closeModal(id) {
    const el = typeof id === 'string' ? document.getElementById(id) : id;
    if (!el) return;

    el.classList.remove('is-open');
    el.setAttribute('aria-hidden', 'true');

    if (semuaTerbuka().length === 0) {
        const y = Number(el.dataset.scrollY || 0);
        document.body.style.position = '';
        document.body.style.top = '';
        document.body.style.width = '';
        window.scrollTo(0, y);
        document.body.classList.remove('overflow-hidden');
    }

    const trigger = el._trigger;
    el._trigger = null;
    if (trigger && document.contains(trigger) && typeof trigger.focus === 'function') {
        requestAnimationFrame(() => trigger.focus({ preventScroll: true }));
    }

    el.dispatchEvent(new CustomEvent('modal:closed', { bubbles: true, detail: { id: el.id } }));
}

export function initModalDelegation() {
    if (_modalDelegationBound) return;
    _modalDelegationBound = true;

    document.addEventListener('click', (e) => {
        const openTrigger = e.target.closest('[data-modal-open]');
        if (openTrigger) {
            e.preventDefault();
            const targetId = openTrigger.getAttribute('data-modal-open');
            if (targetId) openModal(targetId);
            return;
        }

        const closeTrigger = e.target.closest('[data-modal-close]');
        if (closeTrigger) {
            e.preventDefault();
            const targetId = closeTrigger.getAttribute('data-modal-close');
            if (targetId) {
                closeModal(targetId);
            } else {
                const parentModal = panelDari(closeTrigger);
                if (parentModal) closeModal(parentModal);
            }
            return;
        }

        // Klik pada lapisan luar (backdrop) menutup; klik di dalam panel tidak.
        if (e.target.classList?.contains('pos-modal')) closeModal(e.target);
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            // Konfirmasi SweetAlert di atas modal menangani Esc-nya sendiri.
            if (document.querySelector('.swal2-container')) return;
            // Esc di dropdown TomSelect / kalender flatpickr hanya menutup
            // dropdown itu, bukan modal di bawahnya.
            const dropdownTerbuka = [...document.querySelectorAll('.ts-dropdown')].some(
                (d) => d.offsetParent !== null && getComputedStyle(d).display !== 'none'
            );
            if (dropdownTerbuka || document.querySelector('.flatpickr-calendar.open')) return;

            const top = semuaTerbuka().pop();
            if (top) {
                e.preventDefault();
                closeModal(top);
            }
            return;
        }

        if (e.key !== 'Tab') return;
        const scope = semuaTerbuka().pop();
        if (!scope || !scope.contains(document.activeElement)) return;

        const focusables = [...scope.querySelectorAll(FOKUS)].filter((el) => el.offsetParent !== null);
        if (!focusables.length) return;
        const first = focusables[0];
        const last = focusables[focusables.length - 1];

        if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
        }
    });
}

if (typeof window !== 'undefined') {
    window.openModal = openModal;
    window.closeModal = closeModal;
    window.initModalDelegation = initModalDelegation;
}