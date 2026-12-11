let _dropdownsInitialized = false;

/**
 * Pasang aria-expanded pada pembungkus DAN tombol/tautan di dalamnya.
 *
 * Nilai awalnya dipasang lewat sini, bukan di markup: tombol pemicu dropdown
 * ditulis pemanggil komponen, jadi satu atribut di markup komponen tidak
 * menjangkau seluruh halaman. Tanpa nilai awal, pembaca layar hanya menyebutkan
 * keadaan itu setelah dropdown pertama kali dibuka. Pola nilai pada pembungkus
 * sendiri sudah dipakai kode buka/tutup di bawah — fungsi ini menyamakannya.
 */
function setExpanded(toggle, terbuka) {
    toggle.setAttribute('aria-expanded', terbuka ? 'true' : 'false');
    toggle.querySelector('button, a')?.setAttribute('aria-expanded', terbuka ? 'true' : 'false');
}

export function initDropdowns() {
    if (_dropdownsInitialized) return;
    _dropdownsInitialized = true;

    document.querySelectorAll('[data-dropdown-toggle]').forEach((toggle) => setExpanded(toggle, false));

    // `role="menu"` wajib berisi `role="menuitem"`; tanpa itu pembaca layar
    // menyebutnya menu kosong. Dipasang dari sini, bukan di markup, karena isi
    // dropdown ditulis masing-masing pemanggil komponen. Penyaringan "terlihat"
    // milik menuItems() sengaja tidak dipakai: saat init menunya masih tersembunyi.
    document.querySelectorAll('[data-dropdown-menu]').forEach((menu) => {
        menu.querySelectorAll('a[href], button:not([disabled])').forEach((item) => {
            if (!item.hasAttribute('role')) item.setAttribute('role', 'menuitem');
        });
    });

    document.addEventListener('click', (e) => {
        const toggle = e.target.closest('[data-dropdown-toggle]');
        if (toggle) {
            e.preventDefault();
            e.stopPropagation();
            const dropdown = toggle.closest('[data-dropdown]');
            if (!dropdown) return;
            const menu = dropdown.querySelector('[data-dropdown-menu]');
            if (!menu) return;

            const isCurrentlyOpen = menu.classList.contains('is-open');
            closeAllDropdowns();
            setExpanded(toggle, !isCurrentlyOpen);
            if (!isCurrentlyOpen) {
                menu.classList.add('is-open');
            }
            return;
        }

        const actionItem = e.target.closest('[data-dropdown-menu] a, [data-dropdown-menu] button');
        if (actionItem) {
            setTimeout(closeAllDropdowns, 50);
            return;
        }

        if (!e.target.closest('[data-dropdown]')) {
            closeAllDropdowns();
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            const open = document.querySelector('[data-dropdown-menu].is-open');
            if (open) {
                closeAllDropdowns();
                const toggle = open.closest('[data-dropdown]')?.querySelector('[data-dropdown-toggle] button, [data-dropdown-toggle] a, [data-dropdown-toggle]');
                if (toggle && typeof toggle.focus === 'function') {
                    toggle.focus();
                }
            }
            return;
        }

        const toggleWrap = e.target.closest?.('[data-dropdown-toggle]');
        const menu = e.target.closest?.('[data-dropdown-menu]');

        if (toggleWrap && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
            e.preventDefault();
            const dropdown = toggleWrap.closest('[data-dropdown]');
            const target = dropdown?.querySelector('[data-dropdown-menu]');
            if (!target) return;
            if (!target.classList.contains('is-open')) {
                closeAllDropdowns();
                target.classList.add('is-open');
                setExpanded(toggleWrap, true);
            }
            focusMenuItem(target, e.key === 'ArrowUp' ? 'last' : 'first');
            return;
        }

        if (menu && ['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(e.key)) {
            e.preventDefault();
            const items = menuItems(menu);
            if (!items.length) return;
            const idx = items.indexOf(document.activeElement);
            if (e.key === 'Home') return void items[0].focus();
            if (e.key === 'End') return void items[items.length - 1].focus();
            const next = e.key === 'ArrowDown'
                ? items[(idx + 1) % items.length]
                : items[(idx - 1 + items.length) % items.length];
            next.focus();
        }
    });
}

function menuItems(menu) {
    return [...menu.querySelectorAll('a[href], button:not([disabled])')]
        .filter((el) => el.offsetParent !== null);
}

function focusMenuItem(menu, edge = 'first') {
    const items = menuItems(menu);
    if (!items.length) return;
    (edge === 'last' ? items[items.length - 1] : items[0]).focus();
}

export function closeAllDropdowns() {
    document.querySelectorAll('[data-dropdown-menu].is-open').forEach((menu) => {
        menu.classList.remove('is-open');
        const parent = menu.closest('[data-dropdown]');
        const toggle = parent?.querySelector('[data-dropdown-toggle]');
        if (toggle) {
            setExpanded(toggle, false);
        }
    });
}

if (typeof window !== 'undefined') {
    window.initDropdowns = initDropdowns;
    window.closeAllDropdowns = closeAllDropdowns;
}
