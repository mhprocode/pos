const PEMICU = '[data-sidebar-toggle]';
const BISA_FOKUS = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

/*
 * Drawer mobile = dialog modal: selama terbuka, konten di belakangnya
 * (#pos-konten + tautan lompat) dibuat `inert` sehingga Tab tidak bisa keluar
 * ke halaman yang tertutup backdrop; jebakan Tab manual menjadi cadangan untuk
 * peramban tanpa `inert`. Escape menutup, fokus kembali ke tombol hamburger.
 */
function setLatarInert(aktif) {
    document.querySelectorAll('#pos-konten, [data-sidebar-latar]').forEach((el) => {
        if (aktif) {
            el.setAttribute('inert', '');
        } else {
            el.removeAttribute('inert');
        }
    });
}

function elemenFokus(sidebar) {
    return Array.from(sidebar.querySelectorAll(BISA_FOKUS)).filter((el) => el.offsetParent !== null || el === document.activeElement);
}

export function toggleBankSidebar(force) {
    const sidebar = document.getElementById('pos-sidebar');
    const backdrop = document.getElementById('pos-sidebar-backdrop');
    if (!sidebar) return;

    const isOpen = sidebar.classList.contains('is-open');
    const next = force !== undefined ? force : !isOpen;

    sidebar.classList.toggle('is-open', next);

    // Backdrop pakai kelas .is-open (bukan utilitas Tailwind) supaya transisi
    // opacity-nya dikendalikan pos.css, sama seperti drawer-nya.
    backdrop?.classList.toggle('is-open', next);

    document.querySelectorAll(PEMICU).forEach((btn) => {
        btn.setAttribute('aria-expanded', String(next));
    });
    setLatarInert(next);
    if (next) {
        sidebar.setAttribute('role', 'dialog');
        sidebar.setAttribute('aria-modal', 'true');
    } else {
        sidebar.removeAttribute('role');
        sidebar.removeAttribute('aria-modal');
    }

    document.body.classList.toggle('overflow-hidden', next);

    // Fokus (audit UI U-28): saat drawer dibuka, fokus masuk ke tautan pertama;
    // saat ditutup, kembali ke tombol hamburger supaya pengguna papan tik tidak
    // "tersesat" di belakang layar.
    if (next && !isOpen) {
        sidebar._returnFocus = document.activeElement;
        requestAnimationFrame(() => sidebar.querySelector('nav a[href], a[href], button')?.focus({ preventScroll: true }));
    } else if (!next && isOpen) {
        const kembali = sidebar._returnFocus && document.contains(sidebar._returnFocus) && sidebar._returnFocus.offsetParent !== null
            ? sidebar._returnFocus
            : document.querySelector(PEMICU);
        sidebar._returnFocus = null;
        kembali?.focus?.({ preventScroll: true });
    }
}

export function collapseSidebar(force) {
    const sidebar = document.getElementById('pos-sidebar');
    if (!sidebar) return;

    const collapsed = force !== undefined ? force : !sidebar.classList.contains('is-collapsed');
    sidebar.classList.toggle('is-collapsed', collapsed);
    document.documentElement.classList.toggle('pos-sb-collapsed', collapsed);

    try {
        localStorage.setItem('pos-sidebar-collapsed', collapsed ? '1' : '0');
    } catch {
    }

    document.querySelectorAll('[data-sidebar-collapse]').forEach((btn) => {
        btn.setAttribute('aria-expanded', String(!collapsed));
    });
}

export function initSidebar() {
    document.querySelectorAll(PEMICU).forEach((btn) => {
        btn.setAttribute('aria-controls', 'pos-sidebar');
        if (!btn.hasAttribute('aria-expanded')) btn.setAttribute('aria-expanded', 'false');
    });

    // Delegasi klik tombol toggle sidebar dan collapse
    document.addEventListener('click', (e) => {
        const trigger = e.target.closest(PEMICU);
        if (trigger) {
            e.preventDefault();
            toggleBankSidebar();
            return;
        }

        const collapse = e.target.closest('[data-sidebar-collapse]');
        if (collapse) {
            e.preventDefault();
            collapseSidebar();
            return;
        }
    });

    document.getElementById('pos-sidebar-backdrop')?.addEventListener('click', () => toggleBankSidebar(false));

    document.addEventListener('keydown', (e) => {
        const sidebar = document.getElementById('pos-sidebar');
        if (!sidebar || !sidebar.classList.contains('is-open')) return;

        if (e.key === 'Escape') {
            e.preventDefault();
            toggleBankSidebar(false);
            return;
        }

        if (e.key === 'Tab') {
            const daftar = elemenFokus(sidebar);
            if (daftar.length === 0) {
                e.preventDefault();
                return;
            }
            const pertama = daftar[0];
            const terakhir = daftar[daftar.length - 1];
            const aktif = document.activeElement;
            if (!sidebar.contains(aktif)) {
                e.preventDefault();
                (e.shiftKey ? terakhir : pertama).focus();
            } else if (e.shiftKey && aktif === pertama) {
                e.preventDefault();
                terakhir.focus();
            } else if (!e.shiftKey && aktif === terakhir) {
                e.preventDefault();
                pertama.focus();
            }
        }
    });

    // Ponsel yang dirotasi ke lebar (atau jendela diperbesar) harus menutup
    // drawer sendiri: di layar lebar sidebar selalu terlihat, jadi drawer
    // yang masih "terbuka" hanya akan menutupi konten di belakangnya.
    const tutupDiLebar = () => {
        if (window.innerWidth >= 1024) {
            const sidebar = document.getElementById('pos-sidebar');
            if (sidebar?.classList.contains('is-open')) toggleBankSidebar(false);
        }
    };
    window.addEventListener('resize', tutupDiLebar);

    let stored = null;
    try {
        stored = localStorage.getItem('pos-sidebar-collapsed');
    } catch {
    }

    if (stored !== null) {
        collapseSidebar(stored === '1');
    }
}

if (typeof window !== 'undefined') {
    window.toggleBankSidebar = toggleBankSidebar;
    window.collapseSidebar = collapseSidebar;
    window.initSidebar = initSidebar;
}